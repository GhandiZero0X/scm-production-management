<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D3\ProAllocationServiceInterface;
use App\Contracts\D4\InspectionReportQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Support\D2ValidationHelper;
use App\Modules\D3\Services\ProAllocationService;
use App\Modules\D4\Services\InspectionReportQueryService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Core Posting Engine for IR Receipt (UC-17, FR-D2-09, FR-D2-10, VAL-086, VAL-087):
 * - Queue from API-31 (InspectionReportQueryService) + SO allocations from API-24 (ProAllocationService)
 * - Atomic 1-DB-Transaction posting with Idempotency-Key
 * - qty_hold is NEVER posted to warehouse stock
 * - qty_accepted -> WH-FG locked to sales_order_id (FIFO priority_order) + API-25 fulfillment update
 * - qty_rejected -> WH-DEFECT (sales_order_id = NULL, reject_disposition = 'NONE')
 */
class IrReceiptPostingService
{
    /**
     * @var array<int, string>
     */
    private const MONTH_NAMES_ID = [
        1  => 'Januari',
        2  => 'Februari',
        3  => 'Maret',
        4  => 'April',
        5  => 'Mei',
        6  => 'Juni',
        7  => 'Juli',
        8  => 'Agustus',
        9  => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    private BaseConnection $db;
    private DocumentSequenceServiceInterface $sequence;
    private StockMutationService $stockMutation;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotency;
    private InspectionReportQueryServiceInterface $irQuery;
    private ProAllocationServiceInterface $proAllocation;
    private ?string $clockDate;

    public function __construct(
        ?BaseConnection $db = null,
        ?DocumentSequenceServiceInterface $sequence = null,
        ?StockMutationService $stockMutation = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null,
        ?InspectionReportQueryServiceInterface $irQuery = null,
        ?ProAllocationServiceInterface $proAllocation = null,
        ?string $clockDate = null
    ) {
        $this->db            = $db ?? Database::connect();
        $this->sequence      = $sequence ?? new DocumentSequenceService($this->db);
        $this->stockMutation = $stockMutation ?? new StockMutationService(null, $this->db);
        $this->auditLog      = $auditLog ?? new AuditLogService($this->db);
        $this->idempotency   = $idempotency ?? new IdempotencyGuard($this->db);
        $this->irQuery       = $irQuery ?? new InspectionReportQueryService($this->db);
        $this->proAllocation = $proAllocation ?? new ProAllocationService($this->db, $this->auditLog, $this->idempotency);
        $this->clockDate     = $clockDate;
    }

    /**
     * @return array<string, mixed>
     */
    public function getKpiSummary(): array
    {
        $tz         = new DateTimeZone('Asia/Jakarta');
        $todayStr   = $this->resolveTodayDate();
        $today      = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz);
        $monthStart = $today->format('Y-m-01');
        $monthEnd   = $today->format('Y-m-t');
        $monthLabel = (self::MONTH_NAMES_ID[(int) $today->format('n')] ?? $today->format('F')) . ' ' . $today->format('Y');

        $pendingInitial = $this->db->query(
            <<<'SQL'
            SELECT COUNT(*) AS cnt
            FROM inspection_reports ir
            WHERE (ir.qty_accepted > 0 OR ir.qty_rejected > 0)
              AND NOT EXISTS (
                  SELECT 1
                  FROM ir_receipts irr
                  WHERE irr.inspection_report_id = ir.id
                    AND irr.hold_resolution_id IS NULL
              )
            SQL
        )->getRowArray();

        $pendingHold = $this->db->query(
            <<<'SQL'
            SELECT COUNT(*) AS cnt
            FROM ir_hold_resolutions ihr
            WHERE NOT EXISTS (
                SELECT 1
                FROM ir_receipts irr
                WHERE irr.hold_resolution_id = ihr.id
            )
            SQL
        )->getRowArray();

        $postedRow = $this->db->query(
            <<<'SQL'
            SELECT COUNT(*) AS docs
            FROM ir_receipts
            WHERE receipt_date BETWEEN ? AND ?
            SQL,
            [$monthStart, $monthEnd]
        )->getRowArray();

        $totalPostedRow = $this->db->query(
            'SELECT COUNT(*) AS docs FROM ir_receipts'
        )->getRowArray();

        $qtyRow = $this->db->query(
            <<<'SQL'
            SELECT
                COALESCE(SUM(CASE WHEN iri.qc_category = 'ACCEPTED' THEN iri.qty_received ELSE 0 END), 0) AS fg_qty,
                COALESCE(SUM(CASE WHEN iri.qc_category = 'REJECTED' THEN iri.qty_received ELSE 0 END), 0) AS defect_qty
            FROM ir_receipt_items iri
            INNER JOIN ir_receipts irr ON irr.id = iri.ir_receipt_id
            WHERE irr.receipt_date BETWEEN ? AND ?
            SQL,
            [$monthStart, $monthEnd]
        )->getRowArray();

        $initCount = (int) ($pendingInitial['cnt'] ?? 0);
        $holdCount = (int) ($pendingHold['cnt'] ?? 0);

        return [
            'pending_initial_count' => $initCount,
            'pending_hold_count'    => $holdCount,
            'pending_total'         => $initCount + $holdCount,
            'posted_month_docs'     => (int) ($postedRow['docs'] ?? 0),
            'posted_total_docs'     => (int) ($totalPostedRow['docs'] ?? 0),
            'posted_month_fg_qty'   => bcadd((string) ($qtyRow['fg_qty'] ?? '0'), '0', 4),
            'posted_month_def_qty'  => bcadd((string) ($qtyRow['defect_qty'] ?? '0'), '0', 4),
            'period_label'          => $monthLabel,
        ];
    }

    /**
     * Lists pending IR & Hold Resolution items via API-31 enriched with API-24 SO allocations.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    public function listQueue(array $filters = []): array
    {
        $q         = trim((string) ($filters['q'] ?? ''));
        $queueType = strtoupper(trim((string) ($filters['queue_type'] ?? '')));

        $rawQueue = $this->irQuery->listOrGetEvidence([
            'pending_receipt' => true,
            'q'               => $q,
            'limit'           => 100,
        ]);

        $allocCache = [];
        $rows       = [];

        foreach ($rawQueue as $item) {
            $type = (string) ($item['queue_type'] ?? 'IR_INITIAL');
            if ($queueType !== '' && $type !== $queueType) {
                continue;
            }

            $proId = (int) ($item['pro_id'] ?? 0);
            if ($proId > 0 && ! isset($allocCache[$proId])) {
                $allocCache[$proId] = $this->proAllocation->getOrderedAllocations($proId);
            }

            $allocs        = $allocCache[$proId]['allocations'] ?? [];
            $acceptedQty   = bcadd((string) ($item['postable_accepted'] ?? '0'), '0', 4);
            $distResult    = $this->computeSoDistribution($acceptedQty, $allocs);
            $soPreviewList = array_map(static fn (array $d): string => $d['so_number'], $distResult['distributions']);

            $item['so_allocations']  = $allocs;
            $item['so_preview_list'] = $soPreviewList;
            $rows[]                  = $item;
        }

        return [
            'rows'       => $rows,
            'total_rows' => count($rows),
            'kpi'        => $this->getKpiSummary(),
        ];
    }

    /**
     * Lists posted IR Receipts with filter, date validation (VAL-091), and pagination.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    public function listHistory(array $filters = []): array
    {
        $startDate = trim((string) ($filters['start_date'] ?? ''));
        $endDate   = trim((string) ($filters['end_date'] ?? ''));
        $this->validateDateRange($startDate, $endDate);

        $q           = trim((string) ($filters['q'] ?? ''));
        $receiptType = strtolower(trim((string) ($filters['receipt_type'] ?? '')));
        $qcCategory  = strtoupper(trim((string) ($filters['qc_category'] ?? '')));
        $page        = max(1, (int) ($filters['page'] ?? 1));
        $perPage     = min(100, max(1, (int) ($filters['per_page'] ?? 10)));
        $offset      = ($page - 1) * $perPage;

        $where  = ['1=1'];
        $params = [];

        if ($receiptType === 'initial') {
            $where[] = 'irr.hold_resolution_id IS NULL';
        } elseif ($receiptType === 'hold') {
            $where[] = 'irr.hold_resolution_id IS NOT NULL';
        }

        if ($startDate !== '') {
            $where[]  = 'irr.receipt_date >= ?';
            $params[] = $startDate;
        }

        if ($endDate !== '') {
            $where[]  = 'irr.receipt_date <= ?';
            $params[] = $endDate;
        }

        if ($qcCategory === 'ACCEPTED') {
            $where[] = "EXISTS (SELECT 1 FROM ir_receipt_items iri_f WHERE iri_f.ir_receipt_id = irr.id AND iri_f.qc_category = 'ACCEPTED')";
        } elseif ($qcCategory === 'REJECTED') {
            $where[] = "EXISTS (SELECT 1 FROM ir_receipt_items iri_f WHERE iri_f.ir_receipt_id = irr.id AND iri_f.qc_category = 'REJECTED')";
        }

        if ($q !== '') {
            $like     = '%' . $q . '%';
            $where[]  = '(irr.ir_receipt_number ILIKE ? OR ir.ir_number ILIKE ? OR po.pro_number ILIKE ? OR i.code ILIKE ? OR i.name ILIKE ? OR EXISTS (SELECT 1 FROM ir_receipt_items iri_s LEFT JOIN sales_orders so_s ON so_s.id = iri_s.sales_order_id LEFT JOIN batches b_s ON b_s.id = iri_s.batch_id WHERE iri_s.ir_receipt_id = irr.id AND (so_s.so_number ILIKE ? OR b_s.batch_number ILIKE ?)))';
            array_push($params, $like, $like, $like, $like, $like, $like, $like);
        }

        $whereSql = implode(' AND ', $where);

        $countRow = $this->db->query(
            <<<SQL
            SELECT COUNT(*) AS cnt
            FROM ir_receipts irr
            INNER JOIN inspection_reports ir ON ir.id = irr.inspection_report_id
            INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
            INNER JOIN production_orders po ON po.id = pr.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            WHERE {$whereSql}
            SQL,
            $params
        )->getRowArray();

        $total      = (int) ($countRow['cnt'] ?? 0);
        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 0;

        $rows = $this->db->query(
            <<<SQL
            SELECT irr.id, irr.ir_receipt_number, irr.inspection_report_id, irr.hold_resolution_id,
                   irr.receipt_date, irr.posted_by, irr.created_at,
                   ir.ir_number,
                   ihr.resolution_type,
                   po.id AS pro_id, po.pro_number, po.pro_type,
                   i.code AS item_code, i.name AS item_name, u.code AS unit_code,
                   usr.full_name AS posted_by_name
            FROM ir_receipts irr
            INNER JOIN inspection_reports ir ON ir.id = irr.inspection_report_id
            INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
            INNER JOIN production_orders po ON po.id = pr.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            INNER JOIN units u ON u.id = i.unit_id
            LEFT JOIN ir_hold_resolutions ihr ON ihr.id = irr.hold_resolution_id
            LEFT JOIN users usr ON usr.id = irr.posted_by
            WHERE {$whereSql}
            ORDER BY irr.receipt_date DESC, irr.id DESC
            LIMIT ? OFFSET ?
            SQL,
            array_merge($params, [$perPage, $offset])
        )->getResultArray();

        $itemsMap = [];
        if ($rows !== []) {
            $ids          = array_map(static fn (array $r): int => (int) $r['id'], $rows);
            $placeholders = implode(', ', array_fill(0, count($ids), '?'));
            $itemRows     = $this->db->query(
                <<<SQL
                SELECT iri.ir_receipt_id, iri.qc_category, iri.qty_received,
                       so.so_number, b.batch_number
                FROM ir_receipt_items iri
                LEFT JOIN sales_orders so ON so.id = iri.sales_order_id
                LEFT JOIN batches b ON b.id = iri.batch_id
                WHERE iri.ir_receipt_id IN ({$placeholders})
                ORDER BY iri.id ASC
                SQL,
                $ids
            )->getResultArray();

            foreach ($itemRows as $irItem) {
                $rid = (int) $irItem['ir_receipt_id'];
                if (! isset($itemsMap[$rid])) {
                    $itemsMap[$rid] = ['fg_qty' => '0.0000', 'defect_qty' => '0.0000', 'so_numbers' => [], 'batches' => []];
                }
                if ($irItem['qc_category'] === 'ACCEPTED') {
                    $itemsMap[$rid]['fg_qty'] = bcadd($itemsMap[$rid]['fg_qty'], (string) $irItem['qty_received'], 4);
                } else {
                    $itemsMap[$rid]['defect_qty'] = bcadd($itemsMap[$rid]['defect_qty'], (string) $irItem['qty_received'], 4);
                }
                if (! empty($irItem['so_number'])) {
                    $itemsMap[$rid]['so_numbers'][(string) $irItem['so_number']] = true;
                }
                if (! empty($irItem['batch_number'])) {
                    $itemsMap[$rid]['batches'][(string) $irItem['batch_number']] = true;
                }
            }
        }

        foreach ($rows as &$row) {
            $rid                = (int) $row['id'];
            $summary            = $itemsMap[$rid] ?? ['fg_qty' => '0.0000', 'defect_qty' => '0.0000', 'so_numbers' => [], 'batches' => []];
            $row['fg_qty']      = $summary['fg_qty'];
            $row['defect_qty']  = $summary['defect_qty'];
            $row['so_numbers']  = array_keys($summary['so_numbers']);
            $row['batches']     = array_keys($summary['batches']);
        }
        unset($row);

        return [
            'items'      => $rows,
            'pagination' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => $totalPages,
                'from'        => $total > 0 ? $offset + 1 : 0,
                'to'          => min($total, $offset + count($rows)),
            ],
            'kpi' => $this->getKpiSummary(),
        ];
    }

    /**
     * Distributes qty_accepted across PRO SO allocations ordered by priority_order ASC (FIFO SO).
     *
     * @param list<array<string, mixed>> $allocations
     *
     * @return array{
     *   distributions: list<array<string, mixed>>,
     *   total_allocated_accepted: string,
     *   unallocated_excess: string
     * }
     */
    public function computeSoDistribution(string $qtyAccepted, array $allocations): array
    {
        if (! is_numeric(trim($qtyAccepted))) {
            throw DomainValidationException::unprocessable('VAL-002', 'qty_accepted harus numerik.');
        }
        $remaining = bcadd(trim($qtyAccepted), '0', 4);
        if (bccomp($remaining, '0.0000', 4) < 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'qty_accepted tidak boleh negatif.');
        }

        usort($allocations, static function (array $a, array $b): int {
            $prioCmp = (int) ($a['priority_order'] ?? 1) <=> (int) ($b['priority_order'] ?? 1);
            if ($prioCmp !== 0) {
                return $prioCmp;
            }

            return (int) ($a['pro_so_allocation_id'] ?? $a['id'] ?? 0) <=> (int) ($b['pro_so_allocation_id'] ?? $b['id'] ?? 0);
        });

        $distributions  = [];
        $totalAllocated = '0.0000';

        foreach ($allocations as $alloc) {
            if (! is_array($alloc) || (int) ($alloc['sales_order_id'] ?? 0) <= 0
                || (isset($alloc['sales_order_item_id']) && (int) $alloc['sales_order_item_id'] <= 0)
                || ! is_numeric(trim((string) ($alloc['qty_allocated'] ?? '')))
                || ! is_numeric(trim((string) ($alloc['qty_fulfilled'] ?? '')))) {
                throw DomainValidationException::unprocessable('VAL-002', 'Alokasi Sales Order untuk IR Receipt tidak valid.');
            }
            $qtyAlloc = bcadd(trim((string) $alloc['qty_allocated']), '0', 4);
            $qtyFulf  = bcadd(trim((string) $alloc['qty_fulfilled']), '0', 4);
            if (bccomp($qtyAlloc, '0.0000', 4) < 0 || bccomp($qtyFulf, '0.0000', 4) < 0 || bccomp($qtyFulf, $qtyAlloc, 4) > 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Kuantitas alokasi Sales Order untuk IR Receipt tidak valid.');
            }
            $qtyOpen  = bcsub($qtyAlloc, $qtyFulf, 4);
            if (bccomp($qtyOpen, '0.0000', 4) < 0) {
                $qtyOpen = '0.0000';
            }

            $take = '0.0000';
            if (bccomp($remaining, '0.0000', 4) > 0 && bccomp($qtyOpen, '0.0000', 4) > 0) {
                $take           = bccomp($remaining, $qtyOpen, 4) >= 0 ? $qtyOpen : $remaining;
                $remaining      = bcsub($remaining, $take, 4);
                $totalAllocated = bcadd($totalAllocated, $take, 4);
            }

            $remainingAfter = bcsub($qtyOpen, $take, 4);
            $fulfillStatus  = 'UNFULFILLED';
            if (bccomp($qtyOpen, '0.0000', 4) === 0 || bccomp($remainingAfter, '0.0000', 4) === 0) {
                $fulfillStatus = 'FULL';
            } elseif (bccomp($take, '0.0000', 4) > 0) {
                $fulfillStatus = 'PARTIAL';
            }

            $distributions[] = [
                'pro_so_allocation_id'  => (int) ($alloc['pro_so_allocation_id'] ?? $alloc['id'] ?? 0),
                'sales_order_id'        => (int) ($alloc['sales_order_id'] ?? 0),
                'so_number'             => (string) ($alloc['so_number'] ?? ''),
                'customer_name'         => (string) ($alloc['customer_name'] ?? '-'),
                'priority_order'        => (int) ($alloc['priority_order'] ?? 1),
                'qty_allocated'         => $qtyAlloc,
                'qty_fulfilled_before'  => $qtyFulf,
                'qty_open_before'       => $qtyOpen,
                'qty_received'          => $take,
                'qty_remaining_after'   => $remainingAfter,
                'fulfillment_status'    => $fulfillStatus,
                'so_qty_ordered'        => bcadd((string) ($alloc['so_qty_ordered'] ?? '0'), '0', 4),
                'so_qty_ordered_base'   => bcadd((string) ($alloc['so_qty_ordered_base'] ?? '0'), '0', 4),
                'so_unit_code'          => (string) ($alloc['so_unit_code'] ?? 'PCS'),
            ];
        }

        return [
            'distributions'            => $distributions,
            'total_allocated_accepted' => $totalAllocated,
            'unallocated_excess'       => $remaining,
        ];
    }

    /**
     * Loads form metadata for GET warehouse/receipts/ir/{id}/form.
     *
     * @return array<string, mixed>|null
     */
    public function getFormData(int $irId, ?int $holdResolutionId = null): ?array
    {
        try {
            $ir = $this->irQuery->getEvidence($irId);
        } catch (DomainValidationException $e) {
            if ($e->getHttpStatus() === 404) {
                return null;
            }
            throw $e;
        }

        $holdResolution = null;
        if ($holdResolutionId !== null) {
            foreach ($ir['hold_resolutions'] ?? [] as $res) {
                if ((int) ($res['id'] ?? 0) === $holdResolutionId) {
                    $holdResolution = $res;
                    break;
                }
            }
            if ($holdResolution === null) {
                return null;
            }
        }

        if ($holdResolutionId === null) {
            $existing = $this->db->query(
                'SELECT id, ir_receipt_number FROM ir_receipts WHERE inspection_report_id = ? AND hold_resolution_id IS NULL LIMIT 1',
                [$irId]
            )->getRowArray();
        } else {
            $existing = $this->db->query(
                'SELECT id, ir_receipt_number FROM ir_receipts WHERE hold_resolution_id = ? LIMIT 1',
                [$holdResolutionId]
            )->getRowArray();
        }

        if ($existing !== null) {
            return [
                'already_posted'      => true,
                'existing_receipt_id' => (int) $existing['id'],
                'ir_receipt_number'   => (string) $existing['ir_receipt_number'],
                'ir'                  => $ir,
            ];
        }

        if ($holdResolution !== null) {
            $resType          = (string) ($holdResolution['resolution_type'] ?? '');
            $qtyResolved      = bcadd((string) ($holdResolution['qty_resolved'] ?? '0'), '0', 4);
            $postableAccepted = $resType === 'RELEASE_ACCEPTED' ? $qtyResolved : '0.0000';
            $postableRejected = $resType === 'CONFIRM_REJECTED' ? $qtyResolved : '0.0000';
            $qtyHold          = '0.0000';
        } else {
            $postableAccepted = bcadd((string) ($ir['qty_accepted'] ?? '0'), '0', 4);
            $postableRejected = bcadd((string) ($ir['qty_rejected'] ?? '0'), '0', 4);
            $qtyHold          = bcadd((string) ($ir['qty_hold'] ?? '0'), '0', 4);
        }

        if (bccomp($postableAccepted, '0.0000', 4) <= 0 && bccomp($postableRejected, '0.0000', 4) <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Dokumen Inspection Report ini tidak memiliki kuantitas Accepted atau Rejected yang dapat diposting.'
            );
        }

        $proId        = (int) ($ir['pro_id'] ?? 0);
        $allocData    = $this->proAllocation->getOrderedAllocations($proId);
        $distribution = $this->computeSoDistribution($postableAccepted, $allocData['allocations'] ?? []);

        $whFg     = $this->findWarehouseByCode('WH-FG');
        $whDefect = $this->findWarehouseByCode('WH-DEFECT');
        $fgLocs   = $this->getLocationsByWarehouseCode('WH-FG');
        $defLocs  = $this->getLocationsByWarehouseCode('WH-DEFECT');

        $todayStr = $this->resolveTodayDate();
        $tz       = new DateTimeZone('Asia/Jakarta');
        $todayObj = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz);
        $periodYm = $todayObj->format('Ym');

        $previewIrrRcv = $this->sequence->previewNext('IRR-RCV', $periodYm)['document_number'];
        $proBatchRow = $this->db->query(
            'SELECT batch_number FROM production_orders WHERE id = ?',
            [$proId]
        )->getRowArray();
        $productionBatch = trim((string) ($proBatchRow['batch_number'] ?? $ir['batch_number'] ?? ''));
        $previewBthFg  = $productionBatch !== '' ? $productionBatch
            : $this->sequence->previewNext('BTH-FG', $periodYm)['document_number'];
        $previewBthDef = $productionBatch !== '' ? $productionBatch . '-RJ'
            : $this->sequence->previewNext('BTH-DEF', $periodYm)['document_number'];

        // Tanggal kedaluwarsa resmi produk jadi (FG) terkunci dari pro_results (WO L3 + shelf_life_months).
        $officialExpiredDate = isset($ir['expired_date']) && trim((string) $ir['expired_date']) !== ''
            ? substr(trim((string) $ir['expired_date']), 0, 10)
            : '';
        $shelfLifeSnapshot = isset($ir['shelf_life_months_snapshot']) && (int) $ir['shelf_life_months_snapshot'] > 0
            ? (int) $ir['shelf_life_months_snapshot']
            : 6;
        $l3CompletedAt = isset($ir['l3_completed_at']) && trim((string) $ir['l3_completed_at']) !== ''
            ? (string) $ir['l3_completed_at']
            : null;
        if ($officialExpiredDate === '') {
            $prRow = $this->db->query(
                'SELECT pr.expired_date, pr.shelf_life_months_snapshot,
                        (SELECT wo.completed_at FROM work_orders wo WHERE wo.pro_id = pr.pro_id AND wo.wo_type = \'L3\') AS l3_completed_at
                 FROM inspection_reports ir
                 INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
                 WHERE ir.id = ?
                 LIMIT 1',
                [$irId]
            )->getRowArray();
            if ($prRow !== null) {
                $officialExpiredDate = isset($prRow['expired_date']) ? substr(trim((string) $prRow['expired_date']), 0, 10) : '';
                if (! empty($prRow['shelf_life_months_snapshot'])) {
                    $shelfLifeSnapshot = (int) $prRow['shelf_life_months_snapshot'];
                }
                if ($l3CompletedAt === null && ! empty($prRow['l3_completed_at'])) {
                    $l3CompletedAt = (string) $prRow['l3_completed_at'];
                }
            }
        }

        return [
            'already_posted'             => false,
            'ir'                         => $ir,
            'hold_resolution'            => $holdResolution,
            'hold_resolution_id'         => $holdResolutionId,
            'queue_type'                 => $holdResolution !== null ? 'HOLD_RESOLUTION' : 'IR_INITIAL',
            'postable_accepted'          => $postableAccepted,
            'postable_rejected'          => $postableRejected,
            'qty_hold'                   => $qtyHold,
            'pro'                        => [
                'pro_id'       => $proId,
                'pro_number'   => $allocData['pro_number'] ?? ($ir['pro_number'] ?? ''),
                'pro_type'     => $allocData['pro_type'] ?? ($ir['pro_type'] ?? 'TUNGGAL'),
                'qty_target'   => $allocData['qty_target'] ?? ($ir['qty_target'] ?? '0.0000'),
                'batch_number' => $productionBatch,
            ],
            'batch_number'               => $productionBatch,
            'free_stock_qty'             => $distribution['unallocated_excess'],
            'so_distribution'            => $distribution['distributions'],
            'unallocated_excess'         => $distribution['unallocated_excess'],
            'wh_fg'                      => $whFg,
            'wh_defect'                  => $whDefect,
            'wh_fg_locations'            => $fgLocs,
            'wh_defect_locations'        => $defLocs,
            'preview_ir_receipt_no'      => $previewIrrRcv,
            'preview_fg_batch_no'        => $previewBthFg,
            'preview_defect_batch_no'    => $previewBthDef,
            'default_receipt_date'       => $todayStr,
            'expired_date'               => $officialExpiredDate,
            'default_expired_date'       => $officialExpiredDate,
            'shelf_life_months_snapshot' => $shelfLifeSnapshot,
            'l3_completed_at'            => $l3CompletedAt,
            'expired_date_locked'        => true,
        ];
    }

    /**
     * Posts IR Receipt inside a single atomic DB transaction (UC-17, VAL-086, VAL-087).
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $auditContext
     *
     * @return array<string, mixed>
     */
    public function postIrReceipt(
        array $payload,
        int $actorUserId,
        ?string $idempotencyKey = null,
        array $auditContext = []
    ): array {
        if ($actorUserId <= 0) {
            throw DomainValidationException::unauthorized(
                'VAL-009',
                D2ValidationHelper::msg('session_expired', [], 'Sesi berakhir karena tidak aktif. Silakan login kembali.')
            );
        }

        $rawKey   = $idempotencyKey ?? (isset($payload['idempotency_key']) ? (string) $payload['idempotency_key'] : null);
        $cleanKey = $this->idempotency->requireKey($rawKey);
        $this->idempotency->assertUniqueKey(
            'ir_receipts',
            $cleanKey,
            'VAL-086',
            D2ValidationHelper::msg('ir_already_posted', [], 'Dokumen IR atau RET ini sudah pernah diposting sebelumnya.')
        );

        $irId             = (int) ($payload['inspection_report_id'] ?? 0);
        $holdResolutionId = isset($payload['hold_resolution_id']) && $payload['hold_resolution_id'] !== '' && $payload['hold_resolution_id'] !== null
            ? (int) $payload['hold_resolution_id']
            : null;

        if ($irId <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                D2ValidationHelper::msg('ir_id_invalid', [], 'Referensi Inspection Report wajib valid.')
            );
        }

        $tz          = new DateTimeZone('Asia/Jakarta');
        $receiptDate = trim((string) ($payload['receipt_date'] ?? $this->resolveTodayDate()));
        $parsedRcv   = DateTimeImmutable::createFromFormat('!Y-m-d', $receiptDate, $tz);
        if ($parsedRcv === false || $parsedRcv->format('Y-m-d') !== $receiptDate) {
            $msg = D2ValidationHelper::msg('ir_receipt_date_invalid', [], 'Tanggal penerimaan wajib diisi dengan format YYYY-MM-DD.');
            throw DomainValidationException::unprocessable('VAL-002', $msg, ['receipt_date' => [$msg]]);
        }

        $submittedExpiredDate    = trim((string) ($payload['expired_date'] ?? ''));
        $submittedDefExpiredDate = trim((string) ($payload['defect_expired_date'] ?? ''));

        $whFg     = $this->findWarehouseByCode('WH-FG');
        $whDefect = $this->findWarehouseByCode('WH-DEFECT');
        $whFgId   = (int) $whFg['id'];
        $whDefId  = (int) $whDefect['id'];
        $periodYm = $parsedRcv->format('Ym');

        $this->db->transBegin();

        try {
            $irRow = $this->db->query(
                'SELECT ir.id, ir.ir_number, ir.pro_result_id, ir.qty_accepted, ir.qty_hold, ir.qty_rejected,
                        pr.pro_id, pr.expired_date AS pro_expired_date, pr.shelf_life_months_snapshot,
                        po.pro_number, po.item_fg_id, po.batch_number AS production_batch_number
                 FROM inspection_reports ir
                 INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
                 INNER JOIN production_orders po ON po.id = pr.pro_id
                 WHERE ir.id = ?
                 FOR UPDATE OF ir',
                [$irId]
            )->getRowArray();

            if ($irRow === null) {
                throw DomainValidationException::notFound('VAL-004', 'Inspection Report tidak ditemukan.');
            }

            // Tanggal kedaluwarsa resmi produk jadi (FG) WAJIB diambil dari pro_results.expired_date
            // (hasil hitung WO L3 Pengemasan + shelf_life_months), bukan input manual Warehouse.
            $officialExpiredDate = isset($irRow['pro_expired_date']) && trim((string) $irRow['pro_expired_date']) !== ''
                ? substr(trim((string) $irRow['pro_expired_date']), 0, 10)
                : '';
            $parsedOfficialExp = DateTimeImmutable::createFromFormat('!Y-m-d', $officialExpiredDate, $tz);
            if ($officialExpiredDate === '' || $parsedOfficialExp === false || $parsedOfficialExp->format('Y-m-d') !== $officialExpiredDate) {
                $msg = D2ValidationHelper::msg('ir_expired_missing', [], 'Tanggal kedaluwarsa resmi produk jadi belum tercatat pada hasil produksi.');
                throw DomainValidationException::unprocessable('VAL-087', $msg, ['expired_date' => [$msg]]);
            }

            if ($submittedExpiredDate !== '' && $submittedExpiredDate !== $officialExpiredDate) {
                $msg = D2ValidationHelper::msg('ir_expired_locked_fg', ['date' => $officialExpiredDate], 'Tanggal kedaluwarsa produk jadi dikunci dari hasil produksi (' . $officialExpiredDate . ') dan tidak dapat diubah manual oleh Gudang.');
                throw DomainValidationException::unprocessable('VAL-087', $msg, ['expired_date' => [$msg]]);
            }
            if ($submittedDefExpiredDate !== '' && $submittedDefExpiredDate !== $officialExpiredDate) {
                $msg = D2ValidationHelper::msg('ir_expired_locked_defect', ['date' => $officialExpiredDate], 'Tanggal kedaluwarsa produk reject dikunci dari hasil produksi (' . $officialExpiredDate . ') dan tidak dapat diubah manual oleh Gudang.');
                throw DomainValidationException::unprocessable('VAL-087', $msg, ['defect_expired_date' => [$msg]]);
            }

            if ($officialExpiredDate <= $receiptDate) {
                $msg = D2ValidationHelper::msg('ir_expired_gt_receipt', ['expired' => $officialExpiredDate, 'receipt' => $receiptDate], 'Tanggal kedaluwarsa produk jadi (' . $officialExpiredDate . ') wajib lebih besar dari tanggal terima (' . $receiptDate . ').');
                throw DomainValidationException::unprocessable('VAL-087', $msg, ['expired_date' => [$msg]]);
            }

            $expiredDate       = $officialExpiredDate;
            $defectExpiredDate = $officialExpiredDate;

            if ($holdResolutionId === null) {
                $existing = $this->db->query(
                    'SELECT id FROM ir_receipts WHERE inspection_report_id = ? AND hold_resolution_id IS NULL LIMIT 1',
                    [$irId]
                )->getRowArray();
            } else {
                $existing = $this->db->query(
                    'SELECT id FROM ir_receipts WHERE hold_resolution_id = ? LIMIT 1',
                    [$holdResolutionId]
                )->getRowArray();
            }

            if ($existing !== null) {
                throw DomainValidationException::conflict(
                    'VAL-086',
                    'Dokumen IR atau RET ini sudah pernah diposting sebelumnya.'
                );
            }

            $holdResRow = null;
            if ($holdResolutionId !== null) {
                $holdResRow = $this->db->query(
                    'SELECT id, inspection_report_id, resolution_type, qty_resolved
                     FROM ir_hold_resolutions
                     WHERE id = ? AND inspection_report_id = ?
                     FOR UPDATE',
                    [$holdResolutionId, $irId]
                )->getRowArray();

                if ($holdResRow === null) {
                    throw DomainValidationException::notFound('VAL-004', 'Data penyelesaian Hold tidak ditemukan.');
                }

                $resType          = (string) $holdResRow['resolution_type'];
                $qtyResolved      = bcadd((string) $holdResRow['qty_resolved'], '0', 4);
                $postableAccepted = $resType === 'RELEASE_ACCEPTED' ? $qtyResolved : '0.0000';
                $postableRejected = $resType === 'CONFIRM_REJECTED' ? $qtyResolved : '0.0000';
            } else {
                $postableAccepted = bcadd((string) $irRow['qty_accepted'], '0', 4);
                $postableRejected = bcadd((string) $irRow['qty_rejected'], '0', 4);
            }

            if (bccomp($postableAccepted, '0.0000', 4) <= 0 && bccomp($postableRejected, '0.0000', 4) <= 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'Tidak ada kuantitas Accepted atau Rejected yang dapat diposting ke gudang.'
                );
            }

            $proId           = (int) $irRow['pro_id'];
            $itemFgId        = (int) $irRow['item_fg_id'];
            $irReceiptNumber = $this->sequence->generateNext('IRR-RCV', $periodYm)['document_number'];
            $nowWib          = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:sP');

            $insertedHeader = $this->db->query(
                <<<'SQL'
                INSERT INTO ir_receipts (
                    ir_receipt_number, inspection_report_id, hold_resolution_id,
                    receipt_date, idempotency_key, posted_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?)
                RETURNING id
                SQL,
                [
                    $irReceiptNumber,
                    $irId,
                    $holdResolutionId,
                    $receiptDate,
                    $cleanKey,
                    $actorUserId,
                    $nowWib,
                ]
            )->getRowArray();

            $irReceiptId = (int) ($insertedHeader['id'] ?? 0);
            $postedItems = [];

            // 1. Accepted -> WH-FG locked per sales_order_id (FIFO priority_order) + API-25
            if (bccomp($postableAccepted, '0.0000', 4) > 0) {
                $allocData = $this->proAllocation->getOrderedAllocations($proId);
                $distRes   = $this->computeSoDistribution($postableAccepted, $allocData['allocations'] ?? []);

                // Kelebihan hasil bagus di atas alokasi SO masuk stok bebas
                // WH-FG dengan batch produksi yang sama, SO hanya mengambil
                // sesuai pesanannya.
                $productionBatch = trim((string) ($irRow['production_batch_number'] ?? ''));
                $fgBatchNumber = $productionBatch !== '' ? $productionBatch
                    : $this->sequence->generateNext('BTH-FG', $periodYm)['document_number'];
                $fgBatchId = $this->ensureBatchRow(
                    $fgBatchNumber, $itemFgId, $expiredDate, $nowWib, $proId, null, 'GOOD'
                );

                $fgLocBySoInput = is_array($payload['fg_locations'] ?? null) ? $payload['fg_locations'] : [];
                $defaultFgLocId = isset($payload['fg_location_id']) ? (int) $payload['fg_location_id'] : 0;

                $fulfillmentAllocations = [];
                foreach ($distRes['distributions'] as $dist) {
                    $qtyForSo = $dist['qty_received'];
                    if (bccomp($qtyForSo, '0.0000', 4) <= 0) {
                        continue;
                    }

                    $soId = (int) $dist['sales_order_id'];
                    if ($soId <= 0) {
                        throw DomainValidationException::unprocessable(
                            'VAL-095',
                            'Setiap item Accepted ke WH-FG wajib terkunci pada sales_order_id yang valid.'
                        );
                    }

                    $locId = (int) ($fgLocBySoInput[$soId] ?? $fgLocBySoInput[(string) $soId] ?? $defaultFgLocId);
                    $this->assertValidWarehouseLocation($locId, $whFgId, 'WH-FG');

                    $this->db->query(
                        <<<'SQL'
                        INSERT INTO ir_receipt_items (
                            ir_receipt_id, item_id, qc_category, sales_order_id,
                            warehouse_id, location_id, batch_id, qty_received, expired_date
                        ) VALUES (?, ?, 'ACCEPTED', ?, ?, ?, ?, ?, ?)
                        SQL,
                        [$irReceiptId, $itemFgId, $soId, $whFgId, $locId, $fgBatchId, $qtyForSo, $expiredDate]
                    );

                    $this->stockMutation->stockIn([
                        'movement_type'    => StockMutationService::MOVEMENT_IN,
                        'reference_type'   => 'IR_RECEIPT',
                        'reference_id'     => $irReceiptId,
                        'reference_number' => $irReceiptNumber,
                        'item_id'          => $itemFgId,
                        'warehouse_id'     => $whFgId,
                        'location_id'      => $locId,
                        'batch_id'         => $fgBatchId,
                        'sales_order_id'   => $soId,
                        'qty'              => $qtyForSo,
                        'created_by'       => $actorUserId,
                        'notes'            => ($holdResolutionId !== null ? 'Release Hold Accepted' : 'Accepted IR Receipt') . " untuk {$dist['so_number']}",
                    ]);

                    $fulfillmentAllocations[] = [
                        'pro_so_allocation_id' => $dist['pro_so_allocation_id'],
                        'sales_order_id'       => $soId,
                        'qty_fulfilled_delta'  => $qtyForSo,
                    ];

                    $postedItems[] = [
                        'qc_category'    => 'ACCEPTED',
                        'sales_order_id' => $soId,
                        'so_number'      => $dist['so_number'],
                        'warehouse_code' => 'WH-FG',
                        'location_id'    => $locId,
                        'batch_id'       => $fgBatchId,
                        'batch_number'   => $fgBatchNumber,
                        'qty_received'   => $qtyForSo,
                        'expired_date'   => $expiredDate,
                    ];
                }

                $freeStockQty = $distRes['unallocated_excess'];
                if (bccomp($freeStockQty, '0.0000', 4) > 0) {
                    $freeLocId = (int) ($fgLocBySoInput['free'] ?? $defaultFgLocId);
                    $this->assertValidWarehouseLocation($freeLocId, $whFgId, 'WH-FG');
                    $this->db->query(
                        <<<'SQL'
                        INSERT INTO ir_receipt_items (
                            ir_receipt_id, item_id, qc_category, sales_order_id,
                            warehouse_id, location_id, batch_id, qty_received, expired_date
                        ) VALUES (?, ?, 'ACCEPTED', NULL, ?, ?, ?, ?, ?)
                        SQL,
                        [$irReceiptId, $itemFgId, $whFgId, $freeLocId, $fgBatchId, $freeStockQty, $expiredDate]
                    );
                    $this->stockMutation->stockIn([
                        'movement_type'    => StockMutationService::MOVEMENT_IN,
                        'reference_type'   => 'IR_RECEIPT',
                        'reference_id'     => $irReceiptId,
                        'reference_number' => $irReceiptNumber,
                        'item_id'          => $itemFgId,
                        'warehouse_id'     => $whFgId,
                        'location_id'      => $freeLocId,
                        'batch_id'         => $fgBatchId,
                        'sales_order_id'   => null,
                        'allow_free_stock' => true,
                        'qty'              => $freeStockQty,
                        'created_by'       => $actorUserId,
                        'notes'            => 'Kelebihan hasil bagus masuk stok bebas batch ' . $fgBatchNumber,
                    ]);
                    $postedItems[] = [
                        'qc_category'    => 'ACCEPTED',
                        'sales_order_id' => null,
                        'so_number'      => null,
                        'free_stock'     => true,
                        'warehouse_code' => 'WH-FG',
                        'location_id'    => $freeLocId,
                        'batch_id'       => $fgBatchId,
                        'batch_number'   => $fgBatchNumber,
                        'qty_received'   => $freeStockQty,
                        'expired_date'   => $expiredDate,
                    ];
                }

                if ($fulfillmentAllocations !== []) {
                    $this->proAllocation->recordFulfillment(
                        $proId,
                        [
                            'ir_receipt_id' => $irReceiptId,
                            'actor_id'      => $actorUserId,
                            'role_code'     => 'warehouse',
                            'allocations'   => $fulfillmentAllocations,
                        ],
                        $cleanKey . '-fulfill'
                    );
                }
            }

            // 2. Rejected -> WH-DEFECT (sales_order_id = NULL, reject_disposition = 'NONE')
            if (bccomp($postableRejected, '0.0000', 4) > 0) {
                $defLocId = (int) ($payload['defect_location_id'] ?? 0);
                $this->assertValidWarehouseLocation($defLocId, $whDefId, 'WH-DEFECT');

                $productionBatch = trim((string) ($irRow['production_batch_number'] ?? ''));
                if ($productionBatch !== '') {
                    $parentBatchId = $this->ensureBatchRow(
                        $productionBatch, $itemFgId, $expiredDate, $nowWib, $proId, null, 'GOOD'
                    );
                    $defBatchNumber = $productionBatch . '-RJ';
                    $defBatchId = $this->ensureBatchRow(
                        $defBatchNumber, $itemFgId, $defectExpiredDate, $nowWib, $proId, $parentBatchId, 'REJECT'
                    );
                } else {
                    $defBatchNumber = $this->sequence->generateNext('BTH-DEF', $periodYm)['document_number'];
                    $defBatchId = $this->ensureBatchRow(
                        $defBatchNumber, $itemFgId, $defectExpiredDate, $nowWib, $proId, null, 'REJECT'
                    );
                }

                $this->db->query(
                    <<<'SQL'
                    INSERT INTO ir_receipt_items (
                        ir_receipt_id, item_id, qc_category, sales_order_id,
                        warehouse_id, location_id, batch_id, qty_received, expired_date
                    ) VALUES (?, ?, 'REJECTED', NULL, ?, ?, ?, ?, ?)
                    SQL,
                    [$irReceiptId, $itemFgId, $whDefId, $defLocId, $defBatchId, $postableRejected, $defectExpiredDate]
                );

                $this->stockMutation->stockIn([
                    'movement_type'    => StockMutationService::MOVEMENT_IN,
                    'reference_type'   => 'IR_RECEIPT',
                    'reference_id'     => $irReceiptId,
                    'reference_number' => $irReceiptNumber,
                    'item_id'          => $itemFgId,
                    'warehouse_id'     => $whDefId,
                    'location_id'      => $defLocId,
                    'batch_id'         => $defBatchId,
                    'sales_order_id'   => null,
                    'qty'              => $postableRejected,
                    'created_by'       => $actorUserId,
                    'notes'            => ($holdResolutionId !== null ? 'Confirm Hold Rejected' : 'Rejected IR Receipt') . ' masuk WH-DEFECT',
                ]);

                $postedItems[] = [
                    'qc_category'    => 'REJECTED',
                    'sales_order_id' => null,
                    'so_number'      => null,
                    'warehouse_code' => 'WH-DEFECT',
                    'location_id'    => $defLocId,
                    'batch_id'       => $defBatchId,
                    'batch_number'   => $defBatchNumber,
                    'qty_received'   => $postableRejected,
                    'expired_date'   => $defectExpiredDate,
                ];
            }

            // 3. qty_hold is NEVER posted to stock_balances / stock_ledger
            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D2',
                'action'          => 'POST',
                'status'          => 'SUCCESS',
                'entity_type'     => 'ir_receipts',
                'entity_id'       => $irReceiptId,
                'entity_label'    => $irReceiptNumber,
                'document_number' => $irReceiptNumber,
                'user_id'         => $actorUserId,
                'actor_username'  => $auditContext['actor_username'] ?? null,
                'role_code'       => $auditContext['role_code'] ?? null,
                'ip_address'      => $auditContext['ip_address'] ?? null,
                'user_agent'      => $auditContext['user_agent'] ?? null,
                'new_values'      => [
                    'ir_receipt_number'    => $irReceiptNumber,
                    'inspection_report_id' => $irId,
                    'hold_resolution_id'   => $holdResolutionId,
                    'qty_accepted_posted'  => $postableAccepted,
                    'qty_rejected_posted'  => $postableRejected,
                    'qty_hold_unposted'    => $holdResolutionId === null ? bcadd((string) $irRow['qty_hold'], '0', 4) : '0.0000',
                    'items'                => $postedItems,
                ],
                'payload' => [
                    'ir_number'       => $irRow['ir_number'],
                    'pro_number'      => $irRow['pro_number'],
                    'idempotency_key' => $cleanKey,
                ],
            ]);

            $this->db->transCommit();

            return [
                'id'                         => $irReceiptId,
                'ir_receipt_number'          => $irReceiptNumber,
                'inspection_report_id'       => $irId,
                'hold_resolution_id'         => $holdResolutionId,
                'receipt_date'               => $receiptDate,
                'expired_date'               => $expiredDate,
                'shelf_life_months_snapshot' => (int) ($irRow['shelf_life_months_snapshot'] ?? 6),
                'qty_accepted_posted'        => $postableAccepted,
                'qty_rejected_posted'        => $postableRejected,
                'items'                      => $postedItems,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();

            if ($e instanceof DomainValidationException) {
                throw $e;
            }

            $msgLower = strtolower($e->getMessage());
            if (str_contains($msgLower, 'idempotency_key') || str_contains($msgLower, 'uq_ir_receipts_initial_post')) {
                throw DomainValidationException::conflict(
                    'VAL-086',
                    D2ValidationHelper::msg('ir_already_posted', [], 'Dokumen IR atau RET ini sudah pernah diposting sebelumnya.')
                );
            }

            if (
                $e instanceof \CodeIgniter\Database\Exceptions\DatabaseException
                || str_contains($msgLower, 'sqlstate')
                || str_contains($msgLower, 'pg_')
                || str_contains($msgLower, 'violates')
                || str_contains($msgLower, 'value too long')
            ) {
                if (function_exists('log_message')) {
                    log_message('error', '[IrReceiptPostingService::postIrReceipt] {message}', ['message' => $e->getMessage()]);
                }

                throw new DomainValidationException(
                    'VAL-004',
                    D2ValidationHelper::msg('tx_failed', [], 'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.'),
                    500,
                    [],
                    $e
                );
            }

            throw $e;
        }
    }

    /**
     * Full detail for GET warehouse/receipts/ir/{id}.
     *
     * @return array<string, mixed>|null
     */
    public function getReceiptDetail(int $irReceiptId): ?array
    {
        $header = $this->db->query(
            <<<'SQL'
            SELECT irr.*,
                   ir.ir_number, ir.pro_result_id,
                   ir.qty_inspected, ir.qty_accepted, ir.qty_hold, ir.hold_notes, ir.qty_rejected,
                   ir.qty_hold_remaining, ir.status AS ir_status, ir.inspected_at,
                   u_ins.full_name AS inspector_name,
                   u_post.full_name AS posted_by_name,
                   ihr.resolution_type, ihr.qty_resolved, ihr.notes AS resolution_notes,
                   ihr.resolved_at, u_res.full_name AS resolved_by_name,
                   po.id AS pro_id, po.pro_number, po.pro_type, po.batch_number,
                   pr.expired_date AS pro_expired_date, pr.shelf_life_months_snapshot,
                   i.code AS item_code, i.name AS item_name, un.code AS unit_code
            FROM ir_receipts irr
            INNER JOIN inspection_reports ir ON ir.id = irr.inspection_report_id
            INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
            INNER JOIN production_orders po ON po.id = pr.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            INNER JOIN units un ON un.id = i.unit_id
            LEFT JOIN ir_hold_resolutions ihr ON ihr.id = irr.hold_resolution_id
            LEFT JOIN users u_ins ON u_ins.id = ir.inspector_id
            LEFT JOIN users u_post ON u_post.id = irr.posted_by
            LEFT JOIN users u_res ON u_res.id = ihr.resolved_by
            WHERE irr.id = ?
            LIMIT 1
            SQL,
            [$irReceiptId]
        )->getRowArray();

        if ($header === null) {
            return null;
        }

        $paramRows = $this->db->query(
            <<<'SQL'
            SELECT ipr.*, qp.code AS param_code, qp.name AS param_name,
                   qp.data_type, qp.unit_label
            FROM ir_parameter_results ipr
            INNER JOIN qc_parameters qp ON qp.id = ipr.qc_parameter_id
            WHERE ipr.inspection_report_id = ?
            ORDER BY ipr.id ASC
            SQL,
            [(int) $header['inspection_report_id']]
        )->getResultArray();

        foreach ($paramRows as &$pRow) {
            $pRow['is_passed'] = $pRow['is_passed'] === true || $pRow['is_passed'] === 't' || $pRow['is_passed'] === '1' || $pRow['is_passed'] === 1;
        }
        unset($pRow);

        $header['parameters'] = $paramRows;

        $items = $this->db->query(
            <<<'SQL'
            SELECT iri.*,
                   i.code AS item_code, i.name AS item_name, un.code AS unit_code,
                   w.code AS warehouse_code, w.name AS warehouse_name,
                   wl.code AS location_code, wl.name AS location_name,
                   b.batch_number, b.reject_disposition,
                   so.so_number, c.name AS customer_name
            FROM ir_receipt_items iri
            INNER JOIN items i ON i.id = iri.item_id
            INNER JOIN units un ON un.id = i.unit_id
            INNER JOIN warehouses w ON w.id = iri.warehouse_id
            INNER JOIN warehouse_locations wl ON wl.id = iri.location_id
            INNER JOIN batches b ON b.id = iri.batch_id
            LEFT JOIN sales_orders so ON so.id = iri.sales_order_id
            LEFT JOIN customers c ON c.id = so.customer_id
            WHERE iri.ir_receipt_id = ?
            ORDER BY CASE WHEN iri.qc_category = 'ACCEPTED' THEN 0 ELSE 1 END, iri.id ASC
            SQL,
            [$irReceiptId]
        )->getResultArray();

        $holdReceipt = null;
        if ($header['hold_resolution_id'] === null && bccomp((string) ($header['qty_hold'] ?? '0'), '0.0000', 4) > 0) {
            $holdReceipt = $this->db->query(
                'SELECT id, ir_receipt_number FROM ir_receipts WHERE inspection_report_id = ? AND hold_resolution_id IS NOT NULL ORDER BY id ASC LIMIT 1',
                [(int) $header['inspection_report_id']]
            )->getRowArray();
        }

        return [
            'receipt'      => $header,
            'items'        => $items,
            'hold_receipt' => $holdReceipt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function findWarehouseByCode(string $code): array
    {
        $row = $this->db->query(
            'SELECT id, code, name FROM warehouses WHERE code = ? AND is_active = true LIMIT 1',
            [$code]
        )->getRowArray();

        if ($row === null) {
            throw DomainValidationException::notFound('VAL-002', "Master gudang {$code} tidak ditemukan.");
        }

        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getLocationsByWarehouseCode(string $code): array
    {
        return $this->db->query(
            <<<'SQL'
            SELECT wl.id, wl.code, wl.name
            FROM warehouse_locations wl
            INNER JOIN warehouses w ON w.id = wl.warehouse_id
            WHERE w.code = ?
              AND wl.is_active = true
            ORDER BY wl.code ASC
            SQL,
            [$code]
        )->getResultArray();
    }

    private function assertValidWarehouseLocation(int $locationId, int $warehouseId, string $whCode): void
    {
        if ($locationId <= 0) {
            $msg = D2ValidationHelper::msg('ir_location_required', ['wh' => $whCode], "Lokasi rak gudang {$whCode} wajib dipilih.");
            throw DomainValidationException::unprocessable('VAL-002', $msg, ['location_id' => [$msg]]);
        }

        $row = $this->db->query(
            'SELECT id, warehouse_id, is_active FROM warehouse_locations WHERE id = ? LIMIT 1',
            [$locationId]
        )->getRowArray();

        $isActive = $row !== null && ($row['is_active'] === true || $row['is_active'] === 1 || $row['is_active'] === '1' || $row['is_active'] === 't');
        if ($row === null || (int) $row['warehouse_id'] !== $warehouseId || ! $isActive) {
            $msg = D2ValidationHelper::msg('ir_location_invalid', ['wh' => $whCode], "Lokasi rak tidak valid atau bukan milik gudang {$whCode} yang aktif.");
            throw DomainValidationException::unprocessable('VAL-002', $msg, ['location_id' => [$msg]]);
        }
    }

    private function validateDateRange(string $startDate, string $endDate): void
    {
        $tz = new DateTimeZone('Asia/Jakarta');
        if ($startDate !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $tz);
            if ($parsed === false || $parsed->format('Y-m-d') !== $startDate) {
                $msg = D2ValidationHelper::msg('date_start_invalid', [], 'Format tanggal awal filter harus YYYY-MM-DD.');
                throw DomainValidationException::badRequest('VAL-091', $msg, ['start_date' => [$msg]]);
            }
        }
        if ($endDate !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $tz);
            if ($parsed === false || $parsed->format('Y-m-d') !== $endDate) {
                $msg = D2ValidationHelper::msg('date_end_invalid', [], 'Format tanggal akhir filter harus YYYY-MM-DD.');
                throw DomainValidationException::badRequest('VAL-091', $msg, ['end_date' => [$msg]]);
            }
        }
        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            $msg = D2ValidationHelper::msg('date_range_invalid', [], 'Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.');
            throw DomainValidationException::unprocessable('VAL-091', $msg, ['start_date' => [$msg]]);
        }
    }

    private function resolveTodayDate(): string
    {
        if ($this->clockDate !== null && trim($this->clockDate) !== '') {
            return trim($this->clockDate);
        }

        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    }

    /**
     * Baris batch gudang untuk nomor batch produksi yang sama. Posting
     * berikutnya (misalnya penyelesaian hold) memakai baris yang sama,
     * bukan membuat nomor batch baru.
     */
    private function ensureBatchRow(
        string $batchNumber,
        int $itemId,
        string $expiredDate,
        string $nowWib,
        ?int $proId,
        ?int $parentBatchId,
        string $batchKind
    ): int {
        $existing = $this->db->query(
            'SELECT id FROM batches WHERE batch_number = ? FOR UPDATE',
            [$batchNumber]
        )->getRowArray();
        if ($existing !== null) {
            return (int) $existing['id'];
        }
        $row = $this->db->query(
            <<<'SQL'
            INSERT INTO batches (
                batch_number, item_id, source_type, expired_date, reject_disposition,
                pro_id, parent_batch_id, batch_kind, created_at, updated_at
            ) VALUES (?, ?, 'IR_RECEIPT', ?, 'NONE', ?, ?, ?, ?, ?)
            RETURNING id
            SQL,
            [$batchNumber, $itemId, $expiredDate, $proId, $parentBatchId, $batchKind, $nowWib, $nowWib]
        )->getRowArray();
        return (int) ($row['id'] ?? 0);
    }
}

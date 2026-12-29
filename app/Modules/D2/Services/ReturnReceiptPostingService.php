<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D1\SalesOrderProgressServiceInterface;
use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\D1\SalesReturnStateServiceInterface;
use App\Contracts\D2\DispatchTraceServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Support\D2ValidationHelper;
use App\Services\Bridge\D1\BridgeSalesOrderProgressService;
use App\Services\Bridge\D1\BridgeSalesReturnQueryService;
use App\Services\Bridge\D1\BridgeSalesReturnStateService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Core Posting Engine for Return Receipt (UC-17, FR-D2-11, VAL-086, VAL-088, VAL-089, VAL-089b, VAL-090):
 * - Queue from API-06 (SalesReturnQueryService, status = Approved)
 * - Traces source_batch_id & default expired_date from do_dispatch_allocations (API-18)
 * - Atomic 1-DB-Transaction posting into WH-DEFECT only (RR-YYYYMM-XXXX + BTH-RET-YYYYMM-XXX)
 * - Decreases SO delivered progress via API-05 (direction = DECREASE)
 * - Updates RET status to Replacement In Progress & qty_received_defect(_base) via API-07
 */
class ReturnReceiptPostingService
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
    private SalesReturnQueryServiceInterface $salesReturnQuery;
    private SalesOrderProgressServiceInterface $soProgress;
    private SalesReturnStateServiceInterface $salesReturnState;
    private DispatchTraceServiceInterface $dispatchTrace;
    private ?string $clockDate;

    public function __construct(
        ?BaseConnection $db = null,
        ?DocumentSequenceServiceInterface $sequence = null,
        ?StockMutationService $stockMutation = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null,
        ?SalesReturnQueryServiceInterface $salesReturnQuery = null,
        ?SalesOrderProgressServiceInterface $soProgress = null,
        ?SalesReturnStateServiceInterface $salesReturnState = null,
        ?DispatchTraceServiceInterface $dispatchTrace = null,
        ?string $clockDate = null
    ) {
        $this->db               = $db ?? Database::connect();
        $this->sequence         = $sequence ?? new DocumentSequenceService($this->db);
        $this->stockMutation    = $stockMutation ?? new StockMutationService(null, $this->db);
        $this->auditLog         = $auditLog ?? new AuditLogService($this->db);
        $this->idempotency      = $idempotency ?? new IdempotencyGuard($this->db);
        $this->salesReturnQuery = $salesReturnQuery ?? new BridgeSalesReturnQueryService($this->db);
        $this->soProgress       = $soProgress ?? new BridgeSalesOrderProgressService($this->db, $this->auditLog, $this->idempotency);
        $this->salesReturnState = $salesReturnState ?? new BridgeSalesReturnStateService($this->db, $this->auditLog, $this->idempotency);
        $this->dispatchTrace    = $dispatchTrace ?? new DispatchTraceService($this->db);
        $this->clockDate        = $clockDate;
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

        $pendingRow = $this->db->query(
            <<<'SQL'
            SELECT COUNT(*) AS cnt
            FROM sales_returns sr
            WHERE sr.status = 'Approved'
              AND NOT EXISTS (
                  SELECT 1 FROM return_receipts rr WHERE rr.sales_return_id = sr.id
              )
            SQL
        )->getRowArray();

        $pendingQtyRow = $this->db->query(
            <<<'SQL'
            SELECT COALESCE(SUM(sri.qty_return_base), 0) AS qty_base
            FROM sales_return_items sri
            INNER JOIN sales_returns sr ON sr.id = sri.sales_return_id
            WHERE sr.status = 'Approved'
              AND NOT EXISTS (
                  SELECT 1 FROM return_receipts rr WHERE rr.sales_return_id = sr.id
              )
            SQL
        )->getRowArray();

        $postedRow = $this->db->query(
            'SELECT COUNT(*) AS cnt FROM return_receipts WHERE receipt_date BETWEEN ? AND ?',
            [$monthStart, $monthEnd]
        )->getRowArray();

        $totalPostedRow = $this->db->query(
            'SELECT COUNT(*) AS cnt FROM return_receipts'
        )->getRowArray();

        return [
            'pending_count'      => (int) ($pendingRow['cnt'] ?? 0),
            'pending_qty_base'   => bcadd((string) ($pendingQtyRow['qty_base'] ?? '0'), '0', 4),
            'posted_month_docs'  => (int) ($postedRow['cnt'] ?? 0),
            'posted_total_docs'  => (int) ($totalPostedRow['cnt'] ?? 0),
            'period_label'       => $monthLabel,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getWhDefectLocations(): array
    {
        return $this->getLocationsByWarehouseCode('WH-DEFECT');
    }

    /**
     * Lists Approved Sales Returns pending physical Return Receipt via API-06.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    public function listQueue(array $filters = []): array
    {
        $apiFilter = [
            'status'          => 'Approved',
            'pending_receipt' => true,
            'limit'           => 100,
        ];

        if (! empty($filters['q'])) {
            $apiFilter['q'] = trim((string) $filters['q']);
        }
        if (! empty($filters['approved_date'])) {
            $apiFilter['approved_date'] = trim((string) $filters['approved_date']);
        }

        $rows = $this->salesReturnQuery->listByStatus($apiFilter);

        $traceCache = [];
        foreach ($rows as &$row) {
            $doId = (int) ($row['delivery_order_id'] ?? 0);
            if ($doId > 0 && ! isset($traceCache[$doId])) {
                $traceCache[$doId] = $this->safeLoadDispatchTrace($doId);
            }

            $allocs     = $traceCache[$doId] ?? [];
            $totalBase  = '0.0000';
            $itemLabels = [];

            foreach ($row['items'] ?? [] as &$retItem) {
                $totalBase       = bcadd($totalBase, (string) ($retItem['qty_return_base'] ?? '0'), 4);
                $doiId           = (int) ($retItem['delivery_order_item_id'] ?? 0);
                $matchedBatch    = $this->matchTraceBatchForItem($allocs, $doiId, (int) ($retItem['item_id'] ?? 0));
                $retItem['default_source_batch_id']     = $matchedBatch['batch_id'] ?? null;
                $retItem['default_source_batch_number'] = $matchedBatch['batch_number'] ?? null;
                $retItem['default_expired_date']        = $matchedBatch['expired_date'] ?? null;
                $itemLabels[]                           = (string) ($retItem['item_name'] ?? '');
            }
            unset($retItem);

            $row['total_qty_return_base'] = $totalBase;
            $row['item_summary']          = implode(', ', array_unique(array_filter($itemLabels)));
        }
        unset($row);

        return [
            'rows'       => $rows,
            'total_rows' => count($rows),
            'kpi'        => $this->getKpiSummary(),
        ];
    }

    /**
     * Lists posted Return Receipts with filter, date validation (VAL-091), and pagination.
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

        $q            = trim((string) ($filters['q'] ?? ''));
        $returnStatus = $this->normalizeReturnStatusFilter((string) ($filters['return_status'] ?? ''));
        $locationCode = trim((string) ($filters['location_code'] ?? ''));
        $page         = max(1, (int) ($filters['page'] ?? 1));
        $perPage      = min(100, max(1, (int) ($filters['per_page'] ?? 10)));
        $offset       = ($page - 1) * $perPage;

        $where  = ['1=1'];
        $params = [];

        if ($startDate !== '') {
            $where[]  = 'rr.receipt_date >= ?';
            $params[] = $startDate;
        }
        if ($endDate !== '') {
            $where[]  = 'rr.receipt_date <= ?';
            $params[] = $endDate;
        }
        if ($returnStatus !== '') {
            $where[]  = 'sr.status = ?';
            $params[] = $returnStatus;
        }
        if ($locationCode !== '' && strtolower($locationCode) !== 'all') {
            $where[]  = <<<'SQL'
                EXISTS (
                    SELECT 1
                    FROM return_receipt_items rri_f
                    INNER JOIN warehouse_locations wl_f ON wl_f.id = rri_f.location_id
                    WHERE rri_f.return_receipt_id = rr.id
                      AND wl_f.code = ?
                )
                SQL;
            $params[] = $locationCode;
        }
        if ($q !== '') {
            $like     = '%' . $q . '%';
            $where[]  = '(rr.rr_number ILIKE ? OR sr.return_number ILIKE ? OR so.so_number ILIKE ? OR do_ref.do_number ILIKE ? OR c.name ILIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }

        $whereSql = implode(' AND ', $where);

        $countRow = $this->db->query(
            <<<SQL
            SELECT COUNT(*) AS cnt
            FROM return_receipts rr
            INNER JOIN sales_returns sr ON sr.id = rr.sales_return_id
            INNER JOIN sales_orders so ON so.id = sr.sales_order_id
            INNER JOIN customers c ON c.id = so.customer_id
            LEFT JOIN delivery_orders do_ref ON do_ref.id = sr.delivery_order_id
            WHERE {$whereSql}
            SQL,
            $params
        )->getRowArray();

        $total      = (int) ($countRow['cnt'] ?? 0);
        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 0;

        $rows = $this->db->query(
            <<<SQL
            SELECT rr.id, rr.rr_number, rr.sales_return_id, rr.receipt_date,
                   rr.warehouse_id, w.code AS warehouse_code, rr.notes,
                   rr.posted_by, usr.full_name AS posted_by_name, rr.created_at,
                   sr.return_number, sr.status AS return_status,
                   so.so_number, do_ref.do_number, c.name AS customer_name,
                   ri.id AS return_inspection_id, ri.ir_return_number
            FROM return_receipts rr
            INNER JOIN warehouses w ON w.id = rr.warehouse_id
            INNER JOIN sales_returns sr ON sr.id = rr.sales_return_id
            INNER JOIN sales_orders so ON so.id = sr.sales_order_id
            INNER JOIN customers c ON c.id = so.customer_id
            LEFT JOIN delivery_orders do_ref ON do_ref.id = sr.delivery_order_id
            LEFT JOIN users usr ON usr.id = rr.posted_by
            LEFT JOIN return_inspections ri ON ri.return_receipt_id = rr.id
            WHERE {$whereSql}
            ORDER BY rr.receipt_date DESC, rr.id DESC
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
                SELECT rri.return_receipt_id, rri.qty_received,
                       i.code AS item_code, i.name AS item_name, bu.code AS base_unit_code,
                       wl.code AS location_code,
                       b.batch_number,
                       sri.qty_return, sri.qty_return_base, cu.code AS claim_unit_code
                FROM return_receipt_items rri
                INNER JOIN items i ON i.id = rri.item_id
                INNER JOIN units bu ON bu.id = i.unit_id
                INNER JOIN warehouse_locations wl ON wl.id = rri.location_id
                INNER JOIN batches b ON b.id = rri.batch_id
                INNER JOIN sales_return_items sri ON sri.id = rri.sales_return_item_id
                INNER JOIN units cu ON cu.id = sri.unit_id
                WHERE rri.return_receipt_id IN ({$placeholders})
                ORDER BY rri.id ASC
                SQL,
                $ids
            )->getResultArray();

            foreach ($itemRows as $rri) {
                $rid = (int) $rri['return_receipt_id'];
                if (! isset($itemsMap[$rid])) {
                    $itemsMap[$rid] = ['total_qty' => '0.0000', 'items' => [], 'batches' => [], 'details' => []];
                }
                $itemsMap[$rid]['total_qty'] = bcadd($itemsMap[$rid]['total_qty'], (string) $rri['qty_received'], 4);
                $itemsMap[$rid]['items'][(string) $rri['item_name']] = true;
                $itemsMap[$rid]['batches'][(string) $rri['batch_number']] = true;
                $itemsMap[$rid]['details'][] = [
                    'item_code'       => (string) ($rri['item_code'] ?? ''),
                    'item_name'       => (string) ($rri['item_name'] ?? ''),
                    'base_unit_code'  => (string) ($rri['base_unit_code'] ?? 'PCS'),
                    'location_code'   => (string) ($rri['location_code'] ?? ''),
                    'batch_number'    => (string) ($rri['batch_number'] ?? ''),
                    'qty_received'    => bcadd((string) ($rri['qty_received'] ?? '0'), '0', 4),
                    'qty_return'      => bcadd((string) ($rri['qty_return'] ?? '0'), '0', 4),
                    'qty_return_base' => bcadd((string) ($rri['qty_return_base'] ?? '0'), '0', 4),
                    'claim_unit_code' => (string) ($rri['claim_unit_code'] ?? 'PCS'),
                ];
            }
        }

        foreach ($rows as &$row) {
            $rid                 = (int) $row['id'];
            $summary             = $itemsMap[$rid] ?? ['total_qty' => '0.0000', 'items' => [], 'batches' => [], 'details' => []];
            $row['total_qty']    = $summary['total_qty'];
            $row['item_names']   = array_keys($summary['items']);
            $row['batches']      = array_keys($summary['batches']);
            $row['items_detail'] = $summary['details'];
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
     * Loads form metadata for GET warehouse/receipts/return/{id}/form.
     *
     * @return array<string, mixed>|null
     */
    public function getFormData(int $salesReturnId): ?array
    {
        try {
            $ret = $this->salesReturnQuery->getById($salesReturnId);
        } catch (DomainValidationException $e) {
            if ($e->getHttpStatus() === 404) {
                return null;
            }
            throw $e;
        }

        $existing = $this->db->query(
            'SELECT id, rr_number FROM return_receipts WHERE sales_return_id = ? LIMIT 1',
            [$salesReturnId]
        )->getRowArray();

        if ($existing !== null) {
            return [
                'already_posted'      => true,
                'existing_receipt_id' => (int) $existing['id'],
                'rr_number'           => (string) $existing['rr_number'],
                'sales_return'        => $ret,
            ];
        }

        if ((string) ($ret['status'] ?? '') !== 'Approved') {
            throw DomainValidationException::unprocessable(
                'VAL-088',
                'Return Receipt hanya dapat diposting untuk dokumen RET berstatus Approved.'
            );
        }

        $doId      = (int) ($ret['delivery_order_id'] ?? 0);
        $doAllocs  = $doId > 0 ? $this->safeLoadDispatchTrace($doId) : [];
        $whDefect  = $this->findWarehouseByCode('WH-DEFECT');
        $defLocs   = $this->getLocationsByWarehouseCode('WH-DEFECT');

        $todayStr = $this->resolveTodayDate();
        $tz       = new DateTimeZone('Asia/Jakarta');
        $todayObj = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz);
        $periodYm = $todayObj->format('Ym');

        $previewRrNo    = $this->sequence->previewNext('RR', $periodYm)['document_number'];
        $previewBatchNo = $this->sequence->previewNext('BTH-RET', $periodYm)['document_number'];

        $formItems = [];
        foreach ($ret['items'] ?? [] as $item) {
            $doiId      = (int) ($item['delivery_order_item_id'] ?? 0);
            $itemId     = (int) ($item['item_id'] ?? 0);
            $candidates = array_values(array_map(
                static function (array $a) use ($ret): array {
                    $a['do_number'] = (string) ($a['do_number'] ?? $ret['do_number'] ?? '');

                    return $a;
                },
                array_filter(
                    $doAllocs,
                    static fn (array $a): bool => (int) ($a['delivery_order_item_id'] ?? 0) === $doiId
                        || (int) ($a['item_id'] ?? 0) === $itemId
                )
            ));

            $defaultTrace = $candidates[0] ?? null;
            $item['source_batch_candidates'] = $candidates;
            $item['default_source_batch_id'] = $defaultTrace['batch_id'] ?? null;
            $item['default_source_batch_no'] = $defaultTrace['batch_number'] ?? null;
            $item['default_expired_date']    = $defaultTrace['expired_date'] ?? $todayObj->modify('+6 months')->format('Y-m-d');
            $formItems[]                     = $item;
        }

        return [
            'already_posted'        => false,
            'sales_return'          => $ret,
            'items'                 => $formItems,
            'claim_summary'         => $this->buildClaimConversionSummary($formItems),
            'wh_defect'             => $whDefect,
            'wh_defect_locations'   => $defLocs,
            'preview_rr_number'     => $previewRrNo,
            'preview_ret_batch_no'  => $previewBatchNo,
            'default_receipt_date'  => $todayStr,
        ];
    }

    /**
     * Posts Return Receipt inside 1 atomic DB transaction (UC-17, VAL-086, VAL-088, VAL-089, VAL-089b, VAL-090).
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $auditContext
     *
     * @return array<string, mixed>
     */
    public function postReturnReceipt(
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
            'return_receipts',
            $cleanKey,
            'VAL-086',
            D2ValidationHelper::msg('rr_already_posted', [], 'Dokumen IR atau RET ini sudah pernah diposting sebelumnya.')
        );

        $salesReturnId = (int) ($payload['sales_return_id'] ?? 0);
        if ($salesReturnId <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                D2ValidationHelper::msg('rr_id_invalid', [], 'Referensi dokumen Sales Return wajib valid.')
            );
        }

        // Enforce VAL-090: Return Receipt must ONLY go into WH-DEFECT
        $whDefect   = $this->findWarehouseByCode('WH-DEFECT');
        $whDefectId = (int) $whDefect['id'];
        $whDefMsg   = D2ValidationHelper::msg('rr_wh_defect_only', [], 'Barang retur defect wajib masuk ke gudang WH-DEFECT dan dilarang masuk WH-FG.');

        if (isset($payload['warehouse_code']) && strtoupper(trim((string) $payload['warehouse_code'])) !== 'WH-DEFECT') {
            throw DomainValidationException::unprocessable('VAL-090', $whDefMsg, ['warehouse_id' => [$whDefMsg]]);
        }
        if (isset($payload['warehouse_id']) && $payload['warehouse_id'] !== '' && (int) $payload['warehouse_id'] !== $whDefectId) {
            throw DomainValidationException::unprocessable('VAL-090', $whDefMsg, ['warehouse_id' => [$whDefMsg]]);
        }

        $tz          = new DateTimeZone('Asia/Jakarta');
        $receiptDate = trim((string) ($payload['receipt_date'] ?? $this->resolveTodayDate()));
        $parsedRcv   = DateTimeImmutable::createFromFormat('!Y-m-d', $receiptDate, $tz);
        if ($parsedRcv === false || $parsedRcv->format('Y-m-d') !== $receiptDate) {
            $msg = D2ValidationHelper::msg('rr_receipt_date_invalid', [], 'Tanggal penerimaan retur wajib diisi dengan format YYYY-MM-DD.');
            throw DomainValidationException::unprocessable('VAL-002', $msg, ['receipt_date' => [$msg]]);
        }

        $itemsInput = $payload['items'] ?? null;
        if (! is_array($itemsInput) || $itemsInput === []) {
            $msg = D2ValidationHelper::msg('rr_items_required', [], 'Minimal satu item retur wajib diisi untuk posting Return Receipt.');
            throw DomainValidationException::unprocessable('VAL-089', $msg, ['items' => [$msg]]);
        }

        $notes = D2ValidationHelper::normalizeOptionalText(
            $payload['notes'] ?? null,
            D2ValidationHelper::MAX_TEXT_NOTES_LENGTH,
            'notes',
            'rr_notes_max',
            'Catatan penerimaan retur maksimal 1000 karakter.'
        );
        $periodYm = $parsedRcv->format('Ym');

        $this->db->transBegin();

        try {
            $retRow = $this->db->query(
                'SELECT id, return_number, delivery_order_id, sales_order_id, status
                 FROM sales_returns
                 WHERE id = ?
                 FOR UPDATE',
                [$salesReturnId]
            )->getRowArray();

            if ($retRow === null) {
                throw DomainValidationException::notFound('VAL-004', 'Dokumen Sales Return tidak ditemukan.');
            }

            $existingRr = $this->db->query(
                'SELECT id FROM return_receipts WHERE sales_return_id = ? LIMIT 1',
                [$salesReturnId]
            )->getRowArray();

            if ($existingRr !== null) {
                throw DomainValidationException::conflict(
                    'VAL-086',
                    'Dokumen IR atau RET ini sudah pernah diposting sebelumnya.'
                );
            }

            if ((string) $retRow['status'] !== 'Approved') {
                throw DomainValidationException::unprocessable(
                    'VAL-088',
                    'Return Receipt hanya dapat diposting untuk dokumen RET berstatus Approved.'
                );
            }

            $sriRows = $this->db->query(
                <<<'SQL'
                SELECT sri.id, sri.delivery_order_item_id, sri.sales_order_item_id, sri.item_id,
                       sri.conversion_factor_snapshot, sri.qty_return, sri.qty_return_base,
                       sri.qty_received_defect_base,
                       soi.conversion_factor_snapshot AS so_conversion_factor_snapshot,
                       u.code AS base_unit_code
                FROM sales_return_items sri
                LEFT JOIN sales_order_items soi ON soi.id = sri.sales_order_item_id
                LEFT JOIN items i ON i.id = sri.item_id
                LEFT JOIN units u ON u.id = i.unit_id
                WHERE sri.sales_return_id = ?
                FOR UPDATE OF sri
                SQL,
                [$salesReturnId]
            )->getResultArray();

            $sriById = [];
            foreach ($sriRows as $sri) {
                $sriById[(int) $sri['id']] = $sri;
            }

            $doId     = (int) $retRow['delivery_order_id'];
            $doAllocs = $doId > 0 ? $this->safeLoadDispatchTrace($doId) : [];

            $rrNumber = $this->sequence->generateNext('RR', $periodYm)['document_number'];
            $nowWib   = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:sP');

            $insertedRr = $this->db->query(
                <<<'SQL'
                INSERT INTO return_receipts (
                    rr_number, sales_return_id, receipt_date, warehouse_id,
                    notes, idempotency_key, posted_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                RETURNING id
                SQL,
                [
                    $rrNumber,
                    $salesReturnId,
                    $receiptDate,
                    $whDefectId,
                    $notes,
                    $cleanKey,
                    $actorUserId,
                    $nowWib,
                ]
            )->getRowArray();

            $rrId             = (int) ($insertedRr['id'] ?? 0);
            $soProgressItems  = [];
            $retProgressItems = [];
            $postedItems      = [];

            $seenSriIds       = [];
            foreach (array_values($itemsInput) as $idx => $entry) {
                if (! is_array($entry)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Format baris item retur tidak valid.');
                }

                $sriId = (int) ($entry['sales_return_item_id'] ?? 0);
                if (! isset($sriById[$sriId])) {
                    throw DomainValidationException::unprocessable(
                        'VAL-002',
                        D2ValidationHelper::msg('rr_item_not_found', [], 'Item retur tidak terdaftar pada dokumen RET ini.')
                    );
                }

                if (isset($seenSriIds[$sriId])) {
                    $dupItemMsg = D2ValidationHelper::msg('rr_item_duplicate', [], 'Item retur tidak boleh duplikat dalam satu dokumen Return Receipt.');
                    throw DomainValidationException::unprocessable(
                        'VAL-089',
                        $dupItemMsg,
                        ["items.{$idx}.sales_return_item_id" => [$dupItemMsg]]
                    );
                }
                $seenSriIds[$sriId] = true;

                $sri                 = $sriById[$sriId];
                $itemId              = (int) $sri['item_id'];
                $soiId               = (int) $sri['sales_order_item_id'];
                $doiId               = (int) $sri['delivery_order_item_id'];
                $qtyReturnBase       = bcadd((string) $sri['qty_return_base'], '0', 4);
                $alreadyReceivedBase = bcadd((string) ($sri['qty_received_defect_base'] ?? '0'), '0', 4);
                $remainingReturnBase = bcsub($qtyReturnBase, $alreadyReceivedBase, 4);
                if (bccomp($remainingReturnBase, '0.0000', 4) < 0) {
                    $remainingReturnBase = '0.0000';
                }
                $baseUnitCode = (string) ($sri['base_unit_code'] ?? 'PCS');

                $qtyCheck = D2ValidationHelper::validateQuantity($entry['qty_received'] ?? null, $baseUnitCode);
                if (! $qtyCheck['valid'] || $qtyCheck['value'] === null) {
                    $errCode = $qtyCheck['reason'] === 'discrete' ? 'VAL-002' : 'VAL-089';
                    $errMsg  = D2ValidationHelper::quantityErrorMessage(
                        (string) ($qtyCheck['reason'] ?? 'invalid'),
                        $baseUnitCode,
                        'rr_qty_invalid',
                        'Kuantitas diterima harus > 0 dan tidak boleh melebihi sisa kuantitas retur.'
                    );
                    throw DomainValidationException::unprocessable(
                        $errCode,
                        $errMsg,
                        ["items.{$idx}.qty_received" => [$errMsg]]
                    );
                }
                $qtyReceived = $qtyCheck['value'];

                if (bccomp($qtyReceived, $remainingReturnBase, 4) > 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-089',
                        D2ValidationHelper::msg('rr_qty_invalid', [], 'Kuantitas diterima harus > 0 dan tidak boleh melebihi sisa kuantitas retur.'),
                        ["items.{$idx}.qty_received" => [D2ValidationHelper::msg(
                            'rr_qty_exceed_detail',
                            ['got' => $qtyReceived, 'max' => $remainingReturnBase],
                            "Kuantitas diterima ({$qtyReceived}) harus > 0 dan tidak melebihi sisa kuantitas retur ({$remainingReturnBase})."
                        )]]
                    );
                }

                $expiredDate = trim((string) ($entry['expired_date'] ?? ''));
                $parsedExp   = DateTimeImmutable::createFromFormat('!Y-m-d', $expiredDate, $tz);
                if ($expiredDate === '' || $parsedExp === false || $parsedExp->format('Y-m-d') !== $expiredDate) {
                    $expMsg = D2ValidationHelper::msg('rr_expired_required', [], 'Tanggal kedaluwarsa barang retur wajib diisi sesuai batch asal atau kemasan fisik.');
                    throw DomainValidationException::unprocessable(
                        'VAL-089b',
                        $expMsg,
                        ["items.{$idx}.expired_date" => [$expMsg]]
                    );
                }

                $locId = (int) ($entry['location_id'] ?? 0);
                $this->assertWhDefectLocation($locId, $whDefectId);

                $sourceBatchId = isset($entry['source_batch_id']) && $entry['source_batch_id'] !== '' && $entry['source_batch_id'] !== null
                    ? (int) $entry['source_batch_id']
                    : null;

                if ($sourceBatchId === null) {
                    $matched       = $this->matchTraceBatchForItem($doAllocs, $doiId, $itemId);
                    $sourceBatchId = $matched !== null ? (int) $matched['batch_id'] : null;
                }

                if ($sourceBatchId !== null) {
                    $srcBatchRow = $this->db->query(
                        'SELECT id, item_id FROM batches WHERE id = ? LIMIT 1',
                        [$sourceBatchId]
                    )->getRowArray();

                    if ($srcBatchRow === null || (int) $srcBatchRow['item_id'] !== $itemId) {
                        throw DomainValidationException::unprocessable(
                            'VAL-002',
                            'source_batch_id tidak valid atau bukan milik item yang diretur.'
                        );
                    }
                }

                $newBatchNo  = $this->sequence->generateNext('BTH-RET', $periodYm)['document_number'];
                $newBatchRow = $this->db->query(
                    <<<'SQL'
                    INSERT INTO batches (
                        batch_number, item_id, source_type, expired_date, reject_disposition, created_at, updated_at
                    ) VALUES (?, ?, 'RETURN_RECEIPT', ?, 'NONE', ?, ?)
                    RETURNING id
                    SQL,
                    [$newBatchNo, $itemId, $expiredDate, $nowWib, $nowWib]
                )->getRowArray();
                $newBatchId = (int) ($newBatchRow['id'] ?? 0);

                $this->db->query(
                    <<<'SQL'
                    INSERT INTO return_receipt_items (
                        return_receipt_id, sales_return_item_id, item_id,
                        location_id, source_batch_id, batch_id, qty_received, expired_date
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    SQL,
                    [$rrId, $sriId, $itemId, $locId, $sourceBatchId, $newBatchId, $qtyReceived, $expiredDate]
                );

                $this->stockMutation->stockIn([
                    'movement_type'    => StockMutationService::MOVEMENT_IN,
                    'reference_type'   => 'RETURN_RECEIPT',
                    'reference_id'     => $rrId,
                    'reference_number' => $rrNumber,
                    'item_id'          => $itemId,
                    'warehouse_id'     => $whDefectId,
                    'location_id'      => $locId,
                    'batch_id'         => $newBatchId,
                    'sales_order_id'   => null,
                    'qty'              => $qtyReceived,
                    'created_by'       => $actorUserId,
                    'notes'            => "Return Receipt {$retRow['return_number']} ke WH-DEFECT",
                ]);

                $retFactor = bcadd((string) ($sri['conversion_factor_snapshot'] ?? '1.0000'), '0', 4);
                if (bccomp($retFactor, '0.0000', 4) <= 0) {
                    $retFactor = '1.0000';
                }
                $qtyDefectClaimUnit = bcdiv($qtyReceived, $retFactor, 4);

                $soFactor = bcadd((string) ($sri['so_conversion_factor_snapshot'] ?? '1.0000'), '0', 4);
                if (bccomp($soFactor, '0.0000', 4) <= 0) {
                    $soFactor = '1.0000';
                }
                $qtyDeltaSoUnit = bcdiv($qtyReceived, $soFactor, 4);

                $soProgressItems[] = [
                    'sales_order_item_id' => $soiId,
                    'qty_delta'           => $qtyDeltaSoUnit,
                    'qty_delta_base'      => $qtyReceived,
                ];

                $retProgressItems[] = [
                    'sales_return_item_id'     => $sriId,
                    'qty_received_defect'      => $qtyDefectClaimUnit,
                    'qty_received_defect_base' => $qtyReceived,
                ];

                $postedItems[] = [
                    'sales_return_item_id' => $sriId,
                    'item_id'              => $itemId,
                    'location_id'          => $locId,
                    'source_batch_id'      => $sourceBatchId,
                    'batch_id'             => $newBatchId,
                    'batch_number'         => $newBatchNo,
                    'qty_received'         => $qtyReceived,
                    'expired_date'         => $expiredDate,
                ];
            }

            // API-05: Decrease SO qty_delivered & qty_delivered_base
            $soProgressResult = $this->soProgress->adjustProgress(
                (int) $retRow['sales_order_id'],
                [
                    'reference_type'   => 'RETURN_RECEIPT',
                    'reference_id'     => $rrId,
                    'reference_number' => $rrNumber,
                    'direction'        => 'DECREASE',
                    'sales_return_id'  => $salesReturnId,
                    'actor_id'         => $actorUserId,
                    'items'            => $soProgressItems,
                ],
                $cleanKey . '-so'
            );

            // API-07: Transition RET Approved -> Replacement In Progress + fill qty_received_defect(_base)
            $retStateResult = $this->salesReturnState->updateStatus(
                $salesReturnId,
                [
                    'target_status'  => 'Replacement In Progress',
                    'actor_id'       => $actorUserId,
                    'items_progress' => $retProgressItems,
                ],
                $cleanKey . '-ret'
            );

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D2',
                'action'          => 'POST',
                'status'          => 'SUCCESS',
                'entity_type'     => 'return_receipts',
                'entity_id'       => $rrId,
                'entity_label'    => $rrNumber,
                'document_number' => $rrNumber,
                'user_id'         => $actorUserId,
                'actor_username'  => $auditContext['actor_username'] ?? null,
                'role_code'       => $auditContext['role_code'] ?? null,
                'ip_address'      => $auditContext['ip_address'] ?? null,
                'user_agent'      => $auditContext['user_agent'] ?? null,
                'new_values'      => [
                    'rr_number'       => $rrNumber,
                    'sales_return_id' => $salesReturnId,
                    'warehouse_code'  => 'WH-DEFECT',
                    'items'           => $postedItems,
                    'so_status'       => $soProgressResult['new_status'] ?? $soProgressResult['status'] ?? null,
                    'return_status'   => $retStateResult['new_status'] ?? $retStateResult['status'] ?? 'Replacement In Progress',
                ],
                'payload' => [
                    'return_number'   => $retRow['return_number'],
                    'idempotency_key' => $cleanKey,
                ],
            ]);

            $this->db->transCommit();

            return [
                'id'              => $rrId,
                'rr_number'       => $rrNumber,
                'sales_return_id' => $salesReturnId,
                'return_number'   => (string) $retRow['return_number'],
                'receipt_date'    => $receiptDate,
                'warehouse_code'  => 'WH-DEFECT',
                'so_status'       => $soProgressResult['new_status'] ?? $soProgressResult['status'] ?? null,
                'return_status'   => $retStateResult['new_status'] ?? $retStateResult['status'] ?? 'Replacement In Progress',
                'items'           => $postedItems,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();

            if ($e instanceof DomainValidationException) {
                throw $e;
            }

            $msgLower = strtolower($e->getMessage());
            if (str_contains($msgLower, 'idempotency_key') || str_contains($msgLower, 'sales_return_id')) {
                throw DomainValidationException::conflict(
                    'VAL-086',
                    D2ValidationHelper::msg('rr_already_posted', [], 'Dokumen IR atau RET ini sudah pernah diposting sebelumnya.')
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
                    log_message('error', '[ReturnReceiptPostingService::postReturnReceipt] {message}', ['message' => $e->getMessage()]);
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
     * Full detail for GET warehouse/receipts/return/{id}.
     *
     * @return array<string, mixed>|null
     */
    public function getReceiptDetail(int $rrId): ?array
    {
        $header = $this->db->query(
            <<<'SQL'
            SELECT rr.*,
                   w.code AS warehouse_code, w.name AS warehouse_name,
                   sr.return_number, sr.status AS return_status, sr.delivery_order_id,
                   sr.sales_order_id, sr.claim_notes, sr.qc_verification_notes,
                   sr.submitted_at, sr.qc_verified_at, sr.approved_at,
                   so.so_number, do_ref.do_number, c.name AS customer_name,
                   u_post.full_name AS posted_by_name,
                   u_qc.full_name AS qc_verified_by_name,
                   u_app.full_name AS approved_by_name,
                   ri.id AS return_inspection_id, ri.ir_return_number
            FROM return_receipts rr
            INNER JOIN warehouses w ON w.id = rr.warehouse_id
            INNER JOIN sales_returns sr ON sr.id = rr.sales_return_id
            INNER JOIN sales_orders so ON so.id = sr.sales_order_id
            INNER JOIN customers c ON c.id = so.customer_id
            LEFT JOIN delivery_orders do_ref ON do_ref.id = sr.delivery_order_id
            LEFT JOIN users u_post ON u_post.id = rr.posted_by
            LEFT JOIN users u_qc ON u_qc.id = sr.qc_verified_by
            LEFT JOIN users u_app ON u_app.id = sr.approved_by
            LEFT JOIN return_inspections ri ON ri.return_receipt_id = rr.id
            WHERE rr.id = ?
            LIMIT 1
            SQL,
            [$rrId]
        )->getRowArray();

        if ($header === null) {
            return null;
        }

        $items = $this->db->query(
            <<<'SQL'
            SELECT rri.*,
                   i.code AS item_code, i.name AS item_name, un.code AS base_unit_code,
                   wl.code AS location_code, wl.name AS location_name,
                   b.batch_number, b.source_type, b.reject_disposition,
                   sb.batch_number AS source_batch_number, sb.expired_date AS source_expired_date,
                   sri.qty_return, sri.qty_return_base, uc.code AS claim_unit_code,
                   su.code AS so_unit_code, soi.conversion_factor_snapshot AS so_conversion_factor
            FROM return_receipt_items rri
            INNER JOIN items i ON i.id = rri.item_id
            INNER JOIN units un ON un.id = i.unit_id
            INNER JOIN warehouse_locations wl ON wl.id = rri.location_id
            INNER JOIN batches b ON b.id = rri.batch_id
            INNER JOIN sales_return_items sri ON sri.id = rri.sales_return_item_id
            INNER JOIN units uc ON uc.id = sri.unit_id
            LEFT JOIN sales_order_items soi ON soi.id = sri.sales_order_item_id
            LEFT JOIN units su ON su.id = soi.unit_id
            LEFT JOIN batches sb ON sb.id = rri.source_batch_id
            WHERE rri.return_receipt_id = ?
            ORDER BY rri.id ASC
            SQL,
            [$rrId]
        )->getResultArray();

        return [
            'receipt'       => $header,
            'items'         => $items,
            'claim_summary' => $this->buildClaimConversionSummary($items),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function safeLoadDispatchTrace(int $deliveryOrderId): array
    {
        try {
            return $this->dispatchTrace->getByDeliveryOrder($deliveryOrderId);
        } catch (DomainValidationException $e) {
            if ($e->getHttpStatus() === 404) {
                return [];
            }
            throw $e;
        }
    }

    /**
     * @param list<array<string, mixed>> $allocs
     *
     * @return array<string, mixed>|null
     */
    private function matchTraceBatchForItem(array $allocs, int $doiId, int $itemId): ?array
    {
        foreach ($allocs as $alloc) {
            if ($doiId > 0 && (int) ($alloc['delivery_order_item_id'] ?? 0) === $doiId) {
                return $alloc;
            }
        }
        foreach ($allocs as $alloc) {
            if ($itemId > 0 && (int) ($alloc['item_id'] ?? 0) === $itemId) {
                return $alloc;
            }
        }

        return null;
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

    private function assertWhDefectLocation(int $locationId, int $whDefectId): void
    {
        if ($locationId <= 0) {
            $msg = D2ValidationHelper::msg('rr_location_required', [], 'Lokasi rak WH-DEFECT wajib dipilih.');
            throw DomainValidationException::unprocessable('VAL-090', $msg, ['location_id' => [$msg]]);
        }

        $row = $this->db->query(
            'SELECT id, warehouse_id, is_active FROM warehouse_locations WHERE id = ? LIMIT 1',
            [$locationId]
        )->getRowArray();

        $isActive = $row !== null && ($row['is_active'] === true || $row['is_active'] === 1 || $row['is_active'] === '1' || $row['is_active'] === 't');
        if ($row === null || (int) $row['warehouse_id'] !== $whDefectId || ! $isActive) {
            $msg = D2ValidationHelper::msg('rr_wh_defect_only', [], 'Barang retur defect wajib masuk ke gudang WH-DEFECT dan dilarang masuk WH-FG.');
            throw DomainValidationException::unprocessable('VAL-090', $msg, ['location_id' => [$msg]]);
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

    private function normalizeReturnStatusFilter(string $raw): string
    {
        $clean = strtolower(trim($raw));

        return match ($clean) {
            'in_progress', 'replacement in progress', 'dalam penggantian' => 'Replacement In Progress',
            'completed', 'selesai'                                        => 'Completed',
            default                                                       => '',
        };
    }

    /**
     * Builds claim quantity & SO unit conversion metadata (e.g. 20 PCS = 0.5 DUS • 1 DUS = 40 PCS).
     *
     * @param list<array<string, mixed>> $items
     *
     * @return array<string, mixed>
     */
    private function buildClaimConversionSummary(array $items): array
    {
        $totalBase        = '0.0000';
        $baseUnitCode     = 'PCS';
        $soUnitCode       = null;
        $soFactor         = null;
        $hasSoConversion  = false;
        $soEquivQty       = null;

        foreach ($items as $idx => $item) {
            $qtyBase = bcadd((string) ($item['qty_return_base'] ?? '0'), '0', 4);
            $totalBase = bcadd($totalBase, $qtyBase, 4);

            if ($idx === 0) {
                $baseUnitCode = (string) ($item['base_unit_code'] ?? 'PCS');
                $candSoUnit   = isset($item['so_unit_code']) ? trim((string) $item['so_unit_code']) : '';
                $candFactor   = bcadd((string) ($item['so_conversion_factor'] ?? '0'), '0', 4);

                if ($candSoUnit !== '' && bccomp($candFactor, '1.0000', 4) > 0) {
                    $hasSoConversion = true;
                    $soUnitCode      = $candSoUnit;
                    $soFactor        = $candFactor;
                }
            }
        }

        if ($hasSoConversion && $soFactor !== null && bccomp($soFactor, '0.0000', 4) > 0) {
            $soEquivQty = bcdiv($totalBase, $soFactor, 4);
        }

        return [
            'total_base'           => $totalBase,
            'base_unit_code'       => $baseUnitCode,
            'has_so_conversion'    => $hasSoConversion,
            'so_unit_code'         => $soUnitCode,
            'so_conversion_factor' => $soFactor,
            'so_equiv_qty'         => $soEquivQty,
        ];
    }

    private function resolveTodayDate(): string
    {
        if ($this->clockDate !== null && trim($this->clockDate) !== '') {
            return trim($this->clockDate);
        }

        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    }
}

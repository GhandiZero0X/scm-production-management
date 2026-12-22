<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D3\WorkOrderMaterialSyncServiceInterface;
use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\D4\WoQcRequirementServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D3\Services\WorkOrderMaterialSyncService;
use App\Modules\D3\Services\WorkOrderQueryService;
use App\Modules\D4\Services\WoQcRequirementService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Core Engine for SPBB FEFO (UC-16, FR-D2-06, FR-D2-07, VAL-081..085):
 * - Automatic FEFO batch recommendation & split-batch calculation
 * - Strict Expired batch blocking (VAL-084)
 * - Atomic 1-DB-Transaction SPBB posting (AWAL, LANJUTAN, WO_QC)
 * - Queue & History PRO Group Accordion queries + A4 Print Preview data
 */
class SpbbPostingService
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
    private StockMutationService $stockMutation;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotency;
    private WorkOrderQueryServiceInterface $woQuery;
    private WorkOrderMaterialSyncServiceInterface $woMaterialSync;
    private WoQcRequirementServiceInterface $woQcReq;
    private ?string $clockDate;

    public function __construct(
        ?BaseConnection $db = null,
        ?StockMutationService $stockMutation = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null,
        ?WorkOrderQueryServiceInterface $woQuery = null,
        ?WorkOrderMaterialSyncServiceInterface $woMaterialSync = null,
        ?WoQcRequirementServiceInterface $woQcReq = null,
        ?string $clockDate = null
    ) {
        $this->db             = $db ?? Database::connect();
        $this->stockMutation  = $stockMutation ?? new StockMutationService(null, $this->db);
        $this->auditLog       = $auditLog ?? new AuditLogService($this->db);
        $this->idempotency    = $idempotency ?? new IdempotencyGuard($this->db);
        $this->woQuery        = $woQuery ?? new WorkOrderQueryService($this->db);
        $this->woMaterialSync = $woMaterialSync ?? new WorkOrderMaterialSyncService($this->db, $this->auditLog, $this->idempotency);
        $this->woQcReq        = $woQcReq ?? new WoQcRequirementService($this->db);
        $this->clockDate      = $clockDate;
    }

    /**
     * 4 KPI cards for SPBB FEFO index page.
     *
     * @return array<string, mixed>
     */
    public function getKpiSummary(): array
    {
        $tz         = new DateTimeZone('Asia/Jakarta');
        $todayStr   = $this->resolveTodayDate();
        $today      = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz);
        $monthStart = $today->format('Y-m-01') . ' 00:00:00+07';
        $monthEnd   = $today->format('Y-m-t') . ' 23:59:59+07';
        $monthLabel = (self::MONTH_NAMES_ID[(int) $today->format('n')] ?? $today->format('F')) . ' ' . $today->format('Y');

        $pendingRow = $this->db->query(
            <<<'SQL'
            SELECT
                COUNT(*) FILTER (WHERE spbb_type = 'AWAL') AS pending_awal,
                COUNT(*) FILTER (WHERE spbb_type = 'LANJUTAN') AS pending_lanjutan,
                COUNT(*) FILTER (WHERE spbb_type = 'WO_QC') AS pending_wo_qc,
                COUNT(*) AS pending_total
            FROM spbb_documents
            WHERE status = 'Requested'
            SQL
        )->getRowArray();

        $postedRow = $this->db->query(
            <<<'SQL'
            SELECT
                COUNT(*) AS posted_docs,
                COUNT(DISTINCT pro_id) AS posted_pros
            FROM spbb_documents
            WHERE status = 'Posted'
              AND posted_at BETWEEN ? AND ?
            SQL,
            [$monthStart, $monthEnd]
        )->getRowArray();

        return [
            'pending_awal'      => (int) ($pendingRow['pending_awal'] ?? 0),
            'pending_lanjutan'  => (int) ($pendingRow['pending_lanjutan'] ?? 0),
            'pending_wo_qc'     => (int) ($pendingRow['pending_wo_qc'] ?? 0),
            'pending_total'     => (int) ($pendingRow['pending_total'] ?? 0),
            'posted_month_docs' => (int) ($postedRow['posted_docs'] ?? 0),
            'posted_month_pros' => (int) ($postedRow['posted_pros'] ?? 0),
            'period_label'      => $monthLabel,
        ];
    }

    /**
     * FEFO automatic batch recommendation engine (FR-D2-07, VAL-084).
     * Lists WH-RM batches ordered by expired_date ASC, blocks EXPIRED rows (recommended_qty = 0),
     * and automatically splits qty across eligible active/near-expiry batches.
     *
     * @return array<string, mixed>
     */
    public function recommendFefoAllocations(int $itemId, string $qtyRequested, ?string $refDate = null): array
    {
        $qtyNeeded = $this->normalizePositiveQty($qtyRequested);
        $todayStr  = ($refDate !== null && trim($refDate) !== '')
            ? trim($refDate)
            : $this->resolveTodayDate();

        $rows = $this->db->query(
            <<<'SQL'
            SELECT sb.id AS balance_id,
                   sb.batch_id,
                   b.batch_number,
                   b.expired_date,
                   sb.location_id,
                   wl.code AS location_code,
                   wl.name AS location_name,
                   sb.qty_on_hand
            FROM stock_balances sb
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN warehouse_locations wl ON wl.id = sb.location_id
            INNER JOIN batches b ON b.id = sb.batch_id
            WHERE sb.item_id = ?
              AND w.code = 'WH-RM'
              AND sb.sales_order_id IS NULL
              AND sb.qty_on_hand > 0
            ORDER BY b.expired_date ASC, sb.batch_id ASC, sb.location_id ASC
            SQL,
            [$itemId]
        )->getResultArray();

        $remaining           = $qtyNeeded;
        $totalActive         = '0.0000';
        $totalRecommended    = '0.0000';
        $allocatedBatchCount = 0;
        $batches             = [];
        $activeBatchCounter  = 0;

        foreach ($rows as $row) {
            $available   = bcadd((string) $row['qty_on_hand'], '0', 4);
            $expiredDate = (string) $row['expired_date'];
            $ageStatus   = $this->stockMutation->classifyBatchAge($expiredDate, $todayStr);
            $isExpired   = ($ageStatus === StockMutationService::AGE_EXPIRED);

            $recommended = '0.0000';
            $fefoRank    = null;
            $statusBadge = 'Expired • Diblokir';

            if (! $isExpired) {
                $totalActive = bcadd($totalActive, $available, 4);
                $activeBatchCounter++;

                if (bccomp($remaining, '0.0000', 4) > 0) {
                    $take             = bccomp($available, $remaining, 4) >= 0 ? $remaining : $available;
                    $recommended      = $take;
                    $totalRecommended = bcadd($totalRecommended, $take, 4);
                    $remaining        = bcsub($remaining, $take, 4);
                    $allocatedBatchCount++;
                    $fefoRank = $allocatedBatchCount;

                    if ($allocatedBatchCount === 1) {
                        $statusBadge = $ageStatus === StockMutationService::AGE_NEAR_EXPIRY
                            ? 'Near-Expiry • FEFO #1'
                            : 'Aktif • FEFO #1';
                    } else {
                        $statusBadge = $ageStatus === StockMutationService::AGE_NEAR_EXPIRY
                            ? "Near-Expiry • Split #{$allocatedBatchCount}"
                            : "Aktif • Split #{$allocatedBatchCount}";
                    }
                } else {
                    $statusBadge = $ageStatus === StockMutationService::AGE_NEAR_EXPIRY
                        ? 'Near-Expiry • Cadangan'
                        : 'Aktif';
                }
            }

            $batches[] = [
                'balance_id'      => (int) $row['balance_id'],
                'batch_id'        => (int) $row['batch_id'],
                'batch_number'    => (string) $row['batch_number'],
                'location_id'     => (int) $row['location_id'],
                'location_code'   => (string) $row['location_code'],
                'location_name'   => (string) $row['location_name'],
                'expired_date'    => $expiredDate,
                'age_status'      => $ageStatus,
                'is_expired'      => $isExpired,
                'qty_on_hand'     => $available,
                'recommended_qty' => $recommended,
                'fefo_rank'       => $fefoRank,
                'status_badge'    => $statusBadge,
            ];
        }

        $shortage     = bccomp($remaining, '0.0000', 4) > 0 ? $remaining : '0.0000';
        $isSufficient = bccomp($shortage, '0.0000', 4) === 0;

        return [
            'item_id'                => $itemId,
            'qty_requested'          => $qtyNeeded,
            'batches'                => $batches,
            'total_available_active' => $totalActive,
            'total_recommended'      => $totalRecommended,
            'allocated_batch_count'  => $allocatedBatchCount,
            'is_split_batch'         => $allocatedBatchCount > 1,
            'is_sufficient'          => $isSufficient,
            'shortage_qty'           => $shortage,
        ];
    }

    /**
     * Lists Requested SPBB documents grouped by PRO Group Accordion.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    public function listQueue(array $filters = []): array
    {
        $tab    = strtolower(trim((string) ($filters['tab'] ?? 'queue')));
        $q      = trim((string) ($filters['q'] ?? ''));
        $type   = strtoupper(trim((string) ($filters['spbb_type'] ?? '')));
        $woType = strtoupper(trim((string) ($filters['wo_type'] ?? '')));

        $tabTypeMap = [
            'awal'     => 'AWAL',
            'lanjutan' => 'LANJUTAN',
            'wo_qc'    => 'WO_QC',
        ];
        if (isset($tabTypeMap[$tab])) {
            $type = $tabTypeMap[$tab];
        }

        $where  = ["sd.status = 'Requested'"];
        $params = [];

        if (in_array($type, ['AWAL', 'LANJUTAN', 'WO_QC'], true)) {
            $where[]  = 'sd.spbb_type = ?';
            $params[] = $type;
        }

        $whereSql = implode(' AND ', $where);

        $docs = $this->db->query(
            <<<SQL
            SELECT sd.id, sd.spbb_number, sd.spbb_type, sd.pro_id, sd.wo_id,
                   sd.parent_spbb_id, sd.status, sd.request_notes, sd.requested_by,
                   sd.created_at,
                   p.spbb_number AS parent_spbb_number,
                   req_u.full_name AS requested_by_name
            FROM spbb_documents sd
            LEFT JOIN spbb_documents p ON p.id = sd.parent_spbb_id
            LEFT JOIN users req_u ON req_u.id = sd.requested_by
            WHERE {$whereSql}
            ORDER BY sd.pro_id DESC, sd.id ASC
            SQL,
            $params
        )->getResultArray();

        $woMap     = $this->loadWoContextMap();
        $itemsById = $this->loadSpbbItemsGrouped(array_map(static fn (array $d): int => (int) $d['id'], $docs));

        $proGroups = [];
        $totalRows = 0;

        foreach ($docs as $doc) {
            $spbbId = (int) $doc['id'];
            $woId   = (int) $doc['wo_id'];
            $proId  = (int) $doc['pro_id'];
            $woCtx  = $woMap[$woId] ?? $this->fallbackWoContext($proId, $woId);

            if ($woType !== '' && $woType !== 'ALL' && strtoupper((string) $woCtx['wo_type']) !== $woType) {
                continue;
            }

            $docItems = $itemsById[$spbbId] ?? [];

            if ($q !== '') {
                $needle   = mb_strtolower($q);
                $haystack = mb_strtolower(implode(' ', [
                    (string) $doc['spbb_number'],
                    (string) ($doc['parent_spbb_number'] ?? ''),
                    (string) $woCtx['pro_number'],
                    (string) $woCtx['wo_number'],
                    (string) $woCtx['fg_code'],
                    (string) $woCtx['fg_name'],
                    implode(' ', array_map(static fn (array $i): string => $i['item_code'] . ' ' . $i['item_name'], $docItems)),
                ]));
                if (! str_contains($haystack, $needle)) {
                    continue;
                }
            }

            // Evaluate FEFO stock sufficiency / split-batch status across all lines of this SPBB
            $stockStatus = 'STOK_CUKUP';
            foreach ($docItems as $di) {
                $rec = $this->recommendFefoAllocations((int) $di['item_id'], (string) $di['qty_requested']);
                if (! $rec['is_sufficient']) {
                    $stockStatus = 'STOK_KURANG';
                    break;
                }
                if ($rec['is_split_batch']) {
                    $stockStatus = 'SPLIT_BATCH';
                }
            }

            if (! isset($proGroups[$proId])) {
                $proGroups[$proId] = [
                    'pro_id'         => $proId,
                    'pro_number'     => (string) $woCtx['pro_number'],
                    'pro_type'       => (string) $woCtx['pro_type'],
                    'fg_code'        => (string) $woCtx['fg_code'],
                    'fg_name'        => (string) $woCtx['fg_name'],
                    'pro_qty_target' => (string) $woCtx['pro_qty_target'],
                    'rows'           => [],
                ];
            }

            $firstItem = $docItems[0] ?? null;
            $totalQty  = '0.0000';
            foreach ($docItems as $di) {
                $totalQty = bcadd($totalQty, (string) $di['qty_requested'], 4);
            }

            $proGroups[$proId]['rows'][] = [
                'spbb_id'            => $spbbId,
                'spbb_number'        => (string) $doc['spbb_number'],
                'spbb_type'          => (string) $doc['spbb_type'],
                'pro_id'             => $proId,
                'wo_id'              => $woId,
                'wo_number'          => (string) $woCtx['wo_number'],
                'wo_type'            => (string) $woCtx['wo_type'],
                'level_name'         => (string) $woCtx['level_name'],
                'doc_ref'            => $doc['spbb_type'] === 'LANJUTAN' ? (string) $doc['spbb_number'] : (string) $woCtx['wo_number'],
                'parent_spbb_id'     => $doc['parent_spbb_id'] !== null ? (int) $doc['parent_spbb_id'] : null,
                'parent_spbb_number' => $doc['parent_spbb_number'],
                'request_notes'      => $doc['request_notes'],
                'requested_by_name'  => $doc['requested_by_name'] ?? '-',
                'created_at'         => (string) $doc['created_at'],
                'items'              => $docItems,
                'primary_item'       => $firstItem,
                'extra_item_count'   => max(0, count($docItems) - 1),
                'total_qty'          => $totalQty,
                'unit_code'          => $firstItem['unit_code'] ?? '-',
                'stock_status'       => $stockStatus,
            ];
            $totalRows++;
        }

        return [
            'pro_groups' => array_values($proGroups),
            'total_rows' => $totalRows,
            'total_pros' => count($proGroups),
            'kpi'        => $this->getKpiSummary(),
        ];
    }

    /**
     * Lists Posted SPBB history grouped by PRO Group Accordion with date-range validation (VAL-091).
     *
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    public function listHistory(array $filters = []): array
    {
        $startDate = trim((string) ($filters['start_date'] ?? ''));
        $endDate   = trim((string) ($filters['end_date'] ?? ''));
        $tz        = new DateTimeZone('Asia/Jakarta');

        if ($startDate !== '') {
            $parsedStart = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $tz);
            if ($parsedStart === false || $parsedStart->format('Y-m-d') !== $startDate) {
                throw DomainValidationException::badRequest(
                    'VAL-091',
                    'Format start_date harus YYYY-MM-DD.',
                    ['start_date' => ['Format tanggal awal tidak valid.']]
                );
            }
        }

        if ($endDate !== '') {
            $parsedEnd = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $tz);
            if ($parsedEnd === false || $parsedEnd->format('Y-m-d') !== $endDate) {
                throw DomainValidationException::badRequest(
                    'VAL-091',
                    'Format end_date harus YYYY-MM-DD.',
                    ['end_date' => ['Format tanggal akhir tidak valid.']]
                );
            }
        }

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            throw DomainValidationException::unprocessable(
                'VAL-091',
                'Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.',
                ['start_date' => ['Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.']]
            );
        }

        $q       = trim((string) ($filters['q'] ?? ''));
        $type    = strtoupper(trim((string) ($filters['spbb_type'] ?? '')));
        $proFilter = isset($filters['pro_id']) && $filters['pro_id'] !== '' ? (int) $filters['pro_id'] : 0;
        $page    = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(50, max(1, (int) ($filters['per_page'] ?? 10)));

        $where  = ["sd.status = 'Posted'"];
        $params = [];

        if (in_array($type, ['AWAL', 'LANJUTAN', 'WO_QC'], true)) {
            $where[]  = 'sd.spbb_type = ?';
            $params[] = $type;
        }
        if ($proFilter > 0) {
            $where[]  = 'sd.pro_id = ?';
            $params[] = $proFilter;
        }
        if ($startDate !== '') {
            $where[]  = "(sd.posted_at AT TIME ZONE 'Asia/Jakarta')::date >= ?";
            $params[] = $startDate;
        }
        if ($endDate !== '') {
            $where[]  = "(sd.posted_at AT TIME ZONE 'Asia/Jakarta')::date <= ?";
            $params[] = $endDate;
        }

        $whereSql = implode(' AND ', $where);

        $docs = $this->db->query(
            <<<SQL
            SELECT sd.id, sd.spbb_number, sd.spbb_type, sd.pro_id, sd.wo_id,
                   sd.parent_spbb_id, sd.status, sd.request_notes,
                   sd.posted_by, sd.posted_at,
                   p.spbb_number AS parent_spbb_number,
                   post_u.full_name AS posted_by_name
            FROM spbb_documents sd
            LEFT JOIN spbb_documents p ON p.id = sd.parent_spbb_id
            LEFT JOIN users post_u ON post_u.id = sd.posted_by
            WHERE {$whereSql}
            ORDER BY sd.posted_at DESC, sd.id DESC
            SQL,
            $params
        )->getResultArray();

        $woMap     = $this->loadWoContextMap();
        $itemsById = $this->loadSpbbItemsGrouped(array_map(static fn (array $d): int => (int) $d['id'], $docs));

        $proGroups    = [];
        $totalSpbbCnt = 0;

        foreach ($docs as $doc) {
            $spbbId   = (int) $doc['id'];
            $proId    = (int) $doc['pro_id'];
            $woId     = (int) $doc['wo_id'];
            $woCtx    = $woMap[$woId] ?? $this->fallbackWoContext($proId, $woId);
            $docItems = $itemsById[$spbbId] ?? [];

            if ($q !== '') {
                $needle   = mb_strtolower($q);
                $haystack = mb_strtolower(implode(' ', [
                    (string) $doc['spbb_number'],
                    (string) ($doc['parent_spbb_number'] ?? ''),
                    (string) $woCtx['pro_number'],
                    (string) $woCtx['wo_number'],
                    (string) $woCtx['fg_code'],
                    (string) $woCtx['fg_name'],
                    implode(' ', array_map(static fn (array $i): string => $i['item_code'] . ' ' . $i['item_name'] . ' ' . ($i['batch_number'] ?? ''), $docItems)),
                ]));
                if (! str_contains($haystack, $needle)) {
                    continue;
                }
            }

            if (! isset($proGroups[$proId])) {
                $proGroups[$proId] = [
                    'pro_id'          => $proId,
                    'pro_number'      => (string) $woCtx['pro_number'],
                    'pro_type'        => (string) $woCtx['pro_type'],
                    'fg_code'         => (string) $woCtx['fg_code'],
                    'fg_name'         => (string) $woCtx['fg_name'],
                    'pro_qty_target'  => (string) $woCtx['pro_qty_target'],
                    'min_posted_at'   => (string) $doc['posted_at'],
                    'max_posted_at'   => (string) $doc['posted_at'],
                    'spbb_numbers'    => [],
                    'rows'            => [],
                ];
            }

            $postedAt = (string) ($doc['posted_at'] ?? '');
            if ($postedAt !== '' && $postedAt < $proGroups[$proId]['min_posted_at']) {
                $proGroups[$proId]['min_posted_at'] = $postedAt;
            }
            if ($postedAt !== '' && $postedAt > $proGroups[$proId]['max_posted_at']) {
                $proGroups[$proId]['max_posted_at'] = $postedAt;
            }
            $proGroups[$proId]['spbb_numbers'][] = (string) $doc['spbb_number'];

            $batchesSummary = array_values(array_unique(array_filter(array_map(
                static fn (array $i): string => (string) ($i['batch_number'] ?? ''),
                $docItems
            ))));
            $totalIssued = '0.0000';
            foreach ($docItems as $di) {
                $totalIssued = bcadd($totalIssued, (string) $di['qty_issued'], 4);
            }
            $firstItem = $docItems[0] ?? null;

            $proGroups[$proId]['rows'][] = [
                'spbb_id'            => $spbbId,
                'spbb_number'        => (string) $doc['spbb_number'],
                'spbb_type'          => (string) $doc['spbb_type'],
                'pro_id'             => $proId,
                'wo_id'              => $woId,
                'wo_number'          => (string) $woCtx['wo_number'],
                'wo_type'            => (string) $woCtx['wo_type'],
                'level_name'         => (string) $woCtx['level_name'],
                'parent_spbb_id'     => $doc['parent_spbb_id'] !== null ? (int) $doc['parent_spbb_id'] : null,
                'parent_spbb_number' => $doc['parent_spbb_number'],
                'posted_by_name'     => $doc['posted_by_name'] ?? '-',
                'posted_at'          => $postedAt,
                'items'              => $docItems,
                'primary_item'       => $firstItem,
                'extra_item_count'   => max(0, count($docItems) - 1),
                'batch_summary'      => $batchesSummary,
                'total_qty_issued'   => $totalIssued,
                'unit_code'          => $firstItem['unit_code'] ?? '-',
            ];
            $totalSpbbCnt++;
        }

        // Order child rows chronologically inside each PRO group
        foreach ($proGroups as &$group) {
            usort($group['rows'], static fn (array $a, array $b): int => $a['spbb_id'] <=> $b['spbb_id']);
            $group['spbb_count'] = count($group['rows']);
        }
        unset($group);

        $allGroups  = array_values($proGroups);
        $totalPros  = count($allGroups);
        $totalPages = $totalPros > 0 ? (int) ceil($totalPros / $perPage) : 0;
        $offset     = ($page - 1) * $perPage;
        $pagedPros  = array_slice($allGroups, $offset, $perPage);
        $from       = $totalPros === 0 ? 0 : $offset + 1;
        $to         = $totalPros === 0 ? 0 : min($totalPros, $offset + count($pagedPros));

        // PRO dropdown options across all Posted SPBBs (resolved via D3 woQuery to respect Modular Monolith)
        $postedProRows = $this->db->query(
            <<<'SQL'
            SELECT DISTINCT sd.pro_id, sd.wo_id
            FROM spbb_documents sd
            WHERE sd.status = 'Posted'
            ORDER BY sd.pro_id DESC
            SQL
        )->getResultArray();

        $proOptionsMap = [];
        foreach ($postedProRows as $pr) {
            $pId = (int) $pr['pro_id'];
            if (isset($proOptionsMap[$pId])) {
                continue;
            }
            $wId       = (int) ($pr['wo_id'] ?? 0);
            $proNumber = $woMap[$wId]['pro_number'] ?? null;
            if ($proNumber === null && $wId > 0) {
                try {
                    $fetched   = $this->woQuery->getById($wId);
                    $proNumber = $fetched['pro_number'] ?? null;
                } catch (Throwable) {
                    $proNumber = null;
                }
            }
            $proOptionsMap[$pId] = [
                'pro_id'     => $pId,
                'pro_number' => (string) ($proNumber ?: "PRO#{$pId}"),
            ];
        }
        $proOptions = array_values($proOptionsMap);

        return [
            'pro_groups'      => $pagedPros,
            'total_spbb_docs' => $totalSpbbCnt,
            'pagination'      => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $totalPros,
                'total_pages' => $totalPages,
                'from'        => $from,
                'to'          => $to,
            ],
            'pro_options'     => $proOptions,
            'kpi'             => $this->getKpiSummary(),
        ];
    }

    /**
     * Loads adaptive process form dataset for GET warehouse/spbb/{id}/process.
     *
     * @return array<string, mixed>|null
     */
    public function getProcessFormData(int $spbbId): ?array
    {
        $doc = $this->db->query(
            <<<'SQL'
            SELECT sd.*,
                   p.spbb_number AS parent_spbb_number,
                   p.posted_at AS parent_posted_at,
                   req_u.full_name AS requested_by_name
            FROM spbb_documents sd
            LEFT JOIN spbb_documents p ON p.id = sd.parent_spbb_id
            LEFT JOIN users req_u ON req_u.id = sd.requested_by
            WHERE sd.id = ?
            LIMIT 1
            SQL,
            [$spbbId]
        )->getRowArray();

        if ($doc === null) {
            return null;
        }

        if ((string) $doc['status'] === 'Posted') {
            return [
                'already_posted' => true,
                'spbb'           => [
                    'id'          => (int) $doc['id'],
                    'spbb_number' => (string) $doc['spbb_number'],
                    'spbb_type'   => (string) $doc['spbb_type'],
                    'status'      => 'Posted',
                ],
            ];
        }

        $woCtx = $this->woQuery->getById((int) $doc['wo_id']);
        $items = $this->loadSpbbItemsGrouped([$spbbId])[$spbbId] ?? [];

        $whProdLocations = [];
        $defaultDestId   = null;
        if ((string) $doc['spbb_type'] !== 'WO_QC') {
            $locRows = $this->db->query(
                <<<'SQL'
                SELECT wl.id, wl.code, wl.name
                FROM warehouse_locations wl
                INNER JOIN warehouses w ON w.id = wl.warehouse_id
                WHERE w.code = 'WH-PROD'
                  AND wl.is_active = true
                ORDER BY wl.code ASC
                SQL
            )->getResultArray();

            $woType = strtoupper((string) ($woCtx['wo_type'] ?? 'L1'));
            foreach ($locRows as $lr) {
                $locId   = (int) $lr['id'];
                $locCode = (string) $lr['code'];
                $whProdLocations[] = [
                    'id'   => $locId,
                    'code' => $locCode,
                    'name' => (string) $lr['name'],
                ];
                if ($defaultDestId === null && str_ends_with($locCode, '-' . $woType)) {
                    $defaultDestId = $locId;
                }
            }
            if ($defaultDestId === null && $whProdLocations !== []) {
                $defaultDestId = $whProdLocations[0]['id'];
            }
        }

        $qcRequirements = [];
        if ((string) $doc['spbb_type'] === 'WO_QC') {
            $reqData        = $this->woQcReq->getByWorkOrder((int) $doc['wo_id']);
            $qcRequirements = $reqData['requirements'] ?? [];
        }

        $itemGroups = [];
        $allSufficient = true;
        foreach ($items as $item) {
            $rec = $this->recommendFefoAllocations((int) $item['item_id'], (string) $item['qty_requested']);
            if (! $rec['is_sufficient']) {
                $allSufficient = false;
            }
            $itemGroups[] = [
                'spbb_item_id'           => $item['id'],
                'item_id'                => $item['item_id'],
                'item_code'              => $item['item_code'],
                'item_name'              => $item['item_name'],
                'item_type'              => $item['item_type'],
                'unit_code'              => $item['unit_code'],
                'qty_requested'          => $item['qty_requested'],
                'standard_cost_snapshot' => $item['standard_cost_snapshot'],
                'default_dest_location_id' => $defaultDestId,
                'fefo'                   => $rec,
            ];
        }

        return [
            'already_posted'    => false,
            'today_date'        => $this->resolveTodayDate(),
            'spbb'              => [
                'id'                 => (int) $doc['id'],
                'spbb_number'        => (string) $doc['spbb_number'],
                'spbb_type'          => (string) $doc['spbb_type'],
                'pro_id'             => (int) $doc['pro_id'],
                'wo_id'              => (int) $doc['wo_id'],
                'parent_spbb_id'     => $doc['parent_spbb_id'] !== null ? (int) $doc['parent_spbb_id'] : null,
                'parent_spbb_number' => $doc['parent_spbb_number'],
                'status'             => (string) $doc['status'],
                'request_notes'      => $doc['request_notes'],
                'requested_by_name'  => $doc['requested_by_name'] ?? '-',
                'created_at'         => (string) $doc['created_at'],
            ],
            'wo'                => [
                'id'             => (int) ($woCtx['id'] ?? $doc['wo_id']),
                'wo_number'      => (string) ($woCtx['wo_number'] ?? ''),
                'wo_type'        => (string) ($woCtx['wo_type'] ?? ''),
                'level_name'     => (string) ($woCtx['level_name'] ?? ''),
                'status'         => (string) ($woCtx['status'] ?? ''),
                'pro_number'     => (string) ($woCtx['pro_number'] ?? ''),
                'pro_type'       => (string) ($woCtx['pro_type'] ?? ''),
                'fg_code'        => (string) ($woCtx['fg_code'] ?? ''),
                'fg_name'        => (string) ($woCtx['fg_name'] ?? ''),
                'pro_qty_target' => bcadd((string) ($woCtx['pro_qty_target'] ?? $woCtx['qty_target'] ?? '0'), '0', 4),
            ],
            'item_groups'       => $itemGroups,
            'wh_prod_locations' => $whProdLocations,
            'qc_requirements'   => $qcRequirements,
            'all_sufficient'    => $allSufficient,
        ];
    }

    /**
     * Posts SPBB inside 1 DB Transaction with Idempotency-Key, row locks, Expired batch block (VAL-084),
     * double/single StockMutationService calls, D3 API-23 sync, and AuditLogService recording.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $auditContext
     *
     * @return array<string, mixed>
     */
    public function postSpbb(
        int $spbbId,
        array $payload,
        int $actorUserId,
        ?string $idempotencyKey = null,
        array $auditContext = []
    ): array {
        if ($actorUserId <= 0) {
            throw DomainValidationException::unauthorized(
                'VAL-009',
                'Sesi berakhir karena tidak aktif. Silakan login kembali.'
            );
        }

        $rawKey   = $idempotencyKey ?? (isset($payload['idempotency_key']) ? (string) $payload['idempotency_key'] : null);
        $cleanKey = $this->idempotency->requireKey($rawKey);
        $this->idempotency->assertUniqueInAuditLog(
            'D2',
            'POST_SPBB',
            $cleanKey,
            'VAL-086',
            'Dokumen SPBB dengan Idempotency-Key ini sudah pernah diposting sebelumnya.'
        );

        $dupRow = $this->db->query(
            'SELECT id FROM spbb_documents WHERE idempotency_key = ? AND id <> ? LIMIT 1',
            [$cleanKey, $spbbId]
        )->getRowArray();

        if ($dupRow !== null) {
            throw DomainValidationException::conflict(
                'VAL-086',
                'Dokumen SPBB dengan Idempotency-Key ini sudah pernah diposting sebelumnya.',
                ['idempotency_key' => ['Permintaan duplikat ditolak.']]
            );
        }

        $tz          = new DateTimeZone('Asia/Jakarta');
        $postingDate = trim((string) ($payload['posting_date'] ?? $this->resolveTodayDate()));
        $parsedDate  = DateTimeImmutable::createFromFormat('!Y-m-d', $postingDate, $tz);
        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $postingDate) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Tanggal posting wajib diisi dengan format YYYY-MM-DD.',
                ['posting_date' => ['Format tanggal posting tidak valid.']]
            );
        }

        $allocationsInput = $payload['allocations'] ?? null;
        if (! is_array($allocationsInput) || $allocationsInput === []) {
            throw DomainValidationException::unprocessable(
                'VAL-085',
                'Minimal satu alokasi Batch/Lot wajib diisi untuk posting SPBB.',
                ['allocations' => ['Alokasi batch tidak boleh kosong.']]
            );
        }

        $postingNotes = isset($payload['posting_notes']) && trim((string) $payload['posting_notes']) !== ''
            ? trim((string) $payload['posting_notes'])
            : null;

        $whRmRow   = $this->db->query("SELECT id FROM warehouses WHERE code = 'WH-RM' LIMIT 1")->getRowArray();
        $whProdRow = $this->db->query("SELECT id FROM warehouses WHERE code = 'WH-PROD' LIMIT 1")->getRowArray();
        if ($whRmRow === null || $whProdRow === null) {
            throw DomainValidationException::notFound('VAL-002', 'Master gudang WH-RM atau WH-PROD tidak ditemukan.');
        }
        $whRmId   = (int) $whRmRow['id'];
        $whProdId = (int) $whProdRow['id'];

        $nowObj   = new DateTimeImmutable('now', $tz);
        $nowWib   = $nowObj->format('Y-m-d H:i:sP');
        $postedAt = $postingDate . ' ' . $nowObj->format('H:i:sP');
        $todayStr = $this->resolveTodayDate();

        $this->db->transBegin();

        try {
            $doc = $this->db->query(
                'SELECT * FROM spbb_documents WHERE id = ? FOR UPDATE',
                [$spbbId]
            )->getRowArray();

            if ($doc === null) {
                throw DomainValidationException::notFound('VAL-004', 'Dokumen SPBB tidak ditemukan.');
            }

            if ((string) $doc['status'] === 'Posted') {
                throw DomainValidationException::conflict(
                    'VAL-086',
                    'Dokumen SPBB ini sudah berstatus Posted dan tidak dapat diposting ulang.'
                );
            }

            $spbbNumber   = (string) $doc['spbb_number'];
            $spbbType     = strtoupper((string) $doc['spbb_type']);
            $proId        = (int) $doc['pro_id'];
            $woId         = (int) $doc['wo_id'];
            $parentSpbbId = $doc['parent_spbb_id'] !== null ? (int) $doc['parent_spbb_id'] : null;

            // Validate WO status via API-21
            $wo = $this->woQuery->getById($woId);
            $woStatus = (string) ($wo['status'] ?? '');
            if (in_array($spbbType, ['AWAL', 'WO_QC'], true) && $woStatus !== 'Released') {
                throw DomainValidationException::unprocessable(
                    'VAL-081',
                    'SPBB Awal dan WO-QC hanya dapat diposting untuk Work Order berstatus Released.'
                );
            }
            if ($spbbType === 'LANJUTAN') {
                if (! in_array($woStatus, ['Released', 'In Progress', 'Rework'], true)) {
                    throw DomainValidationException::unprocessable(
                        'VAL-067',
                        'Request hanya dapat diposting untuk WO yang sedang berjalan atau berstatus Rework.'
                    );
                }

                if ($parentSpbbId === null || $parentSpbbId <= 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-083',
                        'SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal (parent_spbb_id) yang valid.'
                    );
                }

                $parentDoc = $this->db->query(
                    "SELECT id, pro_id, wo_id, status FROM spbb_documents WHERE id = ? AND spbb_type = 'AWAL' LIMIT 1",
                    [$parentSpbbId]
                )->getRowArray();

                if (
                    $parentDoc === null
                    || (int) $parentDoc['pro_id'] !== $proId
                    || (int) $parentDoc['wo_id'] !== $woId
                    || (string) $parentDoc['status'] !== 'Posted'
                ) {
                    throw DomainValidationException::unprocessable(
                        'VAL-083',
                        'SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal (parent_spbb_id) yang valid.'
                    );
                }

                if ($doc['request_notes'] === null || trim((string) $doc['request_notes']) === '') {
                    throw DomainValidationException::unprocessable(
                        'VAL-068a',
                        'Alasan kenapa bahan yang sudah dilebihkan habis wajib diisi untuk SPBB Lanjutan.'
                    );
                }
            }

            // Load original requested spbb_items
            $origItems = $this->db->query(
                <<<'SQL'
                SELECT si.id, si.item_id, si.qty_requested, si.standard_cost_snapshot,
                       i.code AS item_code, i.name AS item_name, i.item_type
                FROM spbb_items si
                INNER JOIN items i ON i.id = si.item_id
                WHERE si.spbb_id = ?
                ORDER BY si.id ASC
                SQL,
                [$spbbId]
            )->getResultArray();

            if ($origItems === []) {
                throw DomainValidationException::unprocessable('VAL-002', 'Dokumen SPBB tidak memiliki rincian item.');
            }

            $requestedByItem = [];
            foreach ($origItems as $oi) {
                $itemId = (int) $oi['item_id'];
                if ((string) $oi['item_type'] === 'JASA' || (string) $oi['item_type'] === 'FG') {
                    throw DomainValidationException::unprocessable(
                        'VAL-077',
                        'Item bertipe JASA atau FG dilarang diproses melalui SPBB.'
                    );
                }
                if (! isset($requestedByItem[$itemId])) {
                    $requestedByItem[$itemId] = [
                        'item_id'                => $itemId,
                        'item_code'              => (string) $oi['item_code'],
                        'item_name'              => (string) $oi['item_name'],
                        'qty_requested'          => '0.0000',
                        'standard_cost_snapshot' => bcadd((string) $oi['standard_cost_snapshot'], '0', 2),
                    ];
                }
                $requestedByItem[$itemId]['qty_requested'] = bcadd(
                    $requestedByItem[$itemId]['qty_requested'],
                    bcadd((string) $oi['qty_requested'], '0', 4),
                    4
                );
            }

            // Validate allocations & aggregate per item
            $validatedLines = [];
            $issuedSumByItem = [];

            foreach (array_values($allocationsInput) as $idx => $entry) {
                if (! is_array($entry)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Format baris alokasi SPBB tidak valid.');
                }

                $itemId    = (int) ($entry['item_id'] ?? 0);
                $batchId   = (int) ($entry['batch_id'] ?? 0);
                $srcLocId  = (int) ($entry['source_location_id'] ?? 0);
                $dstLocId  = ($spbbType === 'WO_QC')
                    ? null
                    : (isset($entry['dest_location_id']) && $entry['dest_location_id'] !== '' ? (int) $entry['dest_location_id'] : null);
                $qtyIssued = $this->normalizePositiveQtyForSpbb($entry['qty_issued'] ?? null, "allocations.{$idx}.qty_issued");

                if (! isset($requestedByItem[$itemId])) {
                    throw DomainValidationException::unprocessable(
                        'VAL-002',
                        "Item ID {$itemId} tidak termasuk dalam permintaan SPBB ini."
                    );
                }

                if ($batchId <= 0 || $srcLocId <= 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-085',
                        'Batch/Lot dan lokasi asal WH-RM wajib dipilih.',
                        ["allocations.{$idx}.batch_id" => ['Batch dan lokasi asal wajib diisi.']]
                    );
                }

                $batchRow = $this->db->query(
                    'SELECT id, batch_number, item_id, expired_date FROM batches WHERE id = ? LIMIT 1',
                    [$batchId]
                )->getRowArray();

                if ($batchRow === null || (int) $batchRow['item_id'] !== $itemId) {
                    throw DomainValidationException::unprocessable(
                        'VAL-084',
                        'Batch/Lot tidak ditemukan atau tidak sesuai dengan item yang diminta.',
                        ["allocations.{$idx}.batch_id" => ['Batch tidak cocok dengan item.']]
                    );
                }

                $ageStatus = $this->stockMutation->classifyBatchAge((string) $batchRow['expired_date'], $todayStr);
                if ($ageStatus === StockMutationService::AGE_EXPIRED) {
                    throw DomainValidationException::unprocessable(
                        'VAL-084',
                        'Batch/Lot sudah kedaluwarsa (Expired) dan tidak dapat dikeluarkan.',
                        ["allocations.{$idx}.qty_issued" => ["Batch {$batchRow['batch_number']} sudah Expired."]]
                    );
                }

                $srcLocRow = $this->db->query(
                    <<<'SQL'
                    SELECT wl.id, wl.code, w.code AS warehouse_code
                    FROM warehouse_locations wl
                    INNER JOIN warehouses w ON w.id = wl.warehouse_id
                    WHERE wl.id = ?
                    LIMIT 1
                    SQL,
                    [$srcLocId]
                )->getRowArray();

                if ($srcLocRow === null || (string) $srcLocRow['warehouse_code'] !== 'WH-RM') {
                    throw DomainValidationException::unprocessable(
                        'VAL-002',
                        'Lokasi asal pengeluaran SPBB harus berada di gudang WH-RM.',
                        ["allocations.{$idx}.source_location_id" => ['Lokasi asal harus WH-RM.']]
                    );
                }

                if ($spbbType !== 'WO_QC') {
                    if ($dstLocId === null || $dstLocId <= 0) {
                        throw DomainValidationException::unprocessable(
                            'VAL-002',
                            'Lokasi tujuan WH-PROD wajib dipilih untuk SPBB Awal / Lanjutan.',
                            ["allocations.{$idx}.dest_location_id" => ['Lokasi tujuan WH-PROD wajib diisi.']]
                        );
                    }

                    $dstLocRow = $this->db->query(
                        <<<'SQL'
                        SELECT wl.id, wl.is_active, w.code AS warehouse_code
                        FROM warehouse_locations wl
                        INNER JOIN warehouses w ON w.id = wl.warehouse_id
                        WHERE wl.id = ?
                        LIMIT 1
                        SQL,
                        [$dstLocId]
                    )->getRowArray();

                    $dstActive = $dstLocRow !== null && (is_bool($dstLocRow['is_active'])
                        ? $dstLocRow['is_active']
                        : in_array($dstLocRow['is_active'], [true, 1, '1', 't', 'true', 'TRUE'], true));

                    if ($dstLocRow === null || (string) $dstLocRow['warehouse_code'] !== 'WH-PROD' || ! $dstActive) {
                        throw DomainValidationException::unprocessable(
                            'VAL-002',
                            'Lokasi tujuan harus lokasi aktif di gudang WH-PROD.',
                            ["allocations.{$idx}.dest_location_id" => ['Lokasi tujuan WH-PROD tidak valid.']]
                        );
                    }
                }

                $issuedSumByItem[$itemId] = bcadd($issuedSumByItem[$itemId] ?? '0.0000', $qtyIssued, 4);

                $validatedLines[] = [
                    'item_id'                => $itemId,
                    'item_code'              => $requestedByItem[$itemId]['item_code'],
                    'item_name'              => $requestedByItem[$itemId]['item_name'],
                    'batch_id'               => $batchId,
                    'batch_number'           => (string) $batchRow['batch_number'],
                    'expired_date'           => (string) $batchRow['expired_date'],
                    'source_location_id'     => $srcLocId,
                    'source_location_code'   => (string) $srcLocRow['code'],
                    'dest_location_id'       => $dstLocId,
                    'qty_issued'             => $qtyIssued,
                    'standard_cost_snapshot' => $requestedByItem[$itemId]['standard_cost_snapshot'],
                ];
            }

            foreach ($requestedByItem as $itemId => $reqInfo) {
                $issuedTotal = $issuedSumByItem[$itemId] ?? '0.0000';
                if (bccomp($issuedTotal, $reqInfo['qty_requested'], 4) !== 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-085',
                        "Total kuantitas keluar untuk {$reqInfo['item_code']} ({$issuedTotal}) harus sama dengan kuantitas diminta ({$reqInfo['qty_requested']}).",
                        ['allocations' => ["Total Qty Keluar {$reqInfo['item_code']} harus sama dengan {$reqInfo['qty_requested']}."]]
                    );
                }
            }

            // Replace placeholder spbb_items with actual per-batch allocations
            $this->db->query('DELETE FROM spbb_items WHERE spbb_id = ?', [$spbbId]);

            $mutations    = [];
            $syncItemMap  = [];
            $postedLines  = [];

            foreach ($validatedLines as $line) {
                $insertedItem = $this->db->query(
                    <<<'SQL'
                    INSERT INTO spbb_items (
                        spbb_id, item_id, batch_id, source_location_id, dest_location_id,
                        qty_requested, qty_issued, standard_cost_snapshot
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    RETURNING id
                    SQL,
                    [
                        $spbbId,
                        $line['item_id'],
                        $line['batch_id'],
                        $line['source_location_id'],
                        $line['dest_location_id'],
                        $line['qty_issued'],
                        $line['qty_issued'],
                        $line['standard_cost_snapshot'],
                    ]
                )->getRowArray();

                try {
                    if ($spbbType === 'WO_QC') {
                        $outMut = $this->stockMutation->stockOut([
                            'movement_type'    => StockMutationService::MOVEMENT_OUT,
                            'reference_type'   => 'SPBB_WO_QC',
                            'reference_id'     => $spbbId,
                            'reference_number' => $spbbNumber,
                            'item_id'          => $line['item_id'],
                            'warehouse_id'     => $whRmId,
                            'location_id'      => $line['source_location_id'],
                            'batch_id'         => $line['batch_id'],
                            'sales_order_id'   => null,
                            'qty'              => $line['qty_issued'],
                            'created_by'       => $actorUserId,
                            'notes'            => "SPBB WO-QC keluar langsung WH-RM {$spbbNumber}",
                        ]);
                        $mutations[] = $outMut;
                    } else {
                        $outMut = $this->stockMutation->stockOut([
                            'movement_type'    => StockMutationService::MOVEMENT_OUT,
                            'reference_type'   => 'SPBB_OUT_RM',
                            'reference_id'     => $spbbId,
                            'reference_number' => $spbbNumber,
                            'item_id'          => $line['item_id'],
                            'warehouse_id'     => $whRmId,
                            'location_id'      => $line['source_location_id'],
                            'batch_id'         => $line['batch_id'],
                            'sales_order_id'   => null,
                            'qty'              => $line['qty_issued'],
                            'created_by'       => $actorUserId,
                            'notes'            => "Keluar WH-RM {$spbbNumber}",
                        ]);

                        $inMut = $this->stockMutation->stockIn([
                            'movement_type'    => StockMutationService::MOVEMENT_IN,
                            'reference_type'   => 'SPBB_IN_PROD',
                            'reference_id'     => $spbbId,
                            'reference_number' => $spbbNumber,
                            'item_id'          => $line['item_id'],
                            'warehouse_id'     => $whProdId,
                            'location_id'      => $line['dest_location_id'],
                            'batch_id'         => $line['batch_id'],
                            'sales_order_id'   => null,
                            'qty'              => $line['qty_issued'],
                            'created_by'       => $actorUserId,
                            'notes'            => "Masuk WH-PROD {$spbbNumber}",
                        ]);

                        $mutations[] = $outMut;
                        $mutations[] = $inMut;
                    }
                } catch (DomainValidationException $e) {
                    if ($e->getErrorCode() === 'VAL-094') {
                        throw DomainValidationException::unprocessable(
                            'VAL-085',
                            'Kuantitas keluar harus > 0 dan tidak boleh melebihi saldo Batch/Lot tersedia.',
                            $e->getErrors()
                        );
                    }
                    throw $e;
                }

                $itemId = $line['item_id'];
                if (! isset($syncItemMap[$itemId])) {
                    $syncItemMap[$itemId] = [
                        'item_id'                => $itemId,
                        'qty_issued'             => '0.0000',
                        'standard_cost_snapshot' => $line['standard_cost_snapshot'],
                    ];
                }
                $syncItemMap[$itemId]['qty_issued'] = bcadd(
                    $syncItemMap[$itemId]['qty_issued'],
                    $line['qty_issued'],
                    4
                );

                $postedLines[] = array_merge($line, ['spbb_item_id' => (int) ($insertedItem['id'] ?? 0)]);
            }

            $updatedNotes = $doc['request_notes'];
            if ($spbbType === 'WO_QC' && $postingNotes !== null) {
                $updatedNotes = $postingNotes;
            }

            $this->db->query(
                <<<'SQL'
                UPDATE spbb_documents
                SET status = 'Posted',
                    request_notes = ?,
                    idempotency_key = ?,
                    posted_by = ?,
                    posted_at = ?,
                    updated_at = ?
                WHERE id = ?
                SQL,
                [$updatedNotes, $cleanKey, $actorUserId, $postedAt, $nowWib, $spbbId]
            );

            $syncResult = null;
            if (in_array($spbbType, ['AWAL', 'LANJUTAN'], true)) {
                $syncItems = array_map(static function (array $si): array {
                    return [
                        'item_id'                => $si['item_id'],
                        'qty_issued'             => $si['qty_issued'],
                        'standard_cost_snapshot' => $si['standard_cost_snapshot'],
                        'subtotal_cost'          => bcmul($si['qty_issued'], $si['standard_cost_snapshot'], 2),
                    ];
                }, array_values($syncItemMap));

                $syncResult = $this->woMaterialSync->syncPostedSpbb(
                    $woId,
                    [
                        'spbb_id'        => $spbbId,
                        'spbb_number'    => $spbbNumber,
                        'spbb_type'      => $spbbType,
                        'parent_spbb_id' => $parentSpbbId,
                        'posted_at'      => $postedAt,
                        'actor_id'       => $actorUserId,
                        'items'          => $syncItems,
                    ],
                    "spbb-sync-{$spbbId}-{$cleanKey}"
                );
            }

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D2',
                'action'          => 'POST_SPBB',
                'status'          => 'SUCCESS',
                'entity_type'     => 'spbb_documents',
                'entity_id'       => $spbbId,
                'entity_label'    => $spbbNumber,
                'document_number' => $spbbNumber,
                'parent_spbb_id'  => $spbbType === 'LANJUTAN' ? $parentSpbbId : null,
                'old_values'      => [
                    'status' => 'Requested',
                ],
                'new_values'      => [
                    'status'        => 'Posted',
                    'spbb_type'     => $spbbType,
                    'pro_id'        => $proId,
                    'wo_id'         => $woId,
                    'posted_at'     => $postedAt,
                    'batch_count'   => count($postedLines),
                    'sync_hpp_info' => $syncResult,
                ],
                'payload'         => [
                    'idempotency_key' => $cleanKey,
                    'allocations'     => array_map(static fn (array $pl): array => [
                        'item_code'    => $pl['item_code'],
                        'batch_number' => $pl['batch_number'],
                        'qty_issued'   => $pl['qty_issued'],
                    ], $postedLines),
                ],
                'source'          => 'app',
                'user_id'         => $actorUserId,
                'actor_username'  => $auditContext['actor_username'] ?? null,
                'role_code'       => $auditContext['role_code'] ?? null,
                'ip_address'      => $auditContext['ip_address'] ?? null,
                'user_agent'      => $auditContext['user_agent'] ?? null,
            ]);

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            if ($e instanceof DomainValidationException) {
                throw $e;
            }

            if (str_contains(strtolower($e->getMessage()), 'idempotency_key')) {
                throw DomainValidationException::conflict(
                    'VAL-086',
                    'Dokumen SPBB dengan Idempotency-Key ini sudah pernah diposting sebelumnya.',
                    ['idempotency_key' => ['Permintaan duplikat ditolak.']]
                );
            }

            if (function_exists('log_message')) {
                log_message('error', '[SpbbPostingService::postSpbb] {message}', [
                    'message' => $e->getMessage(),
                ]);
            }

            throw new DomainValidationException(
                'VAL-004',
                'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
                500,
                [],
                $e
            );
        }

        return [
            'spbb_id'     => $spbbId,
            'spbb_number' => $spbbNumber,
            'spbb_type'   => $spbbType,
            'status'      => 'Posted',
            'posted_at'   => $postedAt,
            'items'       => $postedLines,
            'mutations'   => $mutations,
            'sync_result' => $syncResult,
        ];
    }

    /**
     * Loads Official A4 Print Preview data in 'pro' recap mode directly by pro_id.
     *
     * @return array<string, mixed>|null
     */
    public function getProRecapPreviewData(int $proId): ?array
    {
        if ($proId <= 0) {
            return null;
        }

        $row = $this->db->query(
            <<<'SQL'
            SELECT id
            FROM spbb_documents
            WHERE pro_id = ?
              AND status = 'Posted'
            ORDER BY id ASC
            LIMIT 1
            SQL,
            [$proId]
        )->getRowArray();

        if ($row === null) {
            return null;
        }

        return $this->getPrintPreviewData((int) $row['id'], 'pro');
    }

    /**
     * Loads Official A4 Print Preview data for GET warehouse/spbb/{id} supporting 'pro' and 'single' modes.
     *
     * @return array<string, mixed>|null
     */
    public function getPrintPreviewData(int $spbbId, string $mode = 'single'): ?array
    {
        $target = $this->db->query(
            <<<'SQL'
            SELECT sd.*,
                   p.spbb_number AS parent_spbb_number,
                   req_u.full_name AS requested_by_name,
                   req_r.code AS requested_by_role_code,
                   post_u.full_name AS posted_by_name
            FROM spbb_documents sd
            LEFT JOIN spbb_documents p ON p.id = sd.parent_spbb_id
            LEFT JOIN users req_u ON req_u.id = sd.requested_by
            LEFT JOIN roles req_r ON req_r.id = req_u.role_id
            LEFT JOIN users post_u ON post_u.id = sd.posted_by
            WHERE sd.id = ?
            LIMIT 1
            SQL,
            [$spbbId]
        )->getRowArray();

        if ($target === null) {
            return null;
        }

        if ((string) $target['status'] !== 'Posted') {
            return [
                'is_requested' => true,
                'spbb'         => [
                    'id'          => (int) $target['id'],
                    'spbb_number' => (string) $target['spbb_number'],
                    'status'      => (string) $target['status'],
                ],
            ];
        }

        $normalizedMode = $mode === 'pro' ? 'pro' : 'single';
        $proId          = (int) $target['pro_id'];
        $woMap          = $this->loadWoContextMap($proId);

        $proDocs = $this->db->query(
            <<<'SQL'
            SELECT sd.*,
                   p.spbb_number AS parent_spbb_number,
                   req_u.full_name AS requested_by_name,
                   req_r.code AS requested_by_role_code,
                   post_u.full_name AS posted_by_name
            FROM spbb_documents sd
            LEFT JOIN spbb_documents p ON p.id = sd.parent_spbb_id
            LEFT JOIN users req_u ON req_u.id = sd.requested_by
            LEFT JOIN roles req_r ON req_r.id = req_u.role_id
            LEFT JOIN users post_u ON post_u.id = sd.posted_by
            WHERE sd.pro_id = ?
              AND sd.status = 'Posted'
            ORDER BY sd.id ASC
            SQL,
            [$proId]
        )->getResultArray();

        $proDocIds = array_map(static fn (array $d): int => (int) $d['id'], $proDocs);
        $itemsById = $this->loadSpbbItemsGrouped($proDocIds);

        $targetWoCtx     = $woMap[(int) $target['wo_id']] ?? $this->fallbackWoContext($proId, (int) $target['wo_id']);
        $singleItems     = $itemsById[$spbbId] ?? [];
        $consolidatedRows = [];
        $proNotes        = [];
        $woScopes        = [];
        $minPosted       = null;
        $maxPosted       = null;
        $warehouseSigners = [];
        $prodSigners      = [];
        $qcSigners        = [];
        $spbbSelector     = [];
        $spbbDocuments    = [];

        foreach ($proDocs as $pd) {
            $pdId    = (int) $pd['id'];
            $pdWoId  = (int) $pd['wo_id'];
            $pdWoCtx = $woMap[$pdWoId] ?? $this->fallbackWoContext($proId, $pdWoId);
            $pdType  = (string) $pd['spbb_type'];
            $woScopes[$pdWoCtx['wo_type']] = 'WO-' . $pdWoCtx['wo_type'];

            $pAt = (string) ($pd['posted_at'] ?? '');
            if ($pAt !== '') {
                $minPosted = $minPosted === null || $pAt < $minPosted ? $pAt : $minPosted;
                $maxPosted = $maxPosted === null || $pAt > $maxPosted ? $pAt : $maxPosted;
            }

            if (! empty($pd['posted_by_name'])) {
                $warehouseSigners[$pd['posted_by_name']] = true;
            }
            if (! empty($pd['requested_by_name'])) {
                $reqRole = strtolower(trim((string) ($pd['requested_by_role_code'] ?? '')));
                if ($pdType === 'WO_QC') {
                    if ($reqRole === 'qc_inspector') {
                        $qcSigners[$pd['requested_by_name']] = true;
                    }
                } else {
                    $prodSigners[$pd['requested_by_name']] = true;
                }
            }

            if (! empty($pd['request_notes'])) {
                $proNotes[] = [
                    'spbb_number' => (string) $pd['spbb_number'],
                    'spbb_type'   => $pdType,
                    'notes'       => (string) $pd['request_notes'],
                ];
            }

            $docItems = $itemsById[$pdId] ?? [];

            $spbbSelector[] = [
                'spbb_id'     => $pdId,
                'spbb_number' => (string) $pd['spbb_number'],
                'spbb_type'   => $pdType,
                'wo_type'     => (string) $pdWoCtx['wo_type'],
            ];

            $spbbDocuments[] = [
                'id'                     => $pdId,
                'spbb_number'            => (string) $pd['spbb_number'],
                'spbb_type'              => $pdType,
                'pro_id'                 => $proId,
                'wo_id'                  => $pdWoId,
                'parent_spbb_id'         => $pd['parent_spbb_id'] !== null ? (int) $pd['parent_spbb_id'] : null,
                'parent_spbb_number'     => $pd['parent_spbb_number'],
                'status'                 => (string) $pd['status'],
                'request_notes'          => $pd['request_notes'],
                'requested_by'           => $pd['requested_by'] !== null ? (int) $pd['requested_by'] : null,
                'requested_by_name'      => $pd['requested_by_name'] ?? '-',
                'requested_by_role_code' => (string) ($pd['requested_by_role_code'] ?? ''),
                'posted_by'              => $pd['posted_by'] !== null ? (int) $pd['posted_by'] : null,
                'posted_by_name'         => $pd['posted_by_name'] ?? '-',
                'posted_at'              => (string) ($pd['posted_at'] ?? ''),
                'created_at'             => (string) ($pd['created_at'] ?? ''),
                'wo_number'              => (string) $pdWoCtx['wo_number'],
                'wo_type'                => (string) $pdWoCtx['wo_type'],
                'level_name'             => (string) $pdWoCtx['level_name'],
                'items'                  => $docItems,
            ];

            foreach ($docItems as $item) {
                $consolidatedRows[] = array_merge($item, [
                    'spbb_id'            => $pdId,
                    'spbb_number'        => (string) $pd['spbb_number'],
                    'spbb_type'          => $pdType,
                    'parent_spbb_number' => $pd['parent_spbb_number'],
                    'wo_number'          => (string) $pdWoCtx['wo_number'],
                    'wo_type'            => (string) $pdWoCtx['wo_type'],
                    'level_name'         => (string) $pdWoCtx['level_name'],
                ]);
            }
        }

        $woQcIds = [];
        foreach ($proDocs as $pd) {
            if ((string) ($pd['spbb_type'] ?? '') === 'WO_QC' && ! empty($pd['wo_id'])) {
                $woQcIds[] = (int) $pd['wo_id'];
            }
        }
        $woQcIds = array_values(array_unique($woQcIds));

        // Resolve QC signer strictly: never fall back to a production user's name
        $prodSigner = array_key_first($prodSigners) ?? ($target['requested_by_name'] ?? 'Staf Produksi');
        $qcSigner   = array_key_first($qcSigners) ?? '';
        if ($qcSigner === '' && ($woQcIds !== [] || (string) ($target['spbb_type'] ?? '') === 'WO_QC')) {
            $qcSigner = $this->resolveQcSignerForPro($proId, $woQcIds);
        }
        $whSigner   = array_key_first($warehouseSigners) ?? ($target['posted_by_name'] ?? 'Staf Gudang');

        return [
            'is_requested' => false,
            'mode'         => $normalizedMode,
            'printed_at'   => (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('d/m/Y H:i') . ' WIB',
            'spbb'         => [
                'id'                     => $spbbId,
                'spbb_number'            => (string) $target['spbb_number'],
                'spbb_type'              => (string) $target['spbb_type'],
                'pro_id'                 => $proId,
                'wo_id'                  => (int) $target['wo_id'],
                'parent_spbb_id'         => $target['parent_spbb_id'] !== null ? (int) $target['parent_spbb_id'] : null,
                'parent_spbb_number'     => $target['parent_spbb_number'],
                'status'                 => (string) $target['status'],
                'request_notes'          => $target['request_notes'],
                'requested_by'           => $target['requested_by'] !== null ? (int) $target['requested_by'] : null,
                'requested_by_name'      => $target['requested_by_name'] ?? '-',
                'requested_by_role_code' => (string) ($target['requested_by_role_code'] ?? ''),
                'posted_by'              => $target['posted_by'] !== null ? (int) $target['posted_by'] : null,
                'posted_by_name'         => $target['posted_by_name'] ?? '-',
                'posted_at'              => (string) ($target['posted_at'] ?? ''),
                'created_at'             => (string) ($target['created_at'] ?? ''),
                'wo_number'              => (string) $targetWoCtx['wo_number'],
                'wo_type'                => (string) $targetWoCtx['wo_type'],
                'level_name'             => (string) $targetWoCtx['level_name'],
                'items'                  => $singleItems,
            ],
            'pro'          => [
                'pro_id'            => $proId,
                'pro_number'        => (string) $targetWoCtx['pro_number'],
                'pro_type'          => (string) $targetWoCtx['pro_type'],
                'fg_code'           => (string) $targetWoCtx['fg_code'],
                'fg_name'           => (string) $targetWoCtx['fg_name'],
                'pro_qty_target'    => (string) $targetWoCtx['pro_qty_target'],
                'spbb_count'        => count($proDocs),
                'wo_scope_label'    => implode(', ', array_values($woScopes)),
                'min_posted_at'     => $minPosted,
                'max_posted_at'     => $maxPosted,
                'consolidated_rows' => $consolidatedRows,
                'notes'             => $proNotes,
                'spbb_selector'     => $spbbSelector,
                'spbb_documents'    => $spbbDocuments,
            ],
            'signers'      => [
                'warehouse'  => $whSigner,
                'production' => $prodSigner,
                'qc'         => $qcSigner,
            ],
        ];
    }

    /**
     * Mencari nama Inspector QC (role_code = qc_inspector) yang terkait dengan WO-QC / PRO:
     * 1. Pembuat kebutuhan consumable WO-QC (wo_qc_requirements.created_by)
     * 2. Inspector QC lini terbaru pada WO-QC / PRO (wo_qc_inspections.inspector_id)
     * 3. Inspector Laporan Inspeksi akhir (inspection_reports.inspector_id)
     * 4. Fallback user qc_inspector aktif bila SPBB WO_QC sudah diposting sebelum QC mengisi form
     *
     * @param list<int> $woQcIds
     */
    private function resolveQcSignerForPro(int $proId, array $woQcIds): string
    {
        // 1. Dari wo_qc_requirements (QC yang mengatur kebutuhan consumable WO-QC)
        if ($woQcIds !== []) {
            try {
                $placeholders = implode(',', array_fill(0, count($woQcIds), '?'));
                $row          = $this->db->query(
                    <<<SQL
                    SELECT u.full_name
                    FROM wo_qc_requirements wqr
                    INNER JOIN users u ON u.id = wqr.created_by
                    INNER JOIN roles r ON r.id = u.role_id
                    WHERE wqr.work_order_id IN ({$placeholders})
                      AND r.code = 'qc_inspector'
                    ORDER BY wqr.updated_at DESC, wqr.id DESC
                    LIMIT 1
                    SQL,
                    $woQcIds
                )->getRowArray();

                $name = trim((string) ($row['full_name'] ?? ''));
                if ($name !== '') {
                    return $name;
                }
            } catch (\Throwable) {
                // lanjut ke sumber berikutnya
            }
        }

        // 2. Dari wo_qc_inspections terbaru pada PRO terkait
        try {
            $row = $this->db->query(
                <<<'SQL'
                SELECT u.full_name
                FROM wo_qc_inspections wqi
                INNER JOIN users u ON u.id = wqi.inspector_id
                INNER JOIN roles r ON r.id = u.role_id
                WHERE wqi.pro_id = ?
                  AND r.code = 'qc_inspector'
                ORDER BY wqi.id DESC
                LIMIT 1
                SQL,
                [$proId]
            )->getRowArray();

            $name = trim((string) ($row['full_name'] ?? ''));
            if ($name !== '') {
                return $name;
            }
        } catch (\Throwable) {
            // lanjut ke sumber berikutnya
        }

        // 3. Dari inspection_reports (IR akhir) terbaru pada PRO terkait
        try {
            $row = $this->db->query(
                <<<'SQL'
                SELECT u.full_name
                FROM inspection_reports ir
                INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
                INNER JOIN users u ON u.id = ir.inspector_id
                INNER JOIN roles r ON r.id = u.role_id
                WHERE pr.pro_id = ?
                  AND r.code = 'qc_inspector'
                ORDER BY ir.id DESC
                LIMIT 1
                SQL,
                [$proId]
            )->getRowArray();

            $name = trim((string) ($row['full_name'] ?? ''));
            if ($name !== '') {
                return $name;
            }
        } catch (\Throwable) {
            // lanjut ke sumber berikutnya
        }

        // 4. Fallback: user qc_inspector aktif pertama
        try {
            $row = $this->db->query(
                <<<'SQL'
                SELECT u.full_name
                FROM users u
                INNER JOIN roles r ON r.id = u.role_id
                WHERE r.code = 'qc_inspector'
                  AND u.is_active = TRUE
                ORDER BY u.id ASC
                LIMIT 1
                SQL
            )->getRowArray();

            return trim((string) ($row['full_name'] ?? ''));
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadWoContextMap(?int $proId = null): array
    {
        $filter = $proId !== null ? ['pro_id' => $proId, 'limit' => 500] : ['limit' => 500];
        $rows   = $this->woQuery->listByFilter($filter);
        $map    = [];

        foreach ($rows as $r) {
            $id       = (int) $r['id'];
            $map[$id] = [
                'id'             => $id,
                'pro_id'         => (int) $r['pro_id'],
                'pro_number'     => (string) ($r['pro_number'] ?? ('PRO #' . $r['pro_id'])),
                'pro_type'       => (string) ($r['pro_type'] ?? 'TUNGGAL'),
                'fg_code'        => (string) ($r['fg_code'] ?? ''),
                'fg_name'        => (string) ($r['fg_name'] ?? ''),
                'pro_qty_target' => bcadd((string) ($r['pro_qty_target'] ?? $r['qty_target'] ?? '0'), '0', 4),
                'wo_number'      => (string) ($r['wo_number'] ?? ('WO #' . $id)),
                'wo_type'        => (string) ($r['wo_type'] ?? ''),
                'level_name'     => (string) ($r['level_name'] ?? ''),
                'status'         => (string) ($r['status'] ?? ''),
            ];
        }

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    private function fallbackWoContext(int $proId, int $woId): array
    {
        return [
            'id'             => $woId,
            'pro_id'         => $proId,
            'pro_number'     => 'PRO #' . $proId,
            'pro_type'       => 'TUNGGAL',
            'fg_code'        => '-',
            'fg_name'        => '-',
            'pro_qty_target' => '0.0000',
            'wo_number'      => 'WO #' . $woId,
            'wo_type'        => '-',
            'level_name'     => '-',
            'status'         => '-',
        ];
    }

    /**
     * @param list<int> $spbbIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function loadSpbbItemsGrouped(array $spbbIds): array
    {
        if ($spbbIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($spbbIds), '?'));
        $rows         = $this->db->query(
            <<<SQL
            SELECT si.id, si.spbb_id, si.item_id, si.batch_id,
                   si.source_location_id, si.dest_location_id,
                   si.qty_requested, si.qty_issued, si.standard_cost_snapshot,
                   i.code AS item_code, i.name AS item_name, i.item_type,
                   u.code AS unit_code,
                   b.batch_number, b.expired_date,
                   src_loc.code AS source_location_code,
                   dst_loc.code AS dest_location_code
            FROM spbb_items si
            INNER JOIN items i ON i.id = si.item_id
            INNER JOIN units u ON u.id = i.unit_id
            LEFT JOIN batches b ON b.id = si.batch_id
            LEFT JOIN warehouse_locations src_loc ON src_loc.id = si.source_location_id
            LEFT JOIN warehouse_locations dst_loc ON dst_loc.id = si.dest_location_id
            WHERE si.spbb_id IN ({$placeholders})
            ORDER BY si.id ASC
            SQL,
            $spbbIds
        )->getResultArray();

        $grouped = [];
        foreach ($rows as $row) {
            $spbbId               = (int) $row['spbb_id'];
            $grouped[$spbbId][] = [
                'id'                     => (int) $row['id'],
                'item_id'                => (int) $row['item_id'],
                'item_code'              => (string) $row['item_code'],
                'item_name'              => (string) $row['item_name'],
                'item_type'              => (string) $row['item_type'],
                'unit_code'              => (string) $row['unit_code'],
                'batch_id'               => $row['batch_id'] !== null ? (int) $row['batch_id'] : null,
                'batch_number'           => $row['batch_number'],
                'expired_date'           => $row['expired_date'],
                'source_location_id'     => $row['source_location_id'] !== null ? (int) $row['source_location_id'] : null,
                'source_location_code'   => $row['source_location_code'],
                'dest_location_id'       => $row['dest_location_id'] !== null ? (int) $row['dest_location_id'] : null,
                'dest_location_code'     => $row['dest_location_code'],
                'qty_requested'          => bcadd((string) $row['qty_requested'], '0', 4),
                'qty_issued'             => bcadd((string) $row['qty_issued'], '0', 4),
                'standard_cost_snapshot' => bcadd((string) $row['standard_cost_snapshot'], '0', 2),
            ];
        }

        return $grouped;
    }

    private function resolveTodayDate(): string
    {
        if ($this->clockDate !== null && trim($this->clockDate) !== '') {
            return trim($this->clockDate);
        }

        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    }

    private function normalizePositiveQty(mixed $rawQty): string
    {
        if (is_int($rawQty) || is_float($rawQty)) {
            $str = number_format((float) $rawQty, 4, '.', '');
        } elseif (is_string($rawQty)) {
            $str = trim($rawQty);
        } else {
            throw DomainValidationException::unprocessable('VAL-002', 'Qty harus berupa angka lebih dari 0.');
        }

        if (! preg_match('/^\d+(\.\d+)?$/', $str)) {
            throw DomainValidationException::unprocessable('VAL-002', 'Qty harus berupa angka lebih dari 0.');
        }

        $normalized = bcadd($str, '0', 4);
        if (bccomp($normalized, '0.0000', 4) <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'Qty harus berupa angka lebih dari 0.');
        }

        return $normalized;
    }

    private function normalizePositiveQtyForSpbb(mixed $rawQty, string $fieldKey): string
    {
        if (is_int($rawQty) || is_float($rawQty)) {
            $str = number_format((float) $rawQty, 4, '.', '');
        } elseif (is_string($rawQty)) {
            $str = trim($rawQty);
        } else {
            throw DomainValidationException::unprocessable(
                'VAL-085',
                'Kuantitas keluar harus > 0 dan tidak boleh melebihi saldo Batch/Lot tersedia.',
                [$fieldKey => ['Kuantitas keluar harus lebih dari 0.']]
            );
        }

        if (! preg_match('/^\d+(\.\d+)?$/', $str)) {
            throw DomainValidationException::unprocessable(
                'VAL-085',
                'Kuantitas keluar harus > 0 dan tidak boleh melebihi saldo Batch/Lot tersedia.',
                [$fieldKey => ['Kuantitas keluar harus berupa angka positif.']]
            );
        }

        $normalized = bcadd($str, '0', 4);
        if (bccomp($normalized, '0.0000', 4) <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-085',
                'Kuantitas keluar harus > 0 dan tidak boleh melebihi saldo Batch/Lot tersedia.',
                [$fieldKey => ['Kuantitas keluar harus > 0.']]
            );
        }

        return $normalized;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D1\SalesOrderProgressServiceInterface;
use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\D1\SalesReturnStateServiceInterface;
use App\Contracts\D2\DispatchTraceServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\D4\DeliveryOrderDispatchServiceInterface;
use App\Contracts\D4\DeliveryOrderQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Support\D2ValidationHelper;
use App\Services\Bridge\D1\BridgeSalesOrderProgressService;
use App\Services\Bridge\D1\BridgeSalesReturnQueryService;
use App\Services\Bridge\D1\BridgeSalesReturnStateService;
use App\Modules\D4\Services\DeliveryOrderDispatchService;
use App\Modules\D4\Services\DeliveryOrderQueryService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Core Engine for Barang Keluar DO (UC-19, FR-D2-12, FR-D2-13, VAL-093..VAL-095b).
 *
 * - Queue from D4 API-32 (DeliveryOrderQueryService::listByStatus)
 * - Picking balances from API-15 (WH-FG locked per sales_order_id or WH-DEFECT SIAP_JUAL_REJECT)
 * - Atomic 1-DB-Transaction posting with Idempotency-Key + SELECT ... FOR UPDATE
 * - Saves do_dispatch_allocations, cuts stock_balances & writes stock_ledger DO_OUT
 * - Calls API-33 (DO -> Kirim), API-05 (SO qty_delivered(_base) INCREASE), and API-07 (RET -> Completed for PENGGANTI)
 * - Records AuditLogService (action = 'DISPATCH')
 */
class DoDispatchService
{
    private BaseConnection $db;
    private StockMutationService $stockMutation;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotency;
    private DeliveryOrderQueryServiceInterface $doQuery;
    private DeliveryOrderDispatchServiceInterface $doDispatch;
    private SalesOrderProgressServiceInterface $soProgress;
    private SalesReturnQueryServiceInterface $salesReturnQuery;
    private SalesReturnStateServiceInterface $salesReturnState;
    private StockBalanceQueryServiceInterface $stockBalanceQuery;
    private DispatchTraceServiceInterface $dispatchTrace;
    private ?string $clockDate;

    public function __construct(
        ?BaseConnection $db = null,
        ?StockMutationService $stockMutation = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null,
        ?DeliveryOrderQueryServiceInterface $doQuery = null,
        ?DeliveryOrderDispatchServiceInterface $doDispatch = null,
        ?SalesOrderProgressServiceInterface $soProgress = null,
        ?SalesReturnQueryServiceInterface $salesReturnQuery = null,
        ?SalesReturnStateServiceInterface $salesReturnState = null,
        ?StockBalanceQueryServiceInterface $stockBalanceQuery = null,
        ?DispatchTraceServiceInterface $dispatchTrace = null,
        ?string $clockDate = null
    ) {
        $this->db                = $db ?? Database::connect();
        $this->stockMutation     = $stockMutation ?? new StockMutationService(null, $this->db);
        $this->auditLog          = $auditLog ?? new AuditLogService($this->db);
        $this->idempotency       = $idempotency ?? new IdempotencyGuard($this->db);
        $this->doQuery           = $doQuery ?? new DeliveryOrderQueryService($this->db);
        $this->doDispatch        = $doDispatch ?? new DeliveryOrderDispatchService($this->db, $this->auditLog);
        $this->soProgress        = $soProgress ?? new BridgeSalesOrderProgressService($this->db, $this->auditLog, $this->idempotency);
        $this->salesReturnQuery  = $salesReturnQuery ?? new BridgeSalesReturnQueryService($this->db);
        $this->salesReturnState  = $salesReturnState ?? new BridgeSalesReturnStateService($this->db, $this->auditLog, $this->idempotency);
        $this->stockBalanceQuery = $stockBalanceQuery ?? new StockBalanceQueryService($this->db, $this->stockMutation, $clockDate);
        $this->dispatchTrace     = $dispatchTrace ?? new DispatchTraceService($this->db);
        $this->clockDate         = $clockDate;
    }

    /**
     * Summary KPIs for the queue & history views.
     *
     * @return array<string, mixed>
     */
    public function getKpiSummary(): array
    {
        $readyRows   = $this->doQuery->listByStatus(['status' => 'Siap Kirim', 'limit' => 500]);
        $historyRows = $this->doQuery->listByStatus(['status' => ['Kirim', 'Diterima'], 'limit' => 500]);

        $readyQtyBase = '0.0000';
        foreach ($readyRows as $row) {
            foreach ($row['items'] ?? [] as $item) {
                $readyQtyBase = bcadd($readyQtyBase, (string) ($item['qty_delivered_base'] ?? '0'), 4);
            }
        }

        $todayStr           = $this->resolveTodayDate();
        $tz                 = new DateTimeZone('Asia/Jakarta');
        $dispatchedTodayCnt = 0;
        $kirimCount         = 0;
        $receivedCount      = 0;
        $historyQtyBase     = '0.0000';

        foreach ($historyRows as $row) {
            $status = (string) ($row['status'] ?? '');
            if ($status === 'Kirim') {
                $kirimCount++;
            } elseif ($status === 'Diterima') {
                $receivedCount++;
            }

            foreach ($row['items'] ?? [] as $item) {
                $historyQtyBase = bcadd($historyQtyBase, (string) ($item['qty_delivered_base'] ?? '0'), 4);
            }

            $dispAt = (string) ($row['dispatched_at'] ?? '');
            if ($dispAt !== '') {
                try {
                    $dispDate = (new DateTimeImmutable($dispAt))->setTimezone($tz)->format('Y-m-d');
                    if ($dispDate === $todayStr) {
                        $dispatchedTodayCnt++;
                    }
                } catch (Throwable) {
                    // ignore unparseable timestamps
                }
            }
        }

        return [
            'ready_count'            => count($readyRows),
            'ready_qty_base'         => $readyQtyBase,
            'dispatched_today_count' => $dispatchedTodayCnt,
            'history_total_count'    => count($historyRows),
            'history_total_qty_base' => $historyQtyBase,
            'kirim_count'            => $kirimCount,
            'received_count'         => $receivedCount,
        ];
    }

    /**
     * Lists DO berstatus Siap Kirim via API-32 (DeliveryOrderQueryService::listByStatus).
     *
     * @param array<string, mixed> $filters
     *
     * @return array<string, mixed>
     */
    public function listQueue(array $filters = []): array
    {
        $rows = $this->doQuery->listByStatus([
            'status' => 'Siap Kirim',
            'limit'  => 200,
        ]);

        $q             = trim((string) ($filters['q'] ?? ''));
        $doType        = strtoupper(trim((string) ($filters['do_type'] ?? '')));
        $warehouseCode = strtoupper(trim((string) ($filters['warehouse_code'] ?? '')));

        $filtered     = [];
        $balanceCache = [];

        foreach ($rows as $row) {
            $rowType  = strtoupper((string) ($row['do_type'] ?? 'REGULER'));
            $sourceWh = $this->resolveSourceWarehouseCode($rowType);

            if ($doType !== '' && $doType !== 'ALL' && $rowType !== $doType) {
                continue;
            }

            if ($warehouseCode !== '' && $warehouseCode !== 'ALL' && $sourceWh !== $warehouseCode) {
                continue;
            }

            $items = is_array($row['items'] ?? null) ? $row['items'] : [];
            if ($q !== '') {
                $needle   = mb_strtolower($q);
                $haystack = mb_strtolower(implode(' ', [
                    (string) ($row['do_number'] ?? ''),
                    (string) ($row['so_number'] ?? ''),
                    (string) ($row['customer_name'] ?? ''),
                    (string) ($row['return_number'] ?? ''),
                    implode(' ', array_map(
                        static fn (array $i): string => (string) ($i['item_code'] ?? '') . ' ' . (string) ($i['item_name'] ?? ''),
                        $items
                    )),
                ]));
                if (! str_contains($haystack, $needle)) {
                    continue;
                }
            }

            $soId           = (int) ($row['sales_order_id'] ?? 0);
            $totalBase      = '0.0000';
            $isSufficient   = $items !== [];
            $eligibleBatches = [];

            foreach ($items as $item) {
                $itemId     = (int) ($item['item_id'] ?? 0);
                $targetBase = bcadd((string) ($item['qty_delivered_base'] ?? '0'), '0', 4);
                $totalBase  = bcadd($totalBase, $targetBase, 4);

                $cacheKey = $sourceWh . ':' . $itemId . ':' . ($rowType === 'REJECT' ? 'REJECT' : (string) $soId);
                if (! isset($balanceCache[$cacheKey])) {
                    $balFilter = [
                        'warehouse_code' => $sourceWh,
                        'item_id'        => $itemId,
                        'per_page'       => 200,
                    ];
                    if ($rowType === 'REJECT') {
                        $balFilter['reject_disposition'] = 'SIAP_JUAL_REJECT';
                    } else {
                        $balFilter['sales_order_id'] = $soId;
                    }
                    $balanceCache[$cacheKey] = $this->stockBalanceQuery->getAvailableBalances($balFilter);
                }

                $balData   = $balanceCache[$cacheKey];
                $available = bcadd((string) ($balData['total_qty_on_hand'] ?? '0'), '0', 4);
                if (bccomp($available, $targetBase, 4) < 0) {
                    $isSufficient = false;
                }

                foreach ($balData['details'] ?? [] as $det) {
                    if (! empty($det['batch_number'])) {
                        $eligibleBatches[(string) $det['batch_number']] = true;
                    }
                }
            }

            $row['source_warehouse_code'] = $sourceWh;
            $row['total_qty_base']        = $totalBase;
            $row['eligible_batches']      = array_keys($eligibleBatches);
            $row['is_stock_sufficient']   = $isSufficient;
            $row['primary_item']          = $items[0] ?? null;
            $row['extra_item_count']      = max(0, count($items) - 1);
            $filtered[]                   = $row;
        }

        return [
            'rows'       => $filtered,
            'total_rows' => count($filtered),
            'kpi'        => $this->getKpiSummary(),
        ];
    }

    /**
     * Lists dispatched DO history (Kirim / Diterima) with allocation summaries & VAL-091 date validation.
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

        $q             = trim((string) ($filters['q'] ?? ''));
        $doType        = strtoupper(trim((string) ($filters['do_type'] ?? '')));
        $warehouseCode = strtoupper(trim((string) ($filters['warehouse_code'] ?? '')));
        $statusFilter  = trim((string) ($filters['status'] ?? ''));
        $page          = max(1, (int) ($filters['page'] ?? 1));
        $perPage       = min(100, max(1, (int) ($filters['per_page'] ?? 10)));

        $queryStatus = in_array($statusFilter, ['Kirim', 'Diterima'], true)
            ? $statusFilter
            : ['Kirim', 'Diterima'];

        $rows = $this->doQuery->listByStatus([
            'status' => $queryStatus,
            'limit'  => 500,
        ]);

        $doIds    = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $allocMap = $this->loadAllocationsSummaryByDoIds($doIds);
        $tz       = new DateTimeZone('Asia/Jakarta');

        $filtered = [];
        foreach ($rows as $row) {
            $doId     = (int) $row['id'];
            $rowType  = strtoupper((string) ($row['do_type'] ?? 'REGULER'));
            $sourceWh = $this->resolveSourceWarehouseCode($rowType);

            if ($doType !== '' && $doType !== 'ALL' && $rowType !== $doType) {
                continue;
            }
            if ($warehouseCode !== '' && $warehouseCode !== 'ALL' && $sourceWh !== $warehouseCode) {
                continue;
            }

            $dispAt   = (string) ($row['dispatched_at'] ?? '');
            $dispDate = '';
            if ($dispAt !== '') {
                try {
                    $dispDate = (new DateTimeImmutable($dispAt))->setTimezone($tz)->format('Y-m-d');
                } catch (Throwable) {
                    $dispDate = '';
                }
            }

            if ($startDate !== '' && ($dispDate === '' || $dispDate < $startDate)) {
                continue;
            }
            if ($endDate !== '' && ($dispDate === '' || $dispDate > $endDate)) {
                continue;
            }

            $allocInfo = $allocMap[$doId] ?? [
                'batches'           => [],
                'locations'         => [],
                'total_picked_base' => '0.0000',
                'allocation_count'  => 0,
            ];
            $items = is_array($row['items'] ?? null) ? $row['items'] : [];

            if ($q !== '') {
                $needle   = mb_strtolower($q);
                $haystack = mb_strtolower(implode(' ', [
                    (string) ($row['do_number'] ?? ''),
                    (string) ($row['so_number'] ?? ''),
                    (string) ($row['customer_name'] ?? ''),
                    (string) ($row['return_number'] ?? ''),
                    implode(' ', $allocInfo['batches']),
                    implode(' ', array_map(
                        static fn (array $i): string => (string) ($i['item_code'] ?? '') . ' ' . (string) ($i['item_name'] ?? ''),
                        $items
                    )),
                ]));
                if (! str_contains($haystack, $needle)) {
                    continue;
                }
            }

            $totalBase = '0.0000';
            foreach ($items as $item) {
                $totalBase = bcadd($totalBase, (string) ($item['qty_delivered_base'] ?? '0'), 4);
            }

            $row['source_warehouse_code'] = $sourceWh;
            $row['total_qty_base']        = $totalBase;
            $row['primary_item']          = $items[0] ?? null;
            $row['extra_item_count']      = max(0, count($items) - 1);
            $row['batches']               = $allocInfo['batches'];
            $row['locations']             = $allocInfo['locations'];
            $row['total_picked_base']     = $allocInfo['total_picked_base'];
            $row['allocation_count']      = $allocInfo['allocation_count'];
            $filtered[]                   = $row;
        }

        $total      = count($filtered);
        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 0;
        $offset     = ($page - 1) * $perPage;
        $paged      = array_slice($filtered, $offset, $perPage);

        return [
            'items'      => $paged,
            'pagination' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => $totalPages,
                'from'        => $total > 0 ? $offset + 1 : 0,
                'to'          => $total > 0 ? min($total, $offset + count($paged)) : 0,
            ],
            'kpi' => $this->getKpiSummary(),
        ];
    }

    /**
     * Loads DO header, order/base quantities, and eligible stock_balances for picking form.
     *
     * @return array<string, mixed>|null
     */
    public function getProcessFormData(int $doId): ?array
    {
        try {
            $do = $this->doQuery->getById($doId);
        } catch (DomainValidationException $e) {
            if ($e->getHttpStatus() === 404) {
                return null;
            }
            throw $e;
        }

        if ((string) ($do['status'] ?? '') !== 'Siap Kirim') {
            return [
                'already_dispatched' => true,
                'do'                 => $do,
            ];
        }

        $doType   = strtoupper((string) ($do['do_type'] ?? 'REGULER'));
        $sourceWh = $this->resolveSourceWarehouseCode($doType);
        $soId     = (int) ($do['sales_order_id'] ?? 0);
        $lockSoId = $doType === 'REJECT' ? null : $soId;

        $formItems       = [];
        $totalTargetBase = '0.0000';
        $allSufficient   = true;

        foreach ($do['items'] ?? [] as $item) {
            $itemId         = (int) ($item['item_id'] ?? 0);
            $targetBase     = bcadd((string) ($item['qty_delivered_base'] ?? '0'), '0', 4);
            $totalTargetBase = bcadd($totalTargetBase, $targetBase, 4);

            $balFilter = [
                'warehouse_code' => $sourceWh,
                'item_id'        => $itemId,
                'per_page'       => 200,
            ];
            if ($doType === 'REJECT') {
                $balFilter['reject_disposition'] = 'SIAP_JUAL_REJECT';
            } else {
                $balFilter['sales_order_id'] = $soId;
            }

            $balData = $this->stockBalanceQuery->getAvailableBalances($balFilter);
            $details = [];
            foreach ($balData['details'] ?? [] as $det) {
                if ($doType === 'REJECT' && ($det['sales_order_id'] ?? null) !== null) {
                    continue;
                }
                if ($doType !== 'REJECT' && (int) ($det['sales_order_id'] ?? 0) !== $soId) {
                    continue;
                }
                if (bccomp((string) ($det['qty_on_hand'] ?? '0'), '0.0000', 4) <= 0) {
                    continue;
                }
                $details[] = $det;
            }

            // Recompute total available strictly from eligible filtered rows
            $totalAvailable = '0.0000';
            $remaining      = $targetBase;
            $suggested      = [];

            foreach ($details as $det) {
                $avail          = bcadd((string) $det['qty_on_hand'], '0', 4);
                $totalAvailable = bcadd($totalAvailable, $avail, 4);

                if (bccomp($remaining, '0.0000', 4) > 0) {
                    $take      = bccomp($avail, $remaining, 4) >= 0 ? $remaining : $avail;
                    $remaining = bcsub($remaining, $take, 4);
                    $suggested[] = [
                        'balance_id'    => (int) $det['balance_id'],
                        'batch_id'      => (int) $det['batch_id'],
                        'batch_number'  => (string) $det['batch_number'],
                        'location_id'   => (int) $det['location_id'],
                        'location_code' => (string) $det['location_code'],
                        'location_name' => (string) ($det['location_name'] ?? ''),
                        'expired_date'  => (string) ($det['expired_date'] ?? ''),
                        'qty_on_hand'   => $avail,
                        'qty_picked'    => $take,
                    ];
                }
            }

            if ($suggested === [] && $details !== []) {
                $first       = $details[0];
                $suggested[] = [
                    'balance_id'    => (int) $first['balance_id'],
                    'batch_id'      => (int) $first['batch_id'],
                    'batch_number'  => (string) $first['batch_number'],
                    'location_id'   => (int) $first['location_id'],
                    'location_code' => (string) $first['location_code'],
                    'location_name' => (string) ($first['location_name'] ?? ''),
                    'expired_date'  => (string) ($first['expired_date'] ?? ''),
                    'qty_on_hand'   => bcadd((string) $first['qty_on_hand'], '0', 4),
                    'qty_picked'    => $targetBase,
                ];
            }

            $shortage     = bccomp($remaining, '0.0000', 4) > 0 ? $remaining : '0.0000';
            $isSufficient = bccomp($totalAvailable, $targetBase, 4) >= 0;
            if (! $isSufficient) {
                $allSufficient = false;
            }

            $item['eligible_balances']     = $details;
            $item['suggested_allocations'] = $suggested;
            $item['total_available_base']  = $totalAvailable;
            $item['is_sufficient']         = $isSufficient;
            $item['shortage_base']         = $shortage;
            $formItems[]                   = $item;
        }

        $nowWib = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('d/m/Y H:i');

        return [
            'already_dispatched'    => false,
            'do'                    => $do,
            'source_warehouse_code' => $sourceWh,
            'lock_sales_order_id'   => $lockSoId,
            'items'                 => $formItems,
            'total_target_base'     => $totalTargetBase,
            'all_sufficient'        => $allSufficient,
            'default_dispatch_time' => $nowWib,
        ];
    }

    /**
     * Posts Barang Keluar DO inside 1 atomic DB Transaction (UC-19, FR-D2-12, FR-D2-13, VAL-093..VAL-095b).
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $auditContext
     *
     * @return array<string, mixed>
     */
    public function postDispatch(
        int $doId,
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
        $this->idempotency->assertUniqueInAuditLog(
            'D2',
            'DISPATCH',
            $cleanKey,
            'VAL-086',
            D2ValidationHelper::msg('do_duplicate_idem', [], 'Dokumen DO dengan Idempotency-Key ini sudah pernah diposting sebelumnya.')
        );

        $notes = D2ValidationHelper::normalizeOptionalText(
            $payload['notes'] ?? null,
            D2ValidationHelper::MAX_LEDGER_NOTES_LENGTH,
            'notes',
            'do_notes_max',
            'Catatan pengeluaran DO maksimal 255 karakter.'
        );

        $allocationsInput = $payload['allocations'] ?? null;
        if (! is_array($allocationsInput) || $allocationsInput === []) {
            $msg = D2ValidationHelper::msg('do_allocations_required', [], 'Total kuantitas alokasi batch dan lokasi rak harus sama dengan kuantitas Delivery Order dan tidak melebihi saldo rak terkait.');
            throw DomainValidationException::unprocessable(
                'VAL-095b',
                $msg,
                ['allocations' => [$msg]]
            );
        }

        $do = $this->doQuery->getById($doId);
        if ((string) ($do['status'] ?? '') !== 'Siap Kirim') {
            throw DomainValidationException::conflict(
                'VAL-093',
                D2ValidationHelper::msg('do_already_dispatched', [], 'Dokumen DO sudah berstatus Kirim/Diterima dan tidak dapat diposting ulang.')
            );
        }

        $doType        = strtoupper((string) ($do['do_type'] ?? 'REGULER'));
        $doNumber      = (string) ($do['do_number'] ?? '');
        $salesOrderId  = (int) ($do['sales_order_id'] ?? 0);
        $salesReturnId = isset($do['sales_return_id']) && $do['sales_return_id'] !== null
            ? (int) $do['sales_return_id']
            : null;

        if ($doType === 'PENGGANTI' && ($salesReturnId === null || $salesReturnId <= 0)) {
            throw DomainValidationException::unprocessable(
                'VAL-112',
                D2ValidationHelper::msg('do_pengganti_return_req', [], 'DO Pengganti wajib mengacu pada dokumen Retur yang valid.')
            );
        }

        $doItemsById = [];
        foreach ($do['items'] ?? [] as $doi) {
            $doiId               = (int) ($doi['delivery_order_item_id'] ?? $doi['id'] ?? 0);
            $doItemsById[$doiId] = $doi;
        }
        if ($doItemsById === []) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                D2ValidationHelper::msg('do_item_empty', [], 'Dokumen Delivery Order tidak memiliki rincian item.')
            );
        }

        $expectedWhCode = $this->resolveSourceWarehouseCode($doType);
        $expectedWh     = $this->findWarehouseByCode($expectedWhCode);
        $expectedWhId   = (int) $expectedWh['id'];
        $expectedSoLock = $doType === 'REJECT' ? null : $salesOrderId;

        $tz     = new DateTimeZone('Asia/Jakarta');
        $nowWib = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:sP');

        $this->db->transBegin();

        try {
            $this->idempotency->claimInAuditLog(
                'D2',
                'DISPATCH',
                $cleanKey,
                'VAL-086',
                D2ValidationHelper::msg('do_duplicate_idem', [], 'Dokumen DO dengan Idempotency-Key ini sudah pernah diposting sebelumnya.')
            );

            $lockedDo = $this->db->query(
                '/*do-dispatch-lock*/ SELECT id, status FROM delivery_orders WHERE id = ? FOR UPDATE',
                [$doId]
            )->getRowArray();

            if ($lockedDo !== null && (string) ($lockedDo['status'] ?? '') !== 'Siap Kirim') {
                throw DomainValidationException::conflict(
                    'VAL-093',
                    D2ValidationHelper::msg('do_already_dispatched', [], 'Dokumen DO sudah berstatus Kirim/Diterima dan tidak dapat diposting ulang.')
                );
            }

            $existingAlloc = $this->db->query(
                'SELECT id FROM do_dispatch_allocations WHERE delivery_order_id = ? LIMIT 1',
                [$doId]
            )->getRowArray();

            if ($existingAlloc !== null) {
                throw DomainValidationException::conflict(
                    'VAL-093',
                    'Dokumen DO sudah berstatus Kirim/Diterima dan tidak dapat diposting ulang.'
                );
            }

            $pickedSumsByDoi  = [];
            $seenItemLocBatch = [];
            $cumulativeByKey  = [];
            $validatedAllocs  = [];

            foreach (array_values($allocationsInput) as $idx => $entry) {
                if (! is_array($entry)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Format baris alokasi picking tidak valid.');
                }

                $doiId = (int) ($entry['delivery_order_item_id'] ?? 0);
                if (! isset($doItemsById[$doiId])) {
                    throw DomainValidationException::unprocessable(
                        'VAL-095b',
                        "Item DO #{$doiId} tidak terdaftar pada dokumen Delivery Order ini.",
                        ["allocations.{$idx}.delivery_order_item_id" => ['delivery_order_item_id tidak valid.']]
                    );
                }

                $doi          = $doItemsById[$doiId];
                $itemId       = (int) $doi['item_id'];
                $baseUnitCode = (string) ($doi['base_unit_code'] ?? 'PCS');

                $qtyPicked = $this->normalizePositiveQty($entry['qty_picked'] ?? null, "allocations.{$idx}.qty_picked", $baseUnitCode);

                $locId   = (int) ($entry['location_id'] ?? 0);
                $batchId = (int) ($entry['batch_id'] ?? 0);
                if ($locId <= 0 || $batchId <= 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-095b',
                        'Lokasi rak dan Batch/Lot wajib dipilih pada setiap baris picking.',
                        ["allocations.{$idx}" => ['location_id dan batch_id wajib diisi.']]
                    );
                }

                $uniqueKey = "{$doiId}:{$locId}:{$batchId}";
                if (isset($seenItemLocBatch[$uniqueKey])) {
                    throw DomainValidationException::unprocessable(
                        'VAL-095b',
                        'Total kuantitas alokasi batch dan lokasi rak harus sama dengan kuantitas Delivery Order dan tidak melebihi saldo rak terkait.',
                        ["allocations.{$idx}" => ['Kombinasi item, lokasi rak, dan batch tidak boleh duplikat.']]
                    );
                }
                $seenItemLocBatch[$uniqueKey] = true;

                if (array_key_exists('sales_order_id', $entry) && $entry['sales_order_id'] !== null && $entry['sales_order_id'] !== '') {
                    $entrySoId = (int) $entry['sales_order_id'];
                    if ($doType === 'REJECT' || $entrySoId !== $salesOrderId) {
                        throw DomainValidationException::unprocessable(
                            'VAL-095',
                            'Stok WH-FG terkunci untuk SO lain dan tidak dapat digunakan untuk DO ini.'
                        );
                    }
                }

                $locRow = $this->db->query(
                    'SELECT id, warehouse_id, code, is_active FROM warehouse_locations WHERE id = ? LIMIT 1',
                    [$locId]
                )->getRowArray();

                if ($locRow === null || (int) $locRow['warehouse_id'] !== $expectedWhId) {
                    throw DomainValidationException::unprocessable(
                        'VAL-095',
                        "Lokasi rak tidak ditemukan atau bukan milik gudang {$expectedWhCode}."
                    );
                }

                $batchRow = $this->db->query(
                    'SELECT id, batch_number, item_id, reject_disposition, expired_date FROM batches WHERE id = ? LIMIT 1',
                    [$batchId]
                )->getRowArray();

                if ($batchRow === null || (int) $batchRow['item_id'] !== $itemId) {
                    throw DomainValidationException::unprocessable(
                        'VAL-094',
                        'Batch/Lot tidak ditemukan atau bukan milik item pada Delivery Order.'
                    );
                }

                if ($doType === 'REJECT' && (string) ($batchRow['reject_disposition'] ?? '') !== 'SIAP_JUAL_REJECT') {
                    throw DomainValidationException::unprocessable(
                        'VAL-094',
                        'Batch pada WH-DEFECT belum berstatus SIAP_JUAL_REJECT dan tidak dapat dikeluarkan untuk DO-REJ.'
                    );
                }

                // Lock and validate balance on stock_balances (SELECT ... FOR UPDATE)
                $balRow = $this->lockBalanceRow($itemId, $expectedWhId, $locId, $batchId, $expectedSoLock);
                $avail  = $balRow !== null ? bcadd((string) $balRow['qty_on_hand'], '0', 4) : '0.0000';

                $balAccumKey                    = "{$itemId}:{$expectedWhId}:{$locId}:{$batchId}:" . ($expectedSoLock ?? 'null');
                $cumulativeByKey[$balAccumKey] = bcadd($cumulativeByKey[$balAccumKey] ?? '0.0000', $qtyPicked, 4);
                $neededOnBalance                = $cumulativeByKey[$balAccumKey];

                if ($balRow === null || bccomp($avail, $neededOnBalance, 4) < 0) {
                    if ($doType !== 'REJECT' && $this->hasBalanceForDifferentSo($itemId, $expectedWhId, $locId, $batchId, $salesOrderId)) {
                        throw DomainValidationException::unprocessable(
                            'VAL-095',
                            'Stok WH-FG terkunci untuk SO lain dan tidak dapat digunakan untuk DO ini.'
                        );
                    }

                    throw DomainValidationException::unprocessable(
                        'VAL-094',
                        'Kuantitas keluar melebihi saldo tersedia pada gudang sumber.',
                        ["allocations.{$idx}.qty_picked" => ["Saldo tersedia ({$avail}) tidak mencukupi untuk pengeluaran ({$neededOnBalance})."]]
                    );
                }

                $pickedSumsByDoi[$doiId] = bcadd($pickedSumsByDoi[$doiId] ?? '0.0000', $qtyPicked, 4);

                $validatedAllocs[] = [
                    'delivery_order_item_id' => $doiId,
                    'sales_order_item_id'    => (int) $doi['sales_order_item_id'],
                    'item_id'                => $itemId,
                    'warehouse_id'           => $expectedWhId,
                    'warehouse_code'         => $expectedWhCode,
                    'location_id'            => $locId,
                    'location_code'          => (string) $locRow['code'],
                    'batch_id'               => $batchId,
                    'batch_number'           => (string) $batchRow['batch_number'],
                    'sales_order_id'         => $expectedSoLock,
                    'qty_picked'             => $qtyPicked,
                ];
            }

            // Enforce VAL-095b: SUM(qty_picked) === qty_delivered_base for every DO item
            foreach ($doItemsById as $doiId => $doi) {
                $targetBase  = bcadd((string) ($doi['qty_delivered_base'] ?? '0'), '0', 4);
                $pickedTotal = $pickedSumsByDoi[$doiId] ?? '0.0000';

                if (bccomp($pickedTotal, $targetBase, 4) !== 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-095b',
                        'Total kuantitas alokasi batch dan lokasi rak harus sama dengan kuantitas Delivery Order dan tidak melebihi saldo rak terkait.',
                        ["delivery_order_item_id_{$doiId}" => ["Total terpilih ({$pickedTotal}) harus sama dengan target DO ({$targetBase})."]]
                    );
                }
            }

            // 1. Insert do_dispatch_allocations & cut stock via StockMutationService
            $savedAllocations = [];
            foreach ($validatedAllocs as $alloc) {
                $inserted = $this->db->query(
                    <<<'SQL'
                    INSERT INTO do_dispatch_allocations (
                        delivery_order_id, delivery_order_item_id, item_id,
                        warehouse_id, location_id, batch_id, sales_order_id,
                        qty_picked, dispatched_by, dispatched_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    RETURNING id
                    SQL,
                    [
                        $doId,
                        $alloc['delivery_order_item_id'],
                        $alloc['item_id'],
                        $alloc['warehouse_id'],
                        $alloc['location_id'],
                        $alloc['batch_id'],
                        $alloc['sales_order_id'],
                        $alloc['qty_picked'],
                        $actorUserId,
                        $nowWib,
                    ]
                )->getRowArray();

                $ledgerNote = $notes !== null
                    ? mb_substr("Barang Keluar {$doNumber} — {$notes}", 0, D2ValidationHelper::MAX_LEDGER_NOTES_LENGTH)
                    : "Pengiriman {$doNumber} ({$doType})";

                $mutRes = $this->stockMutation->stockOut([
                    'movement_type'    => StockMutationService::MOVEMENT_OUT,
                    'reference_type'   => 'DO_OUT',
                    'reference_id'     => $doId,
                    'reference_number' => $doNumber,
                    'item_id'          => $alloc['item_id'],
                    'warehouse_id'     => $alloc['warehouse_id'],
                    'location_id'      => $alloc['location_id'],
                    'batch_id'         => $alloc['batch_id'],
                    'sales_order_id'   => $alloc['sales_order_id'],
                    'qty'              => $alloc['qty_picked'],
                    'created_by'       => $actorUserId,
                    'notes'            => $ledgerNote,
                ]);

                $alloc['id']          = (int) ($inserted['id'] ?? 0);
                $alloc['ledger_id']   = $mutRes['ledger_id'];
                $alloc['new_balance'] = $mutRes['new_balance'];
                $savedAllocations[]   = $alloc;
            }

            // 2. API-33: Update DO status Siap Kirim -> Kirim (SO & Return sync handled explicitly below)
            $doDispatchRes = $this->doDispatch->markDispatched(
                $doId,
                [
                    'target_status'        => 'Kirim',
                    'actor_id'             => $actorUserId,
                    'dispatched_by'        => $actorUserId,
                    'dispatched_at'        => $nowWib,
                    'skip_downstream_sync' => true,
                ],
                $cleanKey . '-do'
            );

            // 3. API-05: Increase SO qty_delivered, qty_delivered_base & update SO status
            $soProgressItems = [];
            foreach ($do['items'] ?? [] as $doi) {
                // qty_delta sengaja tidak dikirim: satuan DO bisa beda dari satuan SO
                // (mis. DO pengganti PCS, SO DUS), Bridge menurunkan qty_delta dari
                // qty_delta_base memakai faktor konversi SO.
                $soProgressItems[] = [
                    'sales_order_item_id' => (int) $doi['sales_order_item_id'],
                    'qty_delta_base'      => bcadd((string) ($doi['qty_delivered_base'] ?? '0'), '0', 4),
                ];
            }

            $soProgressRes = $this->soProgress->adjustProgress(
                $salesOrderId,
                [
                    'reference_type'   => 'DO_OUT',
                    'reference_id'     => $doId,
                    'reference_number' => $doNumber,
                    'direction'        => 'INCREASE',
                    'sales_return_id'  => $salesReturnId,
                    'actor_id'         => $actorUserId,
                    'items'            => $soProgressItems,
                ],
                $cleanKey . '-so'
            );

            // 4. API-07 (PENGGANTI only): Update qty_replaced(_base) and RET status -> Completed
            $retStateRes = null;
            if ($doType === 'PENGGANTI' && $salesReturnId !== null) {
                $retData          = $this->salesReturnQuery->getById($salesReturnId);
                $retItemsProgress = $this->buildReturnReplacementProgress($retData, $do['items'] ?? []);

                $retStateRes = $this->salesReturnState->updateStatus(
                    $salesReturnId,
                    [
                        'target_status'  => 'Completed',
                        'actor_id'       => $actorUserId,
                        'items_progress' => $retItemsProgress,
                    ],
                    $cleanKey . '-ret'
                );
            }

            // 5. AuditLogService (action = 'DISPATCH')
            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D2',
                'action'          => 'DISPATCH',
                'status'          => 'SUCCESS',
                'entity_type'     => 'delivery_orders',
                'entity_id'       => $doId,
                'entity_label'    => $doNumber,
                'document_number' => $doNumber,
                'user_id'         => $actorUserId,
                'actor_username'  => $auditContext['actor_username'] ?? null,
                'role_code'       => $auditContext['role_code'] ?? null,
                'ip_address'      => $auditContext['ip_address'] ?? null,
                'user_agent'      => $auditContext['user_agent'] ?? null,
                'old_values'      => ['status' => 'Siap Kirim'],
                'new_values'      => [
                    'do_number'      => $doNumber,
                    'do_type'        => $doType,
                    'status'         => $doDispatchRes['new_status'] ?? 'Kirim',
                    'warehouse_code' => $expectedWhCode,
                    'so_status'      => $soProgressRes['new_status'] ?? $soProgressRes['status'] ?? null,
                    'return_status'  => $retStateRes['new_status'] ?? $retStateRes['status'] ?? null,
                    'allocations'    => $savedAllocations,
                ],
                'payload' => [
                    'sales_order_id'  => $salesOrderId,
                    'sales_return_id' => $salesReturnId,
                    'notes'           => $notes,
                    'idempotency_key' => $cleanKey,
                ],
            ]);

            $this->db->transCommit();

            return [
                'id'               => $doId,
                'do_number'        => $doNumber,
                'do_type'          => $doType,
                'warehouse_code'   => $expectedWhCode,
                'status'           => $doDispatchRes['new_status'] ?? 'Kirim',
                'dispatched_at'    => $doDispatchRes['dispatched_at'] ?? $nowWib,
                'so_status'        => $soProgressRes['new_status'] ?? $soProgressRes['status'] ?? null,
                'return_status'    => $retStateRes['new_status'] ?? $retStateRes['status'] ?? null,
                'allocations'      => $savedAllocations,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();

            if ($e instanceof DomainValidationException) {
                throw $e;
            }

            $msgLower = strtolower($e->getMessage());
            if (
                $e instanceof \CodeIgniter\Database\Exceptions\DatabaseException
                || str_contains($msgLower, 'sqlstate')
                || str_contains($msgLower, 'pg_')
                || str_contains($msgLower, 'violates')
                || str_contains($msgLower, 'value too long')
            ) {
                if (function_exists('log_message')) {
                    log_message('error', '[DoDispatchService::postDispatch] {message}', ['message' => $e->getMessage()]);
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
     * Loads detail for dispatched DO (Kirim / Diterima) including do_dispatch_allocations (API-18)
     * and DO_OUT stock_ledger records.
     *
     * @return array<string, mixed>|null
     */
    public function getDispatchDetail(int $doId): ?array
    {
        try {
            $do = $this->doQuery->getById($doId);
        } catch (DomainValidationException $e) {
            if ($e->getHttpStatus() === 404) {
                return null;
            }
            throw $e;
        }

        if ((string) ($do['status'] ?? '') === 'Siap Kirim') {
            return [
                'is_pending' => true,
                'do'         => $do,
            ];
        }

        try {
            $allocations = $this->dispatchTrace->getByDeliveryOrder($doId);
        } catch (DomainValidationException $e) {
            if ($e->getHttpStatus() === 404) {
                $allocations = [];
            } else {
                throw $e;
            }
        }

        $totalPickedBase = '0.0000';
        foreach ($allocations as &$alloc) {
            $totalPickedBase = bcadd($totalPickedBase, (string) ($alloc['qty_picked'] ?? '0'), 4);

            $bal = $this->queryBalanceRow(
                (int) $alloc['item_id'],
                (int) $alloc['warehouse_id'],
                (int) $alloc['location_id'],
                (int) $alloc['batch_id'],
                $alloc['sales_order_id'] !== null ? (int) $alloc['sales_order_id'] : null
            );
            $alloc['remaining_balance'] = $bal !== null
                ? bcadd((string) $bal['qty_on_hand'], '0', 4)
                : '0.0000';
        }
        unset($alloc);

        $ledgerRows = $this->db->query(
            <<<'SQL'
            SELECT sl.id, sl.movement_type, sl.item_id, sl.warehouse_id, sl.location_id,
                   sl.batch_id, sl.sales_order_id, sl.qty_change, sl.reference_number,
                   sl.notes, sl.created_at,
                   w.code AS warehouse_code, wl.code AS location_code,
                   b.batch_number, i.code AS item_code, u.code AS unit_code
            FROM stock_ledger sl
            INNER JOIN warehouses w ON w.id = sl.warehouse_id
            INNER JOIN warehouse_locations wl ON wl.id = sl.location_id
            INNER JOIN batches b ON b.id = sl.batch_id
            INNER JOIN items i ON i.id = sl.item_id
            INNER JOIN units u ON u.id = i.unit_id
            WHERE sl.reference_type = 'DO_OUT'
              AND sl.reference_id = ?
            ORDER BY sl.id ASC
            SQL,
            [$doId]
        )->getResultArray();

        return [
            'is_pending'            => false,
            'do'                    => $do,
            'source_warehouse_code' => $this->resolveSourceWarehouseCode((string) ($do['do_type'] ?? 'REGULER')),
            'allocations'           => $allocations,
            'ledger_rows'           => $ledgerRows,
            'total_picked_base'     => $totalPickedBase,
        ];
    }

    /**
     * @param array<string, mixed>       $retData
     * @param list<array<string, mixed>> $doItems
     *
     * @return list<array<string, mixed>>
     */
    private function buildReturnReplacementProgress(array $retData, array $doItems): array
    {
        $retItems = is_array($retData['items'] ?? null) ? $retData['items'] : [];
        if ($retItems === []) {
            return [];
        }

        $deliveredBySoi  = [];
        $deliveredByItem = [];
        foreach ($doItems as $doi) {
            $soiId  = (int) ($doi['sales_order_item_id'] ?? 0);
            $itemId = (int) ($doi['item_id'] ?? 0);
            $qtyB   = bcadd((string) ($doi['qty_delivered_base'] ?? '0'), '0', 4);
            if ($soiId > 0) {
                $deliveredBySoi[$soiId] = bcadd($deliveredBySoi[$soiId] ?? '0.0000', $qtyB, 4);
            }
            if ($itemId > 0) {
                $deliveredByItem[$itemId] = bcadd($deliveredByItem[$itemId] ?? '0.0000', $qtyB, 4);
            }
        }

        $updates = [];
        foreach ($retItems as $sri) {
            $sriId  = (int) ($sri['sales_return_item_id'] ?? $sri['id'] ?? 0);
            $soiId  = (int) ($sri['sales_order_item_id'] ?? 0);
            $itemId = (int) ($sri['item_id'] ?? 0);

            $deltaBase = $deliveredBySoi[$soiId] ?? ($deliveredByItem[$itemId] ?? '0.0000');
            if (bccomp($deltaBase, '0.0000', 4) <= 0) {
                continue;
            }

            $currentReplBase = bcadd((string) ($sri['qty_replaced_base'] ?? '0'), '0', 4);
            $newReplBase     = bcadd($currentReplBase, $deltaBase, 4);

            $factor = bcadd((string) ($sri['conversion_factor_snapshot'] ?? '1.0000'), '0', 4);
            if (bccomp($factor, '0.0000', 4) <= 0) {
                $factor = '1.0000';
            }
            $newReplUnit = bcdiv($newReplBase, $factor, 4);

            $updates[] = [
                'sales_return_item_id' => $sriId,
                'qty_replaced'         => $newReplUnit,
                'qty_replaced_base'    => $newReplBase,
            ];
        }

        return $updates;
    }

    /**
     * @param list<int> $doIds
     *
     * @return array<int, array{batches: list<string>, locations: list<string>, total_picked_base: string, allocation_count: int}>
     */
    private function loadAllocationsSummaryByDoIds(array $doIds): array
    {
        if ($doIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($doIds), '?'));
        $rows         = $this->db->query(
            <<<SQL
            SELECT dda.delivery_order_id, dda.qty_picked,
                   b.batch_number, wl.code AS location_code
            FROM do_dispatch_allocations dda
            INNER JOIN batches b ON b.id = dda.batch_id
            INNER JOIN warehouse_locations wl ON wl.id = dda.location_id
            WHERE dda.delivery_order_id IN ({$placeholders})
            ORDER BY dda.id ASC
            SQL,
            $doIds
        )->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $doId = (int) $row['delivery_order_id'];
            if (! isset($map[$doId])) {
                $map[$doId] = [
                    'batches'           => [],
                    'locations'         => [],
                    'total_picked_base' => '0.0000',
                    'allocation_count'  => 0,
                ];
            }

            $map[$doId]['batches'][(string) $row['batch_number']]    = true;
            $map[$doId]['locations'][(string) $row['location_code']] = true;
            $map[$doId]['total_picked_base']                         = bcadd(
                $map[$doId]['total_picked_base'],
                (string) $row['qty_picked'],
                4
            );
            $map[$doId]['allocation_count']++;
        }

        foreach ($map as &$entry) {
            $entry['batches']   = array_keys($entry['batches']);
            $entry['locations'] = array_keys($entry['locations']);
        }
        unset($entry);

        return $map;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lockBalanceRow(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId
    ): ?array {
        if ($salesOrderId === null) {
            return $this->db->query(
                'SELECT id, qty_on_hand
                 FROM stock_balances
                 WHERE item_id = ?
                   AND warehouse_id = ?
                   AND location_id = ?
                   AND batch_id = ?
                   AND sales_order_id IS NULL
                 FOR UPDATE',
                [$itemId, $warehouseId, $locationId, $batchId]
            )->getRowArray();
        }

        return $this->db->query(
            'SELECT id, qty_on_hand
             FROM stock_balances
             WHERE item_id = ?
               AND warehouse_id = ?
               AND location_id = ?
               AND batch_id = ?
               AND sales_order_id = ?
             FOR UPDATE',
            [$itemId, $warehouseId, $locationId, $batchId, $salesOrderId]
        )->getRowArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function queryBalanceRow(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId
    ): ?array {
        if ($salesOrderId === null) {
            return $this->db->query(
                'SELECT id, qty_on_hand
                 FROM stock_balances
                 WHERE item_id = ?
                   AND warehouse_id = ?
                   AND location_id = ?
                   AND batch_id = ?
                   AND sales_order_id IS NULL
                 LIMIT 1',
                [$itemId, $warehouseId, $locationId, $batchId]
            )->getRowArray();
        }

        return $this->db->query(
            'SELECT id, qty_on_hand
             FROM stock_balances
             WHERE item_id = ?
               AND warehouse_id = ?
               AND location_id = ?
               AND batch_id = ?
               AND sales_order_id = ?
             LIMIT 1',
            [$itemId, $warehouseId, $locationId, $batchId, $salesOrderId]
        )->getRowArray();
    }

    private function hasBalanceForDifferentSo(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        int $expectedSalesOrderId
    ): bool {
        $row = $this->db->query(
            'SELECT id
             FROM stock_balances
             WHERE item_id = ?
               AND warehouse_id = ?
               AND location_id = ?
               AND batch_id = ?
               AND sales_order_id IS NOT NULL
               AND sales_order_id <> ?
               AND qty_on_hand > 0
             LIMIT 1',
            [$itemId, $warehouseId, $locationId, $batchId, $expectedSalesOrderId]
        )->getRowArray();

        return $row !== null;
    }

    /**
     * @return array<string, mixed>
     */
    private function findWarehouseByCode(string $code): array
    {
        $row = $this->db->query(
            'SELECT id, code, name FROM warehouses WHERE code = ? LIMIT 1',
            [$code]
        )->getRowArray();

        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', "Gudang {$code} tidak ditemukan.");
        }

        return $row;
    }

    private function resolveSourceWarehouseCode(string $doType): string
    {
        return strtoupper(trim($doType)) === 'REJECT' ? 'WH-DEFECT' : 'WH-FG';
    }

    private function normalizePositiveQty(mixed $rawQty, string $fieldName, ?string $unitCode = 'PCS'): string
    {
        $check = D2ValidationHelper::validateQuantity($rawQty, $unitCode);
        if (! $check['valid'] || $check['value'] === null) {
            $msg = D2ValidationHelper::quantityErrorMessage(
                (string) ($check['reason'] ?? 'invalid'),
                $unitCode,
                'qty_positive',
                'Kuantitas harus berupa angka lebih dari 0.'
            );
            throw DomainValidationException::unprocessable('VAL-002', $msg, [$fieldName => [$msg]]);
        }

        return $check['value'];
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
}

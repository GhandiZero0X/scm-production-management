<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D2\InventoryAvailabilityServiceInterface;
use App\Contracts\D2\SpbbQueryServiceInterface;
use App\Contracts\D2\SpbbRequestServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\D2\WhProdConsumptionServiceInterface;
use App\Contracts\D3\WorkOrderQcGateServiceInterface;
use App\Contracts\D4\WoQcInspectionQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\PgWorkOrderRepository;
use App\Modules\D3\Repositories\WorkOrderRepositoryInterface;
use App\Modules\D3\Support\D3ValidationHelper;
use App\Modules\D3\Support\FinancialVisibility;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

class WorkOrderService implements WorkOrderQcGateServiceInterface
{
    private BaseConnection $db;
    private WorkOrderRepositoryInterface $repo;
    private AuditLogServiceInterface $auditLog;
    private ?InventoryAvailabilityServiceInterface $inventoryAvail;
    private ?SpbbRequestServiceInterface $spbbRequest;
    private ?SpbbQueryServiceInterface $spbbQuery;
    private ?StockBalanceQueryServiceInterface $stockBalanceQuery;
    private ?WoQcInspectionQueryServiceInterface $woQcInsp;
    private ?WhProdConsumptionServiceInterface $whProdConsumption;
    private ?IdempotencyGuard $idempotency;

    public function __construct(
        ?WorkOrderRepositoryInterface $repo = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?InventoryAvailabilityServiceInterface $inventoryAvail = null,
        ?SpbbRequestServiceInterface $spbbRequest = null,
        ?SpbbQueryServiceInterface $spbbQuery = null,
        ?StockBalanceQueryServiceInterface $stockBalanceQuery = null,
        ?WoQcInspectionQueryServiceInterface $woQcInsp = null,
        ?WhProdConsumptionServiceInterface $whProdConsumption = null,
        ?IdempotencyGuard $idempotency = null
    ) {
        $this->repo              = $repo ?? new PgWorkOrderRepository();
        $this->db                = $this->repo->connection();
        $this->auditLog          = $auditLog ?? Services::auditLog();
        $this->inventoryAvail    = $inventoryAvail;
        $this->spbbRequest       = $spbbRequest;
        $this->spbbQuery         = $spbbQuery;
        $this->stockBalanceQuery = $stockBalanceQuery;
        $this->woQcInsp          = $woQcInsp;
        $this->whProdConsumption = $whProdConsumption;
        $this->idempotency       = $idempotency;
    }

    /** @return array{rows: list<array<string, mixed>>, kpis: array<string, int>} */
    public function listWorkOrders(array $filters = []): array
    {
        $rows = array_map(fn (array $row): array => $this->enrichWorkOrderRow($row), $this->repo->listWorkOrders($filters));
        $kpis = [
            'total'            => count($rows),
            'pending_material' => 0,
            'in_progress'      => 0,
            'rework'           => 0,
            'completed'        => 0,
        ];

        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? '');
            if ($status === 'Pending Material') {
                $kpis['pending_material']++;
            } elseif ($status === 'In Progress' || $status === 'Released') {
                $kpis['in_progress']++;
            } elseif ($status === 'Rework') {
                $kpis['rework']++;
            } elseif ($status === 'Completed') {
                $kpis['completed']++;
            }
        }

        return ['rows' => $rows, 'kpis' => $kpis];
    }

    /** @return array<string, mixed>|null */
    public function getWorkOrderDetail(int $woId): ?array
    {
        $wo = $this->repo->findWorkOrder($woId);
        if ($wo === null) {
            return null;
        }

        $wo        = $this->enrichWorkOrderRow($wo);
        $siblings  = array_map(fn (array $row): array => $this->enrichWorkOrderRow($row), $this->repo->findProWorkOrders((int) $wo['pro_id']));
        $snapshots = $this->repo->findWoSnapshots($woId);

        $rmItems   = [];
        $qcItems   = [];
        $jasaItems = [];
        foreach ($snapshots as $snap) {
            if (($snap['item_type_snapshot'] ?? '') === 'JASA') {
                $jasaItems[] = $snap;
            } elseif (($snap['item_type_snapshot'] ?? '') === 'QC_CONSUMABLE') {
                $qcItems[] = $snap;
            } else {
                $rmItems[] = $snap;
            }
        }

        $woOrder = ['L1' => 1, 'L2' => 2, 'L3' => 3];
        $curRank = $woOrder[(string) ($wo['wo_type'] ?? '')] ?? 0;
        if ($jasaItems !== [] && $curRank > 1 && $curRank <= 3) {
            $prevMeterEndByItem = [];
            foreach ($siblings as $sib) {
                $sibRank = $woOrder[(string) ($sib['wo_type'] ?? '')] ?? 99;
                if ($sibRank >= $curRank) {
                    continue;
                }
                foreach ($this->repo->findWoSnapshots((int) $sib['id']) as $prevSnap) {
                    if (($prevSnap['item_type_snapshot'] ?? '') === 'JASA' && ($prevSnap['meter_end'] ?? null) !== null) {
                        $prevMeterEndByItem[(int) $prevSnap['item_id']] = $prevSnap['meter_end'];
                    }
                }
            }
            foreach ($jasaItems as &$jItem) {
                $iid = (int) ($jItem['item_id'] ?? 0);
                if (($jItem['meter_start'] ?? null) === null && isset($prevMeterEndByItem[$iid])) {
                    $jItem['suggested_meter_start'] = $prevMeterEndByItem[$iid];
                }
            }
            unset($jItem);
        }

        // Kontrak D2 API-11: filter wo_id, return list polos dokumen.
        $spbbDocs = $this->fetchSpbbDocs($woId);

        // Sisa layak maksimum per item = kebutuhan resep + SPBB Lanjutan yang
        // sudah diposting gudang (qty_issued). Dipakai validasi eksekusi dan form.
        $lanjutanIssued = $this->issuedQtyByItem($spbbDocs, 'LANJUTAN');
        $enrichPhysical = static function (array &$items) use ($lanjutanIssued): void {
            foreach ($items as &$rm) {
                // qty_additional snapshot Perlengkapan QC sudah memuat SPBB
                // Lanjutan yang tersync, sedangkan RM mengandalkan dokumen
                // Posted. Ambil yang lebih besar supaya tidak dobel.
                $extraSnapshot = PpicMasterService::decimal($rm['qty_additional'] ?? '0', 4);
                $extraIssued = $lanjutanIssued[(int) $rm['item_id']] ?? '0.0000';
                $extra = bccomp($extraSnapshot, $extraIssued, 4) >= 0 ? $extraSnapshot : $extraIssued;
                $rm['qty_additional'] = $extra;
                $rm['qty_spbb_lanjutan_issued'] = $extra;
                $rm['qty_allocation'] = bcadd(PpicMasterService::decimal($rm['qty_required'], 4), $extra, 4);
                $rm['max_leftover'] = $rm['qty_allocation'];
                $reserveInitial = PpicMasterService::decimal($rm['qty_reserve'] ?? '0', 4);
                $reserveUsed = PpicMasterService::decimal($rm['qty_reserve_used'] ?? '0', 4);
                $rm['qty_reserve_initial'] = $reserveInitial;
                $rm['qty_reserve_used'] = $reserveUsed;
                $rm['qty_reserve_remaining'] = bccomp($reserveInitial, $reserveUsed, 4) > 0
                    ? bcsub($reserveInitial, $reserveUsed, 4) : '0.0000';
                $consumed = PpicMasterService::decimal($rm['qty_consumed'] ?? '0', 4);
                $allocationRemaining = bcsub($rm['qty_allocation'], $consumed, 4);
                $rm['qty_allocation_remaining'] = bccomp($allocationRemaining, '0.0000', 4) > 0 ? $allocationRemaining : '0.0000';
                $rm['usage_basis_snapshot'] = (string) ($rm['usage_basis_snapshot'] ?? PpicMasterService::USAGE_BASIS_PER_UNIT);
                $rm['usage_basis_label'] = PpicMasterService::usageBasisLabel($rm['usage_basis_snapshot']);
                $rm['qty_standard'] = PpicMasterService::decimal($rm['qty_recipe'] ?? $rm['qty_per_unit_snapshot'] ?? '0', 4);
            }
            unset($rm);
        };
        $enrichPhysical($rmItems);
        $enrichPhysical($qcItems);

        // Saldo WH-PROD hanya untuk item bahan fisik WO ini, bukan semua item.
        $whProdBatches = [];
        try {
            $balSvc  = $this->stockBalanceQuery ?? Services::stockBalanceQuery();
            $itemIds = array_values(array_unique(array_map(
                static fn (array $r): int => (int) $r['item_id'],
                array_filter($rmItems, static fn (array $r): bool => ($r['item_type_snapshot'] ?? '') === 'RM')
            )));
            foreach ($itemIds as $itemId) {
                $balRes = $balSvc->getAvailableBalances([
                    'warehouse_code' => 'WH-PROD',
                    'item_id'        => $itemId,
                    'per_page'       => 200,
                ]);
                foreach (($balRes['details'] ?? []) as $detail) {
                    $whProdBatches[] = $detail;
                }
            }
        } catch (Throwable) {
            $whProdBatches = [];
        }

        // Kontrak D4 API-30: filter array work_order_id, return list polos.
        $qcInspections = [];
        try {
            $inspSvc       = $this->woQcInsp ?? Services::woQcInspectionQuery();
            $qcInspections = $inspSvc->listByWorkOrder(['work_order_id' => $woId]);
        } catch (Throwable) {
            $qcInspections = [];
        }

        $qcInspections = is_array($qcInspections) ? array_values(array_filter($qcInspections, 'is_array')) : [];
        $reworkCount   = 0;
        $maxSequence   = 0;
        foreach ($qcInspections as $inspection) {
            if ((string) ($inspection['result_status'] ?? '') === 'TIDAK_LULUS') {
                $reworkCount++;
            }
            $maxSequence = max($maxSequence, (int) ($inspection['check_sequence'] ?? 0));
        }
        $hasUnpostedSpbbAwal = $this->hasUnpostedSpbbAwal($spbbDocs);

        $shortageItems = [];
        if ((string) ($wo['status'] ?? '') === 'Pending Material' && ($rmItems !== [] || $qcItems !== [])) {
            try {
                $rmCheck = [];
                foreach (array_merge($rmItems, $qcItems) as $rm) {
                    if (in_array(($rm['item_type_snapshot'] ?? ''), ['RM', 'QC_CONSUMABLE'], true)) {
                        $iid = (int) ($rm['item_id'] ?? 0);
                        $req = PpicMasterService::decimal($rm['qty_required'] ?? '0', 4);
                        $rmCheck[$iid] = isset($rmCheck[$iid])
                            ? ['item_id' => $iid, 'qty_required' => bcadd($rmCheck[$iid]['qty_required'], $req, 4)]
                            : ['item_id' => $iid, 'qty_required' => $req];
                    }
                }
                if ($rmCheck !== []) {
                    $avail = ($this->inventoryAvail ?? Services::inventoryAvailability())->checkRmStock(array_values($rmCheck));
                    foreach (($avail['items'] ?? []) as $av) {
                        if (bccomp((string) ($av['shortage_qty'] ?? '0'), '0.0000', 4) > 0) {
                            $shortageItems[] = $av;
                        }
                    }
                }
            } catch (Throwable) {
                $shortageItems = [];
            }
        }

        return [
            'wo'              => $wo,
            'siblings'        => $siblings,
            'rm_items'        => $rmItems,
            'qc_items'        => $qcItems,
            'jasa_items'      => $jasaItems,
            'spbb_documents'  => is_array($spbbDocs) ? $spbbDocs : [],
            'wh_prod_batches' => is_array($whProdBatches) ? $whProdBatches : [],
            'qc_inspections'  => $qcInspections,
            'can_release'     => $this->canReleaseGatekeeper($wo, $siblings),
            'can_execute_sequence' => $this->canReleaseGatekeeper($wo, $siblings),
            'has_unposted_spbb_awal' => $hasUnpostedSpbbAwal,
            'shortage_items'  => $shortageItems,
            'can_execute'     => in_array((string) $wo['status'], ['Released', 'In Progress', 'Rework'], true) && $this->canReleaseGatekeeper($wo, $siblings) && (! $hasUnpostedSpbbAwal || (string) $wo['status'] === 'Rework'),
            'inspection_ready' => $this->isInspectionReady($wo, $siblings),
            'display_status'   => $wo['display_status'] ?? (string) $wo['status'],
            'batch_number'     => $wo['batch_number'] ?? null,
            'reserve_exhausted' => $this->reserveExhausted($rmItems),
            'qc_reserve_exhausted' => $this->qcReserveExhausted($qcItems),
            'can_request_spbb_lanjutan' => (in_array((string) $wo['status'], ['In Progress', 'Rework'], true) && $this->reserveExhausted($rmItems))
                || (in_array((string) $wo['status'], ['In Progress', 'Rework', 'Completed'], true)
                    && (string) ($wo['qc_status'] ?? '') !== 'LULUS'
                    && $this->qcReserveExhausted($qcItems)),
            'qc_inspection_count' => count($qcInspections),
            'rework_count'    => $reworkCount,
            'next_qc_check_sequence' => $maxSequence + 1,
        ];
    }

    /** @return array{released: bool, status: string, message: string} */
    public function releaseWorkOrder(int $woId, array $actor, bool $skipSequenceGate = false): array
    {
        $this->requireProductionActor($actor);
        $this->db->transBegin();
        try {
            $wo = $this->repo->lockWorkOrder($woId);
            if ($wo === null) {
                throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
            }
            if (! in_array((string) ($wo['wo_type'] ?? ''), ['L1', 'L2', 'L3'], true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Work Order hanya L1, L2, dan L3.');
            }
            if (! in_array($wo['status'], ['Draft', 'Pending Material'], true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Hanya Work Order berstatus Draft atau Pending Material yang dapat dirilis.');
            }

            $siblings = $this->repo->findProWorkOrders((int) $wo['pro_id']);
            if (! $skipSequenceGate && ! $this->canReleaseGatekeeper($wo, $siblings)) {
                throw DomainValidationException::unprocessable('VAL-002', 'WO tahap sebelumnya harus Completed dan Lulus QC terlebih dahulu.');
            }

            $now = \App\Libraries\AppClock::dbNowWib();
            $batchNumber = $this->ensureProductionBatch((int) $wo['pro_id'], $now);

            $snapshots = $this->repo->findWoSnapshots($woId);
            // Gabung snapshot item yang sama agar saldo WH-PROD tidak
            // dialokasikan dobel untuk baris duplikat.
            $rmCheck = [];
            $rmSnaps = [];
            foreach ($snapshots as $snap) {
                if (in_array(($snap['item_type_snapshot'] ?? ''), ['RM', 'QC_CONSUMABLE'], true)) {
                    $itemId = (int) $snap['item_id'];
                    $qtyReq = PpicMasterService::decimal($snap['qty_required'], 4);
                    if (isset($rmCheck[$itemId])) {
                        $rmCheck[$itemId]['qty_required'] = bcadd($rmCheck[$itemId]['qty_required'], $qtyReq, 4);
                    } else {
                        $rmCheck[$itemId] = ['item_id' => $itemId, 'qty_required' => $qtyReq];
                    }
                    $rmSnaps[$itemId][] = $snap;
                }
            }
            $rmCheck = array_values($rmCheck);

            if ($rmCheck !== []) {
                // Kunci reservasi WH-PROD per item sebelum membaca saldo dan
                // jatah WO lain. Tanpa ini dua rilis WO berbeda bisa membaca
                // sisa yang sama lalu sama-sama mengambilnya.
                $this->lockWhProdItemsForRelease(array_keys($rmSnaps));

                $availSvc = $this->inventoryAvail ?? Services::inventoryAvailability();
                $avail    = $availSvc->checkRmStock($rmCheck);

                $availItems = $avail['items'] ?? [];
                if ($availItems === []) {
                    $availItems = $rmCheck;
                }

                // Kurangi saldo WH-PROD dengan jatah WO aktif lain yang belum dipotong
                // agar WO baru tidak menganggap stok milik WO lain sebagai sisa bebas.
                $reservedByOthers = $this->reservedWhProdByOtherWos($woId, array_keys($rmSnaps));

                $spbbItems = [];
                foreach ($availItems as $availItem) {
                    $itemId = (int) ($availItem['item_id'] ?? 0);
                    $snaps  = $rmSnaps[$itemId] ?? null;
                    if ($snaps === null) {
                        continue;
                    }
                    // Kontrak D2 API-09: wh_prod_active_qty adalah saldo aktif
                    // WH-PROD, recommended_from_wh_prod bagian kebutuhan yang
                    // ditutup saldo itu, net_spbb_qty sisanya dari WH-RM.
                    $qtyReq       = PpicMasterService::decimal($availItem['qty_required'] ?? '0', 4);
                    $whProdActive = PpicMasterService::decimal($availItem['wh_prod_active_qty'] ?? '0', 4);
                    $rawFrom      = PpicMasterService::decimal(
                        $availItem['recommended_from_wh_prod'] ?? $whProdActive,
                        4
                    );
                    $reservedOther = $reservedByOthers[$itemId] ?? '0.0000';
                    $freeWhProd    = bcsub($whProdActive, $reservedOther, 4);
                    if (bccomp($freeWhProd, '0.0000', 4) < 0) {
                        $freeWhProd = '0.0000';
                    }
                    $fromWhProd = bccomp($rawFrom, $freeWhProd, 4) > 0 ? $freeWhProd : $rawFrom;
                    if (bccomp($fromWhProd, $qtyReq, 4) > 0) {
                        $fromWhProd = $qtyReq;
                    }
                    $nettoSpbb = bcsub($qtyReq, $fromWhProd, 4);
                    if (bccomp($nettoSpbb, '0.0000', 4) < 0) {
                        $nettoSpbb = '0.0000';
                    }

                    $remainingFrom = $fromWhProd;
                    foreach ($snaps as $snap) {
                        $snapReq  = PpicMasterService::decimal($snap['qty_required'], 4);
                        $snapFrom = bccomp($remainingFrom, $snapReq, 4) >= 0 ? $snapReq : $remainingFrom;
                        $this->repo->updateWoSnapshot((int) $snap['id'], [
                            'qty_from_wh_prod' => $snapFrom,
                        ]);
                        $remainingFrom = bcsub($remainingFrom, $snapFrom, 4);
                    }

                    if (bccomp($nettoSpbb, '0.0000', 4) > 0) {
                        $spbbItems[] = [
                            'item_id'                => $itemId,
                            'qty_requested'          => $nettoSpbb,
                            'standard_cost_snapshot' => PpicMasterService::decimal($snaps[0]['standard_cost_snapshot'] ?? '0', 2),
                        ];
                    }
                }

                if ($spbbItems !== []) {
                    $this->repo->updateWorkOrder($woId, [
                        'status'      => 'Released',
                        'released_by' => $this->requireActor($actor),
                        'released_at' => $now,
                        'updated_at'  => $now,
                    ]);
                    ($this->spbbRequest ?? Services::spbbRequest())->createRequest([
                        'spbb_type'     => 'AWAL',
                        'pro_id'        => (int) $wo['pro_id'],
                        'wo_id'         => $woId,
                        'requested_by'  => $this->requireActor($actor),
                        'request_notes' => 'SPBB Awal ' . $wo['wo_number'],
                        'items'         => $spbbItems,
                    ], 'spbb-awal-wo-' . $woId);
                }
            }

            $this->repo->updateWorkOrder($woId, [
                'status'      => 'Released',
                'released_by' => $this->requireActor($actor),
                'released_at' => $now,
                'updated_at'  => $now,
            ]);
            $this->repo->updatePro((int) $wo['pro_id'], ['status' => 'In Progress', 'updated_at' => $now]);
            $this->recordAudit('RELEASE_WO', $woId, (string) $wo['wo_number'], $actor);

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Transaksi rilis WO gagal.');
            }
            $this->db->transCommit();

            return [
                'released'     => true,
                'status'       => 'Released',
                'display_status' => lang('Production.wo.status_released'),
                'batch_number' => $batchNumber,
                'message'      => 'Work Order ' . $wo['wo_number'] . ' berhasil dirilis.',
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $this->asD3Exception($e);
        }
    }

    /**
     * Merilis seluruh WO (L1, L2, dan L3) yang masih Draft / Pending Material sekaligus di awal PRO.
     *
     * @return array{released_count: int, pending_count: int, results: list<array{wo_number: string, released: bool, status: string, message: string}>}
     */
    public function releaseAllForPro(int $proId, array $actor, ?string $idempotencyKey = null): array
    {
        $this->requireProductionActor($actor);
        $cleanKey = null;
        $lockName = null;
        $guard = null;
        if ($idempotencyKey !== null) {
            $guard    = $this->idempotency ?? Services::idempotencyGuard();
            $cleanKey = $guard->requireKey($idempotencyKey);
            // Release per WO memakai transaksi sendiri, jadi klaim key
            // ditahan dengan advisory lock sesi selama seluruh proses.
            $lockName = $guard->claimSessionInAuditLog('D3', 'RELEASE_ALL_WO', $cleanKey);
        }
        try {
            return $this->releaseAllForProInner($proId, $actor, $cleanKey);
        } finally {
            $guard?->releaseSessionClaim($lockName);
        }
    }

    /** @param array<string, mixed> $actor @return array<string, mixed> */
    private function releaseAllForProInner(int $proId, array $actor, ?string $cleanKey): array
    {
        $wos = $this->repo->findProWorkOrders($proId);
        if ($wos === []) {
            throw DomainValidationException::notFound('VAL-004', 'Work Order untuk PRO ini tidak ditemukan.');
        }

        $releasedCount = 0;
        $pendingCount  = 0;
        $results       = [];
        $batchNumber   = '';
        foreach ($wos as $wo) {
            if (! in_array((string) ($wo['status'] ?? ''), ['Draft', 'Pending Material'], true)) {
                continue;
            }
            try {
                $res = $this->releaseWorkOrder((int) $wo['id'], $actor, true);
            } catch (Throwable $e) {
                $pendingCount++;
                $results[] = [
                    'wo_number' => (string) ($wo['wo_number'] ?? ''),
                    'batch_number' => $batchNumber,
                    'released'  => false,
                    'status'    => (string) ($wo['status'] ?? ''),
                    'message'   => $e->getMessage(),
                ];
                continue;
            }
            if ($res['released']) {
                $releasedCount++;
            } else {
                $pendingCount++;
            }
            $batchNumber = (string) ($res['batch_number'] ?? $batchNumber ?? '');
            $results[] = [
                'wo_number' => (string) ($wo['wo_number'] ?? ''),
                'batch_number' => $batchNumber,
                'released'  => $res['released'],
                'status'    => $res['status'],
                'message'   => $res['message'],
            ];
        }

        if ($results === []) {
            throw DomainValidationException::unprocessable('VAL-002', 'Seluruh Work Order pada PRO ini sudah pernah dirilis.');
        }

        if ($cleanKey !== null) {
            // Penanda idempotency API dicatat sekali sesudah seluruh WO
            // diproses, supaya retry dengan key yang sama ditolak dan
            // kegagalan di tengah jalan masih bisa dilanjutkan.
            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D3',
                'action'          => 'RELEASE_ALL_WO',
                'status'          => 'SUCCESS',
                'entity_type'     => 'production_orders',
                'entity_id'       => $proId,
                'entity_label'    => 'PRO #' . $proId,
                'new_values'      => [
                    'released_count' => $releasedCount,
                    'pending_count'  => $pendingCount,
                    'results'        => $results,
                ],
                'payload'         => ['source' => 'api', 'idempotency_key' => $cleanKey],
                'source'          => 'api',
                'user_id'         => $this->requireActor($actor),
                'actor_username'  => (string) ($actor['username'] ?? ''),
                'role_code'       => (string) ($actor['role_code'] ?? 'production'),
                'ip_address'      => (string) ($actor['ip'] ?? '127.0.0.1'),
                'user_agent'      => (string) ($actor['user_agent'] ?? 'cli'),
            ]);
        }

        return [
            'released_count' => $releasedCount,
            'pending_count'  => $pendingCount,
            'failed_count'   => $pendingCount,
            'partial'        => $releasedCount > 0 && $pendingCount > 0,
            'batch_number'   => $batchNumber,
            'results'        => $results,
        ];
    }

    /** @param array<string, mixed> $input */
    public function executeWorkOrder(int $woId, array $input, array $actor, ?string $idempotencyKey = null): array
    {
        $this->requireProductionActor($actor);
        $this->assertNoQcUsageInput($input);
        $cleanKey = null;
        if ($idempotencyKey !== null) {
            $guard    = $this->idempotency ?? Services::idempotencyGuard();
            $cleanKey = $guard->requireKey($idempotencyKey);
        }
        $submitAction = D3ValidationHelper::enum($input['submit_action'] ?? 'complete', 'submit_action', 'Aksi simpan', ['complete', 'save_progress', 'save_operator'], 'complete');
        $financialKeys = FinancialVisibility::financialInputKeys($input);
        if ($financialKeys !== []) {
            throw DomainValidationException::forbidden('VAL-003', 'Production tidak boleh mengisi HPP, harga, biaya, atau margin.', [$financialKeys[0] => ['Production tidak boleh mengisi HPP, harga, biaya, atau margin.']]);
        }
        $isComplete   = $submitAction === 'complete';
        $wasRework    = false;

        $this->db->transBegin();
        try {
            if ($cleanKey !== null) {
                $guard = $this->idempotency ?? Services::idempotencyGuard();
                $guard->claimInAuditLog('D3', 'EXECUTE_WO', $cleanKey);
                $guard->assertUniqueInAuditLog('D3', 'REWORK_WO', $cleanKey);
            }
            $wo = $this->repo->lockWorkOrder($woId);
            if ($wo === null) {
                throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
            }
            if ($submitAction === 'save_operator') {
                // Nama operator boleh diubah Production sebelum WO selesai,
                // walaupun eksekusi terkunci urutan tahap atau SPBB.
                if (! in_array($wo['status'], ['Draft', 'Pending Material', 'Released', 'In Progress', 'Rework'], true)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'WO sudah selesai, nama operator terkunci.', ['operator_name' => ['WO sudah selesai, nama operator terkunci.']]);
                }
                $operatorOnly = is_scalar($input['operator_name'] ?? null) ? trim((string) $input['operator_name']) : '';
                if ($operatorOnly === '') {
                    throw DomainValidationException::unprocessable('VAL-002', 'Nama operator wajib diisi.', ['operator_name' => ['Nama operator wajib diisi.']]);
                }
                if (mb_strlen($operatorOnly) > D3ValidationHelper::MAX_OPERATOR_LENGTH) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Nama operator maksimal 100 karakter.', ['operator_name' => ['Nama operator maksimal 100 karakter.']]);
                }
                $this->repo->updateWorkOrder($woId, [
                    'operator_name' => $operatorOnly,
                    'updated_at'    => \App\Libraries\AppClock::nowWib()->format('Y-m-d H:i:sP'),
                ]);
                $this->recordAudit('UPDATE_WO_OPERATOR', $woId, (string) $wo['wo_number'], $actor, ['operator_name' => (string) ($wo['operator_name'] ?? '')], ['operator_name' => $operatorOnly], $cleanKey);
                if ($this->db->transStatus() === false) {
                    throw new \RuntimeException('Transaksi simpan operator WO gagal.');
                }
                $this->db->transCommit();

                return $this->getWorkOrderDetail($woId) ?? [];
            }
            if (! in_array((string) ($wo['wo_type'] ?? ''), ['L1', 'L2', 'L3'], true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Work Order hanya L1, L2, dan L3.');
            }
            if (! in_array($wo['status'], ['Released', 'In Progress', 'Rework'], true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Work Order hanya bisa dieksekusi pada status Released, In Progress, atau Rework.');
            }
            $siblings = $this->repo->findProWorkOrders((int) $wo['pro_id']);
            if (! $this->canReleaseGatekeeper($wo, $siblings)) {
                throw DomainValidationException::unprocessable('VAL-002', 'WO tahap sebelumnya harus Completed dan Lulus QC terlebih dahulu sebelum tahap ini dieksekusi.');
            }
            $wasRework = $wo['status'] === 'Rework';
            if (! $wasRework && $this->hasUnpostedSpbbAwal($this->fetchSpbbDocs($woId, true))) {
                throw DomainValidationException::unprocessable('VAL-002', 'SPBB Awal belum diposting oleh Gudang (D2). Tunggu Warehouse memposting SPBB di menu Warehouse -> SPBB FEFO sebelum mengeksekusi WO.');
            }

            $outputUomInput = strtoupper(trim((string) ($wo['output_uom'] ?? 'PCS')));
            $qtyOutput = array_key_exists('qty_output', $input) && $input['qty_output'] !== '' && $input['qty_output'] !== null
                ? $this->strictDecimal($input['qty_output'], 'Qty output aktual', 'qty_output', $outputUomInput)
                : PpicMasterService::decimal($wo['qty_output'] ?? '0', 4);
            $operator  = D3ValidationHelper::text($input['operator_name'] ?? ($wo['operator_name'] ?? ''), 'operator_name', 'Nama operator', D3ValidationHelper::MAX_OPERATOR_LENGTH);
            $notes     = D3ValidationHelper::text($input['execution_notes'] ?? '', 'execution_notes', 'Catatan', D3ValidationHelper::MAX_REASON_LENGTH);
            // Alasan selisih Production tidak punya kolom sendiri di
            // work_orders. Nilainya disimpan di execution_notes dan audit.
            // Catatan WO adalah satu-satunya sumber alasan. variance_reason
            // API hanya cadangan bila Catatan kosong, lalu disimpan sebagai Catatan.
            $varianceReason = $notes;
            if ($varianceReason === '') {
                $varianceReason = D3ValidationHelper::text($input['variance_reason'] ?? '', 'variance_reason', 'Catatan selisih', D3ValidationHelper::MAX_REASON_LENGTH);
            }
            $existingNotes = trim((string) ($wo['execution_notes'] ?? ''));
            if ($varianceReason === '' && $existingNotes !== '') {
                $varianceReason = $existingNotes;
            }
            foreach (['qty_good', 'qty_reject', 'qty_rework', 'hpp', 'standard_cost', 'price', 'margin', 'qc', 'qc_items', 'qc_consumables', 'consumables'] as $forbiddenField) {
                if (array_key_exists($forbiddenField, $input)) {
                    throw DomainValidationException::forbidden('VAL-003', 'Production hanya mencatat hasil jadi. Qty bagus, reject, rework, Perlengkapan QC, HPP, dan harga tidak diisi Production.', [$forbiddenField => ['Production hanya mencatat hasil jadi. Field ini tidak diisi Production.']]);
                }
            }

            if (bccomp($qtyOutput, '0.0000', 4) < 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Hasil produksi tidak boleh negatif.', ['qty_output' => ['Hasil produksi tidak boleh negatif.']]);
            }
            $qtyTargetDec = PpicMasterService::decimal($wo['qty_target'] ?? '0', 4);
            if (bccomp($qtyTargetDec, '0.0000', 4) > 0) {
                $maxOutput = bcmul($qtyTargetDec, '2', 4);
                if (bccomp($qtyOutput, $maxOutput, 4) > 0) {
                    $uomLabel = strtolower((string) ($wo['output_uom'] ?? 'pcs'));
                    throw DomainValidationException::unprocessable(
                        'VAL-002',
                        'Hasil produksi terlalu besar dari target (' . rtrim(rtrim($qtyTargetDec, '0'), '.') . ' ' . $uomLabel . '). Maksimal ' . rtrim(rtrim($maxOutput, '0'), '.') . ' ' . $uomLabel . '.',
                        ['qty_output' => ['Hasil produksi terlalu besar dari target. Maksimal ' . rtrim(rtrim($maxOutput, '0'), '.') . ' ' . $uomLabel . '.']]
                    );
                }
            }
            if ($isComplete && bccomp($qtyOutput, '0.0000', 4) <= 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty output aktual harus lebih dari 0 untuk menyelesaikan WO.', ['qty_output' => ['Qty output aktual harus lebih dari 0 untuk menyelesaikan WO.']]);
            }
            $proQtyTarget = isset($wo['pro_qty_target']) && $wo['pro_qty_target'] !== null
                ? PpicMasterService::decimal($wo['pro_qty_target'], 4) : null;
            $differsFromWoTarget = bccomp($qtyOutput, PpicMasterService::decimal($wo['qty_target'] ?? '0', 4), 4) !== 0;
            $differsFromProTarget = (string) ($wo['wo_type'] ?? '') === 'L3' && $proQtyTarget !== null
                && bccomp($qtyOutput, $proQtyTarget, 4) !== 0;
            if ($isComplete && ($differsFromWoTarget || $differsFromProTarget) && $varianceReason === '') {
                throw DomainValidationException::unprocessable('VAL-002', 'Catatan wajib diisi sebagai alasan selisih hasil jadi dari target.', ['execution_notes' => ['Catatan wajib diisi bila hasil jadi tidak sama dengan target WO atau target PRO pada L3.']]);
            }

            $tz        = \App\Libraries\AppClock::timezone();
            $nowDt     = \App\Libraries\AppClock::nowWib();
            $startedDt = $this->parseExecutionTime($input['started_at'] ?? null, 'Waktu mulai', $tz, 'started_at');
            $compDt    = $this->parseExecutionTime($input['completed_at'] ?? null, 'Waktu selesai', $tz, 'completed_at');
            foreach (['started_at' => ['Waktu mulai', $startedDt], 'completed_at' => ['Waktu selesai', $compDt]] as $timeField => [$label, $dt]) {
                if ($dt !== null && $dt > $nowDt) {
                    throw DomainValidationException::unprocessable('VAL-002', $label . ' tidak boleh di masa depan.', [$timeField => [$label . ' tidak boleh di masa depan.']]);
                }
            }
            $existingStarted = ! empty($wo['started_at'])
                ? \App\Libraries\AppClock::parseWib((string) $wo['started_at'])
                : null;
            $effectiveStarted = $existingStarted ?? $startedDt ?? $nowDt;
            if ($startedDt !== null && $existingStarted !== null && $startedDt < $existingStarted) {
                // Histori mulai pertama tidak ditimpa mundur.
                $effectiveStarted = $existingStarted;
            } elseif ($startedDt !== null && $existingStarted === null) {
                $effectiveStarted = $startedDt;
            }
            if ($compDt !== null && $compDt < $effectiveStarted) {
                throw DomainValidationException::unprocessable('VAL-002', 'Waktu selesai tidak boleh lebih awal dari waktu mulai.', ['completed_at' => ['Waktu selesai tidak boleh lebih awal dari waktu mulai.']]);
            }

            $snapshots   = $this->repo->findWoSnapshots($woId);
            foreach (['rm', 'jasa'] as $group) {
                if (isset($input[$group]) && ! is_array($input[$group])) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Data ' . $group . ' tidak valid.', [$group => ['Data ' . $group . ' tidak valid.']]);
                }
            }
            $rmInput     = is_array($input['rm'] ?? null) ? $input['rm'] : [];
            $jasaInput   = is_array($input['jasa'] ?? null) ? $input['jasa'] : [];
            $knownSnapshotIds = array_map(static fn (array $snap): int => (int) $snap['id'], $snapshots);
            $knownItemIds = array_map(static fn (array $snap): int => (int) $snap['item_id'], $snapshots);
            foreach (['rm' => $rmInput, 'jasa' => $jasaInput] as $group => $rows) {
                if (count($rows) > 200) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Jumlah baris ' . $group . ' terlalu banyak.', [$group => ['Jumlah baris ' . $group . ' terlalu banyak.']]);
                }
                foreach ($rows as $key => $row) {
                    if (! is_array($row)) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Data ' . $group . ' tidak valid.', [$group . '[' . $key . ']' => ['Data ' . $group . ' tidak valid.']]);
                    }
                    $bySnapshot = is_numeric($key) && in_array((int) $key, $knownSnapshotIds, true);
                    $byItem = isset($row['item_id']) && is_numeric($row['item_id']) && in_array((int) $row['item_id'], $knownItemIds, true);
                    if (! $bySnapshot && ! $byItem) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Baris ' . $group . ' tidak dikenal untuk WO ini.', [$group . '[' . $key . ']' => ['Baris ' . $group . ' tidak dikenal untuk WO ini.']]);
                    }
                }
            }
            $hppMaterial = '0.00';
            $hppOverhead = '0.00';
            $oldValues   = [
                'status'     => (string) $wo['status'],
                'qc_status'  => (string) ($wo['qc_status'] ?? ''),
                'qty_output' => PpicMasterService::decimal($wo['qty_output'] ?? '0', 4),
                'snapshots'  => [],
            ];
            $newValues = ['snapshots' => []];

            // SPBB Lanjutan yang sudah diposting menambah bahan yang diterima
            // WO, jadi sisa akhir boleh melebihi kebutuhan resep sebesar itu.
            $lanjutanIssued = $this->issuedQtyByItem($this->fetchSpbbDocs($woId, true), 'LANJUTAN');
            $lanjutanUsed   = [];

            foreach ($snapshots as $snap) {
                $snapId  = (int) $snap['id'];
                $itemId  = (int) $snap['item_id'];
                $type    = (string) ($snap['item_type_snapshot'] ?? '');
                $stdCost = PpicMasterService::decimal($snap['standard_cost_snapshot'], 2);
                $oldValues['snapshots'][] = [
                    'snapshot_id'  => $snapId,
                    'item_id'      => $itemId,
                    'qty_leftover' => PpicMasterService::decimal($snap['qty_leftover'] ?? '0', 4),
                    'qty_consumed' => PpicMasterService::decimal($snap['qty_consumed'] ?? '0', 4),
                    'meter_start'  => $snap['meter_start'] ?? null,
                    'meter_end'    => $snap['meter_end'] ?? null,
                ];

                if ($type === 'JASA') {
                    // Kunci baris yang benar-benar dikirim dipakai sebagai
                    // kunci error, supaya pesan menunjuk baris itu juga
                    // saat API mengirim list per item_id.
                    [$rowIn, $rowKey] = $this->snapshotRowInput($jasaInput, $snapId, $itemId);
                    $meterStartField = 'jasa[' . $rowKey . '][meter_start]';
                    $meterEndField   = 'jasa[' . $rowKey . '][meter_end]';
                    $prevStart = isset($snap['meter_start']) && $snap['meter_start'] !== null
                        ? PpicMasterService::decimal($snap['meter_start'], 4) : null;
                    $prevEnd = isset($snap['meter_end']) && $snap['meter_end'] !== null
                        ? PpicMasterService::decimal($snap['meter_end'], 4) : null;
                    $prevConsumed = PpicMasterService::decimal($snap['qty_consumed'] ?? '0', 4);

                    $rawStart   = is_scalar($rowIn['meter_start'] ?? null) ? trim((string) $rowIn['meter_start']) : '';
                    $rawEnd     = is_scalar($rowIn['meter_end'] ?? null) ? trim((string) $rowIn['meter_end']) : '';
                    $meterStart = $rawStart !== '' ? $this->strictDecimal($rawStart, 'Meter awal utilitas', $meterStartField) : null;
                    $meterEnd   = $rawEnd !== '' ? $this->strictDecimal($rawEnd, 'Meter akhir utilitas', $meterEndField) : null;

                    if ($meterStart === null && $meterEnd !== null) {
                        // Meter awal otomatis dari akhir pemakaian sebelumnya
                        // (WO ini saat rework, atau tahap sebelumnya).
                        $meterStart = $prevEnd;
                        if ($meterStart === null) {
                            $prevRow = $this->db->query(
                                "SELECT wbs.meter_end FROM wo_bom_snapshots wbs INNER JOIN work_orders pwo ON pwo.id = wbs.work_order_id WHERE pwo.pro_id = ? AND pwo.id <> ? AND wbs.item_id = ? AND wbs.item_type_snapshot = 'JASA' AND wbs.meter_end IS NOT NULL ORDER BY CASE pwo.wo_type WHEN 'L1' THEN 1 WHEN 'L2' THEN 2 ELSE 3 END DESC LIMIT 1",
                                [(int) $wo['pro_id'], $woId, $itemId]
                            )->getRowArray();
                            $meterStart = isset($prevRow['meter_end']) && $prevRow['meter_end'] !== null
                                ? PpicMasterService::decimal($prevRow['meter_end'], 4) : null;
                        }
                        if ($meterStart === null) {
                            throw DomainValidationException::unprocessable('VAL-002', 'Meter awal dan meter akhir utilitas harus diisi berpasangan.', [$meterStartField => ['Meter awal utilitas wajib diisi berpasangan dengan meter akhir.']]);
                        }
                    }
                    if ($meterStart !== null && $meterEnd === null) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Meter awal dan meter akhir utilitas harus diisi berpasangan.', [$meterEndField => ['Meter akhir utilitas wajib diisi berpasangan dengan meter awal.']]);
                    }
                    if ($meterStart !== null && bccomp($meterStart, '0.0000', 4) < 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Meter awal utilitas tidak boleh negatif.', [$meterStartField => ['Meter awal utilitas tidak boleh negatif.']]);
                    }
                    if ($meterEnd !== null && bccomp($meterEnd, '0.0000', 4) < 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Meter akhir utilitas tidak boleh negatif.', [$meterEndField => ['Meter akhir utilitas tidak boleh negatif.']]);
                    }
                    if ($meterStart !== null && $meterEnd !== null && bccomp($meterEnd, $meterStart, 4) < 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Meter akhir utilitas harus >= meter awal.', [$meterEndField => ['Meter akhir utilitas harus >= meter awal.']]);
                    }

                    if ($meterStart === null || $meterEnd === null) {
                        if ($isComplete && ($prevStart === null || $prevEnd === null)) {
                            throw DomainValidationException::unprocessable('VAL-002', 'Meter awal dan meter akhir utilitas wajib diisi saat menyelesaikan WO.', [($meterStart === null ? $meterStartField : $meterEndField) => ['Meter awal dan meter akhir utilitas wajib diisi saat menyelesaikan WO.']]);
                        }
                        // Tanpa bacaan baru, pemakaian sebelumnya dipertahankan.
                        $qtyConsumed = $prevConsumed;
                        $meterStart  = $prevStart;
                        $meterEnd    = $prevEnd;
                    } elseif ($wasRework && $prevStart !== null && $prevEnd !== null
                        && bccomp($meterStart, $prevStart, 4) === 0 && bccomp($meterEnd, $prevEnd, 4) === 0) {
                        // Form terisi bacaan lama dan tidak diubah: belum ada
                        // pemakaian perbaikan baru, jangan dihitung dobel.
                        $qtyConsumed = $prevConsumed;
                    } elseif ($wasRework && $prevEnd !== null) {
                        if (bccomp($meterEnd, $prevEnd, 4) < 0) {
                            throw DomainValidationException::unprocessable('VAL-002', 'Meter akhir perbaikan tidak boleh lebih kecil dari meter akhir pemakaian sebelumnya.', [$meterEndField => ['Meter akhir perbaikan tidak boleh lebih kecil dari meter akhir pemakaian sebelumnya.']]);
                        }
                        // Pola kontinu wajar diterima: awal boleh sama dengan
                        // awal lama atau di bawah akhir lama selama akhir baru
                        // melewati akhir lama. Tambahan hanya selisih sesudah
                        // akhir lama, jadi tidak dobel.
                        $additional = bccomp($meterStart, $prevEnd, 4) >= 0
                            ? bcsub($meterEnd, $meterStart, 4)
                            : bcsub($meterEnd, $prevEnd, 4);
                        $qtyConsumed = bcadd($prevConsumed, $additional, 4);
                        $meterStart  = $prevStart ?? $meterStart;
                    } else {
                        $qtyConsumed = bcsub($meterEnd, $meterStart, 4);
                    }
                    $jasaStandard = PpicMasterService::decimal($snap['qty_required'] ?? '0', 4);
                    $jasaReason   = $this->snapshotVarianceReason($rowIn, $snap, 'jasa[' . $rowKey . '][variance_reason]');
                    $this->assertSnapshotVarianceReason($snap, 'jasa', 'utilitas', $jasaStandard, $qtyConsumed, $jasaReason, $isComplete, $rowKey);
                    $subtotal    = bcmul($qtyConsumed, $stdCost, 2);
                    $hppOverhead = bcadd($hppOverhead, $subtotal, 2);

                    $jasaUpdate = [
                        'meter_start'   => $meterStart,
                        'meter_end'     => $meterEnd,
                        'qty_consumed'  => $qtyConsumed,
                        'subtotal_cost' => $subtotal,
                    ];
                    if (array_key_exists('variance_reason', $rowIn) && $this->db->fieldExists('variance_reason', 'wo_bom_snapshots')) {
                        $jasaUpdate['variance_reason'] = $jasaReason !== '' ? $jasaReason : null;
                    }
                    $this->repo->updateWoSnapshot($snapId, $jasaUpdate);
                    $newValues['snapshots'][] = [
                        'snapshot_id' => $snapId, 'item_id' => $itemId,
                        'qty_consumed' => $qtyConsumed,
                        'meter_start' => $meterStart, 'meter_end' => $meterEnd,
                    ];
                } elseif ($type === 'QC_CONSUMABLE') {
                    if (isset($rmInput[$snapId]) || isset($jasaInput[$snapId])) {
                        $qcGroup = isset($rmInput[$snapId]) ? 'rm' : 'jasa';
                        throw DomainValidationException::forbidden('VAL-003', 'Production tidak mengisi Perlengkapan QC. Qty terpakai nyata hanya diisi QC Inspector saat inspeksi.', [$qcGroup . '[' . $snapId . ']' => ['Production tidak mengisi Perlengkapan QC.']]);
                    }
                    // Perlengkapan QC hanya dicatat QC Inspector saat inspeksi.
                    // Eksekusi Production tidak mengubah snapshot ini, tetapi
                    // biaya terpakai yang sudah tercatat tetap masuk material WO.
                    $qtyConsumed = PpicMasterService::decimal($snap['qty_consumed'] ?? '0', 4);
                    $subtotal = bcmul($qtyConsumed, $stdCost, 2);
                    $hppMaterial = bcadd($hppMaterial, $subtotal, 2);
                    $newValues['snapshots'][] = [
                        'snapshot_id' => $snapId, 'item_id' => $itemId,
                        'qty_leftover' => PpicMasterService::decimal($snap['qty_leftover'] ?? '0', 4),
                        'qty_consumed' => $qtyConsumed,
                        'qty_reserve_used' => PpicMasterService::decimal($snap['qty_reserve_used'] ?? '0', 4),
                    ];
                } else {
                    [$rowIn, $rowKey] = $this->snapshotRowInput($rmInput, $snapId, $itemId);
                    $consumedField = 'rm[' . $rowKey . '][qty_consumed]';
                    $leftoverField = 'rm[' . $rowKey . '][qty_leftover]';
                    $hasConsumedInput = array_key_exists('qty_consumed', $rowIn)
                        && $rowIn['qty_consumed'] !== '' && $rowIn['qty_consumed'] !== null;
                    $hasLeftoverInput = array_key_exists('qty_leftover', $rowIn)
                        && $rowIn['qty_leftover'] !== '' && $rowIn['qty_leftover'] !== null;
                    if ($isComplete && ! $hasConsumedInput && ! $hasLeftoverInput) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Jumlah bahan terpakai ' . ($snap['item_code'] ?? '') . ' wajib diisi saat menyelesaikan WO, termasuk 0 bila tidak terpakai.', [$consumedField => ['Jumlah bahan terpakai wajib diisi saat menyelesaikan WO, termasuk 0 bila tidak terpakai.']]);
                    }
                    $qtyReq = PpicMasterService::decimal($snap['qty_required'], 4);
                    // Bahan tambahan lanjutan dialokasikan ke snapshot item ini
                    // satu kali saja bila ada baris duplikat.
                    $extra = '0.0000';
                    if (! isset($lanjutanUsed[$itemId])) {
                        $extraIssued = $lanjutanIssued[$itemId] ?? '0.0000';
                        $extraSnapshot = PpicMasterService::decimal($snap['qty_additional'] ?? '0', 4);
                        $extra = bccomp($extraSnapshot, $extraIssued, 4) >= 0 ? $extraSnapshot : $extraIssued;
                        $lanjutanUsed[$itemId] = true;
                    }
                    $maxLeftover = bcadd($qtyReq, $extra, 4);
                    $qtyRecipe = PpicMasterService::decimal($snap['qty_recipe'] ?? $qtyReq, 4);
                    $qtyReserve = PpicMasterService::decimal($snap['qty_reserve'] ?? '0', 4);
                    if ($hasConsumedInput) {
                        $qtyConsumed = $this->strictDecimal($rowIn['qty_consumed'], 'Jumlah bahan terpakai', $consumedField, (string) ($snap['unit_code'] ?? ''));
                        if (bccomp($qtyConsumed, '0.0000', 4) < 0) {
                            throw DomainValidationException::unprocessable('VAL-002', 'Jumlah bahan terpakai tidak boleh negatif.', [$consumedField => ['Jumlah bahan terpakai tidak boleh negatif.']]);
                        }
                        if (bccomp($qtyConsumed, $maxLeftover, 4) > 0) {
                            $maxLabel = rtrim(rtrim($maxLeftover, '0'), '.');
                            throw DomainValidationException::unprocessable('VAL-002', trim(($snap['item_code'] ?? '') . ' Maks. ' . $maxLabel . ' ' . ($snap['unit_code'] ?? '')) . '.', [$consumedField => ['Maks. ' . $maxLabel . ' ' . ($snap['unit_code'] ?? '') . '.']]);
                        }
                        $qtyLeftover = bcsub($maxLeftover, $qtyConsumed, 4);
                        $reserveUsedRaw = bcsub($qtyConsumed, $qtyRecipe, 4);
                        $qtyReserveUsed = bccomp($reserveUsedRaw, '0.0000', 4) < 0
                            ? '0.0000'
                            : (bccomp($reserveUsedRaw, $qtyReserve, 4) > 0 ? $qtyReserve : $reserveUsedRaw);
                    } elseif ($hasLeftoverInput) {
                        $qtyLeftover = $this->strictDecimal($rowIn['qty_leftover'], 'Qty sisa bahan layak pakai', $leftoverField, (string) ($snap['unit_code'] ?? ''));
                        if (bccomp($qtyLeftover, '0.0000', 4) < 0) {
                            throw DomainValidationException::unprocessable('VAL-002', 'Qty sisa bahan layak pakai tidak boleh negatif.', [$leftoverField => ['Qty sisa bahan layak pakai tidak boleh negatif.']]);
                        }
                        if (bccomp($qtyLeftover, $maxLeftover, 4) > 0) {
                            throw DomainValidationException::unprocessable('VAL-002', 'Qty sisa bahan (' . ($snap['item_code'] ?? '') . ') tidak boleh melebihi kebutuhan ditambah SPBB Lanjutan yang sudah diposting (' . $maxLeftover . ').', [$leftoverField => ['Qty sisa bahan tidak boleh melebihi ' . $maxLeftover . '.']]);
                        }
                        $qtyConsumed = bcsub($maxLeftover, $qtyLeftover, 4);
                        $reserveUsedRaw = bcsub($qtyConsumed, $qtyRecipe, 4);
                        $qtyReserveUsed = bccomp($reserveUsedRaw, '0.0000', 4) < 0
                            ? '0.0000'
                            : (bccomp($reserveUsedRaw, $qtyReserve, 4) > 0 ? $qtyReserve : $reserveUsedRaw);
                    } else {
                        // Simpan progres tanpa input bahan: pertahankan pemakaian dan
                        // cadangan sebelumnya, jangan anggap semua terpakai.
                        $qtyConsumed = PpicMasterService::decimal($snap['qty_consumed'] ?? '0', 4);
                        $qtyLeftover = PpicMasterService::decimal($snap['qty_leftover'] ?? '0', 4);
                        $qtyLeftover = bccomp($qtyConsumed, '0.0000', 4) > 0 || bccomp($qtyLeftover, '0.0000', 4) > 0
                            ? $qtyLeftover : $maxLeftover;
                        $qtyReserveUsed = PpicMasterService::decimal($snap['qty_reserve_used'] ?? '0', 4);
                    }
                    $qtyPosted = PpicMasterService::decimal($snap['qty_consumed_posted'] ?? '0', 4);
                    if (bccomp($qtyConsumed, $qtyPosted, 4) < 0) {
                        throw DomainValidationException::unprocessable(
                            'VAL-002',
                            'Jumlah bahan terpakai (' . ($snap['item_code'] ?? '') . ') tidak boleh lebih kecil dari jumlah yang sudah dipotong dari WH-PROD (' . $qtyPosted . ').',
                            [$consumedField => ['Jumlah bahan terpakai tidak boleh lebih kecil dari ' . $qtyPosted . ' yang sudah dipotong dari WH-PROD.']]
                        );
                    }
                    $rmReason = $this->snapshotVarianceReason($rowIn, $snap, 'rm[' . $rowKey . '][variance_reason]');
                    $this->assertSnapshotVarianceReason($snap, 'rm', 'bahan', $qtyRecipe, $qtyConsumed, $rmReason, $isComplete, $rowKey);
                    $subtotal    = bcmul($qtyConsumed, $stdCost, 2);
                    $hppMaterial = bcadd($hppMaterial, $subtotal, 2);
                    $rmUpdate = [
                        'qty_leftover'     => $qtyLeftover,
                        'qty_consumed'     => $qtyConsumed,
                        'qty_reserve_used' => $qtyReserveUsed,
                        'subtotal_cost'    => $subtotal,
                    ];
                    if (array_key_exists('variance_reason', $rowIn) && $this->db->fieldExists('variance_reason', 'wo_bom_snapshots')) {
                        $rmUpdate['variance_reason'] = $rmReason !== '' ? $rmReason : null;
                    }
                    $this->repo->updateWoSnapshot($snapId, $rmUpdate);
                    $newValues['snapshots'][] = [
                        'snapshot_id' => $snapId, 'item_id' => $itemId,
                        'qty_leftover' => $qtyLeftover, 'qty_consumed' => $qtyConsumed,
                        'qty_reserve_used' => $qtyReserveUsed,
                        'qty_reserve_remaining' => bcsub($qtyReserve, $qtyReserveUsed, 4),
                        'qty_spbb_lanjutan_issued' => $extra,
                    ];
                }
            }

            // Tarif overhead preset tidak dipakai. Overhead hanya dari meter JASA.

            $newStatus = $isComplete ? 'Completed' : ($wasRework ? 'Rework' : 'In Progress');
            $now       = $nowDt->format('Y-m-d H:i:sP');

            $actorFullName = trim((string) ($actor['full_name'] ?? $actor['name'] ?? ''));
            $actorUsername = trim((string) ($actor['username'] ?? ''));
            $existingOperator = trim((string) ($wo['operator_name'] ?? ''));
            if ($operator === '' || ($actorFullName !== '' && $actorUsername !== '' && strcasecmp($operator, $actorUsername) === 0)) {
                $operator = $actorFullName !== '' ? $actorFullName : $operator;
            }
            if ($existingOperator !== '' && $actorFullName !== '' && $actorUsername !== '' && strcasecmp($existingOperator, $actorUsername) === 0) {
                $existingOperator = $actorFullName;
            }

            $updateWo = [
                'status'                => $newStatus,
                'qty_output'            => $qtyOutput,
                'operator_name'         => $operator !== '' ? $operator : ($existingOperator !== '' ? $existingOperator : ($actorFullName !== '' ? $actorFullName : ($actorUsername !== '' ? $actorUsername : null))),
                'execution_notes'       => $varianceReason !== '' ? $varianceReason : $wo['execution_notes'],
                'hpp_material_snapshot' => $hppMaterial,
                'hpp_overhead_snapshot' => $hppOverhead,
                'hpp_level_total'       => bcadd($hppMaterial, $hppOverhead, 2),
                'started_at'            => $effectiveStarted->format('Y-m-d H:i:sP'),
                'updated_at'            => $now,
            ];
            if ($isComplete) {
                $prevCompleted = ! empty($wo['completed_at'])
                    ? \App\Libraries\AppClock::parseWib((string) $wo['completed_at'])
                    : null;
                // Selesai perbaikan tidak memakai waktu selesai percobaan lama.
                $updateWo['completed_at'] = ($compDt !== null && ($prevCompleted === null || $compDt > $prevCompleted || ! $wasRework))
                    ? $compDt->format('Y-m-d H:i:sP')
                    : $now;
                $updateWo['qc_status'] = 'PENDING';
            }

            $this->repo->updateWorkOrder($woId, $updateWo);
            $this->repo->recalculateProHpp((int) $wo['pro_id']);

            if ($isComplete) {
                $this->postWhProdConsumption($wo, (int) ($actor['id'] ?? 0));
            }

            $newValues['status']     = $newStatus;
            $newValues['qty_output'] = $qtyOutput;
            $newValues['variance_qty'] = bcsub($qtyOutput, PpicMasterService::decimal($wo['qty_target'] ?? '0', 4), 4);
            $newValues['variance_reason'] = $varianceReason !== '' ? $varianceReason : null;
            $newValues['is_rework']  = $wasRework;
            $this->recordAudit(
                $wasRework ? 'REWORK_WO' : 'EXECUTE_WO',
                $woId,
                (string) $wo['wo_number'],
                $actor,
                $oldValues,
                $newValues,
                $cleanKey
            );

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Transaksi eksekusi WO gagal.');
            }
            $this->db->transCommit();

            return $this->getWorkOrderDetail($woId) ?? [];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $this->asD3Exception($e);
        }
    }

    /**
     * API-22: gate QC WO L1/L2/L3. Hasil QC berlaku untuk seluruh batch:
     * LULUS berarti semua hasil jadi lanjut ke tahap berikut dan konsumsi
     * neto WH-PROD diposting (API-12) dalam transaksi yang sama.
     * TIDAK_LULUS berarti semua hasil jadi dikerjakan ulang (Rework).
     * Tidak ada pembagian qty bagus, reject, atau rework per WO.
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function updateQcStatus(int $woId, array $payload, ?string $idempotencyKey = null): array
    {
        $qcStatus         = strtoupper(trim((string) ($payload['qc_status'] ?? '')));
        $notes            = trim((string) ($payload['notes'] ?? ''));
        $inspectionNumber = trim((string) ($payload['inspection_number'] ?? ''));
        $inspectionId     = isset($payload['wo_qc_inspection_id']) ? (int) $payload['wo_qc_inspection_id'] : null;
        $checkSequence    = (int) ($payload['check_sequence'] ?? 1);
        $inspectorId      = (int) ($payload['inspector_id'] ?? 0);

        if (! in_array($qcStatus, ['LULUS', 'TIDAK_LULUS'], true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'qc_status harus LULUS atau TIDAK_LULUS.');
        }
        if ($qcStatus === 'TIDAK_LULUS' && $notes === '') {
            throw DomainValidationException::unprocessable('VAL-137', 'Catatan temuan QC wajib diisi apabila qc_status = TIDAK_LULUS.', ['notes' => ['Catatan temuan wajib diisi ketika status TIDAK LULUS.']]);
        }
        if ($inspectorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'inspector_id wajib diisi.');
        }
        $gateRole = trim((string) ($payload['role_code'] ?? ''));
        if ($gateRole !== 'qc_inspector') {
            throw DomainValidationException::forbidden('VAL-003', 'Hanya QC Inspector yang dapat menetapkan hasil inspeksi QC dan mencatat qty terpakai nyata Perlengkapan QC. Production dan PPIC tidak mengisi pemakaian ini.');
        }

        $cleanKey = null;
        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $guard    = $this->idempotency ?? Services::idempotencyGuard();
            $cleanKey = $guard->requireKey($idempotencyKey);
        }

        $managedTx = $this->db->transDepth === 0;
        if ($managedTx) {
            $this->db->transBegin();
        }

        try {
            if ($cleanKey !== null) {
                $guard = $this->idempotency ?? Services::idempotencyGuard();
                $guard->claimInAuditLog('D3', 'WO_QC_GATE', $cleanKey);
            }
            $wo = $this->repo->lockWorkOrder($woId);
            if ($wo === null) {
                throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
            }
            if (! in_array((string) ($wo['wo_type'] ?? ''), ['L1', 'L2', 'L3'], true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Gate QC hanya untuk Work Order L1, L2, atau L3.');
            }
            if ((string) $wo['qc_status'] === 'LULUS') {
                throw DomainValidationException::conflict('VAL-136', 'Work Order ' . $wo['wo_number'] . ' sudah berstatus LULUS dan bersifat final (tidak dapat diubah lagi).');
            }
            if ((string) $wo['status'] !== 'Completed') {
                throw DomainValidationException::unprocessable('VAL-002', 'Gate QC hanya dapat diproses untuk Work Order berstatus Completed.');
            }
            $siblings = $this->repo->findProWorkOrders((int) $wo['pro_id']);
            $this->verifyQcInspectionForGate($woId, $wo, $qcStatus, $checkSequence, $inspectorId, $inspectionId, $inspectionNumber);

            $now         = \App\Libraries\AppClock::dbNowWib();
            $batchNumber = $this->ensureProductionBatch((int) $wo['pro_id'], $now);
            $qtyTarget   = PpicMasterService::decimal($wo['qty_target'] ?? '0', 4);
            $finishedQty = PpicMasterService::decimal($wo['qty_output'] ?? '0', 4);
            if (bccomp($finishedQty, '0.0000', 4) <= 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Hasil jadi Work Order masih 0, gate QC belum dapat diproses.');
            }

            // Berat sampel hanya dicatat pada inspeksi L3. Sampel minimum
            // di bawah berat bersih standar tidak mengubah hasil QC yang
            // dipilih QC Inspector, lulus tetap lulus dan tidak lulus
            // tetap tidak lulus.
            $sampleMin = null;
            $sampleAvg = null;
            if ((string) $wo['wo_type'] === 'L3') {
                if (isset($payload['sample_weight_min_g']) && $payload['sample_weight_min_g'] !== '' && $payload['sample_weight_min_g'] !== null) {
                    $sampleMin = $this->strictDecimal($payload['sample_weight_min_g'], 'Berat sampel minimum', 'sample_weight_min_g', null, 2);
                }
                if (isset($payload['sample_weight_avg_g']) && $payload['sample_weight_avg_g'] !== '' && $payload['sample_weight_avg_g'] !== null) {
                    $sampleAvg = $this->strictDecimal($payload['sample_weight_avg_g'], 'Berat sampel rata rata', 'sample_weight_avg_g', null, 2);
                }
                foreach (['Berat sampel minimum' => $sampleMin, 'Berat sampel rata rata' => $sampleAvg] as $label => $value) {
                    if ($value !== null && bccomp($value, '0.00', 2) <= 0) {
                        throw DomainValidationException::unprocessable('VAL-002', $label . ' harus lebih dari 0.');
                    }
                }
                if ($sampleMin !== null && $sampleAvg !== null && bccomp($sampleAvg, $sampleMin, 2) < 0) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Berat sampel rata rata tidak boleh lebih kecil dari berat sampel minimum.');
                }
            }

            $this->fetchSpbbDocs($woId, true);
            $qcConsumables = $this->processQcConsumables($wo, $payload, $batchNumber, $inspectorId);
            $newWoStatus = $qcStatus === 'LULUS' ? 'Completed' : 'Rework';
            $this->repo->updateWorkOrder($woId, [
                'qc_status'  => $qcStatus,
                'status'     => $newWoStatus,
                'updated_at' => $now,
            ]);

            $consumption = null;
            if ($qcStatus === 'LULUS') {
                $this->adjustNextStageTarget($wo, $siblings, $finishedQty, $now);
                $consumption = $this->postWhProdConsumption($wo, $inspectorId);
            }

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D4',
                'action'          => $qcStatus === 'LULUS' ? 'QC_PASS' : 'QC_FAIL',
                'status'          => 'SUCCESS',
                'entity_type'     => 'wo_qc_inspections',
                'entity_id'       => $inspectionId,
                'entity_label'    => $inspectionNumber !== '' ? $inspectionNumber : (string) $wo['wo_number'],
                'document_number' => $inspectionNumber !== '' ? $inspectionNumber : null,
                'old_values'      => ['wo_status' => (string) $wo['status'], 'wo_qc_status' => (string) $wo['qc_status']],
                'new_values'      => [
                    'result_status'  => $qcStatus,
                    'check_sequence' => $checkSequence,
                    'wo_status'      => $newWoStatus,
                    'wo_qc_status'   => $qcStatus,
                    'batch_number'   => $batchNumber,
                    'qty_output'     => $finishedQty,
                    'variance_qty'   => bcsub($finishedQty, $qtyTarget, 4),
                    'sample_weight_min_g' => $sampleMin,
                    'sample_weight_avg_g' => $sampleAvg,
                    'qc_consumables' => $qcConsumables['items'] ?? [],
                ],
                'payload'         => [
                    'wo_number'       => (string) $wo['wo_number'],
                    'wo_type'         => (string) $wo['wo_type'],
                    'failed_params'   => is_array($payload['failed_params'] ?? null) ? $payload['failed_params'] : [],
                    'idempotency_key' => $cleanKey,
                ],
                'source'          => 'app',
                'user_id'         => $inspectorId,
                'actor_username'  => trim((string) ($payload['actor_username'] ?? '')) ?: 'qc_inspector',
                'role_code'       => trim((string) ($payload['role_code'] ?? '')) ?: 'qc_inspector',
                'ip_address'      => is_scalar($payload['ip_address'] ?? null) ? (string) $payload['ip_address'] : '127.0.0.1',
                'user_agent'      => is_scalar($payload['user_agent'] ?? null) ? (string) $payload['user_agent'] : 'cli',
            ]);
            if ($cleanKey !== null) {
                // Penanda idempotency gate dengan action khusus D3.
                $this->auditLog->record([
                    'event_category' => 'API',
                    'domain_code'    => 'D3',
                    'action'         => 'WO_QC_GATE',
                    'status'         => 'SUCCESS',
                    'entity_type'    => 'work_orders',
                    'entity_id'      => $woId,
                    'entity_label'   => (string) $wo['wo_number'],
                    'payload'        => ['idempotency_key' => $cleanKey, 'qc_status' => $qcStatus],
                    'source'         => 'api',
                    'user_id'        => $inspectorId,
                    'actor_username' => trim((string) ($payload['actor_username'] ?? '')) ?: 'qc_inspector',
                    'role_code'      => trim((string) ($payload['role_code'] ?? '')) ?: 'qc_inspector',
                ]);
            }

            if ($managedTx) {
                if ($this->db->transStatus() === false) {
                    throw new \RuntimeException('Transaksi gate QC WO gagal.');
                }
                $this->db->transCommit();
            }

            $outputUom = strtoupper(trim((string) ($wo['output_uom'] ?? $payload['output_uom'] ?? '')));
            if ($outputUom === '') {
                $outputUom = in_array((string) $wo['wo_type'], ['L1', 'L2'], true) ? 'KG' : 'PCS';
            }
            $outputItemName = trim((string) ($wo['output_item_name'] ?? $payload['output_item_name'] ?? ''));
            if ($outputItemName === '') {
                $outputItemName = match ((string) $wo['wo_type']) {
                    'L1'    => 'WIP-L1 Keripik Kentang Tawar',
                    'L2'    => 'WIP-L2 Keripik Kentang Berbumbu',
                    default => (string) ($wo['fg_name'] ?? ''),
                };
            }

            $nextStageUnlocked = null;
            if ($qcStatus === 'LULUS') {
                $nextType = match ((string) $wo['wo_type']) {
                    'L1'    => 'L2',
                    'L2'    => 'L3',
                    default => null,
                };
                if ($nextType !== null) {
                    foreach ($siblings as $sibling) {
                        if ((string) ($sibling['wo_type'] ?? '') === $nextType) {
                            $nextStageUnlocked = (string) $sibling['wo_number'];
                            break;
                        }
                    }
                }
            }

            return [
                'work_order_id'       => $woId,
                'wo_number'           => (string) $wo['wo_number'],
                'wo_status'           => $newWoStatus,
                'qc_status'           => $qcStatus,
                'output_uom'          => $outputUom,
                'output_item_name'    => $outputItemName,
                'next_stage_unlocked' => $nextStageUnlocked,
                'batch_number'        => $batchNumber,
                'qty_output'          => $finishedQty,
                'variance_qty'        => bcsub($finishedQty, $qtyTarget, 4),
                'sample_weight_min_g' => $sampleMin,
                'sample_weight_avg_g' => $sampleAvg,
                'wh_prod_consume'     => $consumption,
                'qc_consumables'      => $qcConsumables['items'] ?? [],
                'wh_prod_qc_consume'  => $qcConsumables['stock'] ?? null,
            ];
        } catch (Throwable $e) {
            if ($managedTx && $this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            throw $this->asD3Exception($e);
        }
    }

    /** @param array<string, mixed> $wo */
    private function verifyQcInspectionForGate(int $woId, array $wo, string $qcStatus, int $checkSequence, int $inspectorId, ?int $inspectionId, string $inspectionNumber): void
    {
        if ($inspectionId === null || $inspectionId <= 0 || $inspectionNumber === '') {
            throw DomainValidationException::unprocessable('VAL-002', 'wo_qc_inspection_id dan inspection_number wajib diisi untuk gate QC.');
        }
        $inspection = $this->db->query(
            '/*qc-gate-inspection*/ SELECT id, work_order_id, pro_id, inspection_number, check_sequence, result_status, inspector_id FROM wo_qc_inspections WHERE id = ? FOR UPDATE',
            [$inspectionId]
        )->getRowArray();
        if ($inspection === null
            || (int) ($inspection['work_order_id'] ?? 0) !== $woId
            || (int) ($inspection['pro_id'] ?? 0) !== (int) ($wo['pro_id'] ?? 0)
            || (string) ($inspection['inspection_number'] ?? '') !== $inspectionNumber
            || (int) ($inspection['check_sequence'] ?? 0) !== $checkSequence
            || strtoupper((string) ($inspection['result_status'] ?? '')) !== $qcStatus
            || (int) ($inspection['inspector_id'] ?? 0) !== $inspectorId) {
            throw DomainValidationException::unprocessable('VAL-002', 'Inspeksi QC tidak cocok dengan Work Order, hasil, urutan pemeriksaan, atau pemeriksa.');
        }
        $used = $this->db->query(
            "/*qc-gate-used*/ SELECT id FROM master_log_activities WHERE entity_type = 'wo_qc_inspections' AND entity_id = ? AND action IN ('QC_PASS', 'QC_FAIL') LIMIT 1",
            [$inspectionId]
        )->getRowArray();
        if ($used !== null) {
            throw DomainValidationException::conflict('VAL-136', 'Inspeksi QC ini sudah pernah dipakai untuk gate WO.');
        }
        $usage = $this->db->query(
            '/*qc-gate-usage*/ SELECT id FROM wo_qc_consumable_usages WHERE wo_qc_inspection_id = ? LIMIT 1',
            [$inspectionId]
        )->getRowArray();
        if ($usage !== null) {
            throw DomainValidationException::conflict('VAL-136', 'Inspeksi QC ini sudah pernah dipakai untuk gate WO.');
        }
    }

    /**
     * Catat pemakaian Perlengkapan QC untuk inspeksi ini. Qty terpakai nyata
     * mengurangi alokasi standar, cadangan pemeriksaan ulang, lalu SPBB
     * Lanjutan yang sudah diposting. Sisa layak tetap di WH-PROD dan menjadi
     * pengurang HPP lewat qty_leftover.
     *
     * @param array<string, mixed> $wo
     * @param array<string, mixed> $payload
     * @return array{items: list<array<string, mixed>>, stock: array<string, mixed>|null}
     */
    private function processQcConsumables(array $wo, array $payload, string $batchNumber, int $inspectorId): array
    {
        $woId = (int) $wo['id'];
        $snapshots = $this->db->query(
            <<<'SQL'
            SELECT wbs.*, i.code AS item_code, i.name AS item_name, u.code AS unit_code
            FROM wo_bom_snapshots wbs
            INNER JOIN items i ON i.id = wbs.item_id
            INNER JOIN units u ON u.id = i.unit_id
            WHERE wbs.work_order_id = ? AND wbs.item_type_snapshot = 'QC_CONSUMABLE'
            ORDER BY wbs.id ASC
            FOR UPDATE OF wbs
            SQL,
            [$woId]
        )->getResultArray();
        if ($snapshots === []) {
            if (! empty($payload['qc_consumables'])) {
                throw DomainValidationException::unprocessable('VAL-002', 'Work Order ini tidak memiliki Perlengkapan QC pada snapshot Master BOM.');
            }
            return ['items' => [], 'stock' => null];
        }

        $inspectionId = isset($payload['wo_qc_inspection_id']) ? (int) $payload['wo_qc_inspection_id'] : 0;
        $inspectionNumber = trim((string) ($payload['inspection_number'] ?? ''));
        if ($inspectionId <= 0 || $inspectionNumber === '') {
            throw DomainValidationException::unprocessable('VAL-002', 'wo_qc_inspection_id dan inspection_number wajib diisi untuk mencatat Perlengkapan QC.');
        }
        $rawItems = $payload['qc_consumables'] ?? null;
        if (! is_array($rawItems)) {
            throw DomainValidationException::unprocessable('VAL-002', 'qc_consumables wajib diisi untuk Work Order yang memiliki Perlengkapan QC.', ['qc_consumables' => ['Isi qty terpakai nyata tiap Perlengkapan QC, termasuk 0 bila tidak terpakai.']]);
        }

        $inputBySnapshot = [];
        $inputByItem = [];
        foreach ($rawItems as $rawKey => $entry) {
            // Form web mengirim qc_consumables[snapshot_id] = qty, API
            // mengirim list baris berisi snapshot_id/item_id dan qty_used.
            if (! is_array($entry)) {
                $entry = ['wo_bom_snapshot_id' => (int) $rawKey, 'qty_used' => $entry];
            } elseif (! isset($entry['wo_bom_snapshot_id']) && ! isset($entry['snapshot_id']) && ! isset($entry['item_id']) && is_numeric($rawKey)) {
                $entry['wo_bom_snapshot_id'] = (int) $rawKey;
            }
            foreach (['standard_cost', 'standard_cost_snapshot', 'price', 'hpp', 'margin', 'subtotal_cost'] as $priceField) {
                if (array_key_exists($priceField, $entry)) {
                    throw DomainValidationException::forbidden('VAL-003', 'QC Inspector hanya mengisi qty terpakai nyata Perlengkapan QC, bukan harga atau HPP.');
                }
            }
            $snapshotId = (int) ($entry['wo_bom_snapshot_id'] ?? $entry['snapshot_id'] ?? 0);
            $itemId = (int) ($entry['item_id'] ?? 0);
            // Satu baris yang menyebut snapshot dan item sekaligus tetap
            // dihitung ke dua kunci, jadi duplikat lintas kunci tertolak.
            if ($snapshotId > 0 && $itemId > 0) {
                if (isset($inputBySnapshot[$snapshotId]) || isset($inputByItem[$itemId])) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Perlengkapan QC yang sama tidak boleh dobel dalam satu inspeksi.');
                }
                $inputBySnapshot[$snapshotId] = $entry;
                $inputByItem[$itemId] = $entry;
            } elseif ($snapshotId > 0) {
                if (isset($inputBySnapshot[$snapshotId])) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Perlengkapan QC yang sama tidak boleh dobel dalam satu inspeksi.');
                }
                $inputBySnapshot[$snapshotId] = $entry;
            } elseif ($itemId > 0) {
                if (isset($inputByItem[$itemId])) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Perlengkapan QC yang sama tidak boleh dobel dalam satu inspeksi.');
                }
                $inputByItem[$itemId] = $entry;
            } else {
                throw DomainValidationException::unprocessable('VAL-002', 'item_id atau wo_bom_snapshot_id wajib diisi pada qc_consumables.');
            }
        }

        $knownSnapshotIds = array_map(static fn (array $snap): int => (int) $snap['id'], $snapshots);
        $knownItemIds = array_map(static fn (array $snap): int => (int) $snap['item_id'], $snapshots);
        foreach (array_keys($inputBySnapshot) as $snapshotId) {
            if (! in_array($snapshotId, $knownSnapshotIds, true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Perlengkapan QC tidak terdaftar pada snapshot Work Order ini.');
            }
        }
        foreach (array_keys($inputByItem) as $itemId) {
            if (! in_array($itemId, $knownItemIds, true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Perlengkapan QC tidak terdaftar pada snapshot Work Order ini.');
            }
        }
        $itemBySnapshot = [];
        foreach ($snapshots as $snap) {
            $itemBySnapshot[(int) $snap['id']] = (int) $snap['item_id'];
        }
        foreach ($inputBySnapshot as $snapshotId => $entry) {
            $entryItemId = (int) ($entry['item_id'] ?? 0);
            if ($entryItemId > 0 && ($itemBySnapshot[$snapshotId] ?? 0) !== $entryItemId) {
                throw DomainValidationException::unprocessable('VAL-002', 'Pasangan snapshot dan item Perlengkapan QC tidak cocok.');
            }
        }

        $usageRows = [];
        $stockItems = [];
        foreach ($snapshots as $snap) {
            $snapshotId = (int) $snap['id'];
            $itemId = (int) $snap['item_id'];
            $entry = $inputBySnapshot[$snapshotId] ?? $inputByItem[$itemId] ?? null;
            if ($entry === null || ! array_key_exists('qty_used', $entry)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty terpakai Perlengkapan QC ' . ($snap['item_code'] ?? '') . ' wajib diisi.', ['qc_consumables' => ['Isi qty terpakai nyata tiap Perlengkapan QC, termasuk 0 bila tidak terpakai.']]);
            }
            $qtyUsed = $this->strictDecimal($entry['qty_used'], 'Qty terpakai Perlengkapan QC', 'qty_used');
            if (bccomp($qtyUsed, '0.0000', 4) < 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty terpakai Perlengkapan QC tidak boleh negatif.');
            }
            $unitCode = strtoupper(trim((string) ($snap['unit_code'] ?? '')));
            if (in_array($unitCode, ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'], true)
                && preg_match('/\.[0-9]*[1-9]/', $qtyUsed) === 1) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty terpakai Perlengkapan QC satuan ' . $unitCode . ' harus berupa bilangan bulat.');
            }

            $qtyStandard = PpicMasterService::decimal($snap['qty_recipe'] ?? $snap['qty_per_unit_snapshot'] ?? '0', 4);
            $qtyReserve = PpicMasterService::decimal($snap['qty_reserve'] ?? '0', 4);
            $qtyRequired = PpicMasterService::decimal($snap['qty_required'] ?? '0', 4);
            $qtyAdditional = PpicMasterService::decimal($snap['qty_additional'] ?? '0', 4);
            $allocation = bcadd($qtyRequired, $qtyAdditional, 4);
            $previousConsumed = PpicMasterService::decimal($snap['qty_consumed'] ?? '0', 4);
            $newConsumed = bcadd($previousConsumed, $qtyUsed, 4);
            if (bccomp($newConsumed, $allocation, 4) > 0) {
                $remaining = bcsub($allocation, $previousConsumed, 4);
                if (bccomp($remaining, '0.0000', 4) < 0) {
                    $remaining = '0.0000';
                }
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'Qty terpakai Perlengkapan QC ' . ($snap['item_code'] ?? '') . ' melebihi sisa alokasi ' . $remaining . ' ' . $unitCode . '. Cadangan pemeriksaan ulang harus habis dulu, lalu Production mengajukan SPBB Lanjutan dengan alasan dan Gudang mempostingnya sebelum inspeksi dicatat.',
                    ['qc_consumables' => ['Sisa alokasi Perlengkapan QC tidak mencukupi.']]
                );
            }
            $qtyLeftover = bcsub($allocation, $newConsumed, 4);
            $reserveUsedRaw = bcsub($newConsumed, $qtyStandard, 4);
            $qtyReserveUsed = bccomp($reserveUsedRaw, '0.0000', 4) < 0
                ? '0.0000'
                : (bccomp($reserveUsedRaw, $qtyReserve, 4) > 0 ? $qtyReserve : $reserveUsedRaw);
            $standardCost = PpicMasterService::decimal($snap['standard_cost_snapshot'] ?? '0', 2);
            $subtotal = bcmul($qtyUsed, $standardCost, 2);
            $usageRows[] = [
                'snapshot' => $snap,
                'qty_standard' => $qtyStandard,
                'qty_used' => $qtyUsed,
                'qty_consumed_total' => $newConsumed,
                'qty_leftover' => $qtyLeftover,
                'qty_reserve_used' => $qtyReserveUsed,
                'qty_reserve_remaining' => bcsub($qtyReserve, $qtyReserveUsed, 4),
                'qty_allocation_remaining' => $qtyLeftover,
                'standard_cost_snapshot' => $standardCost,
                'subtotal_cost' => $subtotal,
            ];
            if (bccomp($qtyUsed, '0.0000', 4) > 0) {
                $stockItems[] = ['item_id' => $itemId, 'qty_used' => $qtyUsed];
            }
        }

        $stock = null;
        if ($stockItems !== []) {
            $svc = $this->whProdConsumption ?? Services::whProdConsumption();
            $stock = $svc->consumeNet([
                'consumption_type' => 'QC_INSPECTION',
                'work_order_id' => $woId,
                'wo_number' => (string) $wo['wo_number'],
                'pro_id' => (int) $wo['pro_id'],
                'wo_qc_inspection_id' => $inspectionId,
                'inspection_number' => $inspectionNumber,
                'batch_number' => $batchNumber,
                'consumed_by' => $inspectorId,
                'actor_role_code' => 'qc_inspector',
                'items' => $stockItems,
            ], 'qc-consume-inspection-' . $inspectionId);
        }

        $items = [];
        foreach ($usageRows as $row) {
            $snap = $row['snapshot'];
            $this->db->table('wo_qc_consumable_usages')->insert([
                'wo_qc_inspection_id' => $inspectionId,
                'wo_bom_snapshot_id' => (int) $snap['id'],
                'work_order_id' => $woId,
                'item_id' => (int) $snap['item_id'],
                'batch_number' => $batchNumber,
                'usage_basis_snapshot' => (string) ($snap['usage_basis_snapshot'] ?? PpicMasterService::USAGE_BASIS_PER_INSPECTION),
                'qty_standard' => $row['qty_standard'],
                'qty_used' => $row['qty_used'],
                'standard_cost_snapshot' => $row['standard_cost_snapshot'],
                'subtotal_cost' => $row['subtotal_cost'],
                'created_by' => $inspectorId,
                'created_at' => \App\Libraries\AppClock::dbNowWib(),
            ]);
            $this->repo->updateWoSnapshot((int) $snap['id'], [
                'qty_consumed' => $row['qty_consumed_total'],
                'qty_leftover' => $row['qty_leftover'],
                'qty_reserve_used' => $row['qty_reserve_used'],
                'subtotal_cost' => bcmul($row['qty_consumed_total'], $row['standard_cost_snapshot'], 2),
            ]);
            $items[] = [
                'wo_bom_snapshot_id' => (int) $snap['id'],
                'item_id' => (int) $snap['item_id'],
                'item_code' => (string) ($snap['item_code'] ?? ''),
                'item_name' => (string) ($snap['item_name'] ?? ''),
                'unit_code' => (string) ($snap['unit_code'] ?? ''),
                'usage_basis_snapshot' => (string) ($snap['usage_basis_snapshot'] ?? ''),
                'usage_basis_label' => PpicMasterService::usageBasisLabel((string) ($snap['usage_basis_snapshot'] ?? '')),
                'qty_standard' => $row['qty_standard'],
                'qty_used' => $row['qty_used'],
                'qty_consumed_total' => $row['qty_consumed_total'],
                'qty_leftover' => $row['qty_leftover'],
                'qty_reserve_remaining' => $row['qty_reserve_remaining'],
                'qty_allocation_remaining' => $row['qty_allocation_remaining'],
            ];
        }

        $materialRow = $this->db->query(
            "SELECT COALESCE(SUM(subtotal_cost), 0) AS total FROM wo_bom_snapshots WHERE work_order_id = ? AND item_type_snapshot IN ('RM', 'QC_CONSUMABLE')",
            [$woId]
        )->getRowArray();
        $materialTotal = PpicMasterService::decimal($materialRow['total'] ?? '0', 2);
        $overheadTotal = PpicMasterService::decimal($wo['hpp_overhead_snapshot'] ?? '0', 2);
        $this->repo->updateWorkOrder($woId, [
            'hpp_material_snapshot' => $materialTotal,
            'hpp_level_total' => bcadd($materialTotal, $overheadTotal, 2),
            'updated_at' => \App\Libraries\AppClock::dbNowWib(),
        ]);
        $this->repo->recalculateProHpp((int) $wo['pro_id']);

        return ['items' => $items, 'stock' => $stock];
    }

    /** @param list<array<string, mixed>> $qcItems */
    private function qcReserveExhausted(array $qcItems): bool
    {
        foreach ($qcItems as $item) {
            $reserveRemaining = PpicMasterService::decimal($item['qty_reserve_remaining'] ?? '0', 4);
            $allocationRemaining = PpicMasterService::decimal($item['qty_allocation_remaining'] ?? $item['qty_leftover'] ?? '0', 4);
            if (bccomp($reserveRemaining, '0.0000', 4) === 0 && bccomp($allocationRemaining, '0.0000', 4) === 0) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function enrichWorkOrderRow(array $row): array
    {
        $target = PpicMasterService::decimal($row['qty_target'] ?? '0', 4);
        $output = PpicMasterService::decimal($row['qty_output'] ?? '0', 4);
        $row['qty_target'] = $target;
        $row['qty_output'] = $output;
        $row['variance_qty'] = bcsub($output, $target, 4);
        $row['finished_variance_qty'] = $row['variance_qty'];
        $row['display_status'] = $this->displayStatus($row);
        $row['inspection_ready'] = $this->isInspectionReady($row);

        $shelfLife = \App\Modules\D3\Support\FgExpiryCalculator::resolveShelfLifeMonths($row['shelf_life_months'] ?? null);
        $row['shelf_life_months'] = $shelfLife;
        if ((string) ($row['wo_type'] ?? '') === 'L3' && ! empty($row['completed_at'])) {
            $row['packaging_date']          = \App\Modules\D3\Support\FgExpiryCalculator::packagingDate((string) $row['completed_at']);
            $row['calculated_expired_date'] = \App\Modules\D3\Support\FgExpiryCalculator::calculateOrNull((string) $row['completed_at'], $shelfLife);
        } else {
            $row['packaging_date']          = null;
            $row['calculated_expired_date'] = null;
        }

        return $row;
    }

    /** @param array<string, mixed> $wo @param list<array<string, mixed>>|null $siblings */
    private function isInspectionReady(array $wo, ?array $siblings = null): bool
    {
        return in_array((string) ($wo['wo_type'] ?? ''), ['L1', 'L2', 'L3'], true)
            && (string) ($wo['status'] ?? '') === 'Completed'
            && (string) ($wo['qc_status'] ?? '') === 'PENDING';
    }

    /** @param array<string, mixed> $wo */
    private function displayStatus(array $wo): string
    {
        $status = (string) ($wo['status'] ?? '');
        $qcStatus = (string) ($wo['qc_status'] ?? '');
        return match ($status) {
            'Draft' => lang('Production.wo.status_draft'),
            'Pending Material' => lang('Production.wo.status_pending_mat'),
            'Released' => lang('Production.wo.status_released'),
            'In Progress' => lang('Production.wo.status_in_progress'),
            'Rework' => lang('Production.wo.status_rework'),
            'Completed' => $qcStatus === 'PENDING' ? lang('Production.wo.qc_waiting_insp') : ($qcStatus === 'TIDAK_LULUS' ? lang('Production.wo.qc_fail') : lang('Production.wo.status_completed')),
            default => $status,
        };
    }

    /** @param list<array<string, mixed>> $rmItems */
    private function reserveExhausted(array $rmItems): bool
    {
        $hasReserve = false;
        foreach ($rmItems as $rm) {
            if (($rm['item_type_snapshot'] ?? '') !== 'RM') {
                continue;
            }
            $initial = PpicMasterService::decimal($rm['qty_reserve_initial'] ?? $rm['qty_reserve'] ?? '0', 4);
            if (bccomp($initial, '0.0000', 4) <= 0) {
                continue;
            }
            $hasReserve = true;
            $remaining = PpicMasterService::decimal($rm['qty_reserve_remaining'] ?? bcsub($initial, PpicMasterService::decimal($rm['qty_reserve_used'] ?? '0', 4), 4), 4);
            if (bccomp($remaining, '0.0000', 4) > 0) {
                return false;
            }
        }
        return $hasReserve;
    }

    private function ensureProductionBatch(int $proId, string $now): string
    {
        $pro = $this->db->query(
            'SELECT id, batch_number, batch_started_at FROM production_orders WHERE id = ? FOR UPDATE',
            [$proId]
        )->getRowArray();
        if ($pro === null) {
            throw DomainValidationException::notFound('VAL-004', 'Production Order tidak ditemukan.');
        }
        if (! empty($pro['batch_number'])) {
            return (string) $pro['batch_number'];
        }
        $period = (new DateTimeImmutable($now))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('Ym');
        $batchNumber = sprintf('BTH-PRO-%s-%06d', $period, $proId);
        $this->db->table('production_orders')->where('id', $proId)->update([
            'batch_number' => $batchNumber,
            'batch_started_at' => $now,
            'updated_at' => $now,
        ]);
        return $batchNumber;
    }

    /**
     * Tahap berikutnya memakai seluruh hasil jadi tahap ini yang lulus QC sebagai target kerja.
     *
     * @param array<string, mixed> $wo
     * @param list<array<string, mixed>> $siblings
     */
    private function adjustNextStageTarget(array $wo, array $siblings, string $qtyOutput, string $now): void
    {
        $nextType = match ((string) ($wo['wo_type'] ?? '')) {
            'L1' => 'L2',
            'L2' => 'L3',
            default => null,
        };
        if ($nextType === null) {
            return;
        }
        foreach ($siblings as $sibling) {
            if ((string) ($sibling['wo_type'] ?? '') !== $nextType) {
                continue;
            }
            $nextTarget = $qtyOutput;
            if ($nextType === 'L3') {
                $netWeight = PpicMasterService::decimal($wo['net_weight_grams'] ?? '100', 2);
                if (bccomp($netWeight, '0.00', 2) <= 0) {
                    $netWeight = '100.00';
                }
                $pcs = bcdiv(bcmul($qtyOutput, '1000', 4), $netWeight, 4);
                $nextTarget = bcadd((string) floor((float) $pcs), '0', 4);
            }
            if (bccomp($nextTarget, '0.0000', 4) <= 0) {
                return;
            }
            $this->repo->updateWorkOrder((int) $sibling['id'], ['qty_target' => $nextTarget, 'updated_at' => $now]);
            return;
        }
    }

    /**
     * Konsumsi neto sesudah QC lulus (API-12). Item RM saja; sisa layak
     * tetap di WH-PROD. Kunci deterministik per WO mencegah potong dobel.
     *
     * @param array<string, mixed> $wo
     *
     * @return array<string, mixed>|null
     */
    private function postWhProdConsumption(array $wo, int $inspectorId): ?array
    {
        $woId      = (int) $wo['id'];
        $snapshots = $this->repo->findWoSnapshots($woId);
        $docs      = $this->fetchSpbbDocs($woId, true);
        $issued    = [];
        foreach (['AWAL', 'LANJUTAN'] as $type) {
            foreach ($this->issuedQtyByItem($docs, $type) as $itemId => $qty) {
                $issued[$itemId] = bcadd($issued[$itemId] ?? '0.0000', $qty, 4);
            }
        }

        $items = [];
        $deltaSignature = [];
        foreach ($snapshots as $snap) {
            if (($snap['item_type_snapshot'] ?? '') !== 'RM') {
                continue;
            }
            $itemId      = (int) $snap['item_id'];
            $qtyConsumed = PpicMasterService::decimal($snap['qty_consumed'] ?? '0', 4);
            $qtyPosted   = PpicMasterService::decimal($snap['qty_consumed_posted'] ?? '0', 4);
            $delta       = bcsub($qtyConsumed, $qtyPosted, 4);
            if (bccomp($delta, '0.0000', 4) <= 0) {
                continue;
            }
            $deltaSignature[] = $itemId . ':' . $qtyPosted . '->' . $qtyConsumed;
            if (isset($items[$itemId])) {
                $items[$itemId]['qty_consumed'] = bcadd($items[$itemId]['qty_consumed'], $qtyConsumed, 4);
                $items[$itemId]['qty_leftover'] = bcadd(
                    $items[$itemId]['qty_leftover'],
                    PpicMasterService::decimal($snap['qty_leftover'] ?? '0', 4),
                    4
                );
                $items[$itemId]['qty_from_wh_prod'] = bcadd(
                    $items[$itemId]['qty_from_wh_prod'],
                    PpicMasterService::decimal($snap['qty_from_wh_prod'] ?? '0', 4),
                    4
                );
                continue;
            }
            $items[$itemId] = [
                'item_id'          => $itemId,
                'qty_consumed'     => $qtyConsumed,
                'qty_leftover'     => PpicMasterService::decimal($snap['qty_leftover'] ?? '0', 4),
                'qty_from_wh_prod' => PpicMasterService::decimal($snap['qty_from_wh_prod'] ?? '0', 4),
                'qty_spbb_issued'  => $issued[$itemId] ?? '0.0000',
            ];
        }

        if ($items === []) {
            return null;
        }

        $svc = $this->whProdConsumption ?? Services::whProdConsumption();
        $deltaHash = substr(hash('sha256', implode('|', $deltaSignature)), 0, 12);

        return $svc->consumeNet([
            'consumption_type' => 'RM_DELTA',
            'work_order_id'    => $woId,
            'wo_number'        => (string) $wo['wo_number'],
            'pro_id'           => (int) $wo['pro_id'],
            'consumed_by'      => $inspectorId,
            'items'            => array_values($items),
        ], 'prod-consume-wo-' . $woId . '-delta-' . $deltaHash);
    }

    /**
     * Kunci reservasi sisa WH-PROD per item selama transaksi rilis WO.
     *
     * Advisory lock transaksi dipakai, bukan hanya FOR UPDATE baris saldo,
     * karena item bisa belum punya baris stock_balances di WH-PROD dan
     * jatah WO lain adalah agregat wo_bom_snapshots, bukan satu baris.
     * Rilis kedua untuk item yang sama menunggu sampai rilis pertama
     * commit atau rollback, lalu membaca qty_from_wh_prod terbaru,
     * jadi sisa yang sama tidak terambil dua kali. Item dikunci urut
     * item_id naik agar dua rilis multi-item tidak saling deadlock.
     * Lock lepas sendiri saat transaksi selesai.
     *
     * @param list<int> $itemIds
     */
    private function lockWhProdItemsForRelease(array $itemIds): void
    {
        $cleanIds = array_values(array_filter(array_unique(array_map('intval', $itemIds)), static fn (int $id): bool => $id > 0));
        sort($cleanIds, SORT_NUMERIC);

        foreach ($cleanIds as $itemId) {
            $locked = $this->db->query(
                '/*wh-prod-release-lock*/ SELECT pg_advisory_xact_lock(hashtext(?))',
                ['wh-prod-release-item-' . $itemId]
            );
            if ($locked === false) {
                throw new \RuntimeException('Kunci reservasi WH-PROD gagal diambil.');
            }
        }
    }

    /**
     * Hitung jatah WH-PROD yang masih dipegang WO aktif lain (belum dipotong),
     * supaya WO baru tidak ikut menghitung saldo tersebut sebagai sisa bebas.
     *
     * @param list<int> $itemIds
     *
     * @return array<int, string>
     */
    private function reservedWhProdByOtherWos(int $excludeWoId, array $itemIds): array
    {
        $cleanIds = array_values(array_filter(array_unique(array_map('intval', $itemIds)), static fn (int $id): bool => $id > 0));
        if ($cleanIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $params       = array_merge([$excludeWoId], $cleanIds);
        $sql = "SELECT wbs.item_id,
                       COALESCE(SUM(
                           GREATEST(
                               COALESCE(wbs.qty_from_wh_prod, 0)
                               + COALESCE(spbb_in.qty_issued, 0)
                               - CASE
                                   WHEN wbs.item_type_snapshot = 'RM' THEN COALESCE(wbs.qty_consumed_posted, 0)
                                   ELSE COALESCE(wbs.qty_consumed, 0)
                                 END,
                               0
                           )
                       ), 0) AS reserved_qty
                FROM wo_bom_snapshots wbs
                INNER JOIN work_orders wo ON wo.id = wbs.work_order_id
                LEFT JOIN (
                    SELECT sd.wo_id, si.item_id, COALESCE(SUM(si.qty_issued), 0) AS qty_issued
                    FROM spbb_documents sd
                    INNER JOIN spbb_items si ON si.spbb_id = sd.id
                    WHERE sd.status = 'Posted'
                    GROUP BY sd.wo_id, si.item_id
                ) spbb_in ON spbb_in.wo_id = wo.id AND spbb_in.item_id = wbs.item_id
                WHERE wo.id <> ?
                  AND wo.status IN ('Released', 'In Progress', 'Rework', 'Completed')
                  AND wo.qc_status <> 'LULUS'
                  AND wbs.item_type_snapshot IN ('RM', 'QC_CONSUMABLE')
                  AND wbs.item_id IN ({$placeholders})
                GROUP BY wbs.item_id";

        try {
            $query = $this->db->query($sql, $params);
            if ($query === false) {
                return [];
            }
            $reserved = [];
            foreach ($query->getResultArray() as $row) {
                $iid = (int) ($row['item_id'] ?? 0);
                if ($iid > 0) {
                    $reserved[$iid] = PpicMasterService::decimal($row['reserved_qty'] ?? '0', 4);
                }
            }

            return $reserved;
        } catch (Throwable) {
            return [];
        }
    }

    /** @param list<array<string, mixed>> $docs */
    private function hasUnpostedSpbbAwal(array $docs): bool
    {
        foreach ($docs as $doc) {
            if (strtoupper((string) ($doc['spbb_type'] ?? '')) === 'AWAL'
                && strtoupper((string) ($doc['status'] ?? '')) !== 'POSTED') {
                return true;
            }
        }

        return false;
    }

    /**
     * Dokumen SPBB WO ini menurut kontrak D2 API-11 (list polos, filter wo_id).
     * Kegagalan query baca tidak menggagalkan halaman detail; pemanggil yang
     * butuh angka pasti memakai hasil kosong sebagai 0 tambahan.
     *
     * @return list<array<string, mixed>>
     */
    private function fetchSpbbDocs(int $woId, bool $strict = false): array
    {
        try {
            $svc  = $this->spbbQuery ?? Services::spbbQuery();
            $docs = $svc->listByWorkOrder(['wo_id' => $woId]);

            return array_values(array_filter($docs, 'is_array'));
        } catch (Throwable $e) {
            if ($strict) {
                throw DomainValidationException::unprocessable('VAL-002', 'Dokumen SPBB tidak dapat diverifikasi saat ini. Proses ditahan agar stok dan HPP tidak salah.');
            }
            return [];
        }
    }

    /**
     * Total qty_issued per item dari dokumen SPBB Posted bertipe tertentu.
     *
     * @param list<array<string, mixed>> $docs
     *
     * @return array<int, string>
     */
    private function issuedQtyByItem(array $docs, string $spbbType): array
    {
        $totals = [];
        foreach ($docs as $doc) {
            if (strtoupper((string) ($doc['spbb_type'] ?? '')) !== $spbbType) {
                continue;
            }
            if ((string) ($doc['status'] ?? '') !== 'Posted') {
                continue;
            }
            foreach ((is_array($doc['items'] ?? null) ? $doc['items'] : []) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $itemId = (int) ($item['item_id'] ?? 0);
                if ($itemId <= 0) {
                    continue;
                }
                $totals[$itemId] = bcadd(
                    $totals[$itemId] ?? '0.0000',
                    PpicMasterService::decimal($item['qty_issued'] ?? '0', 4),
                    4
                );
            }
        }

        return $totals;
    }

    /** Angka input wajib numerik polos dengan presisi terbatas, tanpa pemotongan diam-diam. */
    private function strictDecimal(mixed $value, string $label, string $field = 'qty', ?string $unitCode = null, int $scale = 4): string
    {
        return D3ValidationHelper::decimal($value, $field, $label, $scale, true, false, $unitCode);
    }

    /**
     * Baris input snapshot beserta kunci baris yang dikirim pemanggil.
     * Form web memakai snapshot id sebagai kunci, API boleh memakai list
     * per item_id. Kunci itu dipakai ulang sebagai kunci error field.
     *
     * @param array<int|string, mixed> $input
     * @return array{0: array<string, mixed>, 1: int|string}
     */
    private function snapshotRowInput(array $input, int $snapId, int $itemId): array
    {
        if (is_array($input[$snapId] ?? null) && $input[$snapId] !== []) {
            return [$input[$snapId], $snapId];
        }
        foreach ($input as $key => $candidate) {
            if (is_array($candidate) && (int) ($candidate['item_id'] ?? 0) === $itemId) {
                return [$candidate, $key];
            }
        }

        return [[], $snapId];
    }

    /**
     * Alasan selisih per baris snapshot. Input yang dikirim, termasuk
     * kosong, menang atas alasan lama. Bila input tidak mengirim alasan,
     * alasan yang sudah tersimpan tetap dipakai.
     *
     * @param array<string, mixed> $rowIn
     * @param array<string, mixed> $snap
     */
    private function snapshotVarianceReason(array $rowIn, array $snap, string $field = 'variance_reason'): string
    {
        if (array_key_exists('variance_reason', $rowIn)) {
            return D3ValidationHelper::text($rowIn['variance_reason'], $field, 'Catatan selisih', D3ValidationHelper::MAX_REASON_LENGTH);
        }

        return is_scalar($snap['variance_reason'] ?? null) ? trim((string) $snap['variance_reason']) : '';
    }

    /**
     * Pemakaian melebihi standar BOM wajib beralasan, termasuk saat simpan
     * progres. Pemakaian bahan yang kurang dari resep baru wajib beralasan
     * saat WO diselesaikan, karena simpan progres memang bisa belum penuh.
     *
     * @param array<string, mixed> $snap
     */
    private function assertSnapshotVarianceReason(array $snap, string $field, string $kind, string $standard, string $consumed, string $reason, bool $isComplete, int|string|null $rowKey = null): void
    {
        $comparison = bccomp($consumed, $standard, 4);
        $requiresReason = $comparison > 0 || ($isComplete && $kind === 'bahan' && $comparison < 0);
        if (! $requiresReason || $reason !== '') {
            return;
        }

        $itemLabel = trim((string) ($snap['item_code'] ?? ''));
        $itemName  = trim((string) ($snap['item_name'] ?? ''));
        if ($itemName !== '') {
            $itemLabel = $itemLabel !== '' ? $itemLabel . ' - ' . $itemName : $itemName;
        }
        $direction = $comparison > 0 ? 'melebihi' : 'kurang dari';
        $message   = 'Catatan selisih ' . $kind . ($itemLabel !== '' ? ' ' . $itemLabel : '')
            . ' wajib diisi karena pemakaian ' . $direction . ' standar BOM.';

        throw DomainValidationException::unprocessable('VAL-002', $message, [
            $field . '[' . ($rowKey ?? (int) ($snap['id'] ?? 0)) . '][variance_reason]' => [$message],
        ]);
    }

    private function parseExecutionTime(mixed $value, string $label, DateTimeZone $tz, string $field = 'started_at'): ?DateTimeImmutable
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (! is_string($value)) {
            throw DomainValidationException::unprocessable('VAL-002', $label . ' tidak valid.', [$field => [$label . ' tidak valid.']]);
        }
        $raw = trim($value);
        foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $format) {
            $dt = DateTimeImmutable::createFromFormat($format, $raw, $tz);
            if ($dt !== false && $dt->format($format) === $raw) {
                return $dt;
            }
        }

        throw DomainValidationException::unprocessable('VAL-002', $label . ' tidak valid.', [$field => [$label . ' tidak valid.']]);
    }

    /** @param list<array<string, mixed>> $siblings */
    private function canReleaseGatekeeper(array $wo, array $siblings): bool
    {
        // L1 bebas mulai. Tahap berikutnya menunggu tahap sebelumnya Completed dan lulus QC.
        $prevMap = ['L2' => 'L1', 'L3' => 'L2'];
        $type    = (string) ($wo['wo_type'] ?? '');
        if (! isset($prevMap[$type])) {
            return true;
        }
        $prevType = $prevMap[$type];
        foreach ($siblings as $sib) {
            if (($sib['wo_type'] ?? '') === $prevType) {
                return ($sib['status'] ?? '') === 'Completed' && ($sib['qc_status'] ?? '') === 'LULUS';
            }
        }

        return false;
    }


    /** Exception domain lain diubah ke exception D3 agar controller web tidak bocor 500. */
    private function asD3Exception(Throwable $e): Throwable
    {
        if ($e instanceof DomainValidationException) {
            return $e;
        }
        if (method_exists($e, 'getErrorCode') && method_exists($e, 'getHttpStatus')) {
            return new DomainValidationException(
                (string) $e->getErrorCode(),
                $e->getMessage(),
                (int) $e->getHttpStatus(),
                method_exists($e, 'getErrors') ? (array) $e->getErrors() : []
            );
        }
        return $e;
    }

    /**
     * Qty terpakai nyata Perlengkapan QC hanya diisi QC Inspector saat
     * inspeksi. Production tidak boleh menyelipkannya lewat eksekusi WO,
     * termasuk baris rm/jasa bersarang atau simpan operator.
     *
     * @param array<string, mixed> $input
     */
    private function assertNoQcUsageInput(array $input): void
    {
        $forbidden = ['qc_consumables', 'qc_items', 'consumables', 'qty_used'];
        $scan = static function (array $rows) use (&$scan, $forbidden): bool {
            foreach ($rows as $key => $value) {
                if (is_string($key) && in_array(strtolower($key), $forbidden, true)) {
                    return true;
                }
                if (is_array($value) && $scan($value)) {
                    return true;
                }
            }
            return false;
        };
        if ($scan($input)) {
            throw DomainValidationException::forbidden('VAL-003', 'Production hanya mencatat hasil jadi. Qty terpakai nyata Perlengkapan QC hanya diisi QC Inspector saat inspeksi, bukan Production atau PPIC.');
        }
    }

    /** Production yang membuat PRO dan merilis/mengeksekusi WO L1-L3. */
    private function requireProductionActor(array $actor): void
    {
        $role = trim((string) ($actor['role_code'] ?? ''));
        if ($role !== 'production') {
            throw DomainValidationException::forbidden('VAL-003', 'Hanya Production Staff yang dapat merilis dan mengeksekusi Work Order. PPIC dan QC Inspector hanya memantau tahap ini.');
        }
        $this->requireActor($actor);
    }

    private function requireActor(array $actor): int
    {
        $actorId = (int) ($actor['id'] ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'Pengguna tidak valid.');
        }
        return $actorId;
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    private function recordAudit(string $action, int $woId, string $woNumber, array $actor, ?array $oldValues = null, ?array $newValues = null, ?string $idempotencyKey = null): void
    {
        $this->auditLog->record([
            'event_category' => 'TRANSACTION',
            'domain_code'    => 'D3',
            'action'         => $action,
            'status'         => 'SUCCESS',
            'entity_type'    => 'work_orders',
            'entity_id'      => $woId,
            'entity_label'   => $woNumber,
            'document_number' => $woNumber,
            'old_values'     => $oldValues,
            'new_values'     => $newValues,
            'payload'        => array_filter(
                ['source' => $idempotencyKey !== null ? 'api' : 'app', 'idempotency_key' => $idempotencyKey],
                static fn ($value): bool => $value !== null
            ),
            'source'         => $idempotencyKey !== null ? 'api' : 'app',
            'user_id'        => $this->requireActor($actor),
            'actor_username' => (string) ($actor['username'] ?? ''),
            'role_code'      => (string) ($actor['role_code'] ?? 'production'),
            'ip_address'     => (string) ($actor['ip'] ?? '127.0.0.1'),
            'user_agent'     => (string) ($actor['user_agent'] ?? 'cli'),
        ]);
    }
}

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
use App\Contracts\D4\WoQcRequirementServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\PgWorkOrderRepository;
use App\Modules\D3\Repositories\WorkOrderRepositoryInterface;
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
    private ?WoQcRequirementServiceInterface $woQcReq;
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
        ?WoQcRequirementServiceInterface $woQcReq = null,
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
        $this->woQcReq           = $woQcReq;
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
        $jasaItems = [];
        foreach ($snapshots as $snap) {
            if (($snap['item_type_snapshot'] ?? '') === 'JASA') {
                $jasaItems[] = $snap;
            } else {
                $rmItems[] = $snap;
            }
        }

        $woOrder = ['L1' => 1, 'L2' => 2, 'L3' => 3, 'QC' => 4];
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
        foreach ($rmItems as &$rm) {
            $extra             = $lanjutanIssued[(int) $rm['item_id']] ?? '0.0000';
            $rm['qty_spbb_lanjutan_issued'] = $extra;
            $rm['max_leftover']             = bcadd(PpicMasterService::decimal($rm['qty_required'], 4), $extra, 4);
            $reserveInitial                 = PpicMasterService::decimal($rm['qty_reserve'] ?? '0', 4);
            $reserveUsed                    = PpicMasterService::decimal($rm['qty_reserve_used'] ?? '0', 4);
            $rm['qty_reserve_initial']      = $reserveInitial;
            $rm['qty_reserve_used']         = $reserveUsed;
            $rm['qty_reserve_remaining']    = bccomp($reserveInitial, $reserveUsed, 4) > 0
                ? bcsub($reserveInitial, $reserveUsed, 4) : '0.0000';
        }
        unset($rm);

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

        $qcRequirements = [];
        if (($wo['wo_type'] ?? '') === 'QC') {
            try {
                $reqSvc         = $this->woQcReq ?? Services::woQcRequirement();
                $reqRes         = $reqSvc->getByWorkOrder($woId);
                $qcRequirements = $reqRes['items'] ?? $reqRes['data'] ?? [];
            } catch (Throwable) {
                $qcRequirements = [];
            }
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
        $isWoQc = ($wo['wo_type'] ?? '') === 'QC';
        $hasUnpostedSpbbAwal = $this->hasUnpostedSpbbAwal($spbbDocs);

        $shortageItems = [];
        if (! $isWoQc && (string) ($wo['status'] ?? '') === 'Pending Material' && $rmItems !== []) {
            try {
                $rmCheck = [];
                foreach ($rmItems as $rm) {
                    if (($rm['item_type_snapshot'] ?? '') === 'RM') {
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
            'jasa_items'      => $jasaItems,
            'spbb_documents'  => is_array($spbbDocs) ? $spbbDocs : [],
            'wh_prod_batches' => is_array($whProdBatches) ? $whProdBatches : [],
            'qc_inspections'  => $qcInspections,
            'qc_requirements' => is_array($qcRequirements) ? $qcRequirements : [],
            'can_release'     => $this->canReleaseGatekeeper($wo, $siblings),
            'can_execute_sequence' => $this->canReleaseGatekeeper($wo, $siblings),
            'has_unposted_spbb_awal' => $hasUnpostedSpbbAwal,
            'shortage_items'  => $shortageItems,
            // WO-QC bukan WO produksi biasa: Production hanya merilis
            // kebutuhan/SPBB-nya, penyelesaian lewat inspeksi QC Inspector.
            'is_wo_qc'        => $isWoQc,
            'can_execute'     => ! $isWoQc && in_array((string) $wo['status'], ['Released', 'In Progress', 'Rework'], true) && $this->canReleaseGatekeeper($wo, $siblings) && (! $hasUnpostedSpbbAwal || (string) $wo['status'] === 'Rework'),
            'inspection_ready' => $this->isInspectionReady($wo, $siblings),
            'display_status'   => $wo['display_status'] ?? (string) $wo['status'],
            'batch_number'     => $wo['batch_number'] ?? null,
            'reserve_exhausted' => $this->reserveExhausted($rmItems),
            'can_request_spbb_lanjutan' => ! $isWoQc && in_array((string) $wo['status'], ['In Progress', 'Rework'], true) && $this->reserveExhausted($rmItems),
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
            if (! in_array($wo['status'], ['Draft', 'Pending Material'], true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Hanya Work Order berstatus Draft atau Pending Material yang dapat dirilis.');
            }

            $siblings = $this->repo->findProWorkOrders((int) $wo['pro_id']);
            if (! $skipSequenceGate && ! $this->canReleaseGatekeeper($wo, $siblings)) {
                throw DomainValidationException::unprocessable('VAL-002', 'WO tahap sebelumnya harus Completed dan Lulus QC terlebih dahulu.');
            }

            $now = \App\Libraries\AppClock::dbNowWib();
            $batchNumber = $this->ensureProductionBatch((int) $wo['pro_id'], $now);

            if ($wo['wo_type'] === 'QC') {
                $this->repo->updateWorkOrder($woId, [
                    'status'      => 'Released',
                    'released_by' => $this->requireActor($actor),
                    'released_at' => $now,
                    'updated_at'  => $now,
                ]);
                $items = [];
                try {
                    $reqSvc = $this->woQcReq ?? Services::woQcRequirement();
                    $reqRes = $reqSvc->getByWorkOrder($woId);
                    $items  = $reqRes['items'] ?? $reqRes['data'] ?? [];
                } catch (Throwable) {
                    $items = [];
                }
                $snapshots = $this->repo->findWoSnapshots($woId);
                if (! is_array($items) || $items === []) {
                    foreach ($snapshots as $snap) {
                        if (($snap['item_type_snapshot'] ?? '') === 'QC_CONSUMABLE'
                            && bccomp(PpicMasterService::decimal($snap['qty_required'] ?? '0', 4), '0.0000', 4) > 0) {
                            $items[] = [
                                'item_id'      => (int) $snap['item_id'],
                                'qty_required' => $snap['qty_required'],
                            ];
                        }
                    }
                }
                if (! is_array($items) || $items === []) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Kebutuhan consumable WO-QC belum diisi di Master BOM L4 maupun form Kebutuhan WO-QC (API-29).');
                }

                $snapCost  = [];
                foreach ($snapshots as $snap) {
                    $snapCost[(int) $snap['item_id']] = PpicMasterService::decimal($snap['standard_cost_snapshot'] ?? '0', 2);
                }
                $spbbByItem = [];
                foreach ($items as $it) {
                    $itemId = (int) ($it['item_id'] ?? 0);
                    $qty    = PpicMasterService::decimal($it['qty_required'] ?? $it['qty_requested'] ?? '0', 4);
                    if ($itemId <= 0 || bccomp($qty, '0.0000', 4) <= 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Kebutuhan consumable WO-QC tidak valid (API-29).');
                    }
                    if (isset($spbbByItem[$itemId])) {
                        $spbbByItem[$itemId]['qty_requested'] = bcadd($spbbByItem[$itemId]['qty_requested'], $qty, 4);
                    } else {
                        $spbbByItem[$itemId] = [
                            'item_id'                => $itemId,
                            'qty_requested'          => $qty,
                            'standard_cost_snapshot' => $snapCost[$itemId] ?? '0.00',
                        ];
                    }
                }
                ($this->spbbRequest ?? Services::spbbRequest())->createRequest([
                    'spbb_type'     => 'WO_QC',
                    'pro_id'        => (int) $wo['pro_id'],
                    'wo_id'         => $woId,
                    'requested_by'  => $this->requireActor($actor),
                    'request_notes' => 'SPBB kebutuhan uji mutu ' . $wo['wo_number'],
                    'items'         => array_values($spbbByItem),
                ], 'spbb-wo-qc-wo-' . $woId);
            } else {
                $snapshots = $this->repo->findWoSnapshots($woId);
                // Gabung snapshot item yang sama agar saldo WH-PROD tidak
                // dialokasikan dobel untuk baris duplikat.
                $rmCheck = [];
                $rmSnaps = [];
                foreach ($snapshots as $snap) {
                    if (($snap['item_type_snapshot'] ?? '') === 'RM') {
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
                    $availSvc = $this->inventoryAvail ?? Services::inventoryAvailability();
                    $avail    = $availSvc->checkRmStock($rmCheck);

                    $availItems = $avail['items'] ?? [];
                    if ($availItems === []) {
                        $availItems = $rmCheck;
                    }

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
                        $qtyReq     = PpicMasterService::decimal($availItem['qty_required'] ?? '0', 4);
                        $fromWhProd = PpicMasterService::decimal(
                            $availItem['recommended_from_wh_prod'] ?? $availItem['wh_prod_active_qty'] ?? '0',
                            4
                        );
                        if (bccomp($fromWhProd, $qtyReq, 4) > 0) {
                            $fromWhProd = $qtyReq;
                        }
                        $nettoSpbb = isset($availItem['net_spbb_qty'])
                            ? PpicMasterService::decimal($availItem['net_spbb_qty'], 4)
                            : bcsub($qtyReq, $fromWhProd, 4);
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
                'display_status' => ($wo['wo_type'] ?? '') === 'QC' ? 'Menunggu L3 Pengemasan' : 'Siap Dikerjakan',
                'batch_number' => $batchNumber,
                'message'      => 'Work Order ' . $wo['wo_number'] . ' berhasil dirilis.',
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $this->asD3Exception($e);
        }
    }

    /**
     * Merilis seluruh WO (L1, L2, L3, dan WO-QC) yang masih Draft / Pending Material sekaligus di awal PRO.
     *
     * @return array{released_count: int, pending_count: int, results: list<array{wo_number: string, released: bool, status: string, message: string}>}
     */
    public function releaseAllForPro(int $proId, array $actor, ?string $idempotencyKey = null): array
    {
        $this->requireProductionActor($actor);
        $cleanKey = null;
        if ($idempotencyKey !== null) {
            $guard    = $this->idempotency ?? Services::idempotencyGuard();
            $cleanKey = $guard->requireKey($idempotencyKey);
            $guard->assertUniqueInAuditLog('D3', 'RELEASE_ALL_WO', $cleanKey);
        }
        $wos = $this->repo->findProWorkOrders($proId);
        if ($wos === []) {
            throw DomainValidationException::notFound('VAL-004', 'Work Order untuk PRO ini tidak ditemukan.');
        }

        $releasedCount = 0;
        $pendingCount  = 0;
        $results       = [];
        foreach ($wos as $wo) {
            if (! in_array((string) ($wo['status'] ?? ''), ['Draft', 'Pending Material'], true)) {
                continue;
            }
            $res = $this->releaseWorkOrder((int) $wo['id'], $actor, true);
            if ($res['released']) {
                $releasedCount++;
            } else {
                $pendingCount++;
            }
            $results[] = [
                'wo_number' => (string) ($wo['wo_number'] ?? ''),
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
            'results'        => $results,
        ];
    }

    /** @param array<string, mixed> $input */
    public function executeWorkOrder(int $woId, array $input, array $actor, ?string $idempotencyKey = null): array
    {
        $this->requireProductionActor($actor);
        $cleanKey = null;
        if ($idempotencyKey !== null) {
            $guard    = $this->idempotency ?? Services::idempotencyGuard();
            $cleanKey = $guard->requireKey($idempotencyKey);
            $guard->assertUniqueInAuditLog('D3', 'EXECUTE_WO', $cleanKey);
            $guard->assertUniqueInAuditLog('D3', 'REWORK_WO', $cleanKey);
        }
        $submitAction = is_scalar($input['submit_action'] ?? null) ? (string) $input['submit_action'] : 'complete';
        $isComplete   = $submitAction === 'complete';
        $wasRework    = false;

        $this->db->transBegin();
        try {
            $wo = $this->repo->lockWorkOrder($woId);
            if ($wo === null) {
                throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
            }
            if (($wo['wo_type'] ?? '') === 'QC') {
                throw DomainValidationException::forbidden('VAL-003', 'WO-QC bukan Work Order produksi biasa. Production hanya merilis kebutuhan dan SPBB WO-QC; penyelesaian WO-QC dilakukan QC Inspector melalui inspeksi QC.');
            }
            if ($submitAction === 'save_operator') {
                // Nama operator boleh diubah Production sebelum WO selesai,
                // walaupun eksekusi terkunci urutan tahap atau SPBB.
                if (! in_array($wo['status'], ['Draft', 'Pending Material', 'Released', 'In Progress', 'Rework'], true)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'WO sudah selesai, nama operator terkunci.');
                }
                $operatorOnly = is_scalar($input['operator_name'] ?? null) ? trim((string) $input['operator_name']) : '';
                if ($operatorOnly === '') {
                    throw DomainValidationException::unprocessable('VAL-002', 'Nama operator wajib diisi.');
                }
                if (mb_strlen($operatorOnly) > 120) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Nama operator maksimal 120 karakter.');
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
            if (! in_array($wo['status'], ['Released', 'In Progress', 'Rework'], true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Work Order hanya bisa dieksekusi pada status Released, In Progress, atau Rework.');
            }
            $siblings = $this->repo->findProWorkOrders((int) $wo['pro_id']);
            if (! $this->canReleaseGatekeeper($wo, $siblings)) {
                throw DomainValidationException::unprocessable('VAL-002', 'WO tahap sebelumnya harus Completed dan Lulus QC terlebih dahulu sebelum tahap ini dieksekusi.');
            }
            $wasRework = $wo['status'] === 'Rework';
            if (! $wasRework && $this->hasUnpostedSpbbAwal($this->fetchSpbbDocs($woId))) {
                throw DomainValidationException::unprocessable('VAL-002', 'SPBB Awal belum diposting oleh Gudang (D2). Tunggu Warehouse memposting SPBB di menu Warehouse -> SPBB FEFO sebelum mengeksekusi WO.');
            }

            $qtyOutput = $this->strictDecimal($input['qty_output'] ?? '0', 'Qty output aktual');
            $operator  = is_scalar($input['operator_name'] ?? null) ? trim((string) $input['operator_name']) : '';
            $notes     = is_scalar($input['execution_notes'] ?? null) ? trim((string) $input['execution_notes']) : '';
            $varianceReason = is_scalar($input['variance_reason'] ?? null) ? trim((string) $input['variance_reason']) : '';
            if ($varianceReason === '' && $notes !== '') {
                $varianceReason = $notes;
            }
            foreach (['qty_good', 'qty_reject', 'qty_rework', 'hpp', 'standard_cost', 'price', 'margin'] as $forbiddenField) {
                if (array_key_exists($forbiddenField, $input)) {
                    throw DomainValidationException::forbidden('VAL-003', 'Production hanya mencatat hasil jadi. Qty bagus, reject, rework, HPP, dan harga tidak diisi Production.');
                }
            }

            if (bccomp($qtyOutput, '0.0000', 4) < 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty output aktual tidak boleh negatif.');
            }
            $outputUom = strtoupper(trim((string) ($wo['output_uom'] ?? 'PCS')));
            if ($outputUom === 'PCS' && preg_match('/\.[0-9]*[1-9]/', $qtyOutput) === 1) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty output aktual (PCS) harus berupa bilangan bulat tanpa koma/desimal.');
            }
            if ($isComplete && bccomp($qtyOutput, '0.0000', 4) <= 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty output aktual harus lebih dari 0 untuk menyelesaikan WO.');
            }
            $dispositioned = bcadd(
                PpicMasterService::decimal($wo['qty_good'] ?? '0', 4),
                PpicMasterService::decimal($wo['qty_reject'] ?? '0', 4),
                4
            );
            if (bccomp($qtyOutput, $dispositioned, 4) < 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Hasil jadi tidak boleh lebih kecil dari qty bagus dan reject yang sudah ditetapkan QC.');
            }
            if ($isComplete && bccomp($qtyOutput, PpicMasterService::decimal($wo['qty_target'] ?? '0', 4), 4) !== 0
                && $varianceReason === '' && trim((string) ($wo['variance_reason'] ?? '')) === '') {
                throw DomainValidationException::unprocessable('VAL-002', 'Alasan selisih hasil jadi dari target wajib diisi.', ['variance_reason' => ['Alasan selisih wajib diisi bila hasil jadi tidak sama dengan target.']]);
            }

            $tz        = \App\Libraries\AppClock::timezone();
            $nowDt     = \App\Libraries\AppClock::nowWib();
            $startedDt = $this->parseExecutionTime($input['started_at'] ?? null, 'Waktu mulai', $tz);
            $compDt    = $this->parseExecutionTime($input['completed_at'] ?? null, 'Waktu selesai', $tz);
            foreach (['Waktu mulai' => $startedDt, 'Waktu selesai' => $compDt] as $label => $dt) {
                if ($dt !== null && $dt > $nowDt) {
                    throw DomainValidationException::unprocessable('VAL-002', $label . ' tidak boleh di masa depan.');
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
                throw DomainValidationException::unprocessable('VAL-002', 'Waktu selesai tidak boleh lebih awal dari waktu mulai.');
            }

            $snapshots   = $this->repo->findWoSnapshots($woId);
            $rmInput     = is_array($input['rm'] ?? null) ? $input['rm'] : [];
            $jasaInput   = is_array($input['jasa'] ?? null) ? $input['jasa'] : [];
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
            $lanjutanIssued = $this->issuedQtyByItem($this->fetchSpbbDocs($woId), 'LANJUTAN');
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
                    $rowIn = is_array($jasaInput[$snapId] ?? null) ? $jasaInput[$snapId] : [];
                    if ($rowIn === []) {
                        // API boleh mengirim jasa sebagai list per item_id,
                        // pemanggil API tidak wajib tahu snapshot_id internal.
                        foreach ($jasaInput as $candidate) {
                            if (is_array($candidate) && (int) ($candidate['item_id'] ?? 0) === $itemId) {
                                $rowIn = $candidate;
                                break;
                            }
                        }
                    }
                    $prevStart = isset($snap['meter_start']) && $snap['meter_start'] !== null
                        ? PpicMasterService::decimal($snap['meter_start'], 4) : null;
                    $prevEnd = isset($snap['meter_end']) && $snap['meter_end'] !== null
                        ? PpicMasterService::decimal($snap['meter_end'], 4) : null;
                    $prevConsumed = PpicMasterService::decimal($snap['qty_consumed'] ?? '0', 4);

                    $rawStart   = is_scalar($rowIn['meter_start'] ?? null) ? trim((string) $rowIn['meter_start']) : '';
                    $rawEnd     = is_scalar($rowIn['meter_end'] ?? null) ? trim((string) $rowIn['meter_end']) : '';
                    $meterStart = $rawStart !== '' ? $this->strictDecimal($rawStart, 'Meter awal utilitas') : null;
                    $meterEnd   = $rawEnd !== '' ? $this->strictDecimal($rawEnd, 'Meter akhir utilitas') : null;

                    if (($meterStart === null) !== ($meterEnd === null)) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Meter awal dan meter akhir utilitas harus diisi berpasangan.');
                    }
                    if ($meterStart !== null && bccomp($meterStart, '0.0000', 4) < 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Meter awal utilitas tidak boleh negatif.');
                    }
                    if ($meterEnd !== null && bccomp($meterEnd, '0.0000', 4) < 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Meter akhir utilitas tidak boleh negatif.');
                    }
                    if ($meterStart !== null && $meterEnd !== null && bccomp($meterEnd, $meterStart, 4) < 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Meter akhir utilitas harus >= meter awal.');
                    }

                    if ($meterStart === null || $meterEnd === null) {
                        if ($isComplete && ($prevStart === null || $prevEnd === null)) {
                            throw DomainValidationException::unprocessable('VAL-002', 'Meter awal dan meter akhir utilitas wajib diisi saat menyelesaikan WO.');
                        }
                        // Tanpa bacaan baru (Simpan Progres atau Rework), pemakaian sebelumnya dipertahankan.
                        $qtyConsumed = $wasRework || bccomp($prevConsumed, '0.0000', 4) > 0
                            ? $prevConsumed
                            : PpicMasterService::decimal($snap['qty_required'], 4);
                        $meterStart  = $prevStart;
                        $meterEnd    = $prevEnd;
                    } elseif ($wasRework && $prevStart !== null && $prevEnd !== null
                        && bccomp($meterStart, $prevStart, 4) === 0 && bccomp($meterEnd, $prevEnd, 4) === 0) {
                        // Form terisi bacaan lama dan tidak diubah: belum ada
                        // pemakaian perbaikan baru, jangan dihitung dobel.
                        $qtyConsumed = $prevConsumed;
                    } elseif ($wasRework && $prevEnd !== null) {
                        if (bccomp($meterStart, $prevEnd, 4) < 0) {
                            throw DomainValidationException::unprocessable('VAL-002', 'Meter awal perbaikan harus >= meter akhir pemakaian sebelumnya agar histori utilitas tidak ditimpa.');
                        }
                        // Pemakaian JASA selama Rework bersifat kumulatif.
                        $qtyConsumed = bcadd($prevConsumed, bcsub($meterEnd, $meterStart, 4), 4);
                        $meterStart  = $prevStart ?? $meterStart;
                    } else {
                        $qtyConsumed = bcsub($meterEnd, $meterStart, 4);
                    }
                    $subtotal    = bcmul($qtyConsumed, $stdCost, 2);
                    $hppOverhead = bcadd($hppOverhead, $subtotal, 2);

                    $this->repo->updateWoSnapshot($snapId, [
                        'meter_start'   => $meterStart,
                        'meter_end'     => $meterEnd,
                        'qty_consumed'  => $qtyConsumed,
                        'subtotal_cost' => $subtotal,
                    ]);
                    $newValues['snapshots'][] = [
                        'snapshot_id' => $snapId, 'item_id' => $itemId,
                        'qty_consumed' => $qtyConsumed,
                        'meter_start' => $meterStart, 'meter_end' => $meterEnd,
                    ];
                } elseif ($type === 'QC_CONSUMABLE') {
                    // Constraint DB: QC_CONSUMABLE tidak punya sisa WH-PROD.
                    $rowIn       = is_array($rmInput[$snapId] ?? null) ? $rmInput[$snapId] : [];
                    $qtyLeftover = array_key_exists('qty_leftover', $rowIn)
                        ? $this->strictDecimal($rowIn['qty_leftover'], 'Qty sisa consumable QC')
                        : '0.0000';
                    if (bccomp($qtyLeftover, '0.0000', 4) !== 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Consumable QC (' . ($snap['item_code'] ?? '') . ') tidak memiliki sisa layak pakai di WH-PROD, qty sisa harus 0.');
                    }
                    $qtyConsumed = PpicMasterService::decimal($snap['qty_required'], 4);
                    $subtotal    = bcmul($qtyConsumed, $stdCost, 2);
                    $hppMaterial = bcadd($hppMaterial, $subtotal, 2);

                    $this->repo->updateWoSnapshot($snapId, [
                        'qty_leftover'  => '0.0000',
                        'qty_consumed'  => $qtyConsumed,
                        'subtotal_cost' => $subtotal,
                    ]);
                    $newValues['snapshots'][] = [
                        'snapshot_id' => $snapId, 'item_id' => $itemId,
                        'qty_leftover' => '0.0000', 'qty_consumed' => $qtyConsumed,
                    ];
                } else {
                    $rowIn       = is_array($rmInput[$snapId] ?? null) ? $rmInput[$snapId] : [];
                    $qtyLeftover = array_key_exists('qty_leftover', $rowIn)
                        ? $this->strictDecimal($rowIn['qty_leftover'], 'Qty sisa bahan layak pakai')
                        : PpicMasterService::decimal($snap['qty_leftover'] ?? '0', 4);
                    if (bccomp($qtyLeftover, '0.0000', 4) < 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Qty sisa bahan layak pakai tidak boleh negatif.');
                    }
                    $qtyReq = PpicMasterService::decimal($snap['qty_required'], 4);
                    // Bahan tambahan lanjutan dialokasikan ke snapshot item ini
                    // satu kali saja bila ada baris duplikat.
                    $extra = '0.0000';
                    if (! isset($lanjutanUsed[$itemId])) {
                        $extra                 = $lanjutanIssued[$itemId] ?? '0.0000';
                        $lanjutanUsed[$itemId] = true;
                    }
                    $maxLeftover = bcadd($qtyReq, $extra, 4);
                    if (bccomp($qtyLeftover, $maxLeftover, 4) > 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Qty sisa bahan (' . ($snap['item_code'] ?? '') . ') tidak boleh melebihi kebutuhan ditambah SPBB Lanjutan yang sudah diposting (' . $maxLeftover . ').');
                    }
                    $qtyConsumed = bcsub($maxLeftover, $qtyLeftover, 4);
                    $subtotal    = bcmul($qtyConsumed, $stdCost, 2);
                    $hppMaterial = bcadd($hppMaterial, $subtotal, 2);

                    $qtyRecipe = PpicMasterService::decimal($snap['qty_recipe'] ?? $qtyReq, 4);
                    $qtyReserve = PpicMasterService::decimal($snap['qty_reserve'] ?? '0', 4);
                    $reserveUsedRaw = bcsub($qtyConsumed, $qtyRecipe, 4);
                    $qtyReserveUsed = bccomp($reserveUsedRaw, '0.0000', 4) < 0
                        ? '0.0000'
                        : (bccomp($reserveUsedRaw, $qtyReserve, 4) > 0 ? $qtyReserve : $reserveUsedRaw);
                    $this->repo->updateWoSnapshot($snapId, [
                        'qty_leftover'  => $qtyLeftover,
                        'qty_consumed'  => $qtyConsumed,
                        'qty_reserve_used' => $qtyReserveUsed,
                        'subtotal_cost' => $subtotal,
                    ]);
                    $newValues['snapshots'][] = [
                        'snapshot_id' => $snapId, 'item_id' => $itemId,
                        'qty_leftover' => $qtyLeftover, 'qty_consumed' => $qtyConsumed,
                        'qty_reserve_used' => $qtyReserveUsed,
                        'qty_reserve_remaining' => bcsub($qtyReserve, $qtyReserveUsed, 4),
                        'qty_spbb_lanjutan_issued' => $extra,
                    ];
                }
            }

            $overheadRate = PpicMasterService::decimal($wo['overhead_rate_snapshot'] ?? '0', 2);
            if (bccomp($hppOverhead, '0.00', 2) === 0 && bccomp($overheadRate, '0.00', 2) > 0) {
                $basisQty    = bccomp($qtyOutput, '0.0000', 4) > 0 ? $qtyOutput : PpicMasterService::decimal($wo['qty_target'], 4);
                $hppOverhead = bcmul($overheadRate, $basisQty, 2);
            }

            $newStatus = $isComplete ? 'Completed' : ($wasRework ? 'Rework' : 'In Progress');
            $now       = $nowDt->format('Y-m-d H:i:sP');

            $updateWo = [
                'status'                => $newStatus,
                'qty_output'            => $qtyOutput,
                'operator_name'         => $operator !== '' ? $operator : (trim((string) ($wo['operator_name'] ?? '')) !== '' ? $wo['operator_name'] : (trim((string) ($actor['full_name'] ?? $actor['name'] ?? $actor['username'] ?? '')) ?: null)),
                'execution_notes'       => $notes !== '' ? $notes : $wo['execution_notes'],
                'variance_reason'       => $varianceReason !== '' ? $varianceReason : ($wo['variance_reason'] ?? null),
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

            $newValues['status']     = $newStatus;
            $newValues['qty_output'] = $qtyOutput;
            $newValues['variance_qty'] = bcsub($qtyOutput, PpicMasterService::decimal($wo['qty_target'] ?? '0', 4), 4);
            $newValues['variance_reason'] = $varianceReason !== '' ? $varianceReason : ($wo['variance_reason'] ?? null);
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
     * API-22: gate QC WO. Lulus QC pada WO Completed memposting konsumsi
     * neto WH-PROD (API-12) dalam transaksi yang sama; gagal QC masuk Rework.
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
        $varianceReason = trim((string) ($payload['variance_reason'] ?? ''));
        if ($qcStatus === 'TIDAK_LULUS' && $notes === '') {
            throw DomainValidationException::unprocessable('VAL-137', 'Catatan temuan QC wajib diisi apabila qc_status = TIDAK_LULUS.', ['notes' => ['Catatan temuan wajib diisi ketika status TIDAK LULUS.']]);
        }
        if ($inspectorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'inspector_id wajib diisi.');
        }
        $gateRole = trim((string) ($payload['role_code'] ?? ''));
        if ($gateRole !== '' && $gateRole !== 'qc_inspector') {
            throw DomainValidationException::forbidden('VAL-003', 'Hanya QC Inspector yang dapat menetapkan hasil inspeksi QC.');
        }

        $cleanKey = null;
        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $guard    = $this->idempotency ?? Services::idempotencyGuard();
            $cleanKey = $guard->requireKey($idempotencyKey);
            $guard->assertUniqueInAuditLog('D3', 'WO_QC_GATE', $cleanKey);
        }

        $managedTx = $this->db->transDepth === 0;
        if ($managedTx) {
            $this->db->transBegin();
        }

        try {
            $wo = $this->repo->lockWorkOrder($woId);
            if ($wo === null) {
                throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
            }
            if ((string) $wo['qc_status'] === 'LULUS') {
                throw DomainValidationException::conflict('VAL-136', 'Work Order ' . $wo['wo_number'] . ' sudah berstatus LULUS dan bersifat final (tidak dapat diubah lagi).');
            }
            $isWoQc   = (string) ($wo['wo_type'] ?? '') === 'QC';
            $siblings = $this->repo->findProWorkOrders((int) $wo['pro_id']);
            $l3 = null;
            foreach ($siblings as $sibling) {
                if ((string) ($sibling['wo_type'] ?? '') === 'L3') {
                    $l3 = $sibling;
                    break;
                }
            }
            if ($isWoQc) {
                // Kebutuhan WO-QC boleh dirilis lebih awal, tetapi inspeksi
                // hanya sah sesudah L3 selesai dan lulus QC tahapnya.
                if (! in_array((string) $wo['status'], ['Released', 'In Progress', 'Rework', 'Completed'], true)
                    || ! in_array((string) $wo['qc_status'], ['PENDING', 'TIDAK_LULUS'], true)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'WO-QC hanya dapat diinspeksi pada status Released, In Progress, Rework, atau Completed dengan QC PENDING atau TIDAK_LULUS.');
                }
                if ($l3 === null || (string) ($l3['status'] ?? '') !== 'Completed' || (string) ($l3['qc_status'] ?? '') !== 'LULUS') {
                    throw DomainValidationException::unprocessable('VAL-002', 'Inspeksi WO-QC ditahan sampai L3 Pengemasan selesai dan lulus QC.');
                }
            } elseif ((string) $wo['status'] !== 'Completed') {
                throw DomainValidationException::unprocessable('VAL-002', 'Gate QC hanya dapat diproses untuk Work Order berstatus Completed.');
            }

            $now         = \App\Libraries\AppClock::dbNowWib();
            $batchNumber = $this->ensureProductionBatch((int) $wo['pro_id'], $now);
            $qtyTarget   = PpicMasterService::decimal($wo['qty_target'] ?? '0', 4);
            $oldGood     = PpicMasterService::decimal($wo['qty_good'] ?? '0', 4);
            $oldReject   = PpicMasterService::decimal($wo['qty_reject'] ?? '0', 4);
            $finishedQty = $isWoQc
                ? PpicMasterService::decimal($l3['qty_good'] ?? $wo['qty_target'] ?? '0', 4)
                : PpicMasterService::decimal($wo['qty_output'] ?? '0', 4);
            $remainingQty = bcsub($finishedQty, bcadd($oldGood, $oldReject, 4), 4);
            if (bccomp($remainingQty, '0.0000', 4) < 0) {
                $remainingQty = '0.0000';
            }

            $hasDisposition = array_key_exists('qty_good', $payload)
                || array_key_exists('qty_reject', $payload)
                || array_key_exists('qty_rework', $payload)
                || array_key_exists('qty_inspected', $payload);
            if ($hasDisposition) {
                $qtyGoodInspected = $this->strictDecimal($payload['qty_good'] ?? '0', 'Qty bagus QC');
                $qtyRejectInspected = $this->strictDecimal($payload['qty_reject'] ?? '0', 'Qty reject QC');
                $qtyReworkInspected = $this->strictDecimal($payload['qty_rework'] ?? '0', 'Qty rework QC');
                $qtyInspected = array_key_exists('qty_inspected', $payload)
                    ? $this->strictDecimal($payload['qty_inspected'], 'Qty diperiksa QC')
                    : bcadd(bcadd($qtyGoodInspected, $qtyRejectInspected, 4), $qtyReworkInspected, 4);
            } else {
                // Pemanggil lama yang hanya mengirim lulus atau tidak lulus
                // tetap jalan, seluruh sisa hasil jadi menjadi disposition.
                $qtyInspected = $remainingQty;
                $qtyGoodInspected = $qcStatus === 'LULUS' ? $remainingQty : '0.0000';
                $qtyRejectInspected = '0.0000';
                $qtyReworkInspected = $qcStatus === 'TIDAK_LULUS' ? $remainingQty : '0.0000';
            }
            foreach (['Qty diperiksa QC' => $qtyInspected, 'Qty bagus QC' => $qtyGoodInspected, 'Qty reject QC' => $qtyRejectInspected, 'Qty rework QC' => $qtyReworkInspected] as $label => $value) {
                if (bccomp($value, '0.0000', 4) < 0) {
                    throw DomainValidationException::unprocessable('VAL-002', $label . ' tidak boleh negatif.');
                }
                if (in_array((string) $wo['wo_type'], ['L3', 'QC'], true) && preg_match('/\.[0-9]*[1-9]/', $value) === 1) {
                    throw DomainValidationException::unprocessable('VAL-002', $label . ' (PCS) harus bilangan bulat.');
                }
            }
            if (bccomp(bcadd(bcadd($qtyGoodInspected, $qtyRejectInspected, 4), $qtyReworkInspected, 4), $qtyInspected, 4) !== 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty bagus ditambah reject ditambah rework harus sama dengan qty diperiksa QC.');
            }
            if (bccomp($qtyInspected, $remainingQty, 4) !== 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty diperiksa QC harus sama dengan sisa hasil jadi yang belum ditetapkan QC (' . $remainingQty . ').');
            }
            if ($qcStatus === 'TIDAK_LULUS' && bccomp($qtyGoodInspected, '0.0000', 4) > 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Parameter QC tidak lulus, qty bagus harus 0. Tetapkan hasil ke reject atau rework.');
            }

            $sampleMin = null;
            $sampleAvg = null;
            if (in_array((string) $wo['wo_type'], ['L3', 'QC'], true)) {
                if (isset($payload['sample_weight_min_g']) && $payload['sample_weight_min_g'] !== '') {
                    $sampleMin = bcadd($this->strictDecimal($payload['sample_weight_min_g'], 'Berat sampel minimum'), '0', 2);
                }
                if (isset($payload['sample_weight_avg_g']) && $payload['sample_weight_avg_g'] !== '') {
                    $sampleAvg = bcadd($this->strictDecimal($payload['sample_weight_avg_g'], 'Berat sampel rata rata'), '0', 2);
                }
                $netWeight = PpicMasterService::decimal($wo['net_weight_grams'] ?? '100', 2);
                if (bccomp($netWeight, '0.00', 2) <= 0) {
                    $netWeight = '100.00';
                }
                if ($sampleMin !== null && bccomp($sampleMin, $netWeight, 2) < 0 && bccomp($qtyGoodInspected, '0.0000', 4) > 0) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Berat sampel minimum di bawah standar ' . $netWeight . 'g, qty bagus tidak boleh ditetapkan lulus.');
                }
                if ($sampleMin !== null && $sampleAvg !== null && bccomp($sampleAvg, $sampleMin, 2) < 0) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Berat sampel rata rata tidak boleh lebih kecil dari berat sampel minimum.');
                }
            }

            $newQtyGood   = bcadd($oldGood, $qtyGoodInspected, 4);
            $newQtyReject = bcadd($oldReject, $qtyRejectInspected, 4);
            $newQtyRework = $qtyReworkInspected;
            if (bccomp($newQtyRework, '0.0000', 4) > 0) {
                $qcStatus = 'TIDAK_LULUS';
                $newWoStatus = 'Rework';
            } elseif (bccomp($newQtyGood, '0.0000', 4) > 0 && $qcStatus === 'LULUS') {
                $newWoStatus = 'Completed';
            } else {
                $qcStatus = 'TIDAK_LULUS';
                $newWoStatus = 'Completed';
            }
            if ($qcStatus === 'TIDAK_LULUS' && $notes === '') {
                throw DomainValidationException::unprocessable('VAL-137', 'Catatan temuan QC wajib diisi apabila hasil QC tidak lulus atau ada rework.');
            }
            $effectiveVarianceReason = $varianceReason !== '' ? $varianceReason : trim((string) ($wo['variance_reason'] ?? ''));
            if (bccomp($newQtyGood, $qtyTarget, 4) !== 0 && $effectiveVarianceReason === '') {
                throw DomainValidationException::unprocessable('VAL-002', 'Alasan selisih qty bagus QC dari target wajib diisi.', ['variance_reason' => ['Alasan variansi wajib diisi.']]);
            }

            $gateUpdate = [
                'qc_status'       => $qcStatus,
                'status'          => $newWoStatus,
                'qty_output'      => $finishedQty,
                'qty_good'        => $newQtyGood,
                'qty_reject'      => $newQtyReject,
                'qty_rework'      => $newQtyRework,
                'variance_reason' => $effectiveVarianceReason !== '' ? $effectiveVarianceReason : null,
                'updated_at'      => $now,
            ];
            if ($isWoQc && $qcStatus === 'LULUS') {
                $gateUpdate['completed_at'] = $now;
                if (empty($wo['started_at'])) {
                    $gateUpdate['started_at'] = $now;
                }
            }
            $this->repo->updateWorkOrder($woId, $gateUpdate);

            if ($qcStatus === 'LULUS') {
                $this->adjustNextStageTarget($wo, $siblings, $newQtyGood, $now);
            }

            $consumption = null;
            if ($qcStatus === 'LULUS') {
                if ($isWoQc) {
                    $this->finalizeWoQcConsumables($wo);
                }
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
                    'qty_inspected'  => $qtyInspected,
                    'qty_good'       => $newQtyGood,
                    'qty_reject'     => $newQtyReject,
                    'qty_rework'     => $newQtyRework,
                    'variance_qty'   => bcsub($newQtyGood, $qtyTarget, 4),
                    'variance_reason' => $effectiveVarianceReason,
                    'sample_weight_min_g' => $sampleMin,
                    'sample_weight_avg_g' => $sampleAvg,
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
                    'L3'    => 'QC',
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
                'qty_inspected'       => $qtyInspected,
                'qty_good'            => $newQtyGood,
                'qty_reject'          => $newQtyReject,
                'qty_rework'          => $newQtyRework,
                'variance_qty'        => bcsub($newQtyGood, $qtyTarget, 4),
                'variance_reason'     => $effectiveVarianceReason,
                'sample_weight_min_g' => $sampleMin,
                'sample_weight_avg_g' => $sampleAvg,
                'wh_prod_consume'     => $consumption,
            ];
        } catch (Throwable $e) {
            if ($managedTx && $this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            throw $this->asD3Exception($e);
        }
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function enrichWorkOrderRow(array $row): array
    {
        $target = PpicMasterService::decimal($row['qty_target'] ?? '0', 4);
        $output = PpicMasterService::decimal($row['qty_output'] ?? '0', 4);
        $good = PpicMasterService::decimal($row['qty_good'] ?? '0', 4);
        $row['qty_target'] = $target;
        $row['qty_output'] = $output;
        $row['qty_good'] = $good;
        $row['qty_reject'] = PpicMasterService::decimal($row['qty_reject'] ?? '0', 4);
        $row['qty_rework'] = PpicMasterService::decimal($row['qty_rework'] ?? '0', 4);
        $row['variance_qty'] = bcsub($good, $target, 4);
        $row['finished_variance_qty'] = bcsub($output, $target, 4);
        $row['display_status'] = $this->displayStatus($row);
        $row['inspection_ready'] = $this->isInspectionReady($row);
        return $row;
    }

    /** @param array<string, mixed> $wo @param list<array<string, mixed>>|null $siblings */
    private function isInspectionReady(array $wo, ?array $siblings = null): bool
    {
        $type = (string) ($wo['wo_type'] ?? '');
        $status = (string) ($wo['status'] ?? '');
        $qcStatus = (string) ($wo['qc_status'] ?? '');
        if ($qcStatus === 'LULUS') {
            return false;
        }
        if ($type !== 'QC') {
            return $status === 'Completed' && in_array($qcStatus, ['PENDING', 'TIDAK_LULUS'], true);
        }
        if (! in_array($status, ['Released', 'In Progress', 'Rework', 'Completed'], true)
            || ! in_array($qcStatus, ['PENDING', 'TIDAK_LULUS'], true)) {
            return false;
        }
        $l3Status = (string) ($wo['l3_status'] ?? '');
        $l3QcStatus = (string) ($wo['l3_qc_status'] ?? '');
        if ($siblings !== null) {
            foreach ($siblings as $sibling) {
                if ((string) ($sibling['wo_type'] ?? '') === 'L3') {
                    $l3Status = (string) ($sibling['status'] ?? '');
                    $l3QcStatus = (string) ($sibling['qc_status'] ?? '');
                    break;
                }
            }
        }
        return $l3Status === 'Completed' && $l3QcStatus === 'LULUS';
    }

    /** @param array<string, mixed> $wo */
    private function displayStatus(array $wo): string
    {
        $type = (string) ($wo['wo_type'] ?? '');
        $status = (string) ($wo['status'] ?? '');
        $qcStatus = (string) ($wo['qc_status'] ?? '');
        if ($type === 'QC' && $qcStatus !== 'LULUS' && ! $this->isInspectionReady($wo)) {
            return 'Menunggu L3 Pengemasan';
        }
        if ($type === 'QC' && $this->isInspectionReady($wo)) {
            return 'Menunggu QC Inspector';
        }
        return match ($status) {
            'Draft' => 'Belum Dirilis',
            'Pending Material' => 'Menunggu Bahan',
            'Released' => 'Siap Dikerjakan',
            'In Progress' => 'Sedang Dikerjakan',
            'Rework' => 'Rework',
            'Completed' => $qcStatus === 'PENDING' ? 'Menunggu QC Inspector' : 'Selesai',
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
     * Tahap berikutnya memakai qty bagus QC tahap ini sebagai target kerja.
     *
     * @param array<string, mixed> $wo
     * @param list<array<string, mixed>> $siblings
     */
    private function adjustNextStageTarget(array $wo, array $siblings, string $qtyGood, string $now): void
    {
        $nextType = match ((string) ($wo['wo_type'] ?? '')) {
            'L1' => 'L2',
            'L2' => 'L3',
            'L3' => 'QC',
            default => null,
        };
        if ($nextType === null) {
            return;
        }
        foreach ($siblings as $sibling) {
            if ((string) ($sibling['wo_type'] ?? '') !== $nextType) {
                continue;
            }
            $nextTarget = $qtyGood;
            if ($nextType === 'L3') {
                $netWeight = PpicMasterService::decimal($wo['net_weight_grams'] ?? '100', 2);
                if (bccomp($netWeight, '0.00', 2) <= 0) {
                    $netWeight = '100.00';
                }
                $pcs = bcdiv(bcmul($qtyGood, '1000', 4), $netWeight, 4);
                $nextTarget = bcadd((string) floor((float) $pcs), '0', 4);
            }
            if (bccomp($nextTarget, '0.0000', 4) <= 0) {
                return;
            }
            $update = ['qty_target' => $nextTarget, 'updated_at' => $now];
            if ($nextType === 'QC') {
                $update['qty_output'] = $qtyGood;
            }
            $this->repo->updateWorkOrder((int) $sibling['id'], $update);
            return;
        }
    }

    /**
     * Consumable WO-QC terpakai penuh saat inspeksi lulus; tidak ada sisa
     * WH-PROD. Biaya masuk HPP material level WO-QC dan PRO.
     *
     * @param array<string, mixed> $wo
     */
    private function finalizeWoQcConsumables(array $wo): void
    {
        $hppMaterial = '0.00';
        foreach ($this->repo->findWoSnapshots((int) $wo['id']) as $snap) {
            if (($snap['item_type_snapshot'] ?? '') !== 'QC_CONSUMABLE') {
                continue;
            }
            $qtyConsumed = PpicMasterService::decimal($snap['qty_required'] ?? '0', 4);
            $subtotal    = bcmul($qtyConsumed, PpicMasterService::decimal($snap['standard_cost_snapshot'] ?? '0', 2), 2);
            $hppMaterial = bcadd($hppMaterial, $subtotal, 2);
            $this->repo->updateWoSnapshot((int) $snap['id'], [
                'qty_leftover'  => '0.0000',
                'qty_consumed'  => $qtyConsumed,
                'subtotal_cost' => $subtotal,
            ]);
        }
        $this->repo->updateWorkOrder((int) $wo['id'], [
            'hpp_material_snapshot' => $hppMaterial,
            'hpp_overhead_snapshot' => '0.00',
            'hpp_level_total'       => $hppMaterial,
            'updated_at'            => \App\Libraries\AppClock::dbNowWib(),
        ]);
        $this->repo->recalculateProHpp((int) $wo['pro_id']);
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
        $docs      = $this->fetchSpbbDocs($woId);
        $issued    = [];
        foreach (['AWAL', 'LANJUTAN'] as $type) {
            foreach ($this->issuedQtyByItem($docs, $type) as $itemId => $qty) {
                $issued[$itemId] = bcadd($issued[$itemId] ?? '0.0000', $qty, 4);
            }
        }

        $items = [];
        foreach ($snapshots as $snap) {
            if (($snap['item_type_snapshot'] ?? '') !== 'RM') {
                continue;
            }
            $itemId      = (int) $snap['item_id'];
            $qtyConsumed = PpicMasterService::decimal($snap['qty_consumed'] ?? '0', 4);
            if (bccomp($qtyConsumed, '0.0000', 4) <= 0) {
                continue;
            }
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

        return $svc->consumeNet([
            'work_order_id' => $woId,
            'wo_number'     => (string) $wo['wo_number'],
            'pro_id'        => (int) $wo['pro_id'],
            'consumed_by'   => $inspectorId,
            'items'         => array_values($items),
        ], 'prod-consume-wo-' . $woId);
    }

    /**
     * Dokumen SPBB WO ini menurut kontrak D2 API-11 (list polos, filter wo_id).
     * Kegagalan query baca tidak menggagalkan halaman detail; pemanggil yang
     * butuh angka pasti memakai hasil kosong sebagai 0 tambahan.
     *
     * @return list<array<string, mixed>>
     */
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

    private function fetchSpbbDocs(int $woId): array
    {
        try {
            $svc  = $this->spbbQuery ?? Services::spbbQuery();
            $docs = $svc->listByWorkOrder(['wo_id' => $woId]);

            return array_values(array_filter($docs, 'is_array'));
        } catch (Throwable) {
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

    /** Angka input wajib numerik polos; format aneh ditolak, bukan jadi 0/500. */
    private function strictDecimal(mixed $value, string $label): string
    {
        if (is_int($value) || is_float($value)) {
            $value = number_format((float) $value, 4, '.', '');
        }
        if (! is_string($value)) {
            throw DomainValidationException::unprocessable('VAL-002', $label . ' harus berupa angka.');
        }
        $normalized = str_replace(',', '.', trim($value));
        if (! preg_match('/^-?\d+(\.\d+)?$/', $normalized)) {
            throw DomainValidationException::unprocessable('VAL-002', $label . ' harus berupa angka yang valid.');
        }

        return bcadd($normalized, '0', 4);
    }

    private function parseExecutionTime(mixed $value, string $label, DateTimeZone $tz): ?DateTimeImmutable
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (! is_string($value)) {
            throw DomainValidationException::unprocessable('VAL-002', $label . ' tidak valid.');
        }
        $raw = trim($value);
        foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $format) {
            $dt = DateTimeImmutable::createFromFormat($format, $raw, $tz);
            if ($dt !== false && $dt->format($format) === $raw) {
                return $dt;
            }
        }

        throw DomainValidationException::unprocessable('VAL-002', $label . ' tidak valid.');
    }

    /** @param list<array<string, mixed>> $siblings */
    private function canReleaseGatekeeper(array $wo, array $siblings): bool
    {
        // L1 bebas mulai. WO-QC jalur paralel kebutuhan inspeksi, tidak menahan L1-L3.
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

    /** Production yang membuat PRO dan merilis/mengeksekusi WO L1-L3 dan WO-QC. */
    private function requireProductionActor(array $actor): void
    {
        $role = trim((string) ($actor['role_code'] ?? ''));
        if ($role !== '' && $role !== 'production') {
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

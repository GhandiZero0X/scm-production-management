<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D2\InventoryAvailabilityServiceInterface;
use App\Contracts\D2\SpbbQueryServiceInterface;
use App\Contracts\D2\SpbbRequestServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\D4\WoQcInspectionQueryServiceInterface;
use App\Contracts\D4\WoQcRequirementServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\PgWorkOrderRepository;
use App\Modules\D3\Repositories\WorkOrderRepositoryInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use Throwable;

class WorkOrderService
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

    public function __construct(
        ?WorkOrderRepositoryInterface $repo = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?InventoryAvailabilityServiceInterface $inventoryAvail = null,
        ?SpbbRequestServiceInterface $spbbRequest = null,
        ?SpbbQueryServiceInterface $spbbQuery = null,
        ?StockBalanceQueryServiceInterface $stockBalanceQuery = null,
        ?WoQcRequirementServiceInterface $woQcReq = null,
        ?WoQcInspectionQueryServiceInterface $woQcInsp = null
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
    }

    /** @return array{rows: list<array<string, mixed>>, kpis: array<string, int>} */
    public function listWorkOrders(array $filters = []): array
    {
        $rows = $this->repo->listWorkOrders($filters);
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

        $siblings  = $this->repo->findProWorkOrders((int) $wo['pro_id']);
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

        $spbbDocs = [];
        try {
            $spbbSvc  = $this->spbbQuery ?? Services::spbbQuery();
            $spbbRes  = $spbbSvc->listByWorkOrder(['work_order_id' => $woId]);
            $spbbDocs = $spbbRes['documents'] ?? $spbbRes['data'] ?? $spbbRes['rows'] ?? [];
        } catch (Throwable) {
            $spbbDocs = [];
        }

        $whProdBatches = [];
        try {
            $balSvc        = $this->stockBalanceQuery ?? Services::stockBalanceQuery();
            $balRes        = $balSvc->getAvailableBalances(['warehouse_code' => 'WH-PROD', 'per_page' => 50]);
            $whProdBatches = $balRes['details'] ?? $balRes['data'] ?? $balRes['rows'] ?? [];
        } catch (Throwable) {
            $whProdBatches = [];
        }

        $qcInspections = [];
        try {
            $inspSvc       = $this->woQcInsp ?? Services::woQcInspectionQuery();
            $inspRes       = $inspSvc->listByWorkOrder($woId);
            $qcInspections = $inspRes['inspections'] ?? $inspRes['data'] ?? $inspRes ?? [];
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

        return [
            'wo'              => $wo,
            'siblings'        => $siblings,
            'rm_items'        => $rmItems,
            'jasa_items'      => $jasaItems,
            'spbb_documents'  => is_array($spbbDocs) ? $spbbDocs : [],
            'wh_prod_batches' => is_array($whProdBatches) ? $whProdBatches : [],
            'qc_inspections'  => is_array($qcInspections) ? $qcInspections : [],
            'qc_requirements' => is_array($qcRequirements) ? $qcRequirements : [],
            'can_release'     => $this->canReleaseGatekeeper($wo, $siblings),
        ];
    }

    /** @return array{released: bool, status: string, message: string} */
    public function releaseWorkOrder(int $woId, array $actor): array
    {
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
            if (! $this->canReleaseGatekeeper($wo, $siblings)) {
                throw DomainValidationException::unprocessable('VAL-002', 'WO tahap sebelumnya harus Completed dan Lulus QC terlebih dahulu.');
            }

            $now = date('Y-m-d H:i:sP');

            if ($wo['wo_type'] === 'QC') {
                $reqSvc = $this->woQcReq ?? Services::woQcRequirement();
                $reqRes = $reqSvc->getByWorkOrder($woId);
                $items  = $reqRes['items'] ?? $reqRes['data'] ?? [];
                if (! is_array($items) || $items === []) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Kebutuhan consumable WO-QC belum diisi oleh QC Inspector (API-29).');
                }

                $spbbItems = [];
                foreach ($items as $it) {
                    $spbbItems[] = [
                        'item_id'      => (int) $it['item_id'],
                        'qty_required' => PpicMasterService::decimal($it['qty_required'] ?? '0', 4),
                    ];
                }
                ($this->spbbRequest ?? Services::spbbRequest())->createRequest([
                    'spbb_type'     => 'WO_QC',
                    'pro_id'        => (int) $wo['pro_id'],
                    'wo_id'         => $woId,
                    'requested_by'  => (int) ($actor['id'] ?? 1),
                    'request_notes' => 'SPBB kebutuhan uji mutu ' . $wo['wo_number'],
                    'items'         => $spbbItems,
                ]);
            } else {
                $snapshots = $this->repo->findWoSnapshots($woId);
                $rmCheck   = [];
                $rmSnaps   = [];
                foreach ($snapshots as $snap) {
                    if (($snap['item_type_snapshot'] ?? '') !== 'JASA') {
                        $rmCheck[] = [
                            'item_id'      => (int) $snap['item_id'],
                            'qty_required' => PpicMasterService::decimal($snap['qty_required'], 4),
                        ];
                        $rmSnaps[(int) $snap['item_id']] = $snap;
                    }
                }

                if ($rmCheck !== []) {
                    $availSvc = $this->inventoryAvail ?? Services::inventoryAvailability();
                    $avail    = $availSvc->checkRmStock($rmCheck);

                    if (empty($avail['is_sufficient'])) {
                        $this->repo->updateWorkOrder($woId, ['status' => 'Pending Material', 'updated_at' => $now]);
                        $this->recordAudit('WO_PENDING_MATERIAL', $woId, (string) $wo['wo_number'], $actor);
                        $this->db->transCommit();

                        return [
                            'released' => false,
                            'status'   => 'Pending Material',
                            'message'  => 'Stok bahan baku gabungan (WH-PROD + WH-RM) belum mencukupi. Status WO menjadi Pending Material dan notifikasi dikirim ke PPIC.',
                        ];
                    }

                    $spbbItems = [];
                    foreach (($avail['items'] ?? []) as $availItem) {
                        $itemId     = (int) ($availItem['item_id'] ?? 0);
                        $snap       = $rmSnaps[$itemId] ?? null;
                        if ($snap === null) {
                            continue;
                        }
                        $qtyReq     = PpicMasterService::decimal($snap['qty_required'], 4);
                        $whProdQty  = PpicMasterService::decimal($availItem['wh_prod_qty'] ?? $availItem['wh_prod_available'] ?? '0', 4);
                        $fromWhProd = bccomp($whProdQty, $qtyReq, 4) >= 0 ? $qtyReq : $whProdQty;
                        $nettoSpbb  = bcsub($qtyReq, $fromWhProd, 4);

                        $this->repo->updateWoSnapshot((int) $snap['id'], [
                            'qty_from_wh_prod' => $fromWhProd,
                        ]);

                        if (bccomp($nettoSpbb, '0.0000', 4) > 0) {
                            $spbbItems[] = ['item_id' => $itemId, 'qty_required' => $nettoSpbb];
                        }
                    }

                    if ($spbbItems !== []) {
                        ($this->spbbRequest ?? Services::spbbRequest())->createRequest([
                            'spbb_type'     => 'AWAL',
                            'pro_id'        => (int) $wo['pro_id'],
                            'wo_id'         => $woId,
                            'requested_by'  => (int) ($actor['id'] ?? 1),
                            'request_notes' => 'SPBB Awal ' . $wo['wo_number'],
                            'items'         => $spbbItems,
                        ]);
                    }
                }
            }

            $this->repo->updateWorkOrder($woId, [
                'status'      => 'Released',
                'released_by' => (int) ($actor['id'] ?? 1),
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
                'released' => true,
                'status'   => 'Released',
                'message'  => 'Work Order ' . $wo['wo_number'] . ' berhasil dirilis.',
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** @param array<string, mixed> $input */
    public function executeWorkOrder(int $woId, array $input, array $actor): array
    {
        $submitAction = (string) ($input['submit_action'] ?? 'complete');
        $isComplete   = $submitAction === 'complete';

        $this->db->transBegin();
        try {
            $wo = $this->repo->lockWorkOrder($woId);
            if ($wo === null) {
                throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
            }
            if (! in_array($wo['status'], ['Released', 'In Progress', 'Rework'], true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Work Order hanya bisa dieksekusi pada status Released, In Progress, atau Rework.');
            }

            $qtyOutput = PpicMasterService::decimal($input['qty_output'] ?? '0', 4);
            $startedAt = trim((string) ($input['started_at'] ?? ''));
            $compAt    = trim((string) ($input['completed_at'] ?? ''));
            $operator  = trim((string) ($input['operator_name'] ?? ''));
            $notes     = trim((string) ($input['execution_notes'] ?? ''));

            if ($isComplete && bccomp($qtyOutput, '0.0000', 4) <= 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty output aktual harus lebih dari 0 untuk menyelesaikan WO.');
            }
            if ($startedAt !== '' && $compAt !== '' && strtotime($compAt) < strtotime($startedAt)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Waktu selesai tidak boleh lebih awal dari waktu mulai.');
            }

            $snapshots    = $this->repo->findWoSnapshots($woId);
            $rmInput      = $input['rm'] ?? [];
            $jasaInput    = $input['jasa'] ?? [];
            $hppMaterial  = '0.00';
            $hppOverhead  = '0.00';

            foreach ($snapshots as $snap) {
                $snapId  = (int) $snap['id'];
                $stdCost = PpicMasterService::decimal($snap['standard_cost_snapshot'], 2);

                if (($snap['item_type_snapshot'] ?? '') === 'JASA') {
                    $rowIn      = $jasaInput[$snapId] ?? [];
                    $rawStart   = trim((string) ($rowIn['meter_start'] ?? ''));
                    $rawEnd     = trim((string) ($rowIn['meter_end'] ?? ''));
                    $meterStart = $rawStart !== '' ? PpicMasterService::decimal($rawStart, 4) : null;
                    $meterEnd   = $rawEnd !== '' ? PpicMasterService::decimal($rawEnd, 4) : null;

                    if ($meterStart !== null && bccomp($meterStart, '0.0000', 4) < 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Meter awal utilitas tidak boleh negatif.');
                    }
                    if ($meterEnd !== null && bccomp($meterEnd, '0.0000', 4) < 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Meter akhir utilitas tidak boleh negatif.');
                    }
                    if ($meterStart !== null && $meterEnd !== null && bccomp($meterEnd, $meterStart, 4) < 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Meter akhir utilitas harus >= meter awal.');
                    }

                    $qtyConsumed = ($meterStart !== null && $meterEnd !== null)
                        ? bcsub($meterEnd, $meterStart, 4)
                        : PpicMasterService::decimal($snap['qty_required'], 4);
                    $subtotal    = bcmul($qtyConsumed, $stdCost, 2);
                    $hppOverhead = bcadd($hppOverhead, $subtotal, 2);

                    $this->repo->updateWoSnapshot($snapId, [
                        'meter_start'   => $meterStart,
                        'meter_end'     => $meterEnd,
                        'qty_consumed'  => $qtyConsumed,
                        'subtotal_cost' => $subtotal,
                    ]);
                } else {
                    $rowIn       = $rmInput[$snapId] ?? [];
                    $qtyLeftover = PpicMasterService::decimal($rowIn['qty_leftover'] ?? $snap['qty_leftover'] ?? '0', 4);
                    if (bccomp($qtyLeftover, '0.0000', 4) < 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Qty sisa bahan layak pakai tidak boleh negatif.');
                    }
                    $qtyReq = PpicMasterService::decimal($snap['qty_required'], 4);
                    if (bccomp($qtyLeftover, $qtyReq, 4) > 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Qty sisa bahan (' . ($snap['item_code'] ?? '') . ') tidak boleh melebihi kebutuhan.');
                    }
                    $qtyConsumed = bcsub($qtyReq, $qtyLeftover, 4);
                    $subtotal    = bcmul($qtyConsumed, $stdCost, 2);
                    $hppMaterial = bcadd($hppMaterial, $subtotal, 2);

                    $this->repo->updateWoSnapshot($snapId, [
                        'qty_leftover'  => $qtyLeftover,
                        'qty_consumed'  => $qtyConsumed,
                        'subtotal_cost' => $subtotal,
                    ]);
                }
            }

            if (bccomp($hppOverhead, '0.00', 2) === 0 && bccomp((string) $wo['overhead_rate_snapshot'], '0.00', 2) > 0) {
                $basisQty    = bccomp($qtyOutput, '0.0000', 4) > 0 ? $qtyOutput : PpicMasterService::decimal($wo['qty_target'], 4);
                $hppOverhead = bcmul((string) $wo['overhead_rate_snapshot'], $basisQty, 2);
            }

            $wasRework = $wo['status'] === 'Rework';
            $newStatus = $isComplete ? 'Completed' : ($wasRework ? 'Rework' : 'In Progress');
            $now       = date('Y-m-d H:i:sP');

            $updateWo = [
                'status'                => $newStatus,
                'qty_output'            => $qtyOutput,
                'operator_name'         => $operator !== '' ? $operator : $wo['operator_name'],
                'execution_notes'       => $notes !== '' ? $notes : $wo['execution_notes'],
                'hpp_material_snapshot' => $hppMaterial,
                'hpp_overhead_snapshot' => $hppOverhead,
                'hpp_level_total'       => bcadd($hppMaterial, $hppOverhead, 2),
                'updated_at'            => $now,
            ];
            if ($startedAt !== '') {
                $updateWo['started_at'] = date('Y-m-d H:i:sP', strtotime($startedAt));
            } elseif ($wo['started_at'] === null) {
                $updateWo['started_at'] = $now;
            }
            if ($isComplete) {
                $updateWo['completed_at'] = $compAt !== '' ? date('Y-m-d H:i:sP', strtotime($compAt)) : $now;
                $updateWo['qc_status']    = 'PENDING';
            }

            $this->repo->updateWorkOrder($woId, $updateWo);
            $this->repo->recalculateProHpp((int) $wo['pro_id']);
            $this->recordAudit($wasRework ? 'REWORK_WO' : 'EXECUTE_WO', $woId, (string) $wo['wo_number'], $actor);

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Transaksi eksekusi WO gagal.');
            }
            $this->db->transCommit();

            return $this->getWorkOrderDetail($woId) ?? [];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** @param list<array<string, mixed>> $siblings */
    private function canReleaseGatekeeper(array $wo, array $siblings): bool
    {
        $prevMap = ['L2' => 'L1', 'L3' => 'L2', 'QC' => 'L3'];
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

    private function recordAudit(string $action, int $woId, string $woNumber, array $actor): void
    {
        $this->auditLog->record([
            'event_category' => 'TRANSACTION',
            'domain_code'    => 'D3',
            'action'         => $action,
            'status'         => 'SUCCESS',
            'entity_type'    => 'work_orders',
            'entity_id'      => $woId,
            'entity_label'   => $woNumber,
            'user_id'        => (int) ($actor['id'] ?? 1),
            'username'       => (string) ($actor['username'] ?? 'production'),
            'role_code'      => (string) ($actor['role_code'] ?? 'production'),
            'ip_address'     => (string) ($actor['ip'] ?? '127.0.0.1'),
            'user_agent'     => (string) ($actor['user_agent'] ?? 'cli'),
        ]);
    }
}

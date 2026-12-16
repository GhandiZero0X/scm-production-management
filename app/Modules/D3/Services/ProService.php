<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D1\SalesOrderQueryServiceInterface;
use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\D3\ProAllocationServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\PgProRepository;
use App\Modules\D3\Repositories\ProRepositoryInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use Throwable;

class ProService implements ProAllocationServiceInterface
{
    public const VALID_TYPES = ['TUNGGAL', 'KONSOLIDASI', 'TAMBAHAN_RETUR'];

    private BaseConnection $db;
    private ProRepositoryInterface $repo;
    private DocumentSequenceServiceInterface $sequences;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotency;
    private SalesOrderQueryServiceInterface $soQuery;
    private SalesReturnQueryServiceInterface $returnQuery;

    public function __construct(
        ?ProRepositoryInterface $repo = null,
        ?DocumentSequenceServiceInterface $sequences = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null,
        ?SalesOrderQueryServiceInterface $soQuery = null,
        ?SalesReturnQueryServiceInterface $returnQuery = null
    ) {
        $this->repo        = $repo ?? new PgProRepository();
        $this->db          = $this->repo->connection();
        $this->sequences   = $sequences ?? Services::documentSequence();
        $this->auditLog    = $auditLog ?? Services::auditLog();
        $this->idempotency = $idempotency ?? Services::idempotencyGuard();
        $this->soQuery     = $soQuery ?? Services::salesOrderQuery();
        $this->returnQuery = $returnQuery ?? Services::salesReturnQuery();
    }

    /** @return array{rows: list<array<string, mixed>>, kpis: array<string, int>} */
    public function listPros(array $filters = []): array
    {
        $rows = $this->repo->listPros($filters);
        $kpis = [
            'total'       => count($rows),
            'draft'       => 0,
            'in_progress' => 0,
            'completed'   => 0,
            'ready_res'   => 0,
        ];

        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? '');
            if ($status === 'Draft') {
                $kpis['draft']++;
            } elseif ($status === 'In Progress') {
                $kpis['in_progress']++;
            } elseif ($status === 'Completed') {
                $kpis['completed']++;
            }
            $totalWo  = (int) ($row['wo_total_count'] ?? 0);
            $passedWo = (int) ($row['wo_passed_count'] ?? 0);
            $hasRes   = (int) ($row['has_result'] ?? 0);
            if ($totalWo > 0 && $passedWo === $totalWo && $hasRes === 0) {
                $kpis['ready_res']++;
            }
        }

        return ['rows' => $rows, 'kpis' => $kpis];
    }

    /** @return array<string, mixed>|null */
    public function getProDetail(int $proId): ?array
    {
        $header = $this->repo->findProHeader($proId);
        if ($header === null) {
            return null;
        }

        return [
            'pro'         => $header,
            'allocations' => $this->repo->findProAllocations($proId),
            'work_orders' => $this->repo->findProWorkOrders($proId),
            'snapshots'   => $this->repo->findWoSnapshots($proId),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function getOpenSalesOrdersForForm(?int $itemFgId = null): array
    {
        $filter = ['limit' => 100];
        if ($itemFgId !== null && $itemFgId > 0) {
            $filter['item_fg_id'] = $itemFgId;
        }

        return $this->soQuery->getOpenOrders($filter);
    }

    /** @return list<array<string, mixed>> */
    public function getEligibleReturnsForForm(): array
    {
        $returns = $this->returnQuery->listByStatus(['status' => 'Approved', 'limit' => 50]);
        $out     = [];
        foreach ($returns as $ret) {
            $retId = (int) ($ret['id'] ?? $ret['sales_return_id'] ?? 0);
            if ($retId <= 0) {
                continue;
            }
            $detail = $this->returnQuery->getById($retId);
            foreach (($detail['items'] ?? []) as $item) {
                $out[] = [
                    'sales_return_id'     => $retId,
                    'return_number'       => $ret['return_number'] ?? '',
                    'sales_order_id'      => (int) ($ret['sales_order_id'] ?? 0),
                    'so_number'           => $ret['so_number'] ?? '',
                    'customer_name'       => $ret['customer_name'] ?? '',
                    'sales_order_item_id' => (int) ($item['sales_order_item_id'] ?? 0),
                    'item_fg_id'          => (int) ($item['item_id'] ?? 0),
                    'item_code'           => $item['item_code'] ?? '',
                    'item_name'           => $item['item_name'] ?? '',
                    'unit_code'           => $item['unit_code'] ?? 'PCS',
                    'qty_returned_base'   => $item['qty_returned_base'] ?? $item['qty_returned'] ?? '0.0000',
                ];
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function createPro(array $input, array $actor, string $source = 'web', ?string $idempotencyKey = null): array
    {
        if ($source === 'api') {
            $key = $this->idempotency->requireKey($idempotencyKey);
            $this->idempotency->assertUniqueInAuditLog('D3', 'CREATE_PRO', $key);
        }

        $proType  = strtoupper(trim((string) ($input['pro_type'] ?? '')));
        $itemFgId = (int) ($input['item_fg_id'] ?? 0);
        $rawAlloc = $input['allocations'] ?? [];

        $errors = [];
        if (! in_array($proType, self::VALID_TYPES, true)) {
            $errors[] = 'Tipe PRO harus TUNGGAL, KONSOLIDASI, atau TAMBAHAN_RETUR.';
        }
        if ($itemFgId <= 0) {
            $errors[] = 'Produk Jadi (FG) wajib dipilih.';
        }
        if (! is_array($rawAlloc) || $rawAlloc === []) {
            $errors[] = 'Minimal 1 alokasi Sales Order wajib dipilih.';
        }
        if ($proType === 'TUNGGAL' && is_array($rawAlloc) && count($rawAlloc) !== 1) {
            $errors[] = 'PRO Tunggal harus memilih tepat 1 Sales Order.';
        }
        if ($proType === 'KONSOLIDASI' && is_array($rawAlloc) && count($rawAlloc) < 2) {
            $errors[] = 'PRO Konsolidasi minimal menggabungkan 2 Sales Order.';
        }
        if ($proType === 'TAMBAHAN_RETUR' && is_array($rawAlloc) && count($rawAlloc) !== 1) {
            $errors[] = 'PRO Tambahan Retur harus memilih tepat 1 referensi retur.';
        }

        if ($errors !== []) {
            throw DomainValidationException::unprocessable('VAL-002', 'Data PRO tidak valid.', ['validation' => $errors]);
        }

        $bom = $this->repo->findActiveBomForProduct($itemFgId);
        if ($bom === null) {
            throw DomainValidationException::unprocessable('VAL-004', 'Produk Jadi belum memiliki Master BOM aktif.', [
                'validation' => ['Produk Jadi belum memiliki Master BOM aktif.'],
            ]);
        }

        $allocations  = $this->normalizeAllocations($proType, $rawAlloc);
        $qtyTarget    = '0.0000';
        $soItemIds    = [];
        foreach ($allocations as $alloc) {
            $qtyTarget   = bcadd($qtyTarget, $alloc['qty_allocated'], 4);
            $soItemIds[] = $alloc['sales_order_item_id'];
        }

        $levelMap = [];
        foreach (($bom['levels'] ?? []) as $lvl) {
            $levelMap[(int) $lvl['level_no']] = $lvl;
        }
        foreach ([1, 2, 3] as $reqLvl) {
            if (! isset($levelMap[$reqLvl]) || ($levelMap[$reqLvl]['items'] ?? []) === []) {
                throw DomainValidationException::unprocessable('VAL-002', "Master BOM belum memiliki komponen untuk Level {$reqLvl}.", [
                    'validation' => ["Master BOM belum memiliki komponen untuk Level {$reqLvl}."],
                ]);
            }
        }

        $totalMaterial = '0.00';
        $totalOverhead = '0.00';
        $woPrepared    = [];

        foreach ([1 => 'L1', 2 => 'L2', 3 => 'L3'] as $lvlNo => $woType) {
            $lvl          = $levelMap[$lvlNo];
            $lvlMat       = '0.00';
            $lvlOverhead  = '0.00';
            $snapshots    = [];
            $overheadRate = PpicMasterService::decimal($lvl['overhead_utility_rate'] ?? '0', 2);

            foreach (($lvl['items'] ?? []) as $item) {
                if ($item['standard_cost'] === null) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Komponen BOM ' . ($item['item_code'] ?? '') . ' belum memiliki harga standar aktif.', [
                        'validation' => ['Komponen BOM ' . ($item['item_code'] ?? '') . ' belum memiliki harga standar aktif.'],
                    ]);
                }
                $qtyPerUnit   = PpicMasterService::decimal($item['qty_per_unit'], 4);
                $stdCost      = PpicMasterService::decimal($item['standard_cost'], 2);
                $qtyRequired  = bcmul($qtyPerUnit, $qtyTarget, 4);
                $subtotalCost = bcmul($qtyRequired, $stdCost, 2);

                $snapshots[] = [
                    'item_id'                => (int) $item['item_id'],
                    'item_type_snapshot'     => (string) $item['item_type'],
                    'item_standard_cost_id'  => isset($item['item_standard_cost_id']) ? (int) $item['item_standard_cost_id'] : null,
                    'qty_per_unit_snapshot'  => $qtyPerUnit,
                    'qty_required'           => $qtyRequired,
                    'qty_from_wh_prod'       => '0.0000',
                    'qty_leftover'           => '0.0000',
                    'meter_start'            => null,
                    'meter_end'              => null,
                    'qty_consumed'           => $item['item_type'] === 'JASA' ? $qtyRequired : '0.0000',
                    'standard_cost_snapshot' => $stdCost,
                    'subtotal_cost'          => $subtotalCost,
                ];

                if ($item['item_type'] === 'JASA') {
                    $lvlOverhead = bcadd($lvlOverhead, $subtotalCost, 2);
                } else {
                    $lvlMat = bcadd($lvlMat, $subtotalCost, 2);
                }
            }

            if (bccomp($lvlOverhead, '0.00', 2) === 0 && bccomp($overheadRate, '0.00', 2) > 0) {
                $lvlOverhead = bcmul($overheadRate, $qtyTarget, 2);
            }

            $totalMaterial = bcadd($totalMaterial, $lvlMat, 2);
            $totalOverhead = bcadd($totalOverhead, $lvlOverhead, 2);

            $woPrepared[] = [
                'wo_type'                => $woType,
                'level_name'             => (string) $lvl['level_name'],
                'overhead_rate_snapshot' => $overheadRate,
                'hpp_material_snapshot'  => $lvlMat,
                'hpp_overhead_snapshot'  => $lvlOverhead,
                'hpp_level_total'        => bcadd($lvlMat, $lvlOverhead, 2),
                'snapshots'              => $snapshots,
            ];
        }

        // Level 4 / WO-QC
        $woPrepared[] = [
            'wo_type'                => 'QC',
            'level_name'             => 'Inspeksi Mutu',
            'overhead_rate_snapshot' => '0.00',
            'hpp_material_snapshot'  => '0.00',
            'hpp_overhead_snapshot'  => '0.00',
            'hpp_level_total'        => '0.00',
            'snapshots'              => [],
        ];

        $totalHpp   = bcadd($totalMaterial, $totalOverhead, 2);
        $hppPerUnit = bccomp($qtyTarget, '0.0000', 4) > 0 ? bcdiv($totalHpp, $qtyTarget, 2) : '0.00';

        $this->db->transBegin();
        try {
            $this->repo->lockSalesOrderItems($soItemIds);
            $seq       = $this->sequences->generateNext('PRO');
            $proNumber = (string) ($seq['document_number'] ?? $seq);
            $now       = date('Y-m-d H:i:sP');

            $proId = $this->repo->insertPro([
                'pro_number'                   => $proNumber,
                'pro_type'                     => $proType,
                'item_fg_id'                   => $itemFgId,
                'bom_header_id'                => (int) $bom['id'],
                'qty_target'                   => $qtyTarget,
                'status'                       => 'Draft',
                'total_hpp_material'           => $totalMaterial,
                'total_hpp_overhead'           => $totalOverhead,
                'total_hpp_spbb_lanjutan'      => '0.00',
                'total_hpp_leftover_deduction' => '0.00',
                'total_hpp'                    => $totalHpp,
                'hpp_per_unit'                 => $hppPerUnit,
                'created_by'                   => (int) ($actor['id'] ?? 1),
                'created_at'                   => $now,
                'updated_at'                   => $now,
            ]);

            foreach ($allocations as $alloc) {
                $this->repo->insertAllocation([
                    'pro_id'              => $proId,
                    'sales_order_id'      => $alloc['sales_order_id'],
                    'sales_order_item_id' => $alloc['sales_order_item_id'],
                    'sales_return_id'     => $alloc['sales_return_id'],
                    'priority_order'      => $alloc['priority_order'],
                    'qty_allocated'       => $alloc['qty_allocated'],
                    'qty_fulfilled'       => '0.0000',
                ]);
            }

            $woPrefix = str_replace('PRO-', 'WO-', $proNumber);
            foreach ($woPrepared as $wo) {
                $woId = $this->repo->insertWorkOrder([
                    'pro_id'                 => $proId,
                    'wo_number'              => $woPrefix . '-' . $wo['wo_type'],
                    'wo_type'                => $wo['wo_type'],
                    'level_name'             => $wo['level_name'],
                    'status'                 => 'Draft',
                    'qc_status'              => 'PENDING',
                    'qty_target'             => $qtyTarget,
                    'qty_output'             => '0.0000',
                    'overhead_rate_snapshot' => $wo['overhead_rate_snapshot'],
                    'hpp_material_snapshot'  => $wo['hpp_material_snapshot'],
                    'hpp_overhead_snapshot'  => $wo['hpp_overhead_snapshot'],
                    'hpp_level_total'        => $wo['hpp_level_total'],
                    'created_at'             => $now,
                    'updated_at'             => $now,
                ]);

                foreach ($wo['snapshots'] as $snap) {
                    $snap['work_order_id'] = $woId;
                    $this->repo->insertWoSnapshot($snap);
                }
            }

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D3',
                'action'          => 'CREATE_PRO',
                'status'          => 'SUCCESS',
                'entity_type'     => 'production_orders',
                'entity_id'       => $proId,
                'entity_label'    => $proNumber,
                'user_id'         => (int) ($actor['id'] ?? 1),
                'username'        => (string) ($actor['username'] ?? 'production'),
                'role_code'       => (string) ($actor['role_code'] ?? 'production'),
                'ip_address'      => (string) ($actor['ip'] ?? '127.0.0.1'),
                'user_agent'      => (string) ($actor['user_agent'] ?? 'cli'),
                'idempotency_key' => $idempotencyKey,
                'metadata'        => ['pro_type' => $proType, 'qty_target' => $qtyTarget, 'hpp_per_unit' => $hppPerUnit],
            ]);

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Transaksi database gagal.');
            }
            $this->db->transCommit();

            return $this->getProDetail($proId) ?? ['pro' => ['id' => $proId, 'pro_number' => $proNumber]];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function getOrderedAllocations(int $proId): array
    {
        return (new \App\Services\Bridge\D3\BridgeProAllocationService($this->db, $this->auditLog, $this->idempotency))
            ->getOrderedAllocations($proId);
    }

    public function recordFulfillment(int $proId, array $payload, ?string $idempotencyKey = null): array
    {
        return (new \App\Services\Bridge\D3\BridgeProAllocationService($this->db, $this->auditLog, $this->idempotency))
            ->recordFulfillment($proId, $payload, $idempotencyKey);
    }

    /**
     * @param array<int|string, mixed> $rawAlloc
     * @return list<array<string, mixed>>
     */
    private function normalizeAllocations(string $proType, array $rawAlloc): array
    {
        $normalized = [];
        $usedPrio   = [];
        $usedSoItem = [];

        foreach ($rawAlloc as $idx => $row) {
            if (! is_array($row)) {
                continue;
            }
            $soId     = (int) ($row['sales_order_id'] ?? 0);
            $soItemId = (int) ($row['sales_order_item_id'] ?? 0);
            $retId    = ! empty($row['sales_return_id']) ? (int) $row['sales_return_id'] : null;
            $prio     = (int) ($row['priority_order'] ?? ($idx + 1));
            $qty      = PpicMasterService::decimal($row['qty_allocated'] ?? '0', 4);

            if ($soId <= 0 || $soItemId <= 0 || bccomp($qty, '0.0000', 4) <= 0 || $prio < 1) {
                throw DomainValidationException::unprocessable('VAL-002', 'Setiap alokasi SO harus memiliki SO, item, prioritas >= 1, dan qty > 0.');
            }
            if ($proType === 'TAMBAHAN_RETUR' && $retId === null) {
                throw DomainValidationException::unprocessable('VAL-002', 'PRO Tambahan Retur wajib menyertakan referensi sales_return_id.');
            }
            if (isset($usedPrio[$prio])) {
                throw DomainValidationException::unprocessable('VAL-002', 'Urutan prioritas alokasi SO tidak boleh duplikat.');
            }
            if (isset($usedSoItem[$soItemId])) {
                throw DomainValidationException::unprocessable('VAL-002', 'Item Sales Order yang sama tidak boleh dipilih dua kali dalam satu PRO.');
            }

            $usedPrio[$prio]       = true;
            $usedSoItem[$soItemId] = true;
            $normalized[]          = [
                'sales_order_id'      => $soId,
                'sales_order_item_id' => $soItemId,
                'sales_return_id'     => $proType === 'TAMBAHAN_RETUR' ? $retId : null,
                'priority_order'      => $prio,
                'qty_allocated'       => $qty,
            ];
        }

        usort($normalized, static fn (array $a, array $b): int => $a['priority_order'] <=> $b['priority_order']);

        return $normalized;
    }
}

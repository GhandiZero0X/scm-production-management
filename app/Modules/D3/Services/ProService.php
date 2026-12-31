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
use App\Modules\D3\Support\D3ValidationHelper;
use App\Modules\D3\Support\FinancialVisibility;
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
            'history'     => $this->repo->findProHistory($proId),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function getOpenSalesOrdersForForm(?int $itemFgId = null): array
    {
        $filter = ['so_type' => 'REGULER', 'limit' => 100, 'order' => 'created_desc'];
        if ($itemFgId !== null && $itemFgId > 0) {
            $filter['item_fg_id'] = $itemFgId;
        }

        $orders = $this->soQuery->getOpenOrders($filter);
        $itemIds = [];
        foreach ($orders as $order) {
            foreach (($order['items'] ?? []) as $item) {
                $itemIds[] = (int) ($item['sales_order_item_id'] ?? 0);
            }
        }
        $allocated = [];
        $itemIds = array_values(array_filter(array_unique($itemIds)));
        if ($itemIds !== []) {
            $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
            $rows = $this->db->query(
                "SELECT sales_order_item_id, COALESCE(SUM(qty_allocated), 0) AS qty_allocated
                 FROM pro_so_allocations
                 WHERE sales_return_id IS NULL AND sales_order_item_id IN ({$placeholders})
                 GROUP BY sales_order_item_id",
                $itemIds
            )->getResultArray();
            foreach ($rows as $row) {
                $allocated[(int) $row['sales_order_item_id']] = bcadd((string) $row['qty_allocated'], '0', 4);
            }
        }

        $out = [];
        foreach ($orders as $order) {
            foreach (($order['items'] ?? []) as $item) {
                $soItemId = (int) ($item['sales_order_item_id'] ?? 0);
                $remaining = bcadd((string) ($item['qty_remaining_base'] ?? '0'), '0', 4);
                $unallocated = bcsub($remaining, $allocated[$soItemId] ?? '0.0000', 4);
                if ($soItemId <= 0 || bccomp($unallocated, '0.0000', 4) <= 0) {
                    continue;
                }
                $out[] = [
                    'sales_order_id' => (int) ($order['sales_order_id'] ?? 0),
                    'sales_order_item_id' => $soItemId,
                    'so_number' => (string) ($order['so_number'] ?? ''),
                    'so_date' => (string) ($order['so_date'] ?? ''),
                    'created_at' => (string) ($order['created_at'] ?? ''),
                    'approved_at' => $order['approved_at'] ?? null,
                    'customer_name' => (string) ($order['customer_name'] ?? ''),
                    'item_fg_id' => (int) ($item['item_id'] ?? 0),
                    'item_code' => (string) ($item['item_code'] ?? ''),
                    'item_name' => (string) ($item['item_name'] ?? ''),
                    'status' => (string) ($order['status'] ?? ''),
                    'qty_unallocated_base' => $unallocated,
                    'unit_code' => (string) ($item['unit_code'] ?? 'PCS'),
                    'qty_remaining' => bcadd((string) ($item['qty_remaining'] ?? '0'), '0', 4),
                ];
            }
        }

        usort($out, static function (array $a, array $b): int {
            $byTime = strcmp((string) $b['created_at'], (string) $a['created_at']);
            return $byTime !== 0
                ? $byTime
                : ([$b['sales_order_id'], $b['sales_order_item_id']] <=> [$a['sales_order_id'], $a['sales_order_item_id']]);
        });

        return array_slice($out, 0, 100);
    }

    /** @return list<array<string, mixed>> */
    public function getEligibleReturnsForForm(): array
    {
        $returns = $this->returnQuery->listByStatus(['status' => 'Approved,Replacement In Progress', 'limit' => 50]);
        $retIds  = [];
        foreach ($returns as $ret) {
            $rid = (int) ($ret['id'] ?? $ret['sales_return_id'] ?? 0);
            if ($rid > 0) {
                $retIds[] = $rid;
            }
        }
        $retIds = array_values(array_unique($retIds));

        $allocated = [];
        if ($retIds !== []) {
            $placeholders = implode(',', array_fill(0, count($retIds), '?'));
            $rows = $this->db->query(
                "SELECT sales_return_id, sales_order_item_id, COALESCE(SUM(qty_allocated), 0) AS qty_allocated
                 FROM pro_so_allocations
                 WHERE sales_return_id IN ({$placeholders})
                 GROUP BY sales_return_id, sales_order_item_id",
                $retIds
            )->getResultArray();
            foreach ($rows as $row) {
                $key = (int) $row['sales_return_id'] . ':' . (int) $row['sales_order_item_id'];
                $allocated[$key] = bcadd((string) $row['qty_allocated'], '0', 4);
            }
        }

        $out = [];
        foreach ($returns as $ret) {
            $retId = (int) ($ret['id'] ?? $ret['sales_return_id'] ?? 0);
            if ($retId <= 0) {
                continue;
            }
            $detail = $this->returnQuery->getById($retId);
            foreach (($detail['items'] ?? []) as $item) {
                $soItemId    = (int) ($item['sales_order_item_id'] ?? 0);
                $qtyRet      = bcadd((string) ($item['qty_return_base'] ?? $item['qty_returned_base'] ?? $item['qty_return'] ?? '0'), '0', 4);
                $qtyReplaced = bcadd((string) ($item['qty_replaced_base'] ?? '0'), '0', 4);
                $qtyAlloc    = $allocated[$retId . ':' . $soItemId] ?? '0.0000';
                $committed   = bccomp($qtyAlloc, $qtyReplaced, 4) >= 0 ? $qtyAlloc : $qtyReplaced;
                $remaining   = bcsub($qtyRet, $committed, 4);
                if (bccomp($remaining, '0.0000', 4) <= 0) {
                    continue;
                }
                $out[] = [
                    'sales_return_id'     => $retId,
                    'return_number'       => $ret['return_number'] ?? '',
                    'sales_order_id'      => (int) ($ret['sales_order_id'] ?? 0),
                    'so_number'           => $ret['so_number'] ?? '',
                    'customer_name'       => $ret['customer_name'] ?? '',
                    'created_at'          => (string) ($ret['created_at'] ?? ''),
                    'submitted_at'        => (string) ($ret['submitted_at'] ?? ''),
                    'approved_at'         => $ret['approved_at'] ?? null,
                    'status'              => $ret['status'] ?? 'Approved',
                    'sales_order_item_id' => $soItemId,
                    'item_fg_id'          => (int) ($item['item_id'] ?? 0),
                    'item_code'           => $item['item_code'] ?? '',
                    'item_name'           => $item['item_name'] ?? '',
                    'unit_code'           => $item['unit_code'] ?? 'PCS',
                    'qty_returned_base'   => $remaining,
                ];
            }
        }

        usort($out, static function (array $a, array $b): int {
            $byTime = strcmp((string) $b['created_at'], (string) $a['created_at']);
            return $byTime !== 0
                ? $byTime
                : ([$b['sales_return_id'], $b['sales_order_item_id']] <=> [$a['sales_return_id'], $a['sales_order_item_id']]);
        });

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
        $role = trim((string) ($actor['role_code'] ?? ''));
        if ($role !== 'production') {
            throw DomainValidationException::forbidden('VAL-003', 'Hanya Production Staff yang dapat membuat Production Order. PPIC hanya memantau.');
        }
        $key = $source === 'api' ? $this->idempotency->requireKey($idempotencyKey) : null;

        if (FinancialVisibility::financialInputKeys($input) !== []) {
            throw DomainValidationException::forbidden('VAL-003', 'Production tidak boleh mengisi HPP, harga, biaya, atau margin.');
        }
        $proType  = is_string($input['pro_type'] ?? null) ? strtoupper(trim($input['pro_type'])) : '';
        $itemFgId = D3ValidationHelper::optionalPositiveInt($input['item_fg_id'] ?? null, 'item_fg_id', 'Produk Jadi') ?? 0;
        // bom_header_id opsional. Kosong berarti memakai Default Aktif.
        // Terisi berarti versi itu yang dipakai hanya untuk PRO ini dan
        // wajib ACTIVE atau INACTIVE yang layak. Versi INACTIVE adalah
        // pengecualian sehingga bom_exception_reason wajib diisi.
        // Default BOM tidak berubah oleh pilihan ini.
        $bomHeaderId = D3ValidationHelper::optionalPositiveInt($input['bom_header_id'] ?? null, 'bom_header_id', 'Versi BOM') ?? 0;
        $bomExceptionReason = D3ValidationHelper::text($input['bom_exception_reason'] ?? '', 'bom_exception_reason', 'Alasan pemakaian versi BOM Nonaktif', D3ValidationHelper::MAX_REASON_LENGTH);
        $rawAlloc = $input['allocations'] ?? [];

        $errors = [];
        if (! in_array($proType, self::VALID_TYPES, true)) {
            $errors[] = 'Tipe PRO harus TUNGGAL, KONSOLIDASI, atau TAMBAHAN_RETUR.';
        }
        if ($itemFgId <= 0) {
            $errors[] = 'Produk Jadi (FG) wajib dipilih.';
        }
        if ($bomHeaderId < 0) {
            $errors[] = 'Versi BOM yang dipilih tidak valid.';
        }
        if (mb_strlen($bomExceptionReason) > 500) {
            $errors[] = 'Alasan pemakaian versi BOM Nonaktif maksimal 500 karakter.';
        }
        if (! is_array($rawAlloc) || $rawAlloc === [] || count($rawAlloc) > 100) {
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

        $allocations  = $this->normalizeAllocations($proType, $rawAlloc);
        $qtyTarget    = '0.0000';
        $soItemIds    = [];
        foreach ($allocations as $alloc) {
            $qtyTarget   = bcadd($qtyTarget, $alloc['qty_allocated'], 4);
            $soItemIds[] = $alloc['sales_order_item_id'];
        }

        $actorId = (int) ($actor['id'] ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'Pengguna pembuat PRO tidak valid.');
        }

        $this->db->transBegin();
        try {
            if ($key !== null) {
                $this->idempotency->claimInAuditLog('D3', 'CREATE_PRO', $key);
            }
            $this->repo->lockSalesOrderItems($soItemIds);
            $this->repo->lockBomHeadersForProduct($itemFgId);
            $bom = $bomHeaderId > 0
                ? $this->repo->findBomById($bomHeaderId)
                : $this->repo->findActiveBomForProduct($itemFgId);
            if ($bom === null) {
                throw DomainValidationException::unprocessable('VAL-004', $bomHeaderId > 0 ? 'Versi BOM yang dipilih tidak ditemukan.' : 'Produk Jadi belum memiliki Master BOM aktif.', [
                    'validation' => [$bomHeaderId > 0 ? 'Versi BOM yang dipilih tidak ditemukan.' : 'Produk Jadi belum memiliki Master BOM aktif.'],
                ]);
            }
            if ((int) ($bom['item_fg_id'] ?? 0) !== $itemFgId) {
                throw DomainValidationException::unprocessable('VAL-002', 'Versi BOM yang dipilih bukan milik Produk Jadi pada PRO ini.', [
                    'validation' => ['Versi BOM yang dipilih bukan milik Produk Jadi pada PRO ini.'],
                ]);
            }
            $bomStatus = PpicMasterService::bomStatusOf($bom);
            if ($bomStatus === 'BELUM_DEFAULT') {
                throw DomainValidationException::unprocessable('VAL-002', 'Versi BOM yang dipilih belum jadi Default dan belum bisa dipakai untuk PRO.', [
                    'validation' => ['Versi BOM yang dipilih belum jadi Default dan belum bisa dipakai untuk PRO.'],
                ]);
            }
            if (! in_array($bomStatus, ['ACTIVE', 'INACTIVE'], true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Status versi BOM yang dipilih tidak valid untuk PRO.', [
                    'validation' => ['Status versi BOM yang dipilih tidak valid untuk PRO.'],
                ]);
            }
            $eligibilityErrors = PpicMasterService::bomEligibilityErrors($bom);
            if ($eligibilityErrors !== []) {
                throw DomainValidationException::unprocessable('VAL-002', 'Versi BOM yang dipilih belum layak dipakai untuk PRO.', [
                    'validation' => $eligibilityErrors,
                ]);
            }
            $isBomException = $bomStatus === 'INACTIVE';
            if ($isBomException && $bomExceptionReason === '') {
                throw DomainValidationException::unprocessable('VAL-002', 'Alasan wajib diisi bila memakai versi BOM Nonaktif.', [
                    'validation' => ['Alasan wajib diisi bila memakai versi BOM Nonaktif.'],
                ]);
            }
            $this->validateAllocationsAgainstDatabase($proType, $itemFgId, $allocations);

            $levelMap = [];
            foreach (($bom['levels'] ?? []) as $lvl) {
                $levelMap[(int) $lvl['level_no']] = $lvl;
            }
            $totalMaterial = '0.00';
            $totalOverhead = '0.00';
            $totalQcAllocation = '0.00';
            $woPrepared    = [];

            foreach ([1 => 'L1', 2 => 'L2', 3 => 'L3'] as $lvlNo => $woType) {
                $lvl          = $levelMap[$lvlNo] ?? ['level_name' => 'Tahap ' . $woType, 'overhead_utility_rate' => '0.00', 'items' => []];
                $lvlMat       = '0.00';
                $lvlOverhead  = '0.00';
                $snapshots    = [];

                foreach (($lvl['items'] ?? []) as $item) {
                    $activeCost = $item['active_standard_cost'] ?? null;
                    if ($activeCost === null) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Komponen BOM ' . ($item['item_code'] ?? '') . ' belum memiliki harga standar aktif.', [
                            'validation' => ['Komponen BOM ' . ($item['item_code'] ?? '') . ' belum memiliki harga standar aktif.'],
                        ]);
                    }
                    $qtyPerUnit    = PpicMasterService::decimal($item['qty_per_unit'], 4);
                    $qtyResPerUnit = PpicMasterService::decimal($item['qty_reserve_per_unit'] ?? '0', 4);
                    $stdCost       = PpicMasterService::decimal($activeCost, 2);
                    $usageBasis    = strtoupper(trim((string) ($item['usage_basis'] ?? PpicMasterService::USAGE_BASIS_PER_UNIT)));
                    if (($item['item_type'] ?? '') === 'QC_CONSUMABLE') {
                        // Takaran standar dan cadangan Perlengkapan QC adalah
                        // alokasi tetap tahap ini, tidak dikali qty target PRO.
                        $qtyRecipe  = $qtyPerUnit;
                        $qtyReserve = $qtyResPerUnit;
                    } else {
                        $usageBasis = PpicMasterService::USAGE_BASIS_PER_UNIT;
                        $qtyRecipe  = bcmul($qtyPerUnit, $qtyTarget, 4);
                        $qtyReserve = bcmul($qtyResPerUnit, $qtyTarget, 4);
                    }
                    $qtyRequired   = bcadd($qtyRecipe, $qtyReserve, 4);
                    $subtotalCost  = bcmul($qtyRequired, $stdCost, 2);

                    $snapshots[] = [
                        'item_id'                => (int) $item['item_id'],
                        'item_type_snapshot'     => (string) $item['item_type'],
                        'item_standard_cost_id'  => isset($item['standard_cost_id']) && $item['standard_cost_id'] !== null ? (int) $item['standard_cost_id'] : null,
                        'qty_per_unit_snapshot'  => $qtyPerUnit,
                        'usage_basis_snapshot'   => $usageBasis,
                        'qty_recipe'             => $qtyRecipe,
                        'qty_reserve'            => $qtyReserve,
                        'qty_required'           => $qtyRequired,
                        'qty_additional'         => '0.0000',
                        'qty_from_wh_prod'       => '0.0000',
                        'qty_leftover'           => ($item['item_type'] ?? '') === 'QC_CONSUMABLE' ? $qtyRequired : '0.0000',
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
                        if ($item['item_type'] === 'QC_CONSUMABLE') {
                            $totalQcAllocation = bcadd($totalQcAllocation, $subtotalCost, 2);
                        }
                    }
                }

                // Overhead hanya dari item JASA bermeter, tarif preset
                // level tidak masuk snapshot PRO.
                $totalMaterial = bcadd($totalMaterial, $lvlMat, 2);
                $totalOverhead = bcadd($totalOverhead, $lvlOverhead, 2);

                $woPrepared[] = [
                    'wo_type'                => $woType,
                    'level_name'             => (string) $lvl['level_name'],
                    'overhead_rate_snapshot' => '0.00',
                    'hpp_material_snapshot'  => $lvlMat,
                    'hpp_overhead_snapshot'  => $lvlOverhead,
                    'hpp_level_total'        => bcadd($lvlMat, $lvlOverhead, 2),
                    'snapshots'              => $snapshots,
                ];
            }

            // Alokasi Perlengkapan QC belum masuk HPP sebelum terpakai.
            // Basis material memuat plafonnya, pengurang sisa menetralkan
            // sampai QC Inspector mencatat qty terpakai nyata.
            $totalHpp   = bcsub(bcadd($totalMaterial, $totalOverhead, 2), $totalQcAllocation, 2);
            if (bccomp($totalHpp, '0.00', 2) < 0) {
                $totalHpp = '0.00';
            }
            $hppPerUnit = bccomp($qtyTarget, '0.0000', 4) > 0 ? bcdiv($totalHpp, $qtyTarget, 2) : '0.00';

            $seq       = $this->sequences->generateNext('PRO');
            $proNumber = (string) ($seq['document_number'] ?? $seq);
            $now       = \App\Libraries\AppClock::dbNowWib();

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
                'total_hpp_leftover_deduction' => $totalQcAllocation,
                'total_hpp'                    => $totalHpp,
                'hpp_per_unit'                 => $hppPerUnit,
                'created_by'                   => $actorId,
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

            $kgPerPcs  = '0.1000';
            $netGrams  = (float) ($bom['net_weight_grams'] ?? 0);
            $fgName    = (string) ($bom['item_name'] ?? '');
            if ($netGrams > 0) {
                $kgPerPcs = number_format($netGrams / 1000.0, 4, '.', '');
            } elseif (preg_match('/(\d+(?:[.,]\d+)?)\s*(kg|gr|gram|g)\b/i', $fgName, $gm)) {
                $gVal     = (float) str_replace(',', '.', $gm[1]);
                $grams    = strtolower($gm[2]) === 'kg' ? ($gVal * 1000.0) : $gVal;
                if ($grams > 0) {
                    $kgPerPcs = number_format($grams / 1000.0, 4, '.', '');
                }
            }

            $woPrefix = str_replace('PRO-', 'WO-', $proNumber);
            foreach ($woPrepared as $wo) {
                $isWipKg    = in_array($wo['wo_type'], ['L1', 'L2'], true);
                $woUom      = $isWipKg ? 'KG' : 'PCS';
                $woOutName  = match ($wo['wo_type']) {
                    'L1'    => 'WIP-L1 Keripik Kentang Tawar',
                    'L2'    => 'WIP-L2 Keripik Kentang Berbumbu',
                    default => $fgName !== '' ? $fgName : null,
                };
                $woTarget = $isWipKg ? bcmul($qtyTarget, $kgPerPcs, 4) : $qtyTarget;

                $woId = $this->repo->insertWorkOrder([
                    'pro_id'                 => $proId,
                    'wo_number'              => $woPrefix . '-' . $wo['wo_type'],
                    'wo_type'                => $wo['wo_type'],
                    'level_name'             => $wo['level_name'],
                    'status'                 => 'Draft',
                    'qc_status'              => 'PENDING',
                    'output_uom'             => $woUom,
                    'output_item_name'       => $woOutName,
                    'qty_target'             => $woTarget,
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
                'document_number' => $proNumber,
                'old_values'      => null,
                'new_values'      => [
                    'pro_type' => $proType, 'qty_target' => $qtyTarget, 'hpp_per_unit' => $hppPerUnit,
                    'bom_header_id' => (int) $bom['id'], 'bom_version' => (int) ($bom['version'] ?? 0),
                    'bom_status' => $bomStatus, 'bom_selection' => $isBomException ? 'exception' : 'default',
                    'bom_exception_reason' => $isBomException ? $bomExceptionReason : null,
                ],
                'payload'         => array_filter([
                    'source'          => $source,
                    'idempotency_key' => $idempotencyKey,
                    'pro_type'        => $proType,
                    'qty_target'      => $qtyTarget,
                    'bom_header_id'   => (int) $bom['id'],
                    'bom_version'     => (int) ($bom['version'] ?? 0),
                    'bom_status'      => $bomStatus,
                    'bom_selection'   => $isBomException ? 'exception' : 'default',
                    'bom_exception_reason' => $isBomException ? $bomExceptionReason : null,
                    'default_bom_header_id' => $bom['active_bom_header_id'] ?? null,
                    'default_bom_version' => $bom['active_version'] ?? null,
                ], static fn ($value): bool => $value !== null),
                'source'          => $source === 'api' ? 'api' : 'app',
                'user_id'         => $actorId,
                'actor_username'  => (string) ($actor['username'] ?? ''),
                'role_code'       => (string) ($actor['role_code'] ?? 'production'),
                'ip_address'      => (string) ($actor['ip'] ?? '127.0.0.1'),
                'user_agent'      => (string) ($actor['user_agent'] ?? 'cli'),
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
        return (new ProAllocationService($this->db, $this->auditLog, $this->idempotency))
            ->getOrderedAllocations($proId);
    }

    public function recordFulfillment(int $proId, array $payload, ?string $idempotencyKey = null): array
    {
        // Idempotency-Key wajib untuk mutasi fulfillment (API-25); pemanggil
        // internal D2 sudah meneruskan kunci turunannya.
        $key = $this->idempotency->requireKey($idempotencyKey);
        if ((int) ($payload['actor_id'] ?? 0) <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'actor_id wajib diisi dari sesi pengguna yang sah.');
        }

        return (new ProAllocationService($this->db, $this->auditLog, $this->idempotency))
            ->recordFulfillment($proId, $payload, $key);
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
                throw DomainValidationException::unprocessable('VAL-002', 'Baris alokasi Sales Order tidak valid.');
            }
            $soId     = D3ValidationHelper::positiveInt($row['sales_order_id'] ?? null, 'sales_order_id', 'Sales Order');
            $soItemId = D3ValidationHelper::positiveInt($row['sales_order_item_id'] ?? null, 'sales_order_item_id', 'Item Sales Order');
            $retId    = D3ValidationHelper::optionalPositiveInt($row['sales_return_id'] ?? null, 'sales_return_id', 'Referensi retur');
            $prio     = D3ValidationHelper::positiveInt($row['priority_order'] ?? ($idx + 1), 'priority_order', 'Prioritas alokasi', 32767);
            $qty      = D3ValidationHelper::decimal($row['qty_allocated'] ?? null, 'qty_allocated', 'Qty alokasi', 4, false, false, 'PCS');

            if ($soId <= 0 || $soItemId <= 0 || bccomp($qty, '0.0000', 4) <= 0 || $prio < 1 || $prio > 32767) {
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

        if ($normalized === []) {
            throw DomainValidationException::unprocessable('VAL-002', 'Minimal 1 alokasi Sales Order wajib dipilih.');
        }
        if ($proType === 'KONSOLIDASI' && count(array_unique(array_column($normalized, 'sales_order_id'))) < 2) {
            throw DomainValidationException::unprocessable('VAL-002', 'PRO Konsolidasi minimal menggabungkan 2 Sales Order berbeda.');
        }

        usort($normalized, static fn (array $a, array $b): int => $a['priority_order'] <=> $b['priority_order']);

        return $normalized;
    }

    /**
     * Validasi hubungan SO, item, FG, status, dan sisa qty di dalam transaksi.
     * Baris sales_order_items sudah dikunci FOR UPDATE oleh repository,
     * jadi dua PRO bersamaan tidak bisa mengalokasikan sisa yang sama.
     *
     * @param list<array<string, mixed>> $allocations
     */
    private function validateAllocationsAgainstDatabase(string $proType, int $itemFgId, array $allocations): void
    {
        foreach ($allocations as $alloc) {
            $row = $this->repo->findSalesOrderItemForAllocation((int) $alloc['sales_order_item_id']);

            if ($row === null || (int) $row['sales_order_id'] !== (int) $alloc['sales_order_id']) {
                throw DomainValidationException::unprocessable('VAL-002', 'Item Sales Order tidak ditemukan atau bukan milik Sales Order yang dipilih.');
            }
            if ((int) $row['item_id'] !== $itemFgId) {
                throw DomainValidationException::unprocessable('VAL-002', 'Produk item Sales Order tidak sama dengan Produk Jadi PRO.');
            }

            if ($proType === 'TAMBAHAN_RETUR') {
                $ret = $this->repo->findReturnItemForAllocation((int) $alloc['sales_return_id'], (int) $alloc['sales_order_item_id']);

                if ($ret === null
                    || (int) $ret['sales_order_id'] !== (int) $alloc['sales_order_id']
                    || (int) $ret['item_id'] !== $itemFgId
                ) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Referensi retur tidak ditemukan atau tidak cocok dengan Sales Order dan produk PRO.');
                }
                if (! in_array((string) $ret['status'], ['Approved', 'Replacement In Progress'], true)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'PRO Tambahan Retur hanya bisa dibuat dari retur berstatus Approved atau Replacement In Progress.');
                }
                // Alokasi PRO yang sudah terkirim tercatat juga sebagai
                // qty_replaced, jadi pengurang adalah yang lebih besar
                // antara alokasi dan penggantian terkirim, bukan jumlahnya.
                $committed = bccomp((string) $ret['qty_already_allocated'], (string) $ret['qty_replaced_base'], 4) >= 0
                    ? (string) $ret['qty_already_allocated'] : (string) $ret['qty_replaced_base'];
                $remaining = bcsub((string) $ret['qty_return_base'], $committed, 4);
                if (bccomp($alloc['qty_allocated'], $remaining, 4) > 0) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Qty alokasi melebihi sisa retur yang belum diganti (' . $remaining . ' pcs).');
                }
                continue;
            }

            if (! in_array((string) $row['so_status'], ['Approved', 'Partially Delivered'], true) || (string) $row['so_type'] !== 'REGULER') {
                throw DomainValidationException::unprocessable('VAL-002', 'Sales Order harus berstatus Approved atau Partially Delivered dan bertipe Reguler.');
            }
            $unallocated = bcsub((string) $row['qty_ordered_base'], (string) $row['qty_already_allocated'], 4);
            $undelivered = bcsub((string) $row['qty_ordered_base'], (string) $row['qty_delivered_base'], 4);
            $remaining   = bccomp($unallocated, $undelivered, 4) > 0 ? $undelivered : $unallocated;
            if (bccomp($alloc['qty_allocated'], $remaining, 4) > 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty alokasi melebihi sisa Sales Order yang belum dialokasikan (' . $remaining . ' pcs).');
            }
        }
    }
}

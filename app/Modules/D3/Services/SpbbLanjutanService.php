<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D2\SpbbQueryServiceInterface;
use App\Contracts\D2\SpbbRequestServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Support\D3ValidationHelper;
use App\Modules\D3\Support\FinancialVisibility;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use Throwable;

class SpbbLanjutanService
{
    private BaseConnection $db;
    private ?SpbbRequestServiceInterface $spbbRequest;
    private ?SpbbQueryServiceInterface $spbbQuery;
    private ?StockBalanceQueryServiceInterface $stockBalanceQuery;
    private AuditLogServiceInterface $auditLog;
    private ?IdempotencyGuard $idempotency;

    public function __construct(
        ?BaseConnection $db = null,
        ?SpbbRequestServiceInterface $spbbRequest = null,
        ?SpbbQueryServiceInterface $spbbQuery = null,
        ?StockBalanceQueryServiceInterface $stockBalanceQuery = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null
    ) {
        $this->db                = $db ?? Database::connect();
        $this->spbbRequest       = $spbbRequest;
        $this->spbbQuery         = $spbbQuery;
        $this->stockBalanceQuery = $stockBalanceQuery;
        $this->auditLog          = $auditLog ?? Services::auditLog();
        $this->idempotency       = $idempotency;
    }

    /**
     * Semua SPBB Lanjutan (kontrak D2 API-11: list polos, filter spbb_type).
     *
     * @return list<array<string, mixed>>
     */
    public function listSpbbLanjutan(): array
    {
        return $this->fetchSpbb(['spbb_type' => 'LANJUTAN']);
    }

    /**
     * SPBB Lanjutan yang masih menunggu posting gudang.
     *
     * @return list<array<string, mixed>>
     */
    public function listPendingSpbbLanjutan(): array
    {
        return $this->fetchSpbb(['spbb_type' => 'LANJUTAN', 'status' => 'Requested']);
    }

    /**
     * Work Order yang boleh mengajukan SPBB Lanjutan: In Progress atau
     * Rework untuk bahan baku dan Perlengkapan QC, serta Completed
     * menunggu inspeksi QC khusus Perlengkapan QC. Parent adalah SPBB
     * Awal Posted milik WO itu sendiri.
     *
     * @return list<array<string, mixed>>
     */
    public function getEligibleWorkOrders(): array
    {
        $wos = $this->db->query(
            <<<'SQL'
            SELECT wo.id, wo.pro_id, wo.wo_number, wo.wo_type, wo.level_name, wo.status, wo.qc_status,
                   po.pro_number, po.batch_number, i.code AS item_code, i.name AS item_name
            FROM work_orders wo
            INNER JOIN production_orders po ON po.id = wo.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            WHERE wo.wo_type IN ('L1', 'L2', 'L3')
              AND (wo.status IN ('In Progress', 'Rework')
                   OR (wo.status = 'Completed' AND wo.qc_status = 'PENDING'))
            ORDER BY po.created_at DESC, wo.id ASC
            SQL
        )->getResultArray();

        $result = [];
        foreach ($wos as $wo) {
            $woId   = (int) $wo['id'];
            $parent = $this->findPostedParentSpbb($woId);
            $existingLanjutan = $this->fetchSpbb(['wo_id' => $woId, 'spbb_type' => 'LANJUTAN'], true);
            $pendingItemIds = [];
            $lanjutanIssued = [];
            foreach ($existingLanjutan as $doc) {
                foreach ((is_array($doc['items'] ?? null) ? $doc['items'] : []) as $docItem) {
                    if (! is_array($docItem)) { continue; }
                    $docItemId = (int) ($docItem['item_id'] ?? 0);
                    if ($docItemId <= 0) { continue; }
                    if ((string) ($doc['status'] ?? '') === 'Requested') {
                        $pendingItemIds[$docItemId] = true;
                    }
                    if ((string) ($doc['status'] ?? '') === 'Posted') {
                        $lanjutanIssued[$docItemId] = bcadd($lanjutanIssued[$docItemId] ?? '0.0000', PpicMasterService::decimal($docItem['qty_issued'] ?? '0', 4), 4);
                    }
                }
            }
            $isCompletedWaitingQc = (string) $wo['status'] === 'Completed';

            $physicalItems = $this->db->query(
                <<<'SQL'
                SELECT wbs.id AS snapshot_id, wbs.item_id, wbs.item_type_snapshot,
                       i.code AS item_code, i.name AS item_name, u.code AS unit_code,
                       wbs.usage_basis_snapshot, wbs.qty_recipe, wbs.qty_reserve, wbs.qty_reserve_used,
                       wbs.qty_required, wbs.qty_additional, wbs.qty_leftover, wbs.qty_consumed,
                       wbs.standard_cost_snapshot
                FROM wo_bom_snapshots wbs
                INNER JOIN items i ON i.id = wbs.item_id
                INNER JOIN units u ON u.id = i.unit_id
                WHERE wbs.work_order_id = ?
                  AND wbs.item_type_snapshot IN ('RM', 'QC_CONSUMABLE')
                ORDER BY wbs.item_type_snapshot ASC, i.code ASC
                SQL,
                [$woId]
            )->getResultArray();

            $rmItems = [];
            $qcItems = [];
            $canRequest = false;
            $qcCanRequest = false;
            foreach ($physicalItems as $item) {
                $initial = PpicMasterService::decimal($item['qty_reserve'] ?? '0', 4);
                $used = PpicMasterService::decimal($item['qty_reserve_used'] ?? '0', 4);
                $remaining = bccomp($initial, $used, 4) > 0 ? bcsub($initial, $used, 4) : '0.0000';
                $extraSnapshot = PpicMasterService::decimal($item['qty_additional'] ?? '0', 4);
                $extraIssued = $lanjutanIssued[(int) $item['item_id']] ?? '0.0000';
                $allocation = bcadd(
                    PpicMasterService::decimal($item['qty_required'] ?? '0', 4),
                    bccomp($extraSnapshot, $extraIssued, 4) >= 0 ? $extraSnapshot : $extraIssued,
                    4
                );
                $allocationRemaining = bcsub($allocation, PpicMasterService::decimal($item['qty_consumed'] ?? '0', 4), 4);
                if (bccomp($allocationRemaining, '0.0000', 4) < 0) {
                    $allocationRemaining = '0.0000';
                }
                $item['qty_standard'] = PpicMasterService::decimal($item['qty_recipe'] ?? '0', 4);
                $item['qty_reserve_initial'] = $initial;
                $item['qty_reserve_used'] = $used;
                $item['qty_reserve_remaining'] = $remaining;
                $item['qty_allocation'] = $allocation;
                $item['qty_allocation_remaining'] = $allocationRemaining;
                $item['reserve_exhausted'] = bccomp($remaining, '0.0000', 4) === 0;
                $item['usage_basis_label'] = PpicMasterService::usageBasisLabel((string) ($item['usage_basis_snapshot'] ?? 'PER_UNIT'));
                if (($item['item_type_snapshot'] ?? '') === 'QC_CONSUMABLE') {
                    $item['can_request_spbb_lanjutan'] = $item['reserve_exhausted']
                        && bccomp($allocationRemaining, '0.0000', 4) === 0
                        && ! isset($pendingItemIds[(int) $item['item_id']]);
                    $qcCanRequest = $qcCanRequest || $item['can_request_spbb_lanjutan'];
                    $qcItems[] = $item;
                } else {
                    $item['can_request_spbb_lanjutan'] = ! $isCompletedWaitingQc && $item['reserve_exhausted']
                        && ! isset($pendingItemIds[(int) $item['item_id']]);
                    $rmItems[] = $item;
                }
                $canRequest = $canRequest || $item['can_request_spbb_lanjutan'];
            }
            $wo['parent_spbb_id']     = $parent !== null ? (int) ($parent['spbb_id'] ?? $parent['id']) : null;
            $wo['parent_spbb_number'] = $parent !== null ? (string) $parent['spbb_number'] : null;
            $wo['has_parent_spbb']    = $parent !== null;
            $wo['reserve_exhausted']  = $canRequest;
            $wo['qc_reserve_exhausted'] = $qcCanRequest;
            $wo['can_request_spbb_lanjutan'] = $parent !== null && $canRequest;
            $wo['rm_items']           = $rmItems;
            $wo['qc_items']           = $qcItems;
            // Form hanya menampilkan WO yang benar-benar bisa diajukan:
            // ada SPBB Awal Posted dan minimal satu item cadangannya habis
            // serta tidak sedang menunggu posting lanjutan sebelumnya.
            if ($wo['can_request_spbb_lanjutan']) {
                $result[] = $wo;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function submitRequest(array $input, array $actor, ?string $idempotencyKey = null): array
    {
        $actorId = (int) ($actor['id'] ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'Pengguna tidak valid.');
        }
        $role = trim((string) ($actor['role_code'] ?? ''));
        if ($role !== 'production') {
            throw DomainValidationException::forbidden('VAL-003', 'Hanya Production Staff yang dapat mengajukan SPBB Lanjutan. PPIC menerima notifikasinya.');
        }
        if (FinancialVisibility::financialInputKeys($input) !== []) {
            throw DomainValidationException::forbidden('VAL-003', 'Production tidak boleh mengisi HPP, harga, biaya, atau margin.');
        }
        $woId         = D3ValidationHelper::optionalPositiveInt($input['wo_id'] ?? null, 'wo_id', 'Work Order') ?? 0;
        $parentSpbbId = D3ValidationHelper::optionalPositiveInt($input['parent_spbb_id'] ?? null, 'parent_spbb_id', 'SPBB awal') ?? 0;
        $reason       = D3ValidationHelper::text($input['request_notes'] ?? '', 'request_notes', 'Alasan SPBB Lanjutan', D3ValidationHelper::MAX_REASON_LENGTH);
        $rawItems     = is_array($input['items'] ?? null) ? $input['items'] : [];
        if (is_array($input['qc_items'] ?? null)) {
            $rawItems = array_merge($rawItems, $input['qc_items']);
        }

        $errors = [];
        if ($woId <= 0) {
            $errors[] = 'Work Order wajib dipilih.';
        }
        if ($reason === '') {
            $errors[] = 'Alasan kenapa cadangan dan sisa bahan atau Perlengkapan QC habis wajib diisi.';
        }
        if (! is_array($rawItems) || $rawItems === [] || count($rawItems) > 200) {
            $errors[] = 'Minimal 1 item bahan baku atau Perlengkapan QC harus diajukan.';
        }
        if ($errors !== []) {
            throw DomainValidationException::unprocessable('VAL-002', 'Data Request SPBB Lanjutan tidak valid.', ['validation' => $errors]);
        }

        $managedTx = $this->db->transDepth === 0;
        if ($managedTx) {
            $this->db->transBegin();
        }

        try {
            // Kunci baris WO: status dan cadangan dicek dari data terkunci,
            // pengajuan bersamaan tidak bisa lolos berdua.
            $wo = $this->db->query(
                'SELECT id, pro_id, wo_number, wo_type, status, qc_status FROM work_orders WHERE id = ? FOR UPDATE',
                [$woId]
            )->getRowArray();
            if ($wo === null) {
                throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
            }
            $isCompletedWaitingQc = (string) $wo['status'] === 'Completed'
                && strtoupper((string) ($wo['qc_status'] ?? '')) === 'PENDING';
            if (! in_array($wo['status'], ['In Progress', 'Rework'], true) && ! $isCompletedWaitingQc) {
                throw DomainValidationException::unprocessable('VAL-002', 'SPBB Lanjutan hanya dapat diajukan saat WO In Progress, Rework, atau Completed menunggu inspeksi QC.');
            }

            $parent = $this->findPostedParentSpbb($woId, true);
            if ($parent === null) {
                throw DomainValidationException::unprocessable('VAL-002', 'WO ini belum memiliki SPBB Awal yang sudah diposting gudang, jadi SPBB Lanjutan belum dapat diajukan. Bila seluruh bahan ditutup sisa WH-PROD, hubungi PPIC dan Gudang untuk penerbitan dokumen awalnya.');
            }
            $validParentId = (int) ($parent['spbb_id'] ?? $parent['id']);
            if ($parentSpbbId > 0 && $parentSpbbId !== $validParentId) {
                throw DomainValidationException::unprocessable('VAL-002', 'SPBB Awal acuan tidak cocok dengan Work Order yang dipilih atau belum diposting gudang.');
            }
            $parentSpbbId = $validParentId;

            $existingForAllocation = $this->fetchSpbb(['wo_id' => $woId, 'spbb_type' => 'LANJUTAN'], true);
            $lanjutanIssuedByItem = [];
            foreach ($existingForAllocation as $doc) {
                if ((string) ($doc['status'] ?? '') !== 'Posted') { continue; }
                foreach ((is_array($doc['items'] ?? null) ? $doc['items'] : []) as $docItem) {
                    if (! is_array($docItem)) { continue; }
                    $docItemId = (int) ($docItem['item_id'] ?? 0);
                    if ($docItemId > 0) {
                        $lanjutanIssuedByItem[$docItemId] = bcadd($lanjutanIssuedByItem[$docItemId] ?? '0.0000', PpicMasterService::decimal($docItem['qty_issued'] ?? '0', 4), 4);
                    }
                }
            }

            $snapshotRows = $this->db->query(
                "SELECT wbs.item_id, wbs.item_type_snapshot, i.code AS item_code, i.name AS item_name,
                        wbs.qty_recipe, wbs.qty_reserve, wbs.qty_reserve_used, wbs.qty_required,
                        wbs.qty_additional, wbs.qty_leftover, wbs.qty_consumed,
                        wbs.standard_cost_snapshot, u.code AS unit_code
                 FROM wo_bom_snapshots wbs
                 LEFT JOIN items i ON i.id = wbs.item_id
                 LEFT JOIN units u ON u.id = i.unit_id
                 WHERE wbs.work_order_id = ? AND wbs.item_type_snapshot IN ('RM', 'QC_CONSUMABLE')",
                [$woId]
            )->getResultArray();
            $snapByItem = [];
            foreach ($snapshotRows as $row) {
                $itemId = (int) $row['item_id'];
                if (! isset($snapByItem[$itemId])) {
                    $snapByItem[$itemId] = [
                        'item_type'              => (string) ($row['item_type_snapshot'] ?? 'RM'),
                        'item_code'              => (string) ($row['item_code'] ?? ''),
                        'item_name'              => (string) ($row['item_name'] ?? ''),
                        'qty_required'           => '0.0000',
                        'qty_additional'         => '0.0000',
                        'qty_consumed'           => '0.0000',
                        'qty_reserve'            => '0.0000',
                        'qty_reserve_used'       => '0.0000',
                        'qty_reserve_remaining'  => '0.0000',
                        'qty_leftover'           => '0.0000',
                        'qty_allocation_remaining' => '0.0000',
                        'standard_cost_snapshot' => PpicMasterService::decimal($row['standard_cost_snapshot'] ?? '0', 2),
                        'unit_code'              => strtoupper(trim((string) ($row['unit_code'] ?? ''))),
                    ];
                }
                foreach (['qty_required', 'qty_additional', 'qty_consumed', 'qty_leftover'] as $field) {
                    $snapByItem[$itemId][$field] = bcadd(
                        $snapByItem[$itemId][$field],
                        PpicMasterService::decimal($row[$field] ?? '0', 4),
                        4
                    );
                }
                $extraIssued = $lanjutanIssuedByItem[$itemId] ?? '0.0000';
                $extra = bccomp($snapByItem[$itemId]['qty_additional'], $extraIssued, 4) >= 0
                    ? $snapByItem[$itemId]['qty_additional'] : $extraIssued;
                $allocationRemaining = bcsub(
                    bcadd($snapByItem[$itemId]['qty_required'], $extra, 4),
                    $snapByItem[$itemId]['qty_consumed'],
                    4
                );
                $snapByItem[$itemId]['qty_allocation_remaining'] = bccomp($allocationRemaining, '0.0000', 4) > 0
                    ? $allocationRemaining : '0.0000';
                $snapByItem[$itemId]['qty_reserve'] = bcadd(
                    $snapByItem[$itemId]['qty_reserve'],
                    PpicMasterService::decimal($row['qty_reserve'] ?? '0', 4),
                    4
                );
                $snapByItem[$itemId]['qty_reserve_used'] = bcadd(
                    $snapByItem[$itemId]['qty_reserve_used'],
                    PpicMasterService::decimal($row['qty_reserve_used'] ?? '0', 4),
                    4
                );
                $reserveRemaining = bcsub(
                    $snapByItem[$itemId]['qty_reserve'],
                    $snapByItem[$itemId]['qty_reserve_used'],
                    4
                );
                $snapByItem[$itemId]['qty_reserve_remaining'] = bccomp($reserveRemaining, '0.0000', 4) > 0
                    ? $reserveRemaining : '0.0000';
            }

            $itemsById = [];
            foreach ($rawItems as $row) {
                if (! is_array($row)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Baris item SPBB Lanjutan tidak valid.');
                }
                $itemId = D3ValidationHelper::positiveInt($row['item_id'] ?? null, 'item_id', 'Item SPBB Lanjutan');
                $qtyRaw = $row['qty_required'] ?? $row['qty_requested'] ?? null;
                $qty = D3ValidationHelper::decimal($qtyRaw, 'qty_required', 'Qty item SPBB Lanjutan', 4, false);
                if (! isset($snapByItem[$itemId])) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Item tidak terdaftar sebagai bahan baku atau Perlengkapan QC pada snapshot WO level ini.');
                }
                $unitCode = $snapByItem[$itemId]['unit_code'] ?? '';
                if (D3ValidationHelper::isDiscreteUnit((string) $unitCode) && preg_match('/\.[0-9]*[1-9]/', $qty) === 1) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Qty item satuan ' . $unitCode . ' harus berupa bilangan bulat tanpa koma/desimal.');
                }
                // Cadangan WH-PROD untuk PRO dan batch ini harus habis dulu.
                // Pemakaian cadangan tercatat saat rework atau hasil jadi
                // memakai bahan di atas takaran resep.
                if ($isCompletedWaitingQc && $snapByItem[$itemId]['item_type'] !== 'QC_CONSUMABLE') {
                    throw DomainValidationException::unprocessable('VAL-002', 'Saat WO Completed menunggu inspeksi QC, SPBB Lanjutan hanya untuk Perlengkapan QC.');
                }
                if (bccomp($snapByItem[$itemId]['qty_reserve_remaining'], '0.0000', 4) > 0) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Cadangan WH-PROD item ini masih tersisa ' . $snapByItem[$itemId]['qty_reserve_remaining'] . ', SPBB Lanjutan ditolak selama cadangan masih ada.');
                }
                if ($snapByItem[$itemId]['item_type'] === 'QC_CONSUMABLE'
                    && bccomp($snapByItem[$itemId]['qty_allocation_remaining'], '0.0000', 4) > 0) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Sisa Perlengkapan QC masih ' . $snapByItem[$itemId]['qty_allocation_remaining'] . ', SPBB Lanjutan ditolak selama cadangan dan sisa alokasi belum habis.');
                }
                if (isset($itemsById[$itemId])) {
                    $itemsById[$itemId]['qty_requested'] = bcadd($itemsById[$itemId]['qty_requested'], $qty, 4);
                } else {
                    $itemsById[$itemId] = [
                        'item_id'                => $itemId,
                        'item_type'              => $snapByItem[$itemId]['item_type'],
                        'item_code'              => $snapByItem[$itemId]['item_code'],
                        'item_name'              => $snapByItem[$itemId]['item_name'],
                        'qty_requested'          => $qty,
                        'standard_cost_snapshot' => $snapByItem[$itemId]['standard_cost_snapshot'],
                    ];
                }
            }
            $items = array_values($itemsById);

            if ($items === []) {
                throw DomainValidationException::unprocessable('VAL-002', 'Minimal 1 item bahan baku atau Perlengkapan QC dengan qty > 0 wajib diisi.');
            }

            // Pengajuan lanjutan yang masih Requested untuk item sama tidak
            // boleh diduplikasi sebelum gudang memposting yang sebelumnya.
            $existingLanjutan = $this->fetchSpbb(['wo_id' => $woId, 'spbb_type' => 'LANJUTAN'], true);
            foreach ($existingLanjutan as $doc) {
                if ((string) ($doc['status'] ?? '') !== 'Requested') {
                    continue;
                }
                foreach ((is_array($doc['items'] ?? null) ? $doc['items'] : []) as $docItem) {
                    if (is_array($docItem) && isset($itemsById[(int) ($docItem['item_id'] ?? 0)])) {
                        throw DomainValidationException::conflict('VAL-086', 'SPBB Lanjutan ' . ($doc['spbb_number'] ?? '') . ' untuk item ini masih menunggu posting gudang.');
                    }
                }
            }

            $key = $idempotencyKey !== null && trim($idempotencyKey) !== ''
                ? trim($idempotencyKey)
                : 'spbb-lanjutan-wo-' . $woId . '-' . count($existingLanjutan) . '-' . substr(hash('sha256', json_encode([$parentSpbbId, $reason, $items], JSON_THROW_ON_ERROR)), 0, 24);
            $guard = $this->idempotency ?? Services::idempotencyGuard();
            $key   = $guard->requireKey($key);

            try {
                $created = ($this->spbbRequest ?? Services::spbbRequest())->createRequest([
                    'spbb_type'      => 'LANJUTAN',
                    'pro_id'         => (int) $wo['pro_id'],
                    'wo_id'          => $woId,
                    'parent_spbb_id' => $parentSpbbId,
                    'request_notes'  => $reason,
                    'requested_by'   => $actorId,
                    'items'          => $items,
                ], $key);
            } catch (Throwable $e) {
                throw $this->asD3Exception($e);
            }

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D3',
                'action'          => 'REQUEST_SPBB_LANJUTAN',
                'status'          => 'SUCCESS',
                'entity_type'     => 'work_orders',
                'entity_id'       => $woId,
                'entity_label'    => (string) ($wo['wo_number'] ?? ''),
                'document_number' => (string) ($created['spbb_number'] ?? $wo['wo_number'] ?? ''),
                'parent_spbb_id'  => $parentSpbbId,
                'new_values'      => [
                    'reason' => $reason,
                    'wo_status' => (string) $wo['status'],
                    'wo_qc_status' => (string) ($wo['qc_status'] ?? ''),
                    // Tanpa harga: notifikasi PPIC cukup tahu item dan qty.
                    'items' => array_map(static fn (array $item): array => [
                        'item_id' => (int) $item['item_id'],
                        'item_type' => (string) ($item['item_type'] ?? 'RM'),
                        'item_code' => (string) ($item['item_code'] ?? ''),
                        'item_name' => (string) ($item['item_name'] ?? ''),
                        'qty_requested' => (string) $item['qty_requested'],
                    ], $items),
                ],
                'payload'         => ['source' => 'app', 'parent_spbb_id' => $parentSpbbId, 'idempotency_key' => $key],
                'source'          => 'app',
                'user_id'         => $actorId,
                'actor_username'  => (string) ($actor['username'] ?? ''),
                'role_code'       => (string) ($actor['role_code'] ?? 'production'),
                'ip_address'      => (string) ($actor['ip'] ?? '127.0.0.1'),
                'user_agent'      => (string) ($actor['user_agent'] ?? 'cli'),
            ]);

            if ($managedTx) {
                if ($this->db->transStatus() === false) {
                    throw new \RuntimeException('Transaksi SPBB Lanjutan gagal.');
                }
                $this->db->transCommit();
            }

            return $created;
        } catch (Throwable $e) {
            if ($managedTx && $this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            throw $this->asD3Exception($e);
        }
    }

    /** @return array<string, mixed> */
    public function getPpicNotifications(): array
    {
        $pendingWos = $this->db->query(
            <<<'SQL'
            SELECT wo.id, wo.pro_id, wo.wo_number, wo.wo_type, wo.level_name, wo.qty_target,
                   wo.updated_at, po.pro_number, i.code AS item_code, i.name AS item_name
            FROM work_orders wo
            INNER JOIN production_orders po ON po.id = wo.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            WHERE wo.status = 'Pending Material'
            ORDER BY wo.updated_at DESC, wo.id DESC
            SQL
        )->getResultArray();

        $spbbLanjutan = $this->listPendingSpbbLanjutan();

        // Kekurangan Perlengkapan QC: cadangan dan sisa alokasi habis
        // sementara WO masih In Progress, Rework, atau Completed menunggu
        // QC, dan belum ada SPBB Lanjutan QC yang menunggu posting.
        $qcShortages = [];
        try {
            $qcShortages = $this->db->query(
                <<<'SQL'
                SELECT wo.id AS work_order_id, wo.wo_number, wo.wo_type, wo.status, wo.qc_status,
                       po.pro_number, i.code AS item_code, i.name AS item_name, u.code AS unit_code,
                       wbs.qty_recipe AS qty_standard, wbs.qty_reserve, wbs.qty_consumed
                FROM wo_bom_snapshots wbs
                INNER JOIN work_orders wo ON wo.id = wbs.work_order_id
                INNER JOIN production_orders po ON po.id = wo.pro_id
                INNER JOIN items i ON i.id = wbs.item_id
                INNER JOIN units u ON u.id = i.unit_id
                WHERE wbs.item_type_snapshot = 'QC_CONSUMABLE'
                  AND wo.wo_type IN ('L1', 'L2', 'L3')
                  AND (wo.status IN ('In Progress', 'Rework')
                       OR (wo.status = 'Completed' AND wo.qc_status = 'PENDING'))
                  AND wbs.qty_reserve_used >= wbs.qty_reserve
                  AND wbs.qty_consumed >= wbs.qty_required + wbs.qty_additional
                  AND NOT EXISTS (
                      SELECT 1 FROM spbb_documents sd
                      INNER JOIN spbb_items si ON si.spbb_id = sd.id
                      WHERE sd.wo_id = wo.id AND sd.spbb_type = 'LANJUTAN'
                        AND sd.status = 'Requested' AND si.item_id = wbs.item_id
                  )
                ORDER BY wo.updated_at DESC, wo.id DESC, i.code ASC
                SQL
            )->getResultArray();
        } catch (Throwable) {
            $qcShortages = [];
        }

        $nearExpiry      = [];
        $nearExpiryTotal = 0;
        try {
            $balSvc          = $this->stockBalanceQuery ?? Services::stockBalanceQuery();
            $balRes          = $balSvc->getAvailableBalances(['warehouse_code' => 'WH-PROD', 'age_status' => 'NEAR_EXPIRY', 'per_page' => 25]);
            $nearExpiry      = is_array($balRes['details'] ?? null) ? $balRes['details'] : [];
            $nearExpiryTotal = (int) ($balRes['pagination']['total'] ?? count($nearExpiry));
        } catch (Throwable) {
            $nearExpiry      = [];
            $nearExpiryTotal = 0;
        }

        return [
            'pending_material'  => $pendingWos,
            'spbb_lanjutan'     => $spbbLanjutan,
            'qc_shortages'      => $qcShortages,
            'near_expiry'       => $nearExpiry,
            'near_expiry_total' => $nearExpiryTotal,
            'total_count'       => count($pendingWos) + count($spbbLanjutan) + count($qcShortages) + $nearExpiryTotal,
        ];
    }

    /**
     * Parent SPBB Lanjutan yang sah menurut kontrak D2: SPBB Awal milik WO
     * ini dan sudah Posted. Null bila WO tidak punya SPBB Awal Posted
     * (misalnya seluruh bahan ditutup sisa WH-PROD).
     *
     * @return array<string, mixed>|null
     */
    private function findPostedParentSpbb(int $woId, bool $strict = false): ?array
    {
        $docs = $this->fetchSpbb(['wo_id' => $woId, 'spbb_type' => 'AWAL', 'status' => 'Posted'], $strict);

        return $docs[0] ?? null;
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    private function fetchSpbb(array $filter, bool $strict = false): array
    {
        try {
            $svc  = $this->spbbQuery ?? Services::spbbQuery();
            $docs = array_values(array_filter($svc->listByWorkOrder($filter), 'is_array'));

            return $this->enrichSpbbDocuments($docs, $strict);
        } catch (Throwable $e) {
            if ($strict) {
                // Submit tidak boleh lanjut tanpa verifikasi parent dan
                // dokumen lanjutan yang sudah ada.
                throw DomainValidationException::unprocessable('VAL-002', 'Data SPBB tidak dapat diverifikasi, pengajuan ditahan. Coba lagi.');
            }
            return [];
        }
    }

    /**
     * Kontrak query D2 belum mengembalikan waktu dan nomor relasi.
     * Lengkapi dari dokumen aslinya di D3, tanpa mengubah kontrak D2.
     *
     * @param list<array<string, mixed>> $docs
     * @return list<array<string, mixed>>
     */
    private function enrichSpbbDocuments(array $docs, bool $strict = false): array
    {
        $ids = [];
        foreach ($docs as $doc) {
            $id = (int) ($doc['id'] ?? $doc['spbb_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return $docs;
        }

        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $rows = $this->db->query(
                "SELECT spbb.id, spbb.created_at, spbb.updated_at, spbb.posted_at,
                        spbb.wo_id AS work_order_id, spbb.pro_id,
                        wo.wo_number, po.pro_number, parent.spbb_number AS parent_spbb_number
                 FROM spbb_documents spbb
                 LEFT JOIN work_orders wo ON wo.id = spbb.wo_id
                 LEFT JOIN production_orders po ON po.id = spbb.pro_id
                 LEFT JOIN spbb_documents parent ON parent.id = spbb.parent_spbb_id
                 WHERE spbb.id IN ({$placeholders})",
                $ids
            )->getResultArray();
        } catch (Throwable $e) {
            if ($strict) {
                throw $e;
            }
            return $docs;
        }

        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = $row;
        }
        foreach ($docs as &$doc) {
            $extra = $byId[(int) ($doc['id'] ?? $doc['spbb_id'] ?? 0)] ?? [];
            foreach (['created_at', 'updated_at', 'posted_at', 'work_order_id', 'wo_number', 'pro_id', 'pro_number', 'parent_spbb_number'] as $field) {
                if (empty($doc[$field]) && ! empty($extra[$field])) {
                    $doc[$field] = $extra[$field];
                }
            }
        }
        unset($doc);

        if (array_filter($docs, static fn (array $doc): bool => ! empty($doc['created_at'])) !== []) {
            usort($docs, static function (array $a, array $b): int {
                $byTime = strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));

                return $byTime !== 0 ? $byTime : ((int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0));
            });
        }

        return $docs;
    }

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
}

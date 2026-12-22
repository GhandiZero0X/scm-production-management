<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D2\SpbbQueryServiceInterface;
use App\Contracts\D2\SpbbRequestServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D3\Exceptions\DomainValidationException;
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
     * Work Order yang boleh mengajukan SPBB Lanjutan: hanya yang sedang
     * dikerjakan (In Progress) atau diperbaiki (Rework), dipasangkan dengan
     * SPBB Awal Posted milik WO itu sendiri sebagai parent.
     *
     * @return list<array<string, mixed>>
     */
    public function getEligibleWorkOrders(): array
    {
        $wos = $this->db->query(
            <<<'SQL'
            SELECT wo.id, wo.pro_id, wo.wo_number, wo.wo_type, wo.level_name, wo.status,
                   po.pro_number, po.batch_number, i.code AS item_code, i.name AS item_name
            FROM work_orders wo
            INNER JOIN production_orders po ON po.id = wo.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            WHERE wo.status IN ('In Progress', 'Rework')
              AND wo.wo_type IN ('L1', 'L2', 'L3')
            ORDER BY po.created_at DESC, wo.id ASC
            SQL
        )->getResultArray();

        $result = [];
        foreach ($wos as $wo) {
            $woId   = (int) $wo['id'];
            $parent = $this->findPostedParentSpbb($woId);

            $rmItems = $this->db->query(
                <<<'SQL'
                SELECT wbs.item_id, i.code AS item_code, i.name AS item_name, u.code AS unit_code,
                       wbs.qty_recipe, wbs.qty_reserve, wbs.qty_reserve_used,
                       wbs.qty_required, wbs.qty_leftover, wbs.qty_consumed, wbs.standard_cost_snapshot
                FROM wo_bom_snapshots wbs
                INNER JOIN items i ON i.id = wbs.item_id
                INNER JOIN units u ON u.id = i.unit_id
                WHERE wbs.work_order_id = ?
                  AND wbs.item_type_snapshot = 'RM'
                ORDER BY i.code ASC
                SQL,
                [$woId]
            )->getResultArray();

            $canRequest = false;
            foreach ($rmItems as &$rm) {
                $initial = PpicMasterService::decimal($rm['qty_reserve'] ?? '0', 4);
                $used = PpicMasterService::decimal($rm['qty_reserve_used'] ?? '0', 4);
                $remaining = bccomp($initial, $used, 4) > 0 ? bcsub($initial, $used, 4) : '0.0000';
                $rm['qty_reserve_initial'] = $initial;
                $rm['qty_reserve_used'] = $used;
                $rm['qty_reserve_remaining'] = $remaining;
                $rm['reserve_exhausted'] = bccomp($remaining, '0.0000', 4) === 0;
                $canRequest = $canRequest || $rm['reserve_exhausted'];
            }
            unset($rm);
            $wo['parent_spbb_id']     = $parent !== null ? (int) ($parent['spbb_id'] ?? $parent['id']) : null;
            $wo['parent_spbb_number'] = $parent !== null ? (string) $parent['spbb_number'] : null;
            $wo['has_parent_spbb']    = $parent !== null;
            $wo['reserve_exhausted']  = $canRequest;
            $wo['can_request_spbb_lanjutan'] = $parent !== null && $canRequest;
            $wo['rm_items']           = $rmItems;
            $result[]                 = $wo;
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
        if ($role !== '' && $role !== 'production') {
            throw DomainValidationException::forbidden('VAL-003', 'Hanya Production Staff yang dapat mengajukan SPBB Lanjutan. PPIC menerima notifikasinya.');
        }
        $woId         = (int) ($input['wo_id'] ?? 0);
        $parentSpbbId = (int) ($input['parent_spbb_id'] ?? 0);
        $reason       = is_scalar($input['request_notes'] ?? null) ? trim((string) $input['request_notes']) : '';
        $rawItems     = $input['items'] ?? [];

        $errors = [];
        if ($woId <= 0) {
            $errors[] = 'Work Order wajib dipilih.';
        }
        if ($reason === '') {
            $errors[] = 'Alasan kenapa cadangan Rework habis wajib diisi.';
        }
        if (! is_array($rawItems) || $rawItems === []) {
            $errors[] = 'Minimal 1 item bahan baku (RM) harus diajukan.';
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
                'SELECT id, pro_id, wo_number, status FROM work_orders WHERE id = ? FOR UPDATE',
                [$woId]
            )->getRowArray();
            if ($wo === null) {
                throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
            }
            if (! in_array($wo['status'], ['In Progress', 'Rework'], true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'SPBB Lanjutan hanya dapat diajukan saat WO berstatus In Progress atau Rework.');
            }

            $parent = $this->findPostedParentSpbb($woId);
            if ($parent === null) {
                throw DomainValidationException::unprocessable('VAL-002', 'WO ini belum memiliki SPBB Awal yang sudah diposting gudang, jadi SPBB Lanjutan belum dapat diajukan. Bila seluruh bahan ditutup sisa WH-PROD, hubungi PPIC dan Gudang untuk penerbitan dokumen awalnya.');
            }
            $validParentId = (int) ($parent['spbb_id'] ?? $parent['id']);
            if ($parentSpbbId > 0 && $parentSpbbId !== $validParentId) {
                throw DomainValidationException::unprocessable('VAL-002', 'SPBB Awal acuan tidak cocok dengan Work Order yang dipilih atau belum diposting gudang.');
            }
            $parentSpbbId = $validParentId;

            $snapshotRows = $this->db->query(
                "SELECT wbs.item_id, wbs.qty_recipe, wbs.qty_reserve, wbs.qty_reserve_used, wbs.qty_required, wbs.qty_leftover, wbs.standard_cost_snapshot, u.code AS unit_code
                 FROM wo_bom_snapshots wbs
                 LEFT JOIN items i ON i.id = wbs.item_id
                 LEFT JOIN units u ON u.id = i.unit_id
                 WHERE wbs.work_order_id = ? AND wbs.item_type_snapshot = 'RM'",
                [$woId]
            )->getResultArray();
            $snapByItem = [];
            foreach ($snapshotRows as $row) {
                $itemId = (int) $row['item_id'];
                if (! isset($snapByItem[$itemId])) {
                    $snapByItem[$itemId] = [
                        'qty_reserve'            => '0.0000',
                        'qty_reserve_used'       => '0.0000',
                        'qty_reserve_remaining'  => '0.0000',
                        'qty_leftover'           => '0.0000',
                        'standard_cost_snapshot' => PpicMasterService::decimal($row['standard_cost_snapshot'] ?? '0', 2),
                        'unit_code'              => strtoupper(trim((string) ($row['unit_code'] ?? ''))),
                    ];
                }
                $snapByItem[$itemId]['qty_leftover'] = bcadd(
                    $snapByItem[$itemId]['qty_leftover'],
                    PpicMasterService::decimal($row['qty_leftover'] ?? '0', 4),
                    4
                );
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
                $itemId = (int) ($row['item_id'] ?? 0);
                if ($itemId <= 0) {
                    continue;
                }
                $qtyRaw = $row['qty_required'] ?? $row['qty_requested'] ?? '0';
                if (! is_scalar($qtyRaw) || ! preg_match('/^\d+(\.\d+)?$/', str_replace(',', '.', trim((string) $qtyRaw)))) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Qty item SPBB Lanjutan harus berupa angka yang valid.');
                }
                $qty = PpicMasterService::decimal($qtyRaw, 4);
                if (bccomp($qty, '0.0000', 4) <= 0) {
                    continue;
                }
                if (! isset($snapByItem[$itemId])) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Item tidak terdaftar sebagai bahan fisik (RM) pada BOM level ini.');
                }
                $unitCode = $snapByItem[$itemId]['unit_code'] ?? '';
                if (
                    in_array($unitCode, ['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'BOX', 'UNIT', 'BH', 'BOTOL', 'SAK', 'LEMBAR'], true)
                    && preg_match('/\.[0-9]*[1-9]/', $qty) === 1
                ) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Qty item satuan ' . $unitCode . ' harus berupa bilangan bulat tanpa koma/desimal.');
                }
                // Cadangan WH-PROD untuk PRO dan batch ini harus habis dulu.
                // Pemakaian cadangan tercatat saat rework atau hasil jadi
                // memakai bahan di atas takaran resep.
                if (bccomp($snapByItem[$itemId]['qty_reserve_remaining'], '0.0000', 4) > 0) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Cadangan WH-PROD item ini masih tersisa ' . $snapByItem[$itemId]['qty_reserve_remaining'] . ', SPBB Lanjutan ditolak selama cadangan masih ada.');
                }
                if (isset($itemsById[$itemId])) {
                    $itemsById[$itemId]['qty_requested'] = bcadd($itemsById[$itemId]['qty_requested'], $qty, 4);
                } else {
                    $itemsById[$itemId] = [
                        'item_id'                => $itemId,
                        'qty_requested'          => $qty,
                        'standard_cost_snapshot' => $snapByItem[$itemId]['standard_cost_snapshot'],
                    ];
                }
            }
            $items = array_values($itemsById);

            if ($items === []) {
                throw DomainValidationException::unprocessable('VAL-002', 'Minimal 1 item bahan baku dengan qty > 0 wajib diisi.');
            }

            // Pengajuan lanjutan yang masih Requested untuk item sama tidak
            // boleh diduplikasi sebelum gudang memposting yang sebelumnya.
            $existingLanjutan = $this->fetchSpbb(['wo_id' => $woId, 'spbb_type' => 'LANJUTAN']);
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
                'new_values'      => ['reason' => $reason, 'items' => $items],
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
            'near_expiry'       => $nearExpiry,
            'near_expiry_total' => $nearExpiryTotal,
            'total_count'       => count($pendingWos) + count($spbbLanjutan) + $nearExpiryTotal,
        ];
    }

    /**
     * Parent SPBB Lanjutan yang sah menurut kontrak D2: SPBB Awal milik WO
     * ini dan sudah Posted. Null bila WO tidak punya SPBB Awal Posted
     * (misalnya seluruh bahan ditutup sisa WH-PROD).
     *
     * @return array<string, mixed>|null
     */
    private function findPostedParentSpbb(int $woId): ?array
    {
        $docs = $this->fetchSpbb(['wo_id' => $woId, 'spbb_type' => 'AWAL', 'status' => 'Posted']);

        return $docs[0] ?? null;
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    private function fetchSpbb(array $filter): array
    {
        try {
            $svc  = $this->spbbQuery ?? Services::spbbQuery();
            $docs = array_values(array_filter($svc->listByWorkOrder($filter), 'is_array'));

            return $this->enrichSpbbDocuments($docs);
        } catch (Throwable) {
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
    private function enrichSpbbDocuments(array $docs): array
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
        } catch (Throwable) {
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

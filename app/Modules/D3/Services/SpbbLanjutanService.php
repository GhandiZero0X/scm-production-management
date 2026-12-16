<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D2\SpbbQueryServiceInterface;
use App\Contracts\D2\SpbbRequestServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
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

    public function __construct(
        ?BaseConnection $db = null,
        ?SpbbRequestServiceInterface $spbbRequest = null,
        ?SpbbQueryServiceInterface $spbbQuery = null,
        ?StockBalanceQueryServiceInterface $stockBalanceQuery = null,
        ?AuditLogServiceInterface $auditLog = null
    ) {
        $this->db                = $db ?? Database::connect();
        $this->spbbRequest       = $spbbRequest;
        $this->spbbQuery         = $spbbQuery;
        $this->stockBalanceQuery = $stockBalanceQuery;
        $this->auditLog          = $auditLog ?? Services::auditLog();
    }

    /** @return list<array<string, mixed>> */
    public function listSpbbLanjutan(): array
    {
        try {
            $svc  = $this->spbbQuery ?? Services::spbbQuery();
            $res  = $svc->listByWorkOrder(['spbb_type' => 'LANJUTAN', 'per_page' => 100]);
            $rows = $res['documents'] ?? $res['data'] ?? $res['rows'] ?? [];

            return is_array($rows) ? $rows : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Active Work Orders (Released, In Progress, Rework) that can request SPBB Lanjutan,
     * paired with their valid parent SPBB Awal and RM BOM snapshot items.
     *
     * @return list<array<string, mixed>>
     */
    public function getEligibleWorkOrders(): array
    {
        $wos = $this->db->query(
            <<<'SQL'
            SELECT wo.id, wo.pro_id, wo.wo_number, wo.wo_type, wo.level_name, wo.status,
                   po.pro_number, i.code AS item_code, i.name AS item_name
            FROM work_orders wo
            INNER JOIN production_orders po ON po.id = wo.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            WHERE wo.status IN ('Released', 'In Progress', 'Rework')
              AND wo.wo_type IN ('L1', 'L2', 'L3')
            ORDER BY po.created_at DESC, wo.id ASC
            SQL
        )->getResultArray();

        $spbbSvc = $this->spbbQuery ?? Services::spbbQuery();
        $result  = [];

        foreach ($wos as $wo) {
            $woId   = (int) $wo['id'];
            $awalId = null;
            $awalNo = null;
            try {
                $docs = $spbbSvc->listByWorkOrder(['work_order_id' => $woId, 'spbb_type' => 'AWAL']);
                $list = $docs['documents'] ?? $docs['data'] ?? $docs['rows'] ?? [];
                if (is_array($list) && $list !== []) {
                    $first  = $list[0];
                    $awalId = (int) ($first['id'] ?? $first['spbb_id'] ?? 0);
                    $awalNo = (string) ($first['spbb_number'] ?? $first['doc_number'] ?? ('SPBB #' . $awalId));
                }
            } catch (Throwable) {
                $awalId = null;
            }

            $rmItems = $this->db->query(
                <<<'SQL'
                SELECT wbs.item_id, i.code AS item_code, i.name AS item_name, u.code AS unit_code,
                       wbs.qty_required, wbs.standard_cost_snapshot
                FROM wo_bom_snapshots wbs
                INNER JOIN items i ON i.id = wbs.item_id
                INNER JOIN units u ON u.id = i.unit_id
                WHERE wbs.work_order_id = ?
                  AND wbs.item_type_snapshot = 'RM'
                ORDER BY i.code ASC
                SQL,
                [$woId]
            )->getResultArray();

            $wo['parent_spbb_id']     = $awalId;
            $wo['parent_spbb_number'] = $awalNo;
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
    public function submitRequest(array $input, array $actor): array
    {
        $woId         = (int) ($input['wo_id'] ?? 0);
        $parentSpbbId = (int) ($input['parent_spbb_id'] ?? 0);
        $reason       = trim((string) ($input['request_notes'] ?? ''));
        $rawItems     = $input['items'] ?? [];

        $errors = [];
        if ($woId <= 0) {
            $errors[] = 'Work Order wajib dipilih.';
        }
        if ($parentSpbbId <= 0) {
            $errors[] = 'Request SPBB Lanjutan harus mengacu pada SPBB Awal yang valid.';
        }
        if ($reason === '') {
            $errors[] = 'Alasan kenapa bahan yang sudah dilebihkan habis wajib diisi.';
        }
        if (! is_array($rawItems) || $rawItems === []) {
            $errors[] = 'Minimal 1 item bahan baku (RM) harus diajukan.';
        }
        if ($errors !== []) {
            throw DomainValidationException::unprocessable('VAL-002', 'Data Request SPBB Lanjutan tidak valid.', ['validation' => $errors]);
        }

        $wo = $this->db->query('SELECT id, pro_id, wo_number, status FROM work_orders WHERE id = ? LIMIT 1', [$woId])->getRowArray();
        if ($wo === null) {
            throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
        }
        if (! in_array($wo['status'], ['Released', 'In Progress', 'Rework'], true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'SPBB Lanjutan hanya dapat diajukan saat WO berstatus Released, In Progress, atau Rework.');
        }

        $allowedRows = $this->db->query(
            "SELECT item_id FROM wo_bom_snapshots WHERE work_order_id = ? AND item_type_snapshot = 'RM'",
            [$woId]
        )->getResultArray();
        $allowedIds = array_map(static fn (array $r): int => (int) $r['item_id'], $allowedRows);

        $items = [];
        foreach ($rawItems as $row) {
            if (! is_array($row)) {
                continue;
            }
            $itemId = (int) ($row['item_id'] ?? 0);
            $qty    = PpicMasterService::decimal($row['qty_required'] ?? '0', 4);
            if ($itemId <= 0 || bccomp($qty, '0.0000', 4) <= 0) {
                continue;
            }
            if (! in_array($itemId, $allowedIds, true)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Item tidak terdaftar sebagai bahan fisik (RM) pada BOM level ini.');
            }
            $items[] = ['item_id' => $itemId, 'qty_required' => $qty];
        }

        if ($items === []) {
            throw DomainValidationException::unprocessable('VAL-002', 'Minimal 1 item bahan baku dengan qty > 0 wajib diisi.');
        }

        $created = ($this->spbbRequest ?? Services::spbbRequest())->createRequest([
            'spbb_type'      => 'LANJUTAN',
            'pro_id'         => (int) $wo['pro_id'],
            'wo_id'          => $woId,
            'parent_spbb_id' => $parentSpbbId,
            'request_notes'  => $reason,
            'requested_by'   => (int) ($actor['id'] ?? 1),
            'items'          => $items,
        ]);

        $this->auditLog->record([
            'event_category' => 'TRANSACTION',
            'domain_code'    => 'D3',
            'action'         => 'REQUEST_SPBB_LANJUTAN',
            'status'         => 'SUCCESS',
            'entity_type'    => 'work_orders',
            'entity_id'      => $woId,
            'entity_label'   => (string) ($wo['wo_number'] ?? ''),
            'user_id'        => (int) ($actor['id'] ?? 1),
            'username'       => (string) ($actor['username'] ?? 'production'),
            'role_code'      => (string) ($actor['role_code'] ?? 'production'),
            'ip_address'     => (string) ($actor['ip'] ?? '127.0.0.1'),
            'user_agent'     => (string) ($actor['user_agent'] ?? 'cli'),
            'metadata'       => ['parent_spbb_id' => $parentSpbbId, 'reason' => $reason, 'items_count' => count($items)],
        ]);

        return $created;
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

        $spbbLanjutan = $this->listSpbbLanjutan();

        $nearExpiry = [];
        try {
            $balSvc     = $this->stockBalanceQuery ?? Services::stockBalanceQuery();
            $balRes     = $balSvc->getAvailableBalances(['warehouse_code' => 'WH-PROD', 'age_status' => 'NEAR_EXPIRY', 'per_page' => 25]);
            $nearExpiry = $balRes['details'] ?? $balRes['data'] ?? $balRes['rows'] ?? [];
        } catch (Throwable) {
            $nearExpiry = [];
        }

        return [
            'pending_material' => $pendingWos,
            'spbb_lanjutan'    => $spbbLanjutan,
            'near_expiry'      => is_array($nearExpiry) ? $nearExpiry : [],
            'total_count'      => count($pendingWos) + count($spbbLanjutan),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Bridge\D3;

use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Bridge adapter for API-21 (GET /api/v1/production/work-orders).
 */
class BridgeWorkOrderQueryService implements WorkOrderQueryServiceInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listByFilter(array $filter = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (! empty($filter['status'])) {
            $where[]  = 'wo.status = ?';
            $params[] = trim((string) $filter['status']);
        }

        if (! empty($filter['pro_id'])) {
            $where[]  = 'wo.pro_id = ?';
            $params[] = (int) $filter['pro_id'];
        }

        if (! empty($filter['wo_type'])) {
            $where[]  = 'wo.wo_type = ?';
            $params[] = trim((string) $filter['wo_type']);
        }

        if (! empty($filter['wo_types']) && is_array($filter['wo_types'])) {
            $types = array_values(array_filter(array_map('strval', $filter['wo_types'])));
            if ($types !== []) {
                $placeholders = implode(', ', array_fill(0, count($types), '?'));
                $where[]      = "wo.wo_type IN ({$placeholders})";
                $params       = array_merge($params, $types);
            }
        }

        if (! empty($filter['qc_status'])) {
            $where[]  = 'wo.qc_status = ?';
            $params[] = trim((string) $filter['qc_status']);
        }

        $limit    = min(500, max(1, (int) ($filter['limit'] ?? 100)));
        $whereSql = implode(' AND ', $where);

        return $this->db->query(
            "SELECT wo.id, wo.pro_id, po.pro_number, po.pro_type, po.status AS pro_status,
                    po.qty_target AS pro_qty_target,
                    fg.code AS fg_code, fg.name AS fg_name,
                    wo.wo_number, wo.wo_type, wo.level_name,
                    wo.status, wo.qc_status, wo.qty_target, wo.qty_output, wo.created_at
             FROM work_orders wo
             INNER JOIN production_orders po ON po.id = wo.pro_id
             INNER JOIN items fg ON fg.id = po.item_fg_id
             WHERE {$whereSql}
             ORDER BY wo.pro_id DESC, CASE wo.wo_type WHEN 'L1' THEN 1 WHEN 'L2' THEN 2 WHEN 'L3' THEN 3 ELSE 4 END ASC",
            $params
        )->getResultArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function getById(int $woId): array
    {
        $header = $this->db->query(
            'SELECT wo.*, po.pro_number, po.pro_type, po.status AS pro_status,
                    po.qty_target AS pro_qty_target,
                    fg.code AS fg_code, fg.name AS fg_name
             FROM work_orders wo
             INNER JOIN production_orders po ON po.id = wo.pro_id
             INNER JOIN items fg ON fg.id = po.item_fg_id
             WHERE wo.id = ?
             LIMIT 1',
            [$woId]
        )->getRowArray();

        if ($header === null) {
            throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
        }

        $bom = $this->db->query(
            'SELECT wbs.*, i.code AS item_code, i.name AS item_name, u.code AS unit_code
             FROM wo_bom_snapshots wbs
             INNER JOIN items i ON i.id = wbs.item_id
             INNER JOIN units u ON u.id = i.unit_id
             WHERE wbs.work_order_id = ?
             ORDER BY wbs.id ASC',
            [$woId]
        )->getResultArray();

        $header['bom_items'] = $bom;

        return $header;
    }
}

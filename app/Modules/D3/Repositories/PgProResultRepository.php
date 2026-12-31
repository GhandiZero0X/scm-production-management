<?php

declare(strict_types=1);

namespace App\Modules\D3\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class PgProResultRepository implements ProResultRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function connection(): BaseConnection
    {
        return $this->db;
    }

    public function listResults(array $filters = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (! empty($filters['q'])) {
            $like     = '%' . addcslashes(mb_substr(trim((string) $filters['q']), 0, 100), '\\%_') . '%';
            $where[]  = '(po.pro_number ILIKE ? ESCAPE \'\\\' OR po.batch_number ILIKE ? ESCAPE \'\\\' OR i.code ILIKE ? ESCAPE \'\\\' OR i.name ILIKE ? ESCAPE \'\\\')';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if (! empty($filters['status'])) {
            $where[]  = 'pr.status = ?';
            $params[] = trim((string) $filters['status']);
        }

        if (! empty($filters['date_from'])) {
            $where[]  = "(pr.created_at AT TIME ZONE 'Asia/Jakarta')::date >= DATE ?";
            $params[] = trim((string) $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $where[]  = "(pr.created_at AT TIME ZONE 'Asia/Jakarta')::date <= DATE ?";
            $params[] = trim((string) $filters['date_to']);
        }

        $whereSql = implode(' AND ', $where);
        $limitSql = '';
        if (isset($filters['limit']) && $filters['limit'] !== '') {
            $limitSql = 'LIMIT ' . min(500, max(1, (int) $filters['limit']));
            if (isset($filters['offset']) && (int) $filters['offset'] > 0) {
                $limitSql .= ' OFFSET ' . (int) $filters['offset'];
            }
        }

        return $this->db->query(
            <<<SQL
            SELECT pr.*, po.pro_number, po.batch_number, po.batch_started_at, po.pro_type, po.qty_target, po.item_fg_id,
                   po.total_hpp_material, po.total_hpp_overhead,
                   po.total_hpp_spbb_lanjutan, po.total_hpp_leftover_deduction,
                   COALESCE((SELECT wo.execution_notes FROM work_orders wo WHERE wo.pro_id = po.id AND wo.wo_type = 'L3'), '') AS l3_execution_notes,
                   (SELECT wo.completed_at FROM work_orders wo WHERE wo.pro_id = po.id AND wo.wo_type = 'L3') AS l3_completed_at,
                   COALESCE((SELECT STRING_AGG(DISTINCT so.so_number, ', ' ORDER BY so.so_number) FROM pro_so_allocations psa INNER JOIN sales_orders so ON so.id = psa.sales_order_id WHERE psa.pro_id = po.id), '') AS so_numbers,
                   i.code AS item_code, i.name AS item_name, i.net_weight_grams, i.shelf_life_months, un.code AS unit_code,
                   u.full_name AS created_by_name
            FROM pro_results pr
            INNER JOIN production_orders po ON po.id = pr.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            INNER JOIN units un ON un.id = i.unit_id
            LEFT JOIN users u ON u.id = pr.created_by
            WHERE {$whereSql}
            ORDER BY pr.created_at DESC, pr.id DESC
            {$limitSql}
            SQL,
            $params
        )->getResultArray();
    }

    /** @param array<string, mixed> $filters */
    public function countResults(array $filters = []): int
    {
        $where  = ['1=1'];
        $params = [];
        if (! empty($filters['status'])) {
            $where[]  = 'pr.status = ?';
            $params[] = trim((string) $filters['status']);
        }
        $row = $this->db->query(
            'SELECT COUNT(*) AS total FROM pro_results pr WHERE ' . implode(' AND ', $where),
            $params
        )->getRowArray();

        return (int) ($row['total'] ?? 0);
    }

    public function listReadyPros(): array
    {
        return $this->db->query(
            <<<'SQL'
            SELECT po.id, po.pro_number, po.batch_number, po.batch_started_at, po.pro_type, po.qty_target,
                   COALESCE((SELECT wo.qty_output FROM work_orders wo WHERE wo.pro_id = po.id AND wo.wo_type = 'L3'), po.qty_target) AS qty_good,
                   0 AS qty_reject,
                   COALESCE((SELECT wo.execution_notes FROM work_orders wo WHERE wo.pro_id = po.id AND wo.wo_type = 'L3'), '') AS variance_reason,
                   (SELECT wo.completed_at FROM work_orders wo WHERE wo.pro_id = po.id AND wo.wo_type = 'L3') AS l3_completed_at,
                   po.total_hpp_material, po.total_hpp_overhead,
                   po.total_hpp_spbb_lanjutan, po.total_hpp_leftover_deduction,
                   po.total_hpp, po.hpp_per_unit,
                   i.code AS item_code, i.name AS item_name, i.shelf_life_months, un.code AS unit_code
            FROM production_orders po
            INNER JOIN items i ON i.id = po.item_fg_id
            INNER JOIN units un ON un.id = i.unit_id
            WHERE NOT EXISTS (SELECT 1 FROM pro_results pr WHERE pr.pro_id = po.id)
              AND EXISTS (SELECT 1 FROM work_orders wo WHERE wo.pro_id = po.id)
              AND NOT EXISTS (
                  SELECT 1 FROM work_orders wo
                  WHERE wo.pro_id = po.id
                    AND (wo.status <> 'Completed' OR wo.qc_status <> 'LULUS')
              )
            ORDER BY po.created_at DESC
            SQL
        )->getResultArray();
    }

    public function findResult(int $id): ?array
    {
        $row = $this->db->query(
            <<<'SQL'
            SELECT pr.*, po.pro_number, po.batch_number, po.batch_started_at, po.pro_type, po.qty_target, po.item_fg_id,
                   po.total_hpp_material, po.total_hpp_overhead,
                   po.total_hpp_spbb_lanjutan, po.total_hpp_leftover_deduction,
                   COALESCE((SELECT wo.execution_notes FROM work_orders wo WHERE wo.pro_id = po.id AND wo.wo_type = 'L3'), '') AS l3_execution_notes,
                   (SELECT wo.completed_at FROM work_orders wo WHERE wo.pro_id = po.id AND wo.wo_type = 'L3') AS l3_completed_at,
                   COALESCE((SELECT STRING_AGG(DISTINCT so.so_number, ', ' ORDER BY so.so_number) FROM pro_so_allocations psa INNER JOIN sales_orders so ON so.id = psa.sales_order_id WHERE psa.pro_id = po.id), '') AS so_numbers,
                   i.code AS item_code, i.name AS item_name, i.net_weight_grams, i.shelf_life_months, un.code AS unit_code,
                   u.full_name AS created_by_name
            FROM pro_results pr
            INNER JOIN production_orders po ON po.id = pr.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            INNER JOIN units un ON un.id = i.unit_id
            LEFT JOIN users u ON u.id = pr.created_by
            WHERE pr.id = ?
            LIMIT 1
            SQL,
            [$id]
        )->getRowArray();

        return $row ?: null;
    }

    public function lockPro(int $proId): ?array
    {
        $row = $this->db->query(
            'SELECT po.*, i.shelf_life_months
             FROM production_orders po
             INNER JOIN items i ON i.id = po.item_fg_id
             WHERE po.id = ?
             FOR UPDATE OF po',
            [$proId]
        )->getRowArray();

        return $row ?: null;
    }

    public function lockResult(int $id): ?array
    {
        $row = $this->db->query(
            <<<'SQL'
            SELECT pr.*, po.pro_number, po.batch_number, po.qty_target
            FROM pro_results pr
            INNER JOIN production_orders po ON po.id = pr.pro_id
            WHERE pr.id = ?
            FOR UPDATE OF pr
            SQL,
            [$id]
        )->getRowArray();

        return $row ?: null;
    }

    public function findProWorkOrders(int $proId): array
    {
        return $this->db->query(
            <<<'SQL'
            SELECT *
            FROM work_orders
            WHERE pro_id = ?
            ORDER BY CASE wo_type WHEN 'L1' THEN 1 WHEN 'L2' THEN 2 WHEN 'L3' THEN 3 ELSE 4 END ASC
            SQL,
            [$proId]
        )->getResultArray();
    }

    public function hasResultForPro(int $proId): bool
    {
        $row = $this->db->query('SELECT 1 FROM pro_results WHERE pro_id = ? LIMIT 1', [$proId])->getRowArray();

        return $row !== null;
    }

    public function insertResult(array $data): int
    {
        $this->db->table('pro_results')->insert($data);

        return (int) $this->db->insertID();
    }

    public function updatePro(int $proId, array $data): void
    {
        $this->db->table('production_orders')->where('id', $proId)->update($data);
    }

    public function updateResult(int $id, array $data): void
    {
        $this->db->table('pro_results')->where('id', $id)->update($data);
    }
}

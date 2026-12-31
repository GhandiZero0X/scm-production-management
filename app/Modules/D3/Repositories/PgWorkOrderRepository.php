<?php

declare(strict_types=1);

namespace App\Modules\D3\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class PgWorkOrderRepository implements WorkOrderRepositoryInterface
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

    public function listWorkOrders(array $filters = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (! empty($filters['q'])) {
            $like     = '%' . addcslashes(mb_substr(trim((string) $filters['q']), 0, 100), '\\%_') . '%';
            $where[]  = '(wo.wo_number ILIKE ? ESCAPE \'\\\' OR po.pro_number ILIKE ? ESCAPE \'\\\' OR i.code ILIKE ? ESCAPE \'\\\' OR i.name ILIKE ? ESCAPE \'\\\')';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if (! empty($filters['wo_type'])) {
            $where[]  = 'wo.wo_type = ?';
            $params[] = trim((string) $filters['wo_type']);
        }

        if (! empty($filters['status'])) {
            $statuses = array_values(array_intersect(array_map('trim', explode(',', (string) $filters['status'])), ['Draft', 'Pending Material', 'Released', 'In Progress', 'Rework', 'Completed']));
            if ($statuses !== []) {
                $where[] = 'wo.status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')';
                array_push($params, ...$statuses);
            }
        }

        if (! empty($filters['qc_status'])) {
            $where[]  = 'wo.qc_status = ?';
            $params[] = trim((string) $filters['qc_status']);
        }

        $whereSql = implode(' AND ', $where);

        return $this->db->query(
            <<<SQL
            SELECT wo.*, po.pro_number, po.pro_type, po.status AS pro_status, po.batch_number, po.batch_started_at,
                   l3.status AS l3_status, l3.qc_status AS l3_qc_status,
                   i.code AS item_code, i.name AS item_name, i.shelf_life_months,
                   u.full_name AS released_by_name
            FROM work_orders wo
            INNER JOIN production_orders po ON po.id = wo.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            LEFT JOIN users u ON u.id = wo.released_by
            LEFT JOIN work_orders l3 ON l3.pro_id = wo.pro_id AND l3.wo_type = 'L3'
            WHERE {$whereSql}
            ORDER BY po.created_at DESC,
                     CASE wo.wo_type WHEN 'L1' THEN 1 WHEN 'L2' THEN 2 WHEN 'L3' THEN 3 ELSE 4 END ASC
            LIMIT 1000
            SQL,
            $params
        )->getResultArray();
    }

    public function findWorkOrder(int $woId): ?array
    {
        $row = $this->db->query(
            <<<'SQL'
            SELECT wo.*, po.pro_number, po.pro_type, po.status AS pro_status,
                   po.item_fg_id, po.qty_target AS pro_qty_target, po.batch_number, po.batch_started_at,
                   l3.status AS l3_status, l3.qc_status AS l3_qc_status,
                   i.code AS item_code, i.name AS item_name, i.shelf_life_months,
                   un.code AS unit_code,
                   u.full_name AS released_by_name
            FROM work_orders wo
            INNER JOIN production_orders po ON po.id = wo.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            INNER JOIN units un ON un.id = i.unit_id
            LEFT JOIN users u ON u.id = wo.released_by
            LEFT JOIN work_orders l3 ON l3.pro_id = wo.pro_id AND l3.wo_type = 'L3'
            WHERE wo.id = ?
            LIMIT 1
            SQL,
            [$woId]
        )->getRowArray();

        return $row ?: null;
    }

    public function findProWorkOrders(int $proId): array
    {
        return $this->db->query(
            <<<'SQL'
            SELECT wo.*, po.batch_number, po.batch_started_at,
                   l3.status AS l3_status, l3.qc_status AS l3_qc_status
            FROM work_orders wo
            INNER JOIN production_orders po ON po.id = wo.pro_id
            LEFT JOIN work_orders l3 ON l3.pro_id = wo.pro_id AND l3.wo_type = 'L3'
            WHERE wo.pro_id = ?
            ORDER BY CASE wo.wo_type WHEN 'L1' THEN 1 WHEN 'L2' THEN 2 WHEN 'L3' THEN 3 ELSE 4 END ASC
            LIMIT 1000
            SQL,
            [$proId]
        )->getResultArray();
    }

    public function findWoSnapshots(int $woId): array
    {
        return $this->db->query(
            <<<'SQL'
            SELECT wbs.*, i.code AS item_code, i.name AS item_name, u.code AS unit_code
            FROM wo_bom_snapshots wbs
            INNER JOIN items i ON i.id = wbs.item_id
            INNER JOIN units u ON u.id = i.unit_id
            WHERE wbs.work_order_id = ?
            ORDER BY wbs.item_type_snapshot ASC, i.code ASC
            SQL,
            [$woId]
        )->getResultArray();
    }

    public function lockWorkOrder(int $woId): ?array
    {
        $row = $this->db->query(
            <<<'SQL'
            SELECT wo.*, po.pro_number, po.pro_type, po.item_fg_id, po.qty_target AS pro_qty_target, po.batch_number, po.batch_started_at,
                   i.code AS fg_code, i.name AS fg_name, i.net_weight_grams, i.shelf_life_months
            FROM work_orders wo
            INNER JOIN production_orders po ON po.id = wo.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            WHERE wo.id = ?
            FOR UPDATE OF wo
            SQL,
            [$woId]
        )->getRowArray();

        return $row ?: null;
    }

    public function updateWorkOrder(int $woId, array $data): void
    {
        $this->db->table('work_orders')->where('id', $woId)->update($data);
    }

    public function updateWoSnapshot(int $snapId, array $data): void
    {
        $this->db->table('wo_bom_snapshots')->where('id', $snapId)->update($data);
    }

    public function updatePro(int $proId, array $data): void
    {
        $this->db->table('production_orders')->where('id', $proId)->update($data);
    }

    public function recalculateProHpp(int $proId): void
    {
        $pro = $this->db->query('SELECT qty_target, total_hpp_spbb_lanjutan FROM production_orders WHERE id = ? FOR UPDATE', [$proId])->getRowArray();
        if ($pro === null) {
            return;
        }

        $sums = $this->db->query(
            <<<'SQL'
            SELECT
                COALESCE(SUM(CASE
                    WHEN wbs.item_type_snapshot = 'QC_CONSUMABLE' THEN (wbs.qty_required + wbs.qty_additional) * wbs.standard_cost_snapshot
                    WHEN wbs.item_type_snapshot <> 'JASA' THEN wbs.qty_required * wbs.standard_cost_snapshot
                    ELSE 0 END), 0) AS total_mat,
                COALESCE(SUM(CASE WHEN wbs.item_type_snapshot <> 'JASA' THEN wbs.qty_leftover * wbs.standard_cost_snapshot ELSE 0 END), 0) AS total_leftover,
                COALESCE(SUM(wo_agg.hpp_overhead), 0) AS total_overhead
            FROM (
                SELECT id, hpp_overhead_snapshot AS hpp_overhead
                FROM work_orders
                WHERE pro_id = ?
            ) wo_agg
            LEFT JOIN wo_bom_snapshots wbs ON wbs.work_order_id = wo_agg.id
            SQL,
            [$proId]
        )->getRowArray();

        $totalMat      = bcadd((string) ($sums['total_mat'] ?? '0'), '0', 2);
        $totalLeftover = bcadd((string) ($sums['total_leftover'] ?? '0'), '0', 2);
        $totalSpbbLjt  = bcadd((string) ($pro['total_hpp_spbb_lanjutan'] ?? '0'), '0', 2);

        $ovhRow = $this->db->query(
            'SELECT COALESCE(SUM(hpp_overhead_snapshot), 0) AS total_overhead FROM work_orders WHERE pro_id = ?',
            [$proId]
        )->getRowArray();
        $totalOverhead = bcadd((string) ($ovhRow['total_overhead'] ?? '0'), '0', 2);

        $gross    = bcadd(bcadd($totalMat, $totalOverhead, 2), $totalSpbbLjt, 2);
        $totalHpp = bcsub($gross, $totalLeftover, 2);
        if (bccomp($totalHpp, '0.00', 2) < 0) {
            $totalHpp = '0.00';
        }
        $qtyTarget  = bcadd((string) ($pro['qty_target'] ?? '0'), '0', 4);
        $goodRow    = $this->db->query(
            "SELECT COALESCE(MAX(qty_output), 0) AS qty_output_l3 FROM work_orders WHERE pro_id = ? AND wo_type = 'L3'",
            [$proId]
        )->getRowArray();
        $qtyGood    = bcadd((string) ($goodRow['qty_output_l3'] ?? '0'), '0', 4);
        $basisQty   = bccomp($qtyGood, '0.0000', 4) > 0 ? $qtyGood : $qtyTarget;
        $hppPerUnit = bccomp($basisQty, '0.0000', 4) > 0 ? bcdiv($totalHpp, $basisQty, 2) : '0.00';

        $this->updatePro($proId, [
            'total_hpp_material'           => $totalMat,
            'total_hpp_overhead'           => $totalOverhead,
            'total_hpp_leftover_deduction' => $totalLeftover,
            'total_hpp'                    => $totalHpp,
            'hpp_per_unit'                 => $hppPerUnit,
            'updated_at'                   => \App\Libraries\AppClock::dbNowWib(),
        ]);
    }
}

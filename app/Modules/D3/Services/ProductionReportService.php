<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\HppReportServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

class ProductionReportService implements HppReportServiceInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /** @return array<string, mixed> */
    public function getPeriodSummary(string $startDate, string $endDate, ?int $itemFgId = null): array
    {
        $report = $this->getProductionHppReport([
            'date_from'  => $startDate,
            'date_to'    => $endDate,
            'item_fg_id' => $itemFgId ? (string) $itemFgId : '',
        ]);

        return [
            'start_date' => $startDate,
            'end_date'   => $endDate,
            'item_fg_id' => $itemFgId,
            'summary'    => $report['kpis'],
            'rows'       => $report['pro_rows'],
        ];
    }

    /** @return array<string, mixed> */
    public function getProductionHppReport(array $filters = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (! empty($filters['date_from'])) {
            $where[]  = 'po.created_at::date >= ?';
            $params[] = trim((string) $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $where[]  = 'po.created_at::date <= ?';
            $params[] = trim((string) $filters['date_to']);
        }
        if (! empty($filters['item_fg_id'])) {
            $where[]  = 'po.item_fg_id = ?';
            $params[] = (int) $filters['item_fg_id'];
        }
        if (! empty($filters['pro_type'])) {
            $where[]  = 'po.pro_type = ?';
            $params[] = trim((string) $filters['pro_type']);
        }
        if (! empty($filters['q'])) {
            $like     = '%' . trim((string) $filters['q']) . '%';
            $where[]  = '(po.pro_number ILIKE ? OR i.code ILIKE ? OR i.name ILIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $rows     = $this->db->query(
            <<<SQL
            SELECT po.id, po.pro_number, po.pro_type, po.qty_target, po.status,
                   po.total_hpp_material, po.total_hpp_overhead,
                   po.total_hpp_spbb_lanjutan, po.total_hpp_leftover_deduction,
                   po.total_hpp, po.hpp_per_unit, po.created_at,
                   i.code AS item_code, i.name AS item_name,
                   COALESCE(pr.qty_produced, 0) AS qty_produced,
                   COALESCE(pr.total_hpp_snapshot, po.total_hpp) AS effective_total_hpp,
                   COALESCE(pr.hpp_per_unit_snapshot, po.hpp_per_unit) AS effective_hpp_per_unit,
                   pr.status AS result_status,
                   COUNT(wo.id) AS wo_total,
                   COALESCE(SUM(CASE WHEN wo.status = 'Completed' AND wo.qc_status = 'LULUS' THEN 1 ELSE 0 END), 0) AS wo_lulus
            FROM production_orders po
            INNER JOIN items i ON i.id = po.item_fg_id
            LEFT JOIN pro_results pr ON pr.pro_id = po.id
            LEFT JOIN work_orders wo ON wo.pro_id = po.id
            WHERE {$whereSql}
            GROUP BY po.id, i.code, i.name, pr.qty_produced, pr.total_hpp_snapshot, pr.hpp_per_unit_snapshot, pr.status
            ORDER BY po.created_at DESC, po.id DESC
            SQL,
            $params
        )->getResultArray();

        $totalMat      = '0.00';
        $totalOvh      = '0.00';
        $totalSpbbLjt  = '0.00';
        $totalLeftover = '0.00';
        $totalHpp      = '0.00';
        $totalOutput   = '0.0000';

        foreach ($rows as $r) {
            $totalMat      = bcadd($totalMat, PpicMasterService::decimal($r['total_hpp_material'] ?? '0', 2), 2);
            $totalOvh      = bcadd($totalOvh, PpicMasterService::decimal($r['total_hpp_overhead'] ?? '0', 2), 2);
            $totalSpbbLjt  = bcadd($totalSpbbLjt, PpicMasterService::decimal($r['total_hpp_spbb_lanjutan'] ?? '0', 2), 2);
            $totalLeftover = bcadd($totalLeftover, PpicMasterService::decimal($r['total_hpp_leftover_deduction'] ?? '0', 2), 2);
            $totalHpp      = bcadd($totalHpp, PpicMasterService::decimal($r['effective_total_hpp'] ?? '0', 2), 2);
            $qtyBasis      = bccomp((string) ($r['qty_produced'] ?? '0'), '0', 4) > 0
                ? (string) $r['qty_produced']
                : (string) ($r['qty_target'] ?? '0');
            $totalOutput = bcadd($totalOutput, PpicMasterService::decimal($qtyBasis, 4), 4);
        }

        $avgHpp = bccomp($totalOutput, '0.0000', 4) > 0 ? bcdiv($totalHpp, $totalOutput, 2) : '0.00';
        $fgItems = $this->db->query("SELECT id, code, name FROM items WHERE item_type = 'FG' ORDER BY code ASC")->getResultArray();

        return [
            'kpis' => [
                'total_pro'                => count($rows),
                'total_material'           => $totalMat,
                'total_overhead'           => $totalOvh,
                'total_spbb_lanjutan'      => $totalSpbbLjt,
                'total_leftover_deduction' => $totalLeftover,
                'total_hpp'                => $totalHpp,
                'total_output'             => $totalOutput,
                'avg_hpp_per_unit'         => $avgHpp,
            ],
            'pro_rows' => $rows,
            'fg_items' => $fgItems,
        ];
    }

    /** @return array<string, mixed> */
    public function getMaterialUsageReport(array $filters = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (! empty($filters['date_from'])) {
            $where[]  = 'po.created_at::date >= ?';
            $params[] = trim((string) $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $where[]  = 'po.created_at::date <= ?';
            $params[] = trim((string) $filters['date_to']);
        }
        if (! empty($filters['wo_type'])) {
            $where[]  = 'wo.wo_type = ?';
            $params[] = trim((string) $filters['wo_type']);
        }
        if (! empty($filters['item_type'])) {
            $where[]  = 'wbs.item_type_snapshot = ?';
            $params[] = trim((string) $filters['item_type']);
        }
        if (! empty($filters['q'])) {
            $like     = '%' . trim((string) $filters['q']) . '%';
            $where[]  = '(wo.wo_number ILIKE ? OR po.pro_number ILIKE ? OR i.code ILIKE ? OR i.name ILIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $rows     = $this->db->query(
            <<<SQL
            SELECT wbs.*, wo.wo_number, wo.wo_type, wo.level_name,
                   COALESCE(wo.completed_at, wo.started_at, po.created_at) AS wo_date,
                   po.pro_number, po.created_at AS pro_date,
                   fg.code AS fg_code, fg.name AS fg_name,
                   i.code AS item_code, i.name AS item_name, u.code AS unit_code
            FROM wo_bom_snapshots wbs
            INNER JOIN work_orders wo ON wo.id = wbs.work_order_id
            INNER JOIN production_orders po ON po.id = wo.pro_id
            INNER JOIN items fg ON fg.id = po.item_fg_id
            INNER JOIN items i ON i.id = wbs.item_id
            INNER JOIN units u ON u.id = i.unit_id
            WHERE {$whereSql}
            ORDER BY po.created_at DESC, wo.id ASC, wbs.item_type_snapshot ASC, i.code ASC
            SQL,
            $params
        )->getResultArray();

        $totalRmCost   = '0.00';
        $totalJasaCost = '0.00';
        $totalWhProd   = '0.0000';
        $totalLeftover = '0.0000';

        foreach ($rows as $r) {
            $sub = PpicMasterService::decimal($r['subtotal_cost'] ?? '0', 2);
            if (($r['item_type_snapshot'] ?? '') === 'JASA') {
                $totalJasaCost = bcadd($totalJasaCost, $sub, 2);
            } else {
                $totalRmCost   = bcadd($totalRmCost, $sub, 2);
                $totalWhProd   = bcadd($totalWhProd, PpicMasterService::decimal($r['qty_from_wh_prod'] ?? '0', 4), 4);
                $totalLeftover = bcadd($totalLeftover, PpicMasterService::decimal($r['qty_leftover'] ?? '0', 4), 4);
            }
        }

        return [
            'kpis' => [
                'total_rows'      => count($rows),
                'total_rm_cost'   => $totalRmCost,
                'total_jasa_cost' => $totalJasaCost,
                'total_wh_prod'   => $totalWhProd,
                'total_leftover'  => $totalLeftover,
            ],
            'rows' => $rows,
        ];
    }
}

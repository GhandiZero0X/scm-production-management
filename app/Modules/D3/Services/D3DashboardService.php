<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D1\SalesOrderQueryServiceInterface;
use App\Contracts\D2\SpbbQueryServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use Throwable;

/**
 * Aggregator service for PPIC Manager and Production Staff dashboards (Domain D3).
 */
class D3DashboardService
{
    private BaseConnection $db;
    private ?StockBalanceQueryServiceInterface $stockBalanceQuery;
    private ?SpbbQueryServiceInterface $spbbQuery;
    private ?SalesOrderQueryServiceInterface $salesOrderQuery;

    public function __construct(
        ?BaseConnection $db = null,
        ?StockBalanceQueryServiceInterface $stockBalanceQuery = null,
        ?SpbbQueryServiceInterface $spbbQuery = null,
        ?SalesOrderQueryServiceInterface $salesOrderQuery = null
    ) {
        $this->db                = $db ?? Database::connect();
        $this->stockBalanceQuery = $stockBalanceQuery;
        $this->spbbQuery         = $spbbQuery;
        $this->salesOrderQuery   = $salesOrderQuery;
    }

    /** @return array<string, mixed> */
    public function getPpicDashboardData(): array
    {
        $bomSummary    = $this->loadBomSummary();
        $proCounts     = $this->loadProSummary();
        $woCounts      = $this->loadWoStatusCounts();
        $avgHpp        = $this->loadAverageHpp();
        $activePros    = $this->loadActivePros(15);
        $recentBoms    = $this->loadRecentBoms(6);
        $nearExpiry    = $this->loadWhProdNearExpiry(5);
        $openSos       = $this->loadOpenSalesOrders(5);
        $spbbLanjutan  = $this->loadRecentSpbbLanjutan(5);
        $pendingWos    = $this->loadPendingMaterialWos(5);

        $alerts = $this->buildPpicAlerts($pendingWos, $spbbLanjutan, $nearExpiry, $openSos);
        $ppicNotifCount = (int) ($woCounts['pending_material'] ?? 0) + count($spbbLanjutan);

        return [
            'kpis' => [
                'bom_active_count'     => $bomSummary['active_count'],
                'std_cost_active'      => $bomSummary['std_cost_active'],
                'pro_active_count'     => $proCounts['in_progress'],
                'pro_total_count'      => $proCounts['total'],
                'pro_type_breakdown'   => $proCounts['types'],
                'wo_pending_material'  => $woCounts['pending_material'],
                'wo_rework'            => $woCounts['rework'],
                'avg_hpp_per_unit'     => $avgHpp,
            ],
            'qc_summary'     => $woCounts['qc'],
            'alerts'         => $alerts,
            'recent_boms'    => $recentBoms,
            'active_pros'    => $activePros,
            'spbb_lanjutan'  => $spbbLanjutan,
            'badges'         => [
                'wo_rework'          => $woCounts['rework'],
                'near_expiry'        => count($nearExpiry),
                'ppic_notifications' => $ppicNotifCount,
            ],
            'notif_count'    => $ppicNotifCount,
        ];
    }

    /** @return array<string, mixed> */
    public function getProductionDashboardData(): array
    {
        $bomSummary   = $this->loadBomSummary();
        $proCounts    = $this->loadProSummary();
        $woCounts     = $this->loadWoStatusCounts();
        $readyResult  = $this->loadReadyForProResultCount();
        $activePros   = $this->loadActivePros(15);
        $achievements = $this->loadProductionAchievements(5);
        $nearExpiry   = $this->loadWhProdNearExpiry(5);
        $spbbLanjutan = $this->loadRecentSpbbLanjutan(8);
        $priorityWos  = $this->loadPriorityWorkOrders(8);

        $notifCount = (int) ($woCounts['rework'] ?? 0) + (int) ($woCounts['pending_material'] ?? 0);

        return [
            'kpis' => [
                'bom_active_count'    => $bomSummary['active_count'],
                'pro_active_count'    => $proCounts['in_progress'],
                'pro_draft_count'     => $proCounts['draft'],
                'wo_in_progress'      => $woCounts['in_progress'],
                'wo_rework'           => $woCounts['rework'],
                'wo_pending_material' => $woCounts['pending_material'],
                'ready_pro_result'    => $readyResult,
            ],
            'qc_summary'    => $woCounts['qc'],
            'priority_wos'  => $priorityWos,
            'achievements'  => $achievements,
            'active_pros'   => $activePros,
            'near_expiry'   => $nearExpiry,
            'spbb_lanjutan' => $spbbLanjutan,
            'badges'        => [
                'wo_rework'     => $woCounts['rework'],
                'near_expiry'   => count($nearExpiry),
                'spbb_lanjutan' => count($spbbLanjutan),
            ],
            'notif_count'   => $notifCount,
        ];
    }

    /** @return array{active_count: int, std_cost_active: int} */
    private function loadBomSummary(): array
    {
        $bomRow = $this->db->query('SELECT COUNT(*) AS total FROM bom_headers WHERE is_active = TRUE')->getRowArray();
        $stdRow = $this->db->query('SELECT COUNT(*) AS total FROM item_standard_costs WHERE is_active = TRUE')->getRowArray();

        return [
            'active_count'    => (int) ($bomRow['total'] ?? 0),
            'std_cost_active' => (int) ($stdRow['total'] ?? 0),
        ];
    }

    /** @return array{total: int, draft: int, in_progress: int, completed: int, types: array<string, int>} */
    private function loadProSummary(): array
    {
        $rows = $this->db->query('SELECT status, pro_type, COUNT(*) AS cnt FROM production_orders GROUP BY status, pro_type')->getResultArray();
        $total = 0;
        $draft = 0;
        $inProg = 0;
        $done = 0;
        $types = ['TUNGGAL' => 0, 'KONSOLIDASI' => 0, 'TAMBAHAN' => 0];

        foreach ($rows as $r) {
            $cnt = (int) ($r['cnt'] ?? 0);
            $total += $cnt;
            $status = (string) ($r['status'] ?? '');
            if ($status === 'Draft') {
                $draft += $cnt;
            } elseif ($status === 'In Progress') {
                $inProg += $cnt;
            } elseif ($status === 'Completed') {
                $done += $cnt;
            }
            $type = strtoupper((string) ($r['pro_type'] ?? ''));
            if (isset($types[$type])) {
                $types[$type] += $cnt;
            }
        }

        return [
            'total'       => $total,
            'draft'       => $draft,
            'in_progress' => $inProg,
            'completed'   => $done,
            'types'       => $types,
        ];
    }

    /** @return array<string, mixed> */
    private function loadWoStatusCounts(): array
    {
        $rows = $this->db->query('SELECT status, qc_status, COUNT(*) AS cnt FROM work_orders GROUP BY status, qc_status')->getResultArray();

        $pendingMaterial = 0;
        $inProgress      = 0;
        $rework          = 0;
        $qc              = ['PENDING' => 0, 'LULUS' => 0, 'TIDAK_LULUS' => 0];

        foreach ($rows as $r) {
            $cnt      = (int) ($r['cnt'] ?? 0);
            $status   = (string) ($r['status'] ?? '');
            $qcStatus = (string) ($r['qc_status'] ?? 'PENDING');

            if ($status === 'Pending Material') {
                $pendingMaterial += $cnt;
            } elseif ($status === 'In Progress' || $status === 'Released') {
                $inProgress += $cnt;
            } elseif ($status === 'Rework') {
                $rework += $cnt;
            }

            if (isset($qc[$qcStatus])) {
                $qc[$qcStatus] += $cnt;
            }
        }

        return [
            'pending_material' => $pendingMaterial,
            'in_progress'      => $inProgress,
            'rework'           => $rework,
            'qc'               => $qc,
        ];
    }

    private function loadAverageHpp(): string
    {
        $row = $this->db->query(
            'SELECT COALESCE(AVG(hpp_per_unit_snapshot), 0) AS avg_hpp FROM pro_results'
        )->getRowArray();

        $avg = (string) ($row['avg_hpp'] ?? '0');
        if (bccomp($avg, '0', 2) === 0) {
            $fallback = $this->db->query(
                'SELECT COALESCE(AVG(hpp_per_unit), 0) AS avg_hpp FROM production_orders WHERE hpp_per_unit > 0'
            )->getRowArray();
            $avg = (string) ($fallback['avg_hpp'] ?? '0');
        }

        return bcadd($avg, '0', 2);
    }

    private function loadReadyForProResultCount(): int
    {
        $row = $this->db->query(
            "SELECT COUNT(*) AS total
             FROM production_orders po
             WHERE NOT EXISTS (SELECT 1 FROM pro_results pr WHERE pr.pro_id = po.id)
               AND EXISTS (SELECT 1 FROM work_orders wo WHERE wo.pro_id = po.id)
               AND NOT EXISTS (
                   SELECT 1 FROM work_orders wo
                   WHERE wo.pro_id = po.id
                     AND (wo.status <> 'Completed' OR wo.qc_status <> 'LULUS')
               )"
        )->getRowArray();

        return (int) ($row['total'] ?? 0);
    }

    /** @return list<array<string, mixed>> */
    private function loadRecentBoms(int $limit): array
    {
        return $this->db->query(
            "SELECT bh.id, bh.version, bh.is_active, bh.updated_at,
                    i.code AS item_code, i.name AS item_name
             FROM bom_headers bh
             JOIN items i ON i.id = bh.item_fg_id
             ORDER BY bh.is_active DESC, bh.updated_at DESC
             LIMIT " . max(1, $limit)
        )->getResultArray();
    }

    /** @return list<array<string, mixed>> */
    private function loadActivePros(int $limit): array
    {
        return $this->db->query(
            "SELECT po.id, po.pro_number, po.pro_type, po.qty_target, po.status, po.hpp_per_unit, po.total_hpp,
                    i.code AS item_code, i.name AS item_name,
                    COALESCE(SUM(CASE WHEN wo.status = 'Completed' AND wo.qc_status = 'LULUS' THEN 1 ELSE 0 END), 0) AS wo_passed_count,
                    COUNT(wo.id) AS wo_total_count,
                    COALESCE(MAX(CASE WHEN wo.status = 'Rework' THEN 1 ELSE 0 END), 0) AS has_rework,
                    COALESCE(MAX(CASE WHEN wo.status = 'Pending Material' THEN 1 ELSE 0 END), 0) AS has_pending_material
             FROM production_orders po
             JOIN items i ON i.id = po.item_fg_id
             LEFT JOIN work_orders wo ON wo.pro_id = po.id
             GROUP BY po.id, po.pro_number, po.pro_type, po.qty_target, po.status, po.hpp_per_unit, po.total_hpp, i.code, i.name
             ORDER BY po.created_at DESC, po.id DESC
             LIMIT " . max(1, $limit)
        )->getResultArray();
    }

    /** @return list<array<string, mixed>> */
    private function loadPriorityWorkOrders(int $limit): array
    {
        return $this->db->query(
            "SELECT wo.id, wo.wo_number, wo.wo_type, wo.level_name, wo.status, wo.qc_status, wo.qty_target, wo.qty_output,
                    po.pro_number, i.code AS item_code, i.name AS item_name
             FROM work_orders wo
             JOIN production_orders po ON po.id = wo.pro_id
             JOIN items i ON i.id = po.item_fg_id
             WHERE wo.status IN ('Rework', 'Pending Material', 'In Progress', 'Released', 'Draft')
             ORDER BY CASE wo.status
                 WHEN 'Rework' THEN 1
                 WHEN 'Pending Material' THEN 2
                 WHEN 'In Progress' THEN 3
                 WHEN 'Released' THEN 4
                 ELSE 5
             END, wo.id DESC
             LIMIT " . max(1, $limit)
        )->getResultArray();
    }

    /** @return list<array<string, mixed>> */
    private function loadPendingMaterialWos(int $limit): array
    {
        return $this->db->query(
            "SELECT wo.id, wo.wo_number, wo.level_name, wo.qty_target, po.pro_number, i.name AS item_name
             FROM work_orders wo
             JOIN production_orders po ON po.id = wo.pro_id
             JOIN items i ON i.id = po.item_fg_id
             WHERE wo.status = 'Pending Material'
             ORDER BY wo.id DESC
             LIMIT " . max(1, $limit)
        )->getResultArray();
    }

    /** @return list<array<string, mixed>> */
    private function loadProductionAchievements(int $limit): array
    {
        return $this->db->query(
            "SELECT i.code AS item_code, i.name AS item_name,
                    COALESCE(SUM(po.qty_target), 0) AS total_target,
                    COALESCE(SUM(pr.qty_produced), 0) AS total_produced,
                    COALESCE(AVG(NULLIF(pr.hpp_per_unit_snapshot, 0)), COALESCE(AVG(NULLIF(po.hpp_per_unit, 0)), 0)) AS avg_hpp
             FROM production_orders po
             JOIN items i ON i.id = po.item_fg_id
             LEFT JOIN pro_results pr ON pr.pro_id = po.id
             GROUP BY i.id, i.code, i.name
             ORDER BY total_target DESC
             LIMIT " . max(1, $limit)
        )->getResultArray();
    }

    /** @return list<array<string, mixed>> */
    private function loadWhProdNearExpiry(int $limit): array
    {
        try {
            $svc = $this->stockBalanceQuery ?? Services::stockBalanceQuery();
            $res = $svc->getAvailableBalances([
                'warehouse_code' => 'WH-PROD',
                'age_status'     => 'NEAR_EXPIRY',
                'per_page'       => $limit,
            ]);
            $rows = $res['details'] ?? $res['data'] ?? $res['rows'] ?? [];

            return is_array($rows) ? array_slice($rows, 0, $limit) : [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array<string, mixed>> */
    private function loadRecentSpbbLanjutan(int $limit): array
    {
        try {
            $svc = $this->spbbQuery ?? Services::spbbQuery();
            $res = $svc->listByWorkOrder([
                'spbb_type' => 'LANJUTAN',
                'per_page'  => $limit,
            ]);
            $rows = $res['documents'] ?? $res['data'] ?? $res['rows'] ?? [];

            return is_array($rows) ? array_slice($rows, 0, $limit) : [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array<string, mixed>> */
    private function loadOpenSalesOrders(int $limit): array
    {
        try {
            $svc = $this->salesOrderQuery ?? Services::salesOrderQuery();
            $res = $svc->getOpenOrders(['status' => 'Approved', 'per_page' => $limit]);
            $rows = $res['orders'] ?? $res['data'] ?? $res['rows'] ?? [];

            return is_array($rows) ? array_slice($rows, 0, $limit) : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param list<array<string, mixed>> $pendingWos
     * @param list<array<string, mixed>> $spbbLanjutan
     * @param list<array<string, mixed>> $nearExpiry
     * @param list<array<string, mixed>> $openSos
     * @return list<array<string, string>>
     */
    private function buildPpicAlerts(array $pendingWos, array $spbbLanjutan, array $nearExpiry, array $openSos): array
    {
        $alerts = [];
        foreach ($pendingWos as $wo) {
            $alerts[] = [
                'tone'  => 'danger',
                'title' => ($wo['wo_number'] ?? '-') . ' Tertahan (Pending Material)',
                'desc'  => 'PRO ' . ($wo['pro_number'] ?? '-') . ' - ' . ($wo['item_name'] ?? '') . ' (' . ($wo['level_name'] ?? '') . ').',
                'tag'   => 'Pending Material',
            ];
        }
        foreach ($spbbLanjutan as $spbb) {
            $alerts[] = [
                'tone'  => 'warning',
                'title' => 'Notifikasi SPBB Lanjutan: ' . ($spbb['spbb_number'] ?? $spbb['doc_number'] ?? 'Pengajuan Baru'),
                'desc'  => 'Pengecualian bahan cadangan habis (' . ($spbb['status'] ?? 'Requested') . ').',
                'tag'   => 'SPBB Lanjutan',
            ];
        }
        foreach ($nearExpiry as $batch) {
            $alerts[] = [
                'tone'  => 'amber',
                'title' => 'Sisa Bahan WH-PROD Near-Expiry: ' . ($batch['item_name'] ?? $batch['item_code'] ?? '-'),
                'desc'  => 'Batch ' . ($batch['batch_number'] ?? '-') . ' - Exp ' . ($batch['expired_date'] ?? '-') . '.',
                'tag'   => 'FEFO Prioritas',
            ];
        }
        foreach ($openSos as $so) {
            $alerts[] = [
                'tone'  => 'info',
                'title' => 'SO Approved Menunggu PRO: ' . ($so['so_number'] ?? '-'),
                'desc'  => ($so['customer_name'] ?? 'Customer') . ' - siap dijadwalkan Production Staff.',
                'tag'   => 'SO Approved',
            ];
        }

        return $alerts;
    }
}

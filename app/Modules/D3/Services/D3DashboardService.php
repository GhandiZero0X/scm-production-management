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

    public static function normalizePeriod(string $period): string
    {
        return in_array($period, ['week', 'month', 'year', 'last14'], true) ? $period : 'month';
    }

    public static function normalizeSoLimit(mixed $limit): int
    {
        $limit = (int) $limit;

        return in_array($limit, [5, 10, 20, 50], true) ? $limit : 5;
    }

    /** @return array{key: string, label: string, start: string, end: string, bucket: string, range_label: string} */
    private function periodRange(string $period): array
    {
        $tz = new \DateTimeZone('Asia/Jakarta');
        $today = new \DateTimeImmutable('today', $tz);
        if ($period === 'week') {
            $start = $today->modify('monday this week');
            $end = $start->modify('+7 days');
            $label = lang('Production.dashboard.period_week');
            $bucket = 'day';
        } elseif ($period === 'year') {
            $start = $today->setDate((int) $today->format('Y'), 1, 1);
            $end = $start->modify('+1 year');
            $label = lang('Production.dashboard.period_year');
            $bucket = 'month';
        } elseif ($period === 'last14') {
            $start = $today->modify('-13 days');
            $end = $today->modify('+1 day');
            $label = lang('Production.dashboard.period_14d');
            $bucket = 'day';
        } else {
            $period = 'month';
            $start = $today->setDate((int) $today->format('Y'), (int) $today->format('m'), 1);
            $end = $start->modify('+1 month');
            $label = lang('Production.dashboard.period_month');
            $bucket = 'day';
        }

        return [
            'key' => $period,
            'label' => $label,
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
            'bucket' => $bucket,
            'range_label' => $start->format('d/m/Y') . ' ' . lang('Production.dashboard.range_to') . ' ' . $end->modify('-1 day')->format('d/m/Y'),
        ];
    }

    /** @return array<string, mixed> */
    public function getPpicDashboardData(string $period = 'month', mixed $soLimit = 5): array
    {
        $period = self::normalizePeriod($period);
        $soLimit = self::normalizeSoLimit($soLimit);
        $bomSummary    = $this->loadBomSummary();
        $proCounts     = $this->loadProSummary();
        $woCounts      = $this->loadWoStatusCounts();
        $avgHpp        = $this->loadAverageHpp();
        $activePros    = $this->loadActivePros(15);
        $recentBoms    = $this->loadRecentBoms(6);
        $nearExpiry    = $this->loadWhProdNearExpiry(5);
        $openSos       = $this->loadOpenSalesOrders($soLimit);
        $spbbAll       = $this->loadPendingSpbbLanjutan();
        $spbbLanjutan  = array_slice($spbbAll, 0, 5);
        $pendingWos    = $this->loadPendingMaterialWos(5);

        $alerts = $this->buildPpicAlerts($pendingWos, $spbbLanjutan, $nearExpiry['rows'], []);
        // Notifikasi dihitung dari total sebenarnya, bukan potongan tampilan 5.
        $ppicNotifCount = (int) ($woCounts['pending_material'] ?? 0) + count($spbbAll) + (int) $nearExpiry['total'];

        return [
            'kpis' => [
                'bom_active_count'     => $bomSummary['active_count'],
                'bom_belum_default_count' => $bomSummary['belum_default_count'],
                'std_cost_active'      => $bomSummary['std_cost_active'],
                'pro_active_count'     => $proCounts['in_progress'],
                'pro_total_count'      => $proCounts['total'],
                'pro_type_breakdown'   => $proCounts['types'],
                'wo_pending_material'  => $woCounts['pending_material'],
                'wo_rework'            => $woCounts['rework'],
                'avg_hpp_per_unit'     => $avgHpp,
            ],
            'qc_summary'     => $woCounts['qc'],
            'charts'         => $this->loadPpicCharts($period),
            'open_sales_orders' => $openSos,
            'so_limit'       => $soLimit,
            'period'         => $period,
            'alerts'         => $alerts,
            'recent_boms'    => $recentBoms,
            'active_pros'    => $activePros,
            'spbb_lanjutan'  => $spbbLanjutan,
            'spbb_lanjutan_total' => count($spbbAll),
            'near_expiry'    => $nearExpiry['rows'],
            'near_expiry_total' => $nearExpiry['total'],
            'badges'         => [
                'wo_rework'          => $woCounts['rework'],
                'near_expiry'        => $nearExpiry['total'],
                'ppic_notifications' => $ppicNotifCount,
            ],
            'notif_count'    => $ppicNotifCount,
        ];
    }

    /** @return array<string, mixed> */
    public function getProductionDashboardData(string $period = 'month', mixed $soLimit = 5): array
    {
        $period = self::normalizePeriod($period);
        $soLimit = self::normalizeSoLimit($soLimit);
        $bomSummary   = $this->loadBomSummary();
        $proCounts    = $this->loadProSummary();
        $woCounts     = $this->loadWoStatusCounts();
        $readyResult  = $this->loadReadyForProResultCount();
        $activePros   = $this->loadActivePros(15, false);
        $achievements = $this->loadProductionAchievements(5, $period);
        $nearExpiry   = $this->loadWhProdNearExpiry(5);
        $spbbAll      = $this->loadPendingSpbbLanjutan();
        $spbbLanjutan = array_slice($spbbAll, 0, 8);
        $priorityWos  = $this->loadPriorityWorkOrders(8);
        $openSos      = $this->loadOpenSalesOrders($soLimit);
        $yieldSummary = $this->loadYieldSummary($period);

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
            'yield_summary' => $yieldSummary,
            'charts'        => $this->loadProductionCharts($woCounts, $readyResult, count($spbbAll), $period),
            'priority_wos'  => $priorityWos,
            'open_sales_orders' => $openSos,
            'so_limit'      => $soLimit,
            'period'        => $period,
            'achievements'  => $achievements,
            'active_pros'   => $activePros,
            'near_expiry'   => $nearExpiry['rows'],
            'near_expiry_total' => $nearExpiry['total'],
            'spbb_lanjutan' => $spbbLanjutan,
            'spbb_lanjutan_total' => count($spbbAll),
            'badges'        => [
                'wo_rework'     => $woCounts['rework'],
                'near_expiry'   => $nearExpiry['total'],
                'spbb_lanjutan' => count($spbbAll),
            ],
            'notif_count'   => $notifCount,
        ];
    }

    /** @return array{active_count: int, belum_default_count: int, std_cost_active: int} */
    private function loadBomSummary(): array
    {
        $bomRow = $this->db->query('SELECT COUNT(*) AS total FROM bom_headers WHERE is_active = TRUE')->getRowArray();
        $stdRow = $this->db->query('SELECT COUNT(*) AS total FROM item_standard_costs WHERE is_active = TRUE')->getRowArray();
        $belumDefault = 0;
        try {
            $waitRow = $this->db->query(
                "SELECT COUNT(*) AS total
                 FROM bom_headers bh
                 JOIN items i ON i.id = bh.item_fg_id
                 WHERE bh.status = 'BELUM_DEFAULT' AND i.is_active = TRUE"
            )->getRowArray();
            $belumDefault = (int) ($waitRow['total'] ?? 0);
        } catch (Throwable) {
            $belumDefault = 0;
        }

        return [
            'active_count'     => (int) ($bomRow['total'] ?? 0),
            'belum_default_count' => $belumDefault,
            'std_cost_active'  => (int) ($stdRow['total'] ?? 0),
        ];
    }

    /** @return array{qty_good: float, qty_reject: float, qty_rework: float, yield_pct: float} */
    private function loadYieldSummary(string $period = 'month'): array
    {
        $range = $this->periodRange($period);
        try {
            $row = $this->db->query(
                "SELECT COALESCE(SUM(pr.qty_good), 0) AS qty_good,
                        COALESCE(SUM(pr.qty_reject), 0) AS qty_reject,
                        COALESCE(SUM(pr.qty_rework), 0) AS qty_rework,
                        COALESCE(SUM(po.qty_target), 0) AS qty_target
                 FROM pro_results pr
                 INNER JOIN production_orders po ON po.id = pr.pro_id
                 WHERE (pr.created_at AT TIME ZONE 'Asia/Jakarta')::date >= DATE '{$range['start']}'
                   AND (pr.created_at AT TIME ZONE 'Asia/Jakarta')::date < DATE '{$range['end']}'"
            )->getRowArray();
            $good   = (float) ($row['qty_good'] ?? 0);
            $reject = (float) ($row['qty_reject'] ?? 0);
            $rework = (float) ($row['qty_rework'] ?? 0);
            $target = (float) ($row['qty_target'] ?? 0);
            $pct    = $target > 0 ? round(($good / $target) * 100, 1) : 0.0;

            return [
                'qty_good'   => $good,
                'qty_reject' => $reject,
                'qty_rework' => $rework,
                'qty_target' => $target,
                'yield_pct'  => $pct,
            ];
        } catch (Throwable) {
            return [
                'qty_good'   => 0.0,
                'qty_reject' => 0.0,
                'qty_rework' => 0.0,
                'qty_target' => 0.0,
                'yield_pct'  => 0.0,
            ];
        }
    }

    /** @return array{total: int, draft: int, in_progress: int, completed: int, types: array<string, int>} */
    private function loadProSummary(): array
    {
        $rows = $this->db->query('SELECT status, pro_type, COUNT(*) AS cnt FROM production_orders GROUP BY status, pro_type')->getResultArray();
        $total = 0;
        $draft = 0;
        $inProg = 0;
        $done = 0;
        // Nilai enum DB adalah TAMBAHAN_RETUR; TAMBAHAN dipertahankan
        // sebagai alias baca untuk tampilan lama.
        $types = ['TUNGGAL' => 0, 'KONSOLIDASI' => 0, 'TAMBAHAN_RETUR' => 0, 'TAMBAHAN' => 0];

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
            if ($type === 'TAMBAHAN') {
                $type = 'TAMBAHAN_RETUR';
            }
            if (isset($types[$type])) {
                $types[$type] += $cnt;
                if ($type === 'TAMBAHAN_RETUR') {
                    $types['TAMBAHAN'] += $cnt;
                }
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
        $rows = $this->db->query(
            "SELECT status, qc_status, wo_type, COUNT(*) AS cnt
             FROM work_orders
             GROUP BY status, qc_status, wo_type"
        )->getResultArray();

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

            // Menunggu QC: WO L1-L3 yang Completed dan belum diputuskan QC.
            if ($qcStatus === 'PENDING') {
                if ($status === 'Completed') {
                    $qc['PENDING'] += $cnt;
                }
            } elseif (isset($qc[$qcStatus])) {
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

    /** @return array<string, mixed> */
    private function loadPpicCharts(string $period): array
    {
        return [
            'period'           => $this->periodRange($period),
            'production_trend' => $this->loadProductionTrend($period),
            'hpp_by_product'   => $this->loadHppByProductChart($period),
            'bom_status'       => $this->loadBomStatusChart(),
            'cost_composition' => $this->loadCostCompositionChart($period),
            'top_overused'     => $this->loadTopOverusedMaterialsChart($period),
        ];
    }

    /**
     * @param array<string, mixed> $woCounts
     * @return array<string, mixed>
     */
    private function loadProductionCharts(array $woCounts, int $readyResult, int $spbbLanjutanTotal, string $period): array
    {
        $qc = is_array($woCounts['qc'] ?? null) ? $woCounts['qc'] : [];

        return [
            'period' => $this->periodRange($period),
            'production_trend' => $this->loadProductionTrend($period),
            'wo_queue' => $this->loadWoStageStatusChart(),
            'obstacles' => [
                ['key' => 'pending_material', 'label' => lang('Production.wo.status_pending_mat'), 'value' => (int) ($woCounts['pending_material'] ?? 0), 'unit' => 'WO', 'tone' => 'amber', 'url' => 'production/work-orders?status=' . rawurlencode('Pending Material')],
                ['key' => 'rework', 'label' => lang('Production.wo.status_rework'), 'value' => (int) ($woCounts['rework'] ?? 0), 'unit' => 'WO', 'tone' => 'red', 'url' => 'production/work-orders?status=Rework'],
                ['key' => 'qc_pending', 'label' => lang('Production.wo.qc_waiting'), 'value' => (int) ($qc['PENDING'] ?? 0), 'unit' => 'WO', 'tone' => 'gold', 'url' => 'production/work-orders?qc_status=PENDING'],
                ['key' => 'spbb_lanjutan', 'label' => lang('Production.spbb_requests.index_title'), 'value' => $spbbLanjutanTotal, 'unit' => lang('Production.dashboard.obs_unit_docs'), 'tone' => 'blue', 'url' => 'production/spbb-requests'],
                ['key' => 'pro_result_pending_qc', 'label' => lang('Production.dashboard.obs_pro_res_qc'), 'value' => $this->loadProResultPendingQcCount(), 'unit' => 'PRO Result', 'tone' => 'purple', 'url' => 'production/results?status=' . rawurlencode('Pending QC')],
                ['key' => 'ready_pro_result', 'label' => lang('Production.dashboard.obs_ready_pro_res'), 'value' => $readyResult, 'unit' => 'PRO', 'tone' => 'green', 'url' => 'production/results/create'],
            ],
        ];
    }

    /** @return array{rows: list<array<string, string>>, max: string, total_target: string, total_result: string} */
    private function loadProductionTrend(string $period): array
    {
        $range = $this->periodRange($period);
        $interval = $range['bucket'] === 'month' ? "INTERVAL '1 month'" : "INTERVAL '1 day'";
        $rows = $this->db->query(
            "/*d3-chart-trend*/ WITH buckets AS (
                 SELECT generate_series(DATE '{$range['start']}', DATE '{$range['end']}' - {$interval}, {$interval})::date AS bucket_start
             )
             SELECT buckets.bucket_start::text AS day,
                    COALESCE(SUM(po.qty_target), 0)::text AS target_pcs,
                    COALESCE((SELECT SUM(pr.qty_produced) FROM pro_results pr
                              WHERE (pr.created_at AT TIME ZONE 'Asia/Jakarta')::date >= buckets.bucket_start
                                AND (pr.created_at AT TIME ZONE 'Asia/Jakarta')::date < buckets.bucket_start + {$interval}), 0)::text AS result_pcs
             FROM buckets
             LEFT JOIN production_orders po
                    ON (po.created_at AT TIME ZONE 'Asia/Jakarta')::date >= buckets.bucket_start
                   AND (po.created_at AT TIME ZONE 'Asia/Jakarta')::date < buckets.bucket_start + {$interval}
             GROUP BY buckets.bucket_start
             ORDER BY buckets.bucket_start"
        )->getResultArray();

        $monthLabels = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $normalized = [];
        $max = '0.0000';
        $totalTarget = '0.0000';
        $totalResult = '0.0000';
        foreach ($rows as $row) {
            $target = bcadd((string) ($row['target_pcs'] ?? '0'), '0', 4);
            $result = bcadd((string) ($row['result_pcs'] ?? '0'), '0', 4);
            $day = (string) ($row['day'] ?? '');
            $label = '-';
            if ($day !== '') {
                $label = $range['bucket'] === 'month'
                    ? ($monthLabels[(int) date('n', (int) strtotime($day))] ?? date('m/Y', (int) strtotime($day)))
                    : date('d/m', (int) strtotime($day));
            }
            $normalized[] = [
                'day' => $day,
                'label' => $label,
                'target_pcs' => $target,
                'result_pcs' => $result,
            ];
            if (bccomp($target, $max, 4) > 0) {
                $max = $target;
            }
            if (bccomp($result, $max, 4) > 0) {
                $max = $result;
            }
            $totalTarget = bcadd($totalTarget, $target, 4);
            $totalResult = bcadd($totalResult, $result, 4);
        }

        return ['rows' => $normalized, 'max' => $max, 'total_target' => $totalTarget, 'total_result' => $totalResult];
    }

    /** @return array{stages: list<array<string, mixed>>, statuses: list<array<string, string>>, max: int, total: int} */
    private function loadWoStageStatusChart(): array
    {
        $statuses = [
            ['key' => 'Draft', 'label' => lang('Production.wo.status_draft'), 'tone' => 'gray'],
            ['key' => 'Pending Material', 'label' => lang('Production.wo.status_pending_mat'), 'tone' => 'amber'],
            ['key' => 'Released', 'label' => lang('Production.wo.status_released'), 'tone' => 'green'],
            ['key' => 'In Progress', 'label' => lang('Production.wo.status_in_progress'), 'tone' => 'blue'],
            ['key' => 'Rework', 'label' => lang('Production.wo.status_rework'), 'tone' => 'red'],
        ];
        $stageLabels = [
            'L1' => lang('Production.dashboard.stage_l1'),
            'L2' => lang('Production.dashboard.stage_l2'),
            'L3' => lang('Production.dashboard.stage_l3'),
        ];
        $counts = [];
        foreach (array_keys($stageLabels) as $stage) {
            $counts[$stage] = array_fill_keys(array_column($statuses, 'key'), 0);
        }

        $rows = $this->db->query(
            "/*d3-chart-wo-stage*/ SELECT wo_type, status, COUNT(*) AS cnt
             FROM work_orders
             WHERE status IN ('Draft', 'Pending Material', 'Released', 'In Progress', 'Rework')
             GROUP BY wo_type, status"
        )->getResultArray();
        foreach ($rows as $row) {
            $stage = (string) ($row['wo_type'] ?? '');
            $status = (string) ($row['status'] ?? '');
            if (isset($counts[$stage][$status])) {
                $counts[$stage][$status] = (int) ($row['cnt'] ?? 0);
            }
        }

        $stages = [];
        $max = 0;
        $total = 0;
        foreach ($stageLabels as $stage => $label) {
            $stageTotal = array_sum($counts[$stage]);
            $max = max($max, $stageTotal);
            $total += $stageTotal;
            $segments = [];
            foreach ($statuses as $status) {
                $segments[] = $status + ['value' => $counts[$stage][$status['key']]];
            }
            $stages[] = ['key' => $stage, 'label' => $label, 'total' => $stageTotal, 'segments' => $segments];
        }

        return ['stages' => $stages, 'statuses' => $statuses, 'max' => $max, 'total' => $total];
    }

    /** @return list<array<string, string>> */
    private function loadHppByProductChart(string $period): array
    {
        $range = $this->periodRange($period);
        $rows = $this->db->query(
            "/*d3-chart-hpp-product*/ SELECT i.code AS item_code, i.name AS item_name,
                    CASE WHEN COALESCE(SUM(pr.qty_produced), 0) > 0
                         THEN (SUM(pr.total_hpp_snapshot) / SUM(pr.qty_produced))::text
                         ELSE COALESCE(AVG(NULLIF(po.hpp_per_unit, 0)), 0)::text END AS avg_hpp
             FROM production_orders po
             JOIN items i ON i.id = po.item_fg_id
             LEFT JOIN pro_results pr ON pr.pro_id = po.id
                    AND (pr.created_at AT TIME ZONE 'Asia/Jakarta')::date >= DATE '{$range['start']}'
                    AND (pr.created_at AT TIME ZONE 'Asia/Jakarta')::date < DATE '{$range['end']}'
             WHERE (po.created_at AT TIME ZONE 'Asia/Jakarta')::date >= DATE '{$range['start']}'
               AND (po.created_at AT TIME ZONE 'Asia/Jakarta')::date < DATE '{$range['end']}'
             GROUP BY i.id, i.code, i.name
             HAVING CASE WHEN COALESCE(SUM(pr.qty_produced), 0) > 0
                         THEN SUM(pr.total_hpp_snapshot) / SUM(pr.qty_produced)
                         ELSE COALESCE(AVG(NULLIF(po.hpp_per_unit, 0)), 0) END > 0
             ORDER BY CASE WHEN COALESCE(SUM(pr.qty_produced), 0) > 0
                           THEN SUM(pr.total_hpp_snapshot) / SUM(pr.qty_produced)
                           ELSE COALESCE(AVG(NULLIF(po.hpp_per_unit, 0)), 0) END DESC
             LIMIT 6"
        )->getResultArray();

        $out = array_map(static fn (array $row): array => [
            'item_code' => (string) ($row['item_code'] ?? ''),
            'item_name' => (string) ($row['item_name'] ?? ''),
            'avg_hpp' => bcadd((string) ($row['avg_hpp'] ?? '0'), '0', 2),
        ], $rows);
        usort($out, static fn (array $a, array $b): int => bccomp($b['avg_hpp'], $a['avg_hpp'], 2));

        return $out;
    }

    /** @return array{segments: list<array<string, mixed>>, total: int} */
    private function loadBomStatusChart(): array
    {
        $definitions = [
            'ACTIVE' => ['label' => lang('Production.bom.default_active'), 'tone' => 'green', 'url' => 'production/bom?status=active'],
            'BELUM_DEFAULT' => ['label' => lang('Production.bom.belum_default'), 'tone' => 'amber', 'url' => 'production/bom?status=belum_default'],
            'INACTIVE' => ['label' => lang('Production.bom.inactive'), 'tone' => 'gray', 'url' => 'production/bom?status=inactive'],
        ];
        $counts = array_fill_keys(array_keys($definitions), 0);
        $rows = $this->db->query(
            "/*d3-chart-bom-status*/ SELECT status, COUNT(*) AS cnt FROM bom_headers GROUP BY status"
        )->getResultArray();
        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? '');
            if (isset($counts[$status])) {
                $counts[$status] = (int) ($row['cnt'] ?? 0);
            }
        }
        $segments = [];
        foreach ($definitions as $status => $definition) {
            $segments[] = ['key' => $status, 'value' => $counts[$status]] + $definition;
        }

        return ['segments' => $segments, 'total' => array_sum($counts)];
    }

    /** @return array{segments: list<array<string, mixed>>, total: string} */
    private function loadCostCompositionChart(string $period): array
    {
        $range = $this->periodRange($period);
        $snapRows = $this->db->query(
            "/*d3-chart-cost-comp*/ SELECT s.item_type_snapshot AS item_type, COALESCE(SUM(s.subtotal_cost), 0)::text AS total_cost
             FROM wo_bom_snapshots s
             JOIN work_orders wo ON wo.id = s.work_order_id
             WHERE (wo.created_at AT TIME ZONE 'Asia/Jakarta')::date >= DATE ?
               AND (wo.created_at AT TIME ZONE 'Asia/Jakarta')::date < DATE ?
             GROUP BY s.item_type_snapshot",
            [$range['start'], $range['end']]
        )->getResultArray();

        $totals = ['RM' => '0.00', 'JASA' => '0.00', 'QC_CONSUMABLE' => '0.00', 'SPBB_LANJUTAN' => '0.00'];
        foreach ($snapRows as $row) {
            $type = (string) ($row['item_type'] ?? '');
            if (isset($totals[$type])) {
                $totals[$type] = bcadd((string) ($row['total_cost'] ?? '0'), '0', 2);
            }
        }

        $spbbRow = $this->db->query(
            "/*d3-chart-cost-spbb*/ SELECT COALESCE(SUM(po.total_hpp_spbb_lanjutan), 0)::text AS total_spbb
             FROM production_orders po
             WHERE (po.created_at AT TIME ZONE 'Asia/Jakarta')::date >= DATE ?
               AND (po.created_at AT TIME ZONE 'Asia/Jakarta')::date < DATE ?",
            [$range['start'], $range['end']]
        )->getRowArray();
        $totals['SPBB_LANJUTAN'] = bcadd((string) ($spbbRow['total_spbb'] ?? '0'), '0', 2);

        $grand = '0.00';
        foreach ($totals as $v) {
            $grand = bcadd($grand, $v, 2);
        }

        $defs = [
            'RM'            => ['label' => lang('Production.dashboard.cost_comp_rm'), 'tone' => 'amber', 'url' => 'reports/material-usage?item_type=RM'],
            'JASA'          => ['label' => lang('Production.dashboard.cost_comp_utility'), 'tone' => 'blue', 'url' => 'reports/material-usage?item_type=JASA'],
            'QC_CONSUMABLE' => ['label' => lang('Production.dashboard.cost_comp_qc'), 'tone' => 'green', 'url' => 'reports/material-usage?item_type=QC_CONSUMABLE'],
            'SPBB_LANJUTAN' => ['label' => lang('Production.dashboard.cost_comp_spbb'), 'tone' => 'red', 'url' => 'production/spbb-requests'],
        ];

        $segments = [];
        foreach ($defs as $key => $meta) {
            $val = $totals[$key];
            $pct = bccomp($grand, '0', 2) > 0 ? (float) bcdiv(bcmul($val, '100', 4), $grand, 1) : 0.0;
            $segments[] = [
                'key'   => $key,
                'label' => $meta['label'],
                'value' => $val,
                'pct'   => $pct,
                'tone'  => $meta['tone'],
                'url'   => $meta['url'],
            ];
        }

        return ['segments' => $segments, 'total' => $grand];
    }

    /** @return list<array<string, mixed>> */
    private function loadTopOverusedMaterialsChart(string $period): array
    {
        $range = $this->periodRange($period);
        $rows = $this->db->query(
            "/*d3-chart-overused*/ SELECT
                 i.code AS item_code,
                 i.name AS item_name,
                 COALESCE(u.code, '') AS unit_code,
                 COALESCE(SUM(s.qty_recipe), 0)::text AS total_recipe,
                 COALESCE(SUM(s.qty_consumed), 0)::text AS total_consumed,
                 COALESCE(SUM(s.qty_consumed - s.qty_recipe), 0)::text AS total_over,
                 COALESCE(SUM((s.qty_consumed - s.qty_recipe) * s.standard_cost_snapshot), 0)::text AS over_cost
             FROM wo_bom_snapshots s
             JOIN work_orders wo ON wo.id = s.work_order_id
             JOIN items i ON i.id = s.item_id
             LEFT JOIN units u ON u.id = i.unit_id
             WHERE (wo.created_at AT TIME ZONE 'Asia/Jakarta')::date >= DATE ?
               AND (wo.created_at AT TIME ZONE 'Asia/Jakarta')::date < DATE ?
               AND s.qty_recipe > 0
               AND s.qty_consumed > s.qty_recipe
             GROUP BY i.id, i.code, i.name, u.code
             ORDER BY SUM((s.qty_consumed - s.qty_recipe) * s.standard_cost_snapshot) DESC,
                      SUM(s.qty_consumed - s.qty_recipe) DESC
             LIMIT 5",
            [$range['start'], $range['end']]
        )->getResultArray();

        $out = [];
        foreach ($rows as $row) {
            $recipe = bcadd((string) ($row['total_recipe'] ?? '0'), '0', 4);
            $consumed = bcadd((string) ($row['total_consumed'] ?? '0'), '0', 4);
            $over = bcadd((string) ($row['total_over'] ?? '0'), '0', 4);
            $overPct = bccomp($recipe, '0', 4) > 0 ? (float) bcdiv(bcmul($over, '100', 4), $recipe, 1) : 0.0;
            $out[] = [
                'item_code'      => (string) ($row['item_code'] ?? ''),
                'item_name'      => (string) ($row['item_name'] ?? ''),
                'unit_code'      => (string) ($row['unit_code'] ?? ''),
                'total_recipe'   => $recipe,
                'total_consumed' => $consumed,
                'total_over'     => $over,
                'over_pct'       => $overPct,
                'over_cost'      => bcadd((string) ($row['over_cost'] ?? '0'), '0', 2),
            ];
        }

        return $out;
    }

    private function loadProResultPendingQcCount(): int
    {
        $row = $this->db->query(
            "/*d3-chart-pro-result-pending*/ SELECT COUNT(*) AS total FROM pro_results WHERE status = 'Pending QC'"
        )->getRowArray();

        return (int) ($row['total'] ?? 0);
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
    private function loadActivePros(int $limit, bool $includeFinancials = true): array
    {
        $financialColumns = $includeFinancials ? ', po.hpp_per_unit, po.total_hpp' : '';
        $financialGroup = $includeFinancials ? ', po.hpp_per_unit, po.total_hpp' : '';
        $rows = $this->db->query(
            "SELECT po.id, po.pro_number, po.pro_type, po.qty_target, po.status, po.created_at{$financialColumns},
                    i.code AS item_code, i.name AS item_name,
                    COALESCE(SUM(CASE WHEN wo.status = 'Completed' AND wo.qc_status = 'LULUS' THEN 1 ELSE 0 END), 0) AS wo_passed_count,
                    COUNT(wo.id) AS wo_total_count,
                    COALESCE(MAX(CASE WHEN wo.status = 'Rework' THEN 1 ELSE 0 END), 0) AS has_rework,
                    COALESCE(MAX(CASE WHEN wo.status = 'Pending Material' THEN 1 ELSE 0 END), 0) AS has_pending_material
             FROM production_orders po
             JOIN items i ON i.id = po.item_fg_id
             LEFT JOIN work_orders wo ON wo.pro_id = po.id
             WHERE po.status IN ('Draft', 'In Progress')
             GROUP BY po.id, po.pro_number, po.pro_type, po.qty_target, po.status, po.created_at{$financialGroup}, i.code, i.name
             ORDER BY po.created_at DESC, po.id DESC
             LIMIT " . max(1, $limit)
        )->getResultArray();

        if ($rows !== []) {
            $proIds = array_values(array_unique(array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $rows)));
            $proIds = array_filter($proIds, static fn (int $id): bool => $id > 0);
            $stepsByPro = [];
            if ($proIds !== []) {
                try {
                    $idList = implode(',', $proIds);
                    $woRows = $this->db->query(
                        "SELECT pro_id, wo_type, status, qc_status
                         FROM work_orders
                         WHERE pro_id IN ({$idList})"
                    )->getResultArray();
                    foreach ($woRows as $woRow) {
                        $pid = (int) ($woRow['pro_id'] ?? 0);
                        $type = strtoupper((string) ($woRow['wo_type'] ?? ''));
                        if ($pid > 0 && in_array($type, ['L1', 'L2', 'L3'], true)) {
                            $stepsByPro[$pid][$type] = [
                                'status'    => (string) ($woRow['status'] ?? 'Draft'),
                                'qc_status' => (string) ($woRow['qc_status'] ?? 'PENDING'),
                            ];
                        }
                    }
                } catch (Throwable) {
                    $stepsByPro = [];
                }
            }
            foreach ($rows as &$row) {
                $row['wo_steps'] = $stepsByPro[(int) ($row['id'] ?? 0)] ?? [];
                if (! $includeFinancials) {
                    unset($row['hpp_per_unit'], $row['total_hpp']);
                }
            }
            unset($row);
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function loadPriorityWorkOrders(int $limit): array
    {
        return $this->db->query(
            "SELECT wo.id, wo.wo_number, wo.wo_type, wo.level_name, wo.status, wo.qc_status, wo.qty_target, wo.qty_output, wo.created_at, wo.updated_at, wo.started_at, wo.completed_at,
                    po.id AS pro_id, po.pro_number, po.batch_number, i.code AS item_code, i.name AS item_name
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
            "SELECT wo.id, wo.wo_number, wo.wo_type, wo.level_name, wo.qty_target, wo.created_at, wo.updated_at, po.id AS pro_id, po.pro_number, i.code AS item_code, i.name AS item_name
             FROM work_orders wo
             JOIN production_orders po ON po.id = wo.pro_id
             JOIN items i ON i.id = po.item_fg_id
             WHERE wo.status = 'Pending Material'
             ORDER BY wo.updated_at DESC, wo.id DESC
             LIMIT " . max(1, $limit)
        )->getResultArray();
    }

    /** @return list<array<string, mixed>> */
    private function loadProductionAchievements(int $limit, string $period = 'month'): array
    {
        $range = $this->periodRange($period);
        $rows = $this->db->query(
            "SELECT i.code AS item_code, i.name AS item_name,
                    COALESCE(SUM(po.qty_target), 0) AS total_target,
                    COALESCE(SUM(pr.qty_produced), 0) AS total_produced
             FROM production_orders po
             JOIN items i ON i.id = po.item_fg_id
             LEFT JOIN pro_results pr ON pr.pro_id = po.id
                    AND (pr.created_at AT TIME ZONE 'Asia/Jakarta')::date >= DATE '{$range['start']}'
                    AND (pr.created_at AT TIME ZONE 'Asia/Jakarta')::date < DATE '{$range['end']}'
             WHERE (po.created_at AT TIME ZONE 'Asia/Jakarta')::date >= DATE '{$range['start']}'
               AND (po.created_at AT TIME ZONE 'Asia/Jakarta')::date < DATE '{$range['end']}'
             GROUP BY i.id, i.code, i.name
             ORDER BY total_target DESC
             LIMIT " . max(1, $limit)
        )->getResultArray();

        foreach ($rows as &$row) {
            unset($row['avg_hpp'], $row['hpp_per_unit'], $row['total_hpp'], $row['standard_cost'], $row['unit_price'], $row['margin']);
        }
        unset($row);

        return $rows;
    }

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    private function loadWhProdNearExpiry(int $limit): array
    {
        try {
            $svc = $this->stockBalanceQuery ?? Services::stockBalanceQuery();
            $res = $svc->getAvailableBalances([
                'warehouse_code' => 'WH-PROD',
                'age_status'     => 'NEAR_EXPIRY',
                'per_page'       => $limit,
            ]);
            $rows = is_array($res['details'] ?? null) ? array_slice($res['details'], 0, $limit) : [];

            return [
                'rows'  => $rows,
                'total' => (int) ($res['pagination']['total'] ?? count($rows)),
            ];
        } catch (Throwable) {
            return ['rows' => [], 'total' => 0];
        }
    }

    /**
     * SPBB Lanjutan yang masih Requested (kontrak D2 API-11: list polos).
     * Seluruhnya diambil agar hitungan notifikasi tidak terpotong limit
     * tampilan; pemanggil memotong untuk daftar.
     *
     * @return list<array<string, mixed>>
     */
    private function loadPendingSpbbLanjutan(): array
    {
        try {
            return (new SpbbLanjutanService($this->db, null, $this->spbbQuery))
                ->listPendingSpbbLanjutan();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * SO reguler yang masih punya sisa belum dialokasikan ke PRO.
     * Urutan dan batas jumlah diterapkan di query sesudah sisa dihitung.
     * Kolom harga tidak dipilih.
     *
     * @return list<array<string, mixed>>
     */
    private function loadOpenSalesOrders(int $limit): array
    {
        try {
            $rows = $this->db->query(
                "/*d3-dashboard-so-queue*/ WITH waiting_so AS (
                     SELECT so.id, so.created_at
                     FROM sales_orders so
                     JOIN sales_order_items soi ON soi.sales_order_id = so.id
                     LEFT JOIN (
                         SELECT sales_order_item_id, COALESCE(SUM(qty_allocated), 0) AS qty_allocated
                         FROM pro_so_allocations
                         WHERE sales_return_id IS NULL
                         GROUP BY sales_order_item_id
                     ) alloc ON alloc.sales_order_item_id = soi.id
                     WHERE so.so_type = 'REGULER'
                       AND so.status IN ('Approved', 'Partially Delivered')
                     GROUP BY so.id, so.created_at
                     HAVING SUM(GREATEST(
                         soi.qty_ordered_base - soi.qty_delivered_base - COALESCE(alloc.qty_allocated, 0),
                         0
                     )) > 0
                     ORDER BY so.created_at DESC, so.id DESC
                     LIMIT ?
                 )
                 SELECT so.id AS sales_order_id, so.so_number, so.so_type, so.so_date,
                        so.status, so.created_at, so.approved_at,
                        c.name AS customer_name,
                        soi.id AS sales_order_item_id, soi.item_id,
                        i.code AS item_code, i.name AS item_name,
                        GREATEST(
                            soi.qty_ordered_base - soi.qty_delivered_base - COALESCE(alloc.qty_allocated, 0),
                            0
                        ) AS qty_unallocated_base
                 FROM waiting_so ws
                 JOIN sales_orders so ON so.id = ws.id
                 LEFT JOIN customers c ON c.id = so.customer_id
                 JOIN sales_order_items soi ON soi.sales_order_id = so.id
                 LEFT JOIN items i ON i.id = soi.item_id
                 LEFT JOIN (
                     SELECT sales_order_item_id, COALESCE(SUM(qty_allocated), 0) AS qty_allocated
                     FROM pro_so_allocations
                     WHERE sales_return_id IS NULL
                     GROUP BY sales_order_item_id
                 ) alloc ON alloc.sales_order_item_id = soi.id
                 ORDER BY so.created_at DESC, so.id DESC, soi.id ASC",
                [self::normalizeSoLimit($limit)]
            )->getResultArray();
            if ($rows === []) {
                return [];
            }

            $waiting = [];
            foreach ($rows as $row) {
                $soId = (int) ($row['sales_order_id'] ?? 0);
                if ($soId <= 0) {
                    continue;
                }
                if (! isset($waiting[$soId])) {
                    $waiting[$soId] = [
                        'sales_order_id' => $soId,
                        'so_number' => (string) ($row['so_number'] ?? ''),
                        'so_type' => (string) ($row['so_type'] ?? ''),
                        'so_date' => (string) ($row['so_date'] ?? ''),
                        'status' => (string) ($row['status'] ?? ''),
                        'created_at' => (string) ($row['created_at'] ?? ''),
                        'approved_at' => $row['approved_at'] ?? null,
                        'customer_name' => (string) ($row['customer_name'] ?? ''),
                        'items' => [],
                        'qty_unallocated_total' => '0.0000',
                    ];
                }
                $unallocated = bcadd((string) ($row['qty_unallocated_base'] ?? '0'), '0', 4);
                $waiting[$soId]['items'][] = [
                    'sales_order_item_id' => (int) ($row['sales_order_item_id'] ?? 0),
                    'item_id' => (int) ($row['item_id'] ?? 0),
                    'item_code' => (string) ($row['item_code'] ?? ''),
                    'item_name' => (string) ($row['item_name'] ?? ''),
                    'qty_unallocated_base' => $unallocated,
                ];
                $waiting[$soId]['qty_unallocated_total'] = bcadd(
                    $waiting[$soId]['qty_unallocated_total'],
                    $unallocated,
                    4
                );
            }

            return array_values($waiting);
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
                'title' => lang('Production.dashboard.alert_pending_title', ['wo' => ($wo['wo_number'] ?? '-')]),
                'desc'  => 'PRO ' . ($wo['pro_number'] ?? '-') . ', ' . ($wo['item_name'] ?? '') . ', ' . ($wo['level_name'] ?? '') . '.',
                'tag'   => lang('Production.dashboard.alert_pending_tag'),
            ];
        }
        foreach ($spbbLanjutan as $spbb) {
            $alerts[] = [
                'tone'  => 'warning',
                'title' => lang('Production.dashboard.alert_spbb_title', ['doc' => ($spbb['spbb_number'] ?? $spbb['doc_number'] ?? 'baru')]),
                'desc'  => lang('Production.dashboard.alert_spbb_desc'),
                'tag'   => lang('Production.dashboard.alert_spbb_tag'),
            ];
        }
        foreach ($nearExpiry as $batch) {
            $alerts[] = [
                'tone'  => 'amber',
                'title' => lang('Production.dashboard.alert_expiry_title', ['item' => ($batch['item_name'] ?? $batch['item_code'] ?? '-')]),
                'desc'  => lang('Production.dashboard.alert_expiry_desc', ['batch' => ($batch['batch_number'] ?? '-'), 'date' => ($batch['expired_date'] ?? '-')]),
                'tag'   => lang('Production.dashboard.alert_expiry_tag'),
            ];
        }
        foreach ($openSos as $so) {
            $alerts[] = [
                'tone'  => 'info',
                'title' => lang('Production.dashboard.alert_so_title', ['so' => ($so['so_number'] ?? '-')]),
                'desc'  => lang('Production.dashboard.alert_so_desc', ['status' => ($so['status'] ?? 'Approved'), 'qty' => number_format((float) ($so['qty_unallocated_total'] ?? 0), 0, ',', '.')]),
                'tag'   => lang('Production.dashboard.alert_so_tag'),
            ];
        }

        return $alerts;
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\RoleDashboardService;
use App\Modules\D2\Controllers\WarehouseDashboardController;
use App\Modules\D3\Controllers\D3DashboardController;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Services;
use Modules\Core\Controllers\Admin\AdminDashboardController;

class Dashboard extends BaseController
{
    private RoleDashboardService $dashboards;

    public function __construct()
    {
        $this->dashboards = new RoleDashboardService();
    }

    public function index()
    {
        $roleCode = trim((string) session()->get('role_code'));
        if ($roleCode === '') {
            return redirect()->to(site_url('login'));
        }
        if ($roleCode === 'admin_master') {
            return AdminDashboardController::renderDashboardView();
        }
        if ($roleCode === 'warehouse') {
            return WarehouseDashboardController::renderDashboardView($this->request->getGet('age_filter'));
        }
        if ($roleCode === 'ppic_manager') {
            return D3DashboardController::renderPpicDashboard();
        }
        if ($roleCode === 'production') {
            return D3DashboardController::renderProductionDashboard();
        }
        if ($roleCode === 'qc_inspector') {
            return $this->renderQcDashboard();
        }
        if ($roleCode === 'logistics') {
            return $this->renderLogisticsDashboard();
        }

        if ($this->dashboards->isBuiltInRole($roleCode)) {
            return redirect()->to($this->dashboards->urlForRole($roleCode));
        }

        $permissions = session()->get('permissions');
        if (! is_array($permissions)) {
            $roleId = (int) (session()->get('role_id') ?? 0);
            try {
                $permissions = $roleId > 0 ? (new \App\Models\Core\PermissionModel())->codesForRole($roleId) : [];
            } catch (\Throwable) {
                $permissions = [];
            }
        }

        $roleName   = (string) (session()->get('role_name') ?: $roleCode);
        $definition = $this->dashboards->customDefinitionForSession($roleCode, $roleName, $permissions);

        return view('dashboard/role', [
            'title'       => lang('Admin.common.dashboard_role_title', ['role' => $definition['label']]) . ' — ' . lang('Common.app.company'),
            'userName'    => session()->get('full_name'),
            'roleCode'    => $roleCode,
            'userRole'    => $roleName,
            'domainCode'  => $definition['domain'],
            'activeMenu'  => 'dashboard',
            'definition'  => $definition,
            'metrics'     => [],
            'permissions' => $permissions,
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.main'), 'url' => site_url('dashboard')],
                ['label' => lang('Admin.common.dashboard_role_title', ['role' => $definition['label']]), 'url' => null],
            ],
        ]);
    }

    public function role(string $slug)
    {
        $targetRole = $this->dashboards->roleForSlug($slug);
        if ($targetRole === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $roleCode = trim((string) session()->get('role_code'));
        if ($roleCode === '') {
            return redirect()->to(site_url('login'));
        }
        if ($roleCode !== $targetRole) {
            try {
                Services::auditLog()->record([
                    'event_category' => 'SECURITY',
                    'domain_code'    => 'SYS',
                    'action'         => 'ACCESS_DENIED',
                    'status'         => 'FAILED',
                    'entity_type'    => 'dashboard',
                    'entity_id'      => (int) session()->get('user_id') ?: null,
                    'entity_label'   => 'Dashboard ' . $slug . ' ditolak untuk role ' . $roleCode,
                    'payload'        => ['target_slug' => $slug, 'target_role' => $targetRole],
                    'source'         => 'app',
                    'user_id'        => (int) session()->get('user_id') ?: null,
                    'actor_username' => (string) (session()->get('username') ?? ''),
                    'role_code'      => $roleCode !== '' ? $roleCode : null,
                    'ip_address'     => $this->request->getIPAddress(),
                    'user_agent'     => substr((string) $this->request->getUserAgent()->getAgentString(), 0, 255),
                ]);
            } catch (\Throwable) {
                // ignore
            }

            return redirect()->to($this->dashboards->urlForRole($roleCode))
                ->with('error', lang('Admin.common.dashboard_wrong_role'));
        }

        if ($roleCode === 'admin_master') {
            return AdminDashboardController::renderDashboardView();
        }
        if ($roleCode === 'warehouse') {
            return WarehouseDashboardController::renderDashboardView($this->request->getGet('age_filter'));
        }
        if ($roleCode === 'ppic_manager') {
            return D3DashboardController::renderPpicDashboard();
        }
        if ($roleCode === 'production') {
            return D3DashboardController::renderProductionDashboard();
        }
        if ($roleCode === 'qc_inspector') {
            return $this->renderQcDashboard();
        }
        if ($roleCode === 'logistics') {
            return $this->renderLogisticsDashboard();
        }

        $definition = $this->dashboards->definitionForRole($roleCode);

        return view('dashboard/role', [
            'title' => lang('Admin.common.dashboard_role_title', ['role' => $definition['label']]) . ' — ' . lang('Common.app.company'),
            'userName' => session()->get('full_name'),
            'roleCode' => $roleCode,
            'userRole' => session()->get('role_name') ?: $definition['label'],
            'domainCode' => $definition['domain'],
            'activeMenu' => 'dashboard',
            'definition' => $definition,
            'metrics' => $this->dashboards->metricsForRole($roleCode),
            'permissions' => session()->get('permissions') ?? [],
            'error' => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.main'), 'url' => $this->dashboards->urlForRole($roleCode)],
                ['label' => lang('Admin.common.dashboard_role_title', ['role' => $definition['label']]), 'url' => null],
            ],
        ]);
    }

    private function renderQcDashboard(): string
    {
        $db = \Config\Database::connect();

        $nowWib      = \App\Libraries\AppClock::nowWib();
        $todayDate   = $nowWib->format('Y-m-d');
        $monthStart  = $nowWib->format('Y-m-01');
        $monthKey    = 'QualityLogistics.dashboard.qc_months.' . $nowWib->format('m');
        $monthLabel  = lang($monthKey);
        if ($monthLabel === $monthKey) {
            $monthLabel = $nowWib->format('F');
        }
        $periodLabel = $monthLabel . ' ' . $nowWib->format('Y');

        $isEn   = ui_locale() === 'en';
        $decSep = $isEn ? '.' : ',';
        $thoSep = $isEn ? ',' : '.';
        $fmtInt = static fn (float|int $v): string => number_format((float) $v, 0, $decSep, $thoSep);
        $fmtPct = static fn (float $v): string => number_format($v, 1, $decSep, $thoSep) . '%';

        // 1. KPIs
        $qciToday = (int) ($db->query(
            "SELECT COUNT(*) AS cnt FROM wo_qc_inspections WHERE (inspected_at AT TIME ZONE 'Asia/Jakarta')::date = ?",
            [$todayDate]
        )->getRowArray()['cnt'] ?? 0);
        $woActiveCount = (int) ($db->query(
            "SELECT COUNT(*) AS cnt FROM work_orders WHERE wo_type IN ('L1','L2','L3') AND status IN ('Released','In Progress','Rework')"
        )->getRowArray()['cnt'] ?? 0);

        $irTotals = $db->query(
            "SELECT COUNT(*) AS doc_cnt,
                    COALESCE(SUM(qty_inspected), 0) AS qty_insp,
                    COALESCE(SUM(qty_accepted), 0) AS qty_acc,
                    COALESCE(SUM(CASE WHEN qty_hold_remaining > 0 THEN 1 ELSE 0 END), 0) AS hold_active
             FROM inspection_reports"
        )->getRowArray() ?? [];

        $qtyInsp = (float) ($irTotals['qty_insp'] ?? 0);
        $qtyAcc  = (float) ($irTotals['qty_acc'] ?? 0);
        $holdActive = (int) ($irTotals['hold_active'] ?? 0);

        if ($qtyInsp > 0) {
            $fpyPct = round(($qtyAcc / $qtyInsp) * 100, 1);
            $fpySub = lang('QualityLogistics.dashboard.qc_kpi_fpy_sub_ir', [
                'acc'  => $fmtInt($qtyAcc),
                'insp' => $fmtInt($qtyInsp),
            ]);
        } else {
            $qciAll = $db->query(
                "SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN result_status = 'LULUS' THEN 1 ELSE 0 END), 0) AS passed FROM wo_qc_inspections"
            )->getRowArray() ?? [];
            $qTotal = (int) ($qciAll['total'] ?? 0);
            $qPass  = (int) ($qciAll['passed'] ?? 0);
            $fpyPct = $qTotal > 0 ? round(($qPass / $qTotal) * 100, 1) : 0.0;
            $fpySub = $qTotal > 0
                ? lang('QualityLogistics.dashboard.qc_kpi_fpy_sub_qci', [
                    'pass'  => (string) $qPass,
                    'total' => (string) $qTotal,
                ])
                : lang('QualityLogistics.dashboard.qc_kpi_fpy_sub_empty');
        }

        $recheckCount = (int) ($db->query(
            "SELECT COUNT(*) AS cnt FROM work_orders WHERE wo_type IN ('L1','L2','L3') AND (status = 'Rework' OR qc_status = 'TIDAK_LULUS')"
        )->getRowArray()['cnt'] ?? 0);

        $defectStock = $db->query(
            "SELECT COALESCE(SUM(sb.qty_on_hand), 0) AS total_qty,
                    COALESCE(SUM(CASE WHEN b.reject_disposition = 'SIAP_JUAL_REJECT' THEN sb.qty_on_hand ELSE 0 END), 0) AS ready_qty,
                    COALESCE(SUM(CASE WHEN COALESCE(b.reject_disposition, 'NONE') <> 'SIAP_JUAL_REJECT' THEN sb.qty_on_hand ELSE 0 END), 0) AS pending_qty
             FROM stock_balances sb
             INNER JOIN warehouses w ON w.id = sb.warehouse_id
             LEFT JOIN batches b ON b.id = sb.batch_id
             WHERE w.code = 'WH-DEFECT'"
        )->getRowArray() ?? [];

        $rejectTotal   = (float) ($defectStock['total_qty'] ?? 0);
        $rejectReady   = (float) ($defectStock['ready_qty'] ?? 0);
        $rejectPending = (float) ($defectStock['pending_qty'] ?? 0);

        $kpis = [
            'wo_line_today'    => lang('QualityLogistics.dashboard.qc_kpi_wo_today_val', ['count' => (string) $qciToday]),
            'wo_line_sub'      => lang('QualityLogistics.dashboard.qc_kpi_wo_today_sub', ['count' => (string) $woActiveCount]),
            'fpy_rate'         => $fmtPct($fpyPct),
            'fpy_sub'          => $fpySub,
            'hold_recheck'     => lang('QualityLogistics.dashboard.qc_kpi_hold_recheck_val', ['count' => (string) ($holdActive + $recheckCount)]),
            'hold_recheck_sub' => lang('QualityLogistics.dashboard.qc_kpi_hold_recheck_sub', [
                'hold'    => (string) $holdActive,
                'recheck' => (string) $recheckCount,
            ]),
            'reject_qty'       => $fmtInt($rejectTotal) . ' PCS',
            'reject_sub'       => lang('QualityLogistics.dashboard.qc_kpi_reject_sub', [
                'ready'   => $fmtInt($rejectReady),
                'pending' => $fmtInt($rejectPending),
            ]),
        ];

        // 2. Donut Chart (Bulan Berjalan)
        $qciMonth = $db->query(
            "SELECT COALESCE(SUM(CASE WHEN result_status = 'LULUS' THEN 1 ELSE 0 END), 0) AS passed,
                    COALESCE(SUM(CASE WHEN result_status = 'TIDAK_LULUS' THEN 1 ELSE 0 END), 0) AS failed
             FROM wo_qc_inspections
             WHERE (inspected_at AT TIME ZONE 'Asia/Jakarta')::date >= ?",
            [$monthStart]
        )->getRowArray() ?? [];

        $irMonth = $db->query(
            "SELECT COALESCE(SUM(CASE WHEN qty_hold_remaining = 0 AND qty_rejected = 0 THEN 1 ELSE 0 END), 0) AS passed,
                    COALESCE(SUM(CASE WHEN qty_hold_remaining > 0 THEN 1 ELSE 0 END), 0) AS hold,
                    COALESCE(SUM(CASE WHEN qty_hold_remaining = 0 AND qty_rejected > 0 THEN 1 ELSE 0 END), 0) AS failed
             FROM inspection_reports
             WHERE (inspected_at AT TIME ZONE 'Asia/Jakarta')::date >= ?",
            [$monthStart]
        )->getRowArray() ?? [];

        $passedDocs = (int) ($qciMonth['passed'] ?? 0) + (int) ($irMonth['passed'] ?? 0);
        $holdDocs   = (int) ($irMonth['hold'] ?? 0);
        $failedDocs = (int) ($qciMonth['failed'] ?? 0) + (int) ($irMonth['failed'] ?? 0);
        $totalDocs  = $passedDocs + $holdDocs + $failedDocs;

        $donut = [
            'period_label' => $periodLabel,
            'total_docs'   => $totalDocs,
            'passed_docs'  => $passedDocs,
            'passed_pct'   => $totalDocs > 0 ? (int) round(($passedDocs / $totalDocs) * 100) : 0,
            'hold_docs'    => $holdDocs,
            'hold_pct'     => $totalDocs > 0 ? (int) round(($holdDocs / $totalDocs) * 100) : 0,
            'failed_docs'  => $failedDocs,
            'failed_pct'   => $totalDocs > 0 ? (int) round(($failedDocs / $totalDocs) * 100) : 0,
        ];

        // 3. Top Defect Causes (wo_qc_inspection_details + ir_parameter_results)
        $defectRows = $db->query(
            "SELECT qp.code AS code, qp.name AS label, COUNT(*) AS cnt
             FROM (
                 SELECT qc_parameter_id FROM wo_qc_inspection_details WHERE is_passed IS FALSE
                 UNION ALL
                 SELECT qc_parameter_id FROM ir_parameter_results WHERE is_passed IS FALSE
             ) f
             INNER JOIN qc_parameters qp ON qp.id = f.qc_parameter_id
             GROUP BY qp.code, qp.name
             ORDER BY cnt DESC, qp.name ASC
             LIMIT 3"
        )->getResultArray();

        $defectColors = ['#B91C1C', '#E07A15', '#334155'];
        $totalDefectCases = 0;
        foreach ($defectRows as $dr) {
            $totalDefectCases += (int) ($dr['cnt'] ?? 0);
        }
        $defectFallback = lang('QualityLogistics.dashboard.qc_defect_fallback');
        $defectItems = [];
        foreach ($defectRows as $idx => $dr) {
            $cnt = (int) ($dr['cnt'] ?? 0);
            $defectItems[] = [
                'code'  => (string) ($dr['code'] ?? ''),
                'label' => ui_qc_parameter_name((string) ($dr['code'] ?? ''), (string) ($dr['label'] ?? $defectFallback)),
                'pct'   => $totalDefectCases > 0 ? (int) round(($cnt / $totalDefectCases) * 100) : 0,
                'color' => $defectColors[$idx] ?? '#64748B',
            ];
        }
        $defects = [
            'total_cases' => $totalDefectCases,
            'items'       => $defectItems,
        ];

        // 4. Operational Queues
        $pendingReturnQc = (int) ($db->query(
            "SELECT COUNT(*) AS cnt FROM sales_returns WHERE status = 'Pending QC'"
        )->getRowArray()['cnt'] ?? 0);

        $queues = [
            ['label' => lang('QualityLogistics.dashboard.qc_queue_recheck', ['count' => (string) $recheckCount]), 'url' => site_url('qc/line-inspections?tab=recheck-qci')],
            ['label' => lang('QualityLogistics.dashboard.qc_queue_hold_ir', ['count' => (string) $holdActive]), 'url' => site_url('qc/inspection-reports/hold')],
            ['label' => lang('QualityLogistics.dashboard.qc_queue_return_irr', ['count' => (string) $pendingReturnQc]), 'url' => site_url('qc/return-inspections')],
        ];

        // 5. Line Pass Rates
        $woRatesRaw = $db->query(
            "SELECT wo_type, COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN result_status = 'LULUS' THEN 1 ELSE 0 END), 0) AS passed
             FROM wo_qc_inspections
             WHERE wo_type IN ('L1','L2','L3')
             GROUP BY wo_type"
        )->getResultArray();
        $woRateMap = [];
        foreach ($woRatesRaw as $rr) {
            $t = (int) ($rr['total'] ?? 0);
            $p = (int) ($rr['passed'] ?? 0);
            $woRateMap[(string) $rr['wo_type']] = $t > 0 ? round(($p / $t) * 100, 1) : 0.0;
        }
        $irPassPct  = $qtyInsp > 0 ? round(($qtyAcc / $qtyInsp) * 100, 1) : 0.0;
        $irrCount   = (int) ($db->query('SELECT COUNT(*) AS cnt FROM return_inspections')->getRowArray()['cnt'] ?? 0);
        $irrTotalSr = (int) ($db->query('SELECT COUNT(*) AS cnt FROM sales_returns')->getRowArray()['cnt'] ?? 0);
        $irrPct     = $irrTotalSr > 0 ? round(($irrCount / $irrTotalSr) * 100, 1) : 0.0;

        $rateColor = static fn (float $pct): string => $pct >= 90.0 ? '#15803D' : ($pct >= 75.0 ? '#F9B115' : '#E07A15');

        $linePassRates = [
            ['code' => 'WO L1',  'desc' => lang('QualityLogistics.dashboard.qc_line_desc_l1'),  'pct' => $woRateMap['L1'] ?? 0.0, 'color' => $rateColor($woRateMap['L1'] ?? 0.0)],
            ['code' => 'WO L2',  'desc' => lang('QualityLogistics.dashboard.qc_line_desc_l2'),  'pct' => $woRateMap['L2'] ?? 0.0, 'color' => $rateColor($woRateMap['L2'] ?? 0.0)],
            ['code' => 'WO L3',  'desc' => lang('QualityLogistics.dashboard.qc_line_desc_l3'),  'pct' => $woRateMap['L3'] ?? 0.0, 'color' => $rateColor($woRateMap['L3'] ?? 0.0)],
            ['code' => 'IR PRO', 'desc' => lang('QualityLogistics.dashboard.qc_line_desc_ir'),  'pct' => $irPassPct,              'color' => $rateColor($irPassPct)],
            ['code' => 'IRR',    'desc' => lang('QualityLogistics.dashboard.qc_line_desc_irr'), 'pct' => $irrPct,                 'color' => $rateColor($irrPct)],
        ];

        // 6. Summary Strip
        $qciTotalCount = (int) ($db->query('SELECT COUNT(*) AS cnt FROM wo_qc_inspections')->getRowArray()['cnt'] ?? 0);
        $summaryStrip  = [
            'qci'  => lang('QualityLogistics.dashboard.qc_strip_doc_val', ['count' => (string) $qciTotalCount]),
            'ir'   => lang('QualityLogistics.dashboard.qc_strip_doc_val', ['count' => (string) (int) ($irTotals['doc_cnt'] ?? 0)]),
            'irr'  => lang('QualityLogistics.dashboard.qc_strip_doc_val', ['count' => (string) $irrCount]),
            'hold' => lang('QualityLogistics.dashboard.qc_strip_doc_val', ['count' => (string) $holdActive]),
        ];

        // 7. 7-Day Trend (WIB)
        $dates = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $nowWib->modify("-{$i} days");
            $dates[$d->format('Y-m-d')] = $d->format('d/m');
        }
        $startDate = array_key_first($dates);

        $woTrendRaw = $db->query(
            "SELECT (inspected_at AT TIME ZONE 'Asia/Jakarta')::date AS dt,
                    COALESCE(SUM(CASE WHEN result_status = 'LULUS' THEN 1 ELSE 0 END), 0) AS pass_cnt,
                    COALESCE(SUM(CASE WHEN result_status <> 'LULUS' THEN 1 ELSE 0 END), 0) AS fail_cnt
             FROM wo_qc_inspections
             WHERE (inspected_at AT TIME ZONE 'Asia/Jakarta')::date >= ?
             GROUP BY dt",
            [$startDate]
        )->getResultArray();
        $woTrendMap = [];
        foreach ($woTrendRaw as $tr) {
            $woTrendMap[(string) $tr['dt']] = ['pass' => (int) $tr['pass_cnt'], 'fail' => (int) $tr['fail_cnt']];
        }

        $irTrendRaw = $db->query(
            "SELECT (inspected_at AT TIME ZONE 'Asia/Jakarta')::date AS dt,
                    COALESCE(SUM(CASE WHEN qty_hold = 0 AND qty_rejected = 0 THEN 1 ELSE 0 END), 0) AS pass_cnt,
                    COALESCE(SUM(CASE WHEN qty_hold > 0 OR qty_rejected > 0 THEN 1 ELSE 0 END), 0) AS fail_cnt
             FROM inspection_reports
             WHERE (inspected_at AT TIME ZONE 'Asia/Jakarta')::date >= ?
             GROUP BY dt",
            [$startDate]
        )->getResultArray();
        $irTrendMap = [];
        foreach ($irTrendRaw as $tr) {
            $irTrendMap[(string) $tr['dt']] = ['pass' => (int) $tr['pass_cnt'], 'fail' => (int) $tr['fail_cnt']];
        }

        $woDays = []; $woPassSum = 0; $woFailSum = 0;
        $irDays = []; $irPassSum = 0; $irFailSum = 0;
        foreach ($dates as $iso => $lbl) {
            $wp = $woTrendMap[$iso]['pass'] ?? 0;
            $wf = $woTrendMap[$iso]['fail'] ?? 0;
            $woPassSum += $wp;
            $woFailSum += $wf;
            $woDays[] = ['label' => $lbl, 'pass' => $wp, 'fail' => $wf];

            $ip = $irTrendMap[$iso]['pass'] ?? 0;
            $if = $irTrendMap[$iso]['fail'] ?? 0;
            $irPassSum += $ip;
            $irFailSum += $if;
            $irDays[] = ['label' => $lbl, 'pass' => $ip, 'fail' => $if];
        }

        $trend = [
            'wo' => [
                'pass_total' => $woPassSum,
                'fail_total' => $woFailSum,
                'subtitle'   => lang('QualityLogistics.dashboard.qc_trend_wo_subtitle', [
                    'passed' => (string) $woPassSum,
                    'failed' => (string) $woFailSum,
                ]),
                'days'       => $woDays,
            ],
            'ir' => [
                'pass_total' => $irPassSum,
                'fail_total' => $irFailSum,
                'subtitle'   => lang('QualityLogistics.dashboard.qc_trend_ir_subtitle', [
                    'passed' => (string) $irPassSum,
                    'failed' => (string) $irFailSum,
                ]),
                'days'       => $irDays,
            ],
        ];

        return view('dashboard/qc', [
            'title'         => lang('QualityLogistics.dashboard.qc_page_title'),
            'userName'      => session()->get('full_name') ?: 'Rina QC',
            'roleCode'      => 'qc_inspector',
            'userRole'      => session()->get('role_name') ?: lang('Nav.roles.qc_inspector'),
            'domainCode'    => 'D4',
            'activeMenu'    => 'dash_qc',
            'kpis'          => $kpis,
            'donut'         => $donut,
            'defects'       => $defects,
            'queues'        => $queues,
            'linePassRates' => $linePassRates,
            'summaryStrip'  => $summaryStrip,
            'trend'         => $trend,
            'breadcrumbs'   => [
                ['label' => lang('QualityLogistics.dashboard.qc_breadcrumb_home'), 'url' => site_url('dashboard/qc')],
                ['label' => lang('QualityLogistics.dashboard.qc_title'), 'url' => null],
            ],
        ]);
    }

    private function renderLogisticsDashboard(): string
    {
        $doService       = \Config\Services::deliveryOrder();
        $kpis            = $doService->getDashboardKpis();
        $openSalesOrders = $doService->getOpenSalesOrders();
        $doList          = $doService->getDeliveryOrderList(['limit' => 50]);

        $inTransitDos = array_values(array_filter(
            $doList,
            static fn (array $d): bool => ($d['status'] ?? '') === 'Kirim'
        ));

        return view('dashboard/logistics', [
            'title'           => lang('QualityLogistics.dashboard.log_page_title'),
            'userName'        => session()->get('full_name') ?: 'Tono Logistik',
            'roleCode'        => 'logistics',
            'userRole'        => session()->get('role_name') ?: 'Logistics Staff',
            'domainCode'      => 'D4',
            'activeMenu'      => 'dash_logistics',
            'notifCount'      => (int) ($kpis['transit_count'] ?? 0),
            'breadcrumbs'     => [
                ['label' => lang('QualityLogistics.dashboard.log_breadcrumb_home'), 'url' => site_url('dashboard/logistics')],
                ['label' => lang('QualityLogistics.dashboard.log_title'), 'url' => null],
            ],
            'kpis'            => $kpis,
            'openSalesOrders' => $openSalesOrders,
            'inTransitDos'    => $inTransitDos,
            'recentDos'       => array_slice($doList, 0, 8),
            'allDos'          => $doList,
        ]);
    }
}

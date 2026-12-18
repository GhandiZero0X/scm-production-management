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
        $roleCode = (string) session()->get('role_code');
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

        return redirect()->to($this->dashboards->urlForRole($roleCode));
    }

    public function role(string $slug)
    {
        $targetRole = $this->dashboards->roleForSlug($slug);
        if ($targetRole === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $roleCode = (string) session()->get('role_code');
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
                ->with('error', 'Dashboard itu bukan untuk peran Anda. Anda diarahkan ke dashboard peran Anda.');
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
            'title' => 'Dashboard ' . $definition['label'] . ' - PT Jatim Food Nusantara',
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
                ['label' => 'Utama', 'url' => $this->dashboards->urlForRole($roleCode)],
                ['label' => 'Dashboard ' . $definition['label'], 'url' => null],
            ],
        ]);
    }

    private function renderQcDashboard(): string
    {
        return view('dashboard/qc', [
            'title'       => 'Dashboard QC — Snack Kentang ERP',
            'userName'    => session()->get('full_name') ?: 'Rina QC',
            'roleCode'    => 'qc_inspector',
            'userRole'    => session()->get('role_name') ?: 'QC Inspector',
            'domainCode'  => 'D4',
            'activeMenu'  => 'dash_qc',
            'breadcrumbs' => [
                ['label' => 'Utama', 'url' => site_url('dashboard/qc')],
                ['label' => 'Dashboard QC', 'url' => null],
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
            'title'           => 'Dashboard Logistik — Snack Kentang ERP',
            'userName'        => session()->get('full_name') ?: 'Tono Logistik',
            'roleCode'        => 'logistics',
            'userRole'        => session()->get('role_name') ?: 'Logistics Staff',
            'domainCode'      => 'D4',
            'activeMenu'      => 'dash_logistics',
            'notifCount'      => (int) ($kpis['transit_count'] ?? 0),
            'breadcrumbs'     => [
                ['label' => 'Utama', 'url' => site_url('dashboard/logistics')],
                ['label' => 'Dashboard Logistik', 'url' => null],
            ],
            'kpis'            => $kpis,
            'openSalesOrders' => $openSalesOrders,
            'inTransitDos'    => $inTransitDos,
            'recentDos'       => array_slice($doList, 0, 8),
        ]);
    }
}

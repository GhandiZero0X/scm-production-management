<?php

namespace App\Controllers;

use App\Libraries\AuthService;
use App\Libraries\RoleDashboardService;
use App\Modules\D2\Controllers\WarehouseDashboardController;
use App\Modules\D3\Controllers\D3DashboardController;
use CodeIgniter\Exceptions\PageNotFoundException;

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
        if ($roleCode === 'warehouse') {
            return WarehouseDashboardController::renderDashboardView($this->request->getGet('age_filter'));
        }
        if ($roleCode === 'ppic_manager') {
            return D3DashboardController::renderPpicDashboard();
        }
        if ($roleCode === 'production') {
            return D3DashboardController::renderProductionDashboard();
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
            (new AuthService())->log(
                'DASHBOARD_ACCESS_DENIED',
                'FAILED',
                [
                    'id' => session()->get('user_id'),
                    'username' => session()->get('username'),
                    'role_code' => $roleCode,
                ],
                'Dashboard ' . $slug . ' ditolak untuk role ' . $roleCode,
                $this->request->getIPAddress(),
                $this->request->getUserAgent()->getAgentString()
            );

            return redirect()->to($this->dashboards->urlForRole($roleCode))
                ->with('error', 'Dashboard itu bukan untuk peran Anda. Anda diarahkan ke dashboard peran Anda.');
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
}

<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use App\Modules\D1\Services\ManagerDashboardService;

class ManagerDashboardController extends BaseController
{
    private ManagerDashboardService $dashboardService;

    public function __construct()
    {
        $this->dashboardService = new ManagerDashboardService();
    }

    public function index(): string
    {
        $data = $this->dashboardService->getDashboardData();

        $payload = array_merge($data, [
            'pageTitle'   => lang('Sales.dashboard.manager_title'),
            'activeMenu'  => 'dash_manager_sales',
            'roleCode'    => 'manager_sales',
            'breadcrumbs' => [
                ['label' => lang('Sales.dashboard.manager_bc_home')],
                ['label' => lang('Sales.dashboard.manager_title')],
            ],
        ]);

        return view('dashboard/manager_so', $payload);
    }
}

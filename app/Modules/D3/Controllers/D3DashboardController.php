<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Support\FinancialVisibility;
use Config\Services;

/**
 * Web UI Controller for PPIC Manager and Production Staff dashboards (Domain D3).
 */
class D3DashboardController extends BaseController
{
    public static function renderPpicDashboard(): string
    {
        $period = \App\Modules\D3\Services\D3DashboardService::normalizePeriod((string) Services::request()->getGet('period'));
        $dashboard = Services::d3Dashboard()->getPpicDashboardData($period);

        return view('dashboard/ppic', [
            'title'       => 'Dashboard PPIC Manager - PT Jatim Food Nusantara',
            'userName'    => session()->get('full_name') ?? 'Fajar PPIC',
            'roleCode'    => (string) (session()->get('role_code') ?? 'ppic_manager'),
            'userRole'    => session()->get('role_name') ?: 'PPIC Manager',
            'domainCode'  => 'D3',
            'activeMenu'  => 'dashboard',
            'dashboard'   => $dashboard,
            'badges'      => $dashboard['badges'] ?? [],
            'notifCount'  => (int) ($dashboard['notif_count'] ?? 0),
            'permissions' => session()->get('permissions') ?? [],
            'canPpicManage' => self::hasPermission('d3.ppic.manage'),
            'canProductionManage' => self::hasPermission('d3.production.manage'),
            'canQcInspect' => self::hasPermission('d4.qc.inspect'),
            'canViewBom' => self::hasPermission('d3.ppic.manage', 'd3.production.manage'),
            'canViewStandardCosts' => self::hasPermission('d3.ppic.manage', 'sys.master.manage'),
            'canViewFinancials' => FinancialVisibility::canViewCurrent(),
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => 'Utama', 'url' => site_url('dashboard/ppic')],
                ['label' => 'Dashboard PPIC Manager', 'url' => null],
            ],
        ]);
    }

    public static function renderProductionDashboard(): string
    {
        $period = \App\Modules\D3\Services\D3DashboardService::normalizePeriod((string) Services::request()->getGet('period'));
        $dashboard = FinancialVisibility::sanitize(Services::d3Dashboard()->getProductionDashboardData($period));

        return view('dashboard/production', [
            'title'       => 'Dashboard Production Staff - PT Jatim Food Nusantara',
            'userName'    => session()->get('full_name') ?? 'Budi Produksi',
            'roleCode'    => (string) (session()->get('role_code') ?? 'production'),
            'userRole'    => session()->get('role_name') ?: 'Production Staff',
            'domainCode'  => 'D3',
            'activeMenu'  => 'dashboard',
            'dashboard'   => $dashboard,
            'badges'      => $dashboard['badges'] ?? [],
            'notifCount'  => (int) ($dashboard['notif_count'] ?? 0),
            'permissions' => session()->get('permissions') ?? [],
            'canPpicManage' => self::hasPermission('d3.ppic.manage'),
            'canProductionManage' => self::hasPermission('d3.production.manage'),
            'canQcInspect' => self::hasPermission('d4.qc.inspect'),
            'canViewBom' => self::hasPermission('d3.ppic.manage', 'd3.production.manage'),
            'canViewStandardCosts' => self::hasPermission('d3.ppic.manage', 'sys.master.manage'),
            'canViewFinancials' => FinancialVisibility::canViewCurrent(),
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => 'Utama', 'url' => site_url('dashboard/production')],
                ['label' => 'Dashboard Production Staff', 'url' => null],
            ],
        ]);
    }

    private static function hasPermission(string ...$codes): bool
    {
        return array_intersect($codes, session()->get('permissions') ?? []) !== [];
    }
}

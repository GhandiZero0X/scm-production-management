<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Support\FinancialVisibility;
use Config\Services;

/**
 * Web UI controller for D3 dashboards.
 */
class D3DashboardController extends BaseController
{
    public static function renderPpicDashboard(): string
    {
        $period = \App\Modules\D3\Services\D3DashboardService::normalizePeriod((string) Services::request()->getGet('period'));
        $soLimit = \App\Modules\D3\Services\D3DashboardService::normalizeSoLimit(Services::request()->getGet('so_limit'));
        $dashboard = Services::d3Dashboard()->getPpicDashboardData($period, $soLimit);

        return view('dashboard/ppic', [
            'title'       => lang('Production.dashboard.crumb_dashboard') . ' - PT Jatim Food Nusantara',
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
                ['label' => lang('Production.dashboard.crumb_main'), 'url' => site_url('dashboard/ppic')],
                ['label' => lang('Production.dashboard.crumb_dashboard'), 'url' => null],
            ],
        ]);
    }

    public static function renderProductionDashboard(): string
    {
        $period = \App\Modules\D3\Services\D3DashboardService::normalizePeriod((string) Services::request()->getGet('period'));
        $soLimit = \App\Modules\D3\Services\D3DashboardService::normalizeSoLimit(Services::request()->getGet('so_limit'));
        $dashboard = FinancialVisibility::sanitize(Services::d3Dashboard()->getProductionDashboardData($period, $soLimit));

        return view('dashboard/production', [
            'title'       => lang('Production.dashboard.crumb_dashboard') . ' - PT Jatim Food Nusantara',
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
                ['label' => lang('Production.dashboard.crumb_main'), 'url' => site_url('dashboard/production')],
                ['label' => lang('Production.dashboard.crumb_dashboard'), 'url' => null],
            ],
        ]);
    }

    private static function hasPermission(string ...$codes): bool
    {
        return array_intersect($codes, session()->get('permissions') ?? []) !== [];
    }
}

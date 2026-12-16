<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use Config\Services;

/**
 * Web UI Controller for PPIC Manager and Production Staff dashboards (Domain D3).
 */
class D3DashboardController extends BaseController
{
    public static function renderPpicDashboard(): string
    {
        $dashboard = Services::d3Dashboard()->getPpicDashboardData();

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
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => 'Utama', 'url' => site_url('dashboard/ppic')],
                ['label' => 'Dashboard PPIC Manager', 'url' => null],
            ],
        ]);
    }

    public static function renderProductionDashboard(): string
    {
        $dashboard = Services::d3Dashboard()->getProductionDashboardData();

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
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => 'Utama', 'url' => site_url('dashboard/production')],
                ['label' => 'Dashboard Production Staff', 'url' => null],
            ],
        ]);
    }
}

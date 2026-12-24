<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use Config\Services;

class AdminDashboardController extends BaseController
{
    public function index(): string
    {
        return self::renderDashboardView();
    }

    public static function renderDashboardView(): string
    {
        $dashboard = Services::adminDashboard()->getDashboardData();

        return view('admin/dashboard', [
            'title'       => lang('Admin.dashboard.page_title'),
            'userName'    => session()->get('full_name') ?? 'Andi Pratama',
            'roleCode'    => 'admin_master',
            'userRole'    => session()->get('role_name') ?: lang('Nav.roles.admin_master'),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'dashboard',
            'dashboard'   => $dashboard,
            'notifCount'  => (int) ($dashboard['notif_count'] ?? 0),
            'permissions' => session()->get('permissions') ?? [],
            'error'       => session()->getFlashdata('error'),
            'success'     => session()->getFlashdata('success'),
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.main'), 'url' => site_url('dashboard/admin')],
                ['label' => lang('Nav.items.dash_admin'), 'url' => null],
            ],
        ]);
    }
}

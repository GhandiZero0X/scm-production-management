<?php

namespace App\Controllers;

class Dashboard extends BaseController
{
    public function index()
    {
        return view('dashboard/index', [
            'title' => 'Dashboard - PT Jatim Food Nusantara',
            'userName' => session()->get('full_name'),
            'roleCode' => session()->get('role_code'),
            'userRole' => session()->get('role_name'),
            'domainCode' => session()->get('domain_code') ?? 'SYS',
            'activeMenu' => 'dashboard',
            'breadcrumbs' => [
                ['label' => 'Utama', 'url' => site_url('dashboard')],
                ['label' => 'Dashboard', 'url' => null],
            ],
        ]);
    }
}

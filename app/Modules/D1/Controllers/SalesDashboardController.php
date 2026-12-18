<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use App\Modules\D1\Services\SalesDashboardService;

class SalesDashboardController extends BaseController
{
    public function index(): string
    {
        $service = new SalesDashboardService();
        $data    = $service->getDashboardData();

        $payload = array_merge($data, [
            'pageTitle'   => 'Dashboard Sales Staff',
            'activeMenu'  => 'dash_sales',
            'roleCode'    => 'sales',
            'breadcrumbs' => [
                ['label' => 'Utama'],
                ['label' => 'Dashboard Sales Staff'],
            ],
        ]);

        return view('dashboard/sales', $payload);
    }
}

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

        $repo             = new \App\Modules\D1\Repositories\SalesOrderRepository();
        $creditSvc        = new \App\Modules\D1\Services\CreditExposureService();
        $draftOrders      = $repo->searchOrders(['status' => 'Draft']);
        $creditHeldDrafts = [];
        foreach ($draftOrders as $ord) {
            $r = $creditSvc->getDraftReadiness($ord);
            if ($r['state'] !== 'NORMAL') {
                $creditHeldDrafts[] = [
                    'id'              => (int) $ord['id'],
                    'so_number'       => (string) ($ord['so_number'] ?? ''),
                    'customer_name'   => (string) ($ord['customer_name'] ?? ''),
                    'state'           => $r['state'],
                    'label'           => $r['label'],
                    'shortage_amount' => $r['shortage_amount'],
                ];
            }
        }

        $payload = array_merge($data, [
            'pageTitle'        => lang('Sales.dashboard.sales_page_title'),
            'activeMenu'       => 'dash_sales',
            'roleCode'         => 'sales',
            'creditHeldDrafts' => $creditHeldDrafts,
            'breadcrumbs'      => [
                ['label' => lang('Nav.groups.main')],
                ['label' => lang('Sales.dashboard.sales_page_title')],
            ],
        ]);

        return view('dashboard/sales', $payload);
    }
}

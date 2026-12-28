<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RoleDashboardService;
use App\Modules\D2\Exceptions\DomainValidationException;
use Config\Services;

/**
 * Web UI Controller for Rekap Saldo Batch (GET warehouse/batch-balances).
 */
class BatchBalanceController extends BaseController
{
    public function index(): string
    {
        $rawWarehouse = strtoupper(trim((string) ($this->request->getGet('warehouse_code') ?? '')));
        $rawAgeStatus = strtolower(str_replace('-', '_', trim((string) ($this->request->getGet('age_status') ?? 'all'))));
        $rawDisp      = trim((string) ($this->request->getGet('reject_disposition') ?? 'all'));

        $filters = [
            'warehouse_code'     => $rawWarehouse === 'ALL' ? '' : $rawWarehouse,
            'search'             => trim((string) ($this->request->getGet('search') ?? $this->request->getGet('q') ?? '')),
            'age_status'         => $rawAgeStatus === '' ? 'all' : $rawAgeStatus,
            'reject_disposition' => $rawDisp === '' ? 'all' : $rawDisp,
            'page'               => max(1, (int) ($this->request->getGet('page') ?? 1)),
            'per_page'           => 200,
        ];

        $filterError = null;
        $result      = [
            'items'            => [],
            'item_groups'      => [],
            'warehouse_counts' => [
                'ALL'       => 0,
                'WH-RM'     => 0,
                'WH-PROD'   => 0,
                'WH-FG'     => 0,
                'WH-DEFECT' => 0,
            ],
            'filters'          => $filters,
            'as_of_date'       => null,
            'pagination'       => [
                'page'        => 1,
                'per_page'    => 200,
                'total'       => 0,
                'total_pages' => 0,
                'from'        => 0,
                'to'          => 0,
            ],
        ];

        try {
            $result = Services::batchBalanceRecap()->getBatchRecap($filters);
        } catch (DomainValidationException $e) {
            $filterError = $e->getMessage();
        }

        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $roleCode === 'warehouse'
            ? Services::warehouseDashboard()->getSidebarSummary()
            : ['badges' => [], 'notif_count' => 0];

        return view('warehouse/batch_balances/index', [
            'title'        => lang('Warehouse.batch_balances.title') . ' - PT Jatim Food Nusantara',
            'userName'     => session()->get('full_name'),
            'roleCode'     => $roleCode,
            'userRole'     => session()->get('role_name'),
            'domainCode'   => 'D2',
            'activeMenu'   => 'd2_stock_card',
            'stockSubMenu' => 'batch_balances',
            'dashboardUrl' => $dashUrl,
            'badges'       => $sidebar['badges'],
            'notifCount'   => $sidebar['notif_count'],
            'canExport'    => in_array($roleCode, ['warehouse', 'ppic_manager'], true),
            'breadcrumbs'  => [
                ['label' => lang('Warehouse.batch_balances.crumb_group'), 'url' => $dashUrl],
                ['label' => lang('Warehouse.batch_balances.title'), 'url' => null],
            ],
            'filters'      => $filters,
            'filterError'  => $filterError,
            'result'       => $result,
            'error'        => session()->getFlashdata('error'),
            'infoMessage'  => session()->getFlashdata('info'),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RoleDashboardService;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Web UI & AJAX Controller for Dashboard Gudang & Monitoring Umur Stok (GET warehouse/dashboard).
 */
class WarehouseDashboardController extends BaseController
{
    use ApiResponseTrait;

    private const VALID_AGE_FILTERS = ['all', 'NEAR_EXPIRY', 'EXPIRED', 'AKTIF'];

    public function index(): string
    {
        return self::renderDashboardView($this->request->getGet('age_filter'));
    }

    /**
     * Shared view renderer for both GET warehouse/dashboard and GET dashboard (role_code === 'warehouse').
     */
    public static function renderDashboardView(mixed $rawAgeFilter = null): string
    {
        $ageFilter = trim((string) ($rawAgeFilter ?? 'all'));
        if (! in_array($ageFilter, self::VALID_AGE_FILTERS, true)) {
            $ageFilter = 'all';
        }

        $dashboard = Services::warehouseDashboard()->getDashboardData();
        $roleCode  = (string) (session()->get('role_code') ?? 'warehouse');
        $dashUrl   = $roleCode === 'warehouse'
            ? site_url('warehouse/dashboard')
            : (new RoleDashboardService())->urlForRole($roleCode);

        $roleLabels = [
            'warehouse'    => lang('Warehouse.dashboard.role_warehouse'),
            'ppic_manager' => lang('Warehouse.dashboard.role_ppic_manager'),
            'production'   => lang('Warehouse.dashboard.role_production'),
        ];

        return view('dashboard/warehouse', [
            'title'        => lang('Warehouse.dashboard.page_title'),
            'userName'     => session()->get('full_name') ?? 'Agus Gudang',
            'roleCode'     => $roleCode,
            'userRole'     => session()->get('role_name') ?: ($roleLabels[$roleCode] ?? lang('Warehouse.dashboard.role_warehouse')),
            'domainCode'   => 'D2',
            'activeMenu'   => 'dashboard',
            'dashboardUrl' => $dashUrl,
            'breadcrumbs'  => [
                ['label' => lang('Warehouse.dashboard.breadcrumb_root'), 'url' => $dashUrl],
                ['label' => lang('Warehouse.dashboard.title'), 'url' => null],
            ],
            'dashboard'    => $dashboard,
            'badges'       => $dashboard['badges'],
            'notifCount'   => (int) ($dashboard['queues']['total_queue'] ?? 0),
            'ageFilter'    => $ageFilter,
            'error'        => session()->getFlashdata('error'),
            'infoMessage'  => session()->getFlashdata('info'),
        ]);
    }

    /**
     * AJAX endpoint for switching 7-day mutation trend between WH-RM and WH-FG.
     */
    public function mutationTrend(): ResponseInterface
    {
        try {
            $warehouseCode = strtoupper(trim((string) ($this->request->getGet('warehouse_code') ?? 'WH-RM')));
            $data          = Services::warehouseDashboard()->getMutationTrend($warehouseCode);

            return $this->response
                ->setStatusCode(200)
                ->setContentType('application/json', 'utf-8')
                ->setJSON([
                    'status'  => 'success',
                    'message' => lang('Warehouse.dashboard.trend_loaded_msg'),
                    'data'    => $data,
                    'meta'    => [
                        'timestamp' => \App\Libraries\AppClock::isoNowWib(),
                        'domain'    => 'D2',
                    ],
                ]);
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }
}

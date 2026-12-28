<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RoleDashboardService;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * Web UI & AJAX Controller for Receiving Bahan Baku (warehouse/receiving).
 */
class ReceivingRmController extends BaseController
{
    use ApiResponseTrait;

    public function index(): string
    {
        $filters = [
            'q'           => trim((string) ($this->request->getGet('q') ?? '')),
            'location_id' => trim((string) ($this->request->getGet('location_id') ?? '')),
            'start_date'  => trim((string) ($this->request->getGet('start_date') ?? '')),
            'end_date'    => trim((string) ($this->request->getGet('end_date') ?? '')),
            'page'        => max(1, (int) ($this->request->getGet('page') ?? 1)),
            'per_page'    => 10,
        ];

        $service     = Services::receivingRm();
        $filterError = null;

        try {
            $result = $service->listReceivings($filters);
        } catch (DomainValidationException $e) {
            $filterError = $e->getMessage();
            $result      = [
                'items'      => [],
                'pagination' => [
                    'page'        => 1,
                    'per_page'    => 10,
                    'total'       => 0,
                    'total_pages' => 0,
                    'from'        => 0,
                    'to'          => 0,
                ],
                'kpi'       => $service->getKpiSummary(),
                'locations' => $service->getWhRmLocations(false),
            ];
        }

        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $this->resolveSidebar($roleCode);

        return view('warehouse/receiving/index', [
            'title'        => lang('Warehouse.receiving.index_page_title'),
            'userName'     => session()->get('full_name'),
            'roleCode'     => $roleCode,
            'userRole'     => session()->get('role_name'),
            'domainCode'   => 'D2',
            'activeMenu'   => 'd2_receiving',
            'dashboardUrl' => $dashUrl,
            'badges'       => $sidebar['badges'],
            'notifCount'   => $sidebar['notif_count'],
            'canCreate'    => $roleCode === 'warehouse',
            'breadcrumbs'  => [
                ['label' => lang('Warehouse.receiving.breadcrumb_parent'), 'url' => $dashUrl],
                ['label' => lang('Warehouse.receiving.breadcrumb_receiving'), 'url' => null],
            ],
            'filters'      => $filters,
            'filterError'  => $filterError,
            'result'       => $result,
            'infoMessage'  => session()->getFlashdata('info'),
        ]);
    }

    public function create(): string
    {
        $formData = Services::receivingRm()->getCreateFormData();
        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $this->resolveSidebar($roleCode);

        return view('warehouse/receiving/create', [
            'title'        => lang('Warehouse.receiving.create_page_title'),
            'userName'     => session()->get('full_name'),
            'roleCode'     => $roleCode,
            'userRole'     => session()->get('role_name'),
            'domainCode'   => 'D2',
            'activeMenu'   => 'd2_receiving',
            'dashboardUrl' => $dashUrl,
            'badges'       => $sidebar['badges'],
            'notifCount'   => $sidebar['notif_count'],
            'breadcrumbs'  => [
                ['label' => lang('Warehouse.receiving.breadcrumb_receiving'), 'url' => site_url('warehouse/receiving')],
                ['label' => lang('Warehouse.receiving.breadcrumb_create'), 'url' => null],
            ],
            'formData'     => $formData,
        ]);
    }

    public function store(): ResponseInterface
    {
        try {
            $payload = $this->request->getJSON(true);
            if (! is_array($payload)) {
                $post    = $this->request->getPost();
                $payload = is_array($post) ? $post : [];
            }

            $idempotencyKey = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
            if ($idempotencyKey === '' && isset($payload['idempotency_key'])) {
                $idempotencyKey = trim((string) $payload['idempotency_key']);
            }

            $actorId = (int) (session()->get('user_id') ?? 0);
            $context = [
                'actor_username' => session()->get('username'),
                'role_code'      => session()->get('role_code'),
                'ip_address'     => $this->request->getIPAddress(),
                'user_agent'     => $this->request->getUserAgent()->getAgentString(),
            ];

            $created = Services::receivingRm()->createReceiving(
                $payload,
                $actorId,
                $idempotencyKey !== '' ? $idempotencyKey : null,
                $context
            );

            $created['redirect_url'] = site_url('warehouse/receiving/' . $created['id']);

            $response = $this->apiCreated(
                $created,
                lang('Warehouse.receiving.flash_posted', ['doc' => $created['receiving_number']]),
                'D2'
            );

            return $response->setHeader('X-CSRF-TOKEN', csrf_hash());
        } catch (Throwable $e) {
            $response = $this->apiFromException($e);

            return $response->setHeader('X-CSRF-TOKEN', csrf_hash());
        }
    }

    public function show(int $id): string
    {
        $receiving = Services::receivingRm()->getReceivingDetail($id);
        if ($receiving === null) {
            throw PageNotFoundException::forPageNotFound(lang('Warehouse.receiving.err_not_found', ['id' => $id]));
        }

        $roleCode = (string) session()->get('role_code');
        $dashUrl  = (new RoleDashboardService())->urlForRole($roleCode);
        $sidebar  = $this->resolveSidebar($roleCode);

        return view('warehouse/receiving/show', [
            'title'        => lang('Warehouse.receiving.show_page_title', ['doc' => $receiving['receiving_number']]),
            'userName'     => session()->get('full_name'),
            'roleCode'     => $roleCode,
            'userRole'     => session()->get('role_name'),
            'domainCode'   => 'D2',
            'activeMenu'   => 'd2_receiving',
            'dashboardUrl' => $dashUrl,
            'badges'       => $sidebar['badges'],
            'notifCount'   => $sidebar['notif_count'],
            'breadcrumbs'  => [
                ['label' => lang('Warehouse.receiving.breadcrumb_receiving'), 'url' => site_url('warehouse/receiving')],
                ['label' => lang('Warehouse.receiving.breadcrumb_detail', ['doc' => $receiving['receiving_number']]), 'url' => null],
            ],
            'receiving'    => $receiving,
        ]);
    }

    /**
     * @return array{badges: array<string, int>, notif_count: int}
     */
    private function resolveSidebar(string $roleCode): array
    {
        if ($roleCode === 'warehouse') {
            return Services::warehouseDashboard()->getSidebarSummary();
        }

        return ['badges' => [], 'notif_count' => 0];
    }
}

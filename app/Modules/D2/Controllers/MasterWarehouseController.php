<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RoleDashboardService;
use App\Modules\D2\Services\WarehouseMasterService;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * Web UI Controller for Master Gudang & Lokasi (master/warehouses).
 * - Read: admin_master, warehouse, ppic_manager
 * - Write (CRUD/Nonaktif): strictly admin_master only (VAL-023)
 */
class MasterWarehouseController extends BaseController
{
    use ApiResponseTrait;

    private WarehouseMasterService $masterService;

    public function __construct(?WarehouseMasterService $masterService = null)
    {
        $this->masterService = $masterService ?? Services::warehouseMaster();
    }

    public function index(): string
    {
        $warehouses = Services::warehouseQuery()->listWithLocations(['include_locations' => true]);

        $selectedCode = strtoupper(trim((string) ($this->request->getGet('warehouse_code') ?? '')));
        $validCodes   = array_column($warehouses, 'code');
        if ($selectedCode === '' || ! in_array($selectedCode, $validCodes, true)) {
            $selectedCode = $warehouses[0]['code'] ?? 'WH-RM';
        }

        $roleCode         = (string) session()->get('role_code');
        $canManage        = $roleCode === 'admin_master';
        $isReadOnly       = ! $canManage;
        $dashUrl          = (new RoleDashboardService())->urlForRole($roleCode);
        $canViewStockCard = in_array($roleCode, ['warehouse', 'ppic_manager', 'production'], true);
        $sidebar          = $roleCode === 'warehouse'
            ? Services::warehouseDashboard()->getSidebarSummary()
            : ['badges' => [], 'notif_count' => 0];

        $activeWarehouses = array_values(array_filter(
            $warehouses,
            static fn (array $wh): bool => ! empty($wh['is_active'])
        ));

        return view('d2/warehouses/index', [
            'title'            => lang('Admin.warehouses.page_title'),
            'userName'         => session()->get('full_name'),
            'roleCode'         => $roleCode,
            'userRole'         => session()->get('role_name'),
            'domainCode'       => 'D2',
            'activeMenu'       => $canManage ? 'admin_warehouses' : 'wh_master_ref',
            'dashboardUrl'     => $dashUrl,
            'badges'           => $sidebar['badges'],
            'notifCount'       => $sidebar['notif_count'],
            'breadcrumbs'      => [
                ['label' => $canManage ? lang('Admin.warehouses.bc_group_admin') : lang('Admin.warehouses.bc_group_ref'), 'url' => $dashUrl],
                ['label' => lang('Admin.warehouses.bc_label'), 'url' => null],
            ],
            'warehouses'       => $warehouses,
            'activeWarehouses' => $activeWarehouses,
            'selectedCode'     => $selectedCode,
            'canViewStockCard' => $canViewStockCard,
            'canManage'        => $canManage,
            'isReadOnly'       => $isReadOnly,
            'error'            => session()->getFlashdata('error'),
            'infoMessage'      => session()->getFlashdata('info'),
        ]);
    }

    public function storeWarehouse(): ResponseInterface
    {
        try {
            $created = $this->masterService->createWarehouse($this->extractPayload(), $this->resolveActor());

            return $this->withCsrfHeader($this->apiCreated($created, lang('Admin.warehouses.flash_wh_created')));
        } catch (Throwable $e) {
            return $this->withCsrfHeader($this->apiFromException($e));
        }
    }

    public function updateWarehouse(int $id): ResponseInterface
    {
        try {
            $updated = $this->masterService->updateWarehouse($id, $this->extractPayload(), $this->resolveActor());

            return $this->withCsrfHeader($this->apiSuccess($updated, lang('Admin.warehouses.flash_wh_updated')));
        } catch (Throwable $e) {
            return $this->withCsrfHeader($this->apiFromException($e));
        }
    }

    public function updateWarehouseStatus(int $id): ResponseInterface
    {
        try {
            $payload  = $this->extractPayload();
            $isActive = filter_var($payload['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $updated  = $this->masterService->setWarehouseStatus($id, $isActive, $this->resolveActor());
            $msg      = $isActive ? lang('Admin.warehouses.flash_wh_activated') : lang('Admin.warehouses.flash_wh_deactivated');

            return $this->withCsrfHeader($this->apiSuccess($updated, $msg));
        } catch (Throwable $e) {
            return $this->withCsrfHeader($this->apiFromException($e));
        }
    }

    public function toggleWarehouseStatus(int $id): ResponseInterface
    {
        try {
            $updated = $this->masterService->toggleWarehouseStatus($id, $this->resolveActor());
            $msg     = ! empty($updated['is_active']) ? lang('Admin.warehouses.flash_wh_activated') : lang('Admin.warehouses.flash_wh_deactivated');

            return $this->withCsrfHeader($this->apiSuccess($updated, $msg));
        } catch (Throwable $e) {
            return $this->withCsrfHeader($this->apiFromException($e));
        }
    }

    public function storeLocation(): ResponseInterface
    {
        try {
            $created = $this->masterService->createLocation($this->extractPayload(), $this->resolveActor());

            return $this->withCsrfHeader($this->apiCreated($created, lang('Admin.warehouses.flash_loc_created')));
        } catch (Throwable $e) {
            return $this->withCsrfHeader($this->apiFromException($e));
        }
    }

    public function updateLocation(int $id): ResponseInterface
    {
        try {
            $updated = $this->masterService->updateLocation($id, $this->extractPayload(), $this->resolveActor());

            return $this->withCsrfHeader($this->apiSuccess($updated, lang('Admin.warehouses.flash_loc_updated')));
        } catch (Throwable $e) {
            return $this->withCsrfHeader($this->apiFromException($e));
        }
    }

    public function updateLocationStatus(int $id): ResponseInterface
    {
        try {
            $payload  = $this->extractPayload();
            $isActive = filter_var($payload['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $updated  = $this->masterService->setLocationStatus($id, $isActive, $this->resolveActor());
            $msg      = $isActive ? lang('Admin.warehouses.flash_loc_activated') : lang('Admin.warehouses.flash_loc_deactivated');

            return $this->withCsrfHeader($this->apiSuccess($updated, $msg));
        } catch (Throwable $e) {
            return $this->withCsrfHeader($this->apiFromException($e));
        }
    }

    public function toggleLocationStatus(int $id): ResponseInterface
    {
        try {
            $updated = $this->masterService->toggleLocationStatus($id, $this->resolveActor());
            $msg     = ! empty($updated['is_active']) ? lang('Admin.warehouses.flash_loc_activated') : lang('Admin.warehouses.flash_loc_deactivated');

            return $this->withCsrfHeader($this->apiSuccess($updated, $msg));
        } catch (Throwable $e) {
            return $this->withCsrfHeader($this->apiFromException($e));
        }
    }

    public function deleteNotAllowed(): ResponseInterface
    {
        return $this->withCsrfHeader($this->apiError(
            'VAL-003',
            lang('Admin.warehouses.flash_delete_forbidden'),
            405
        ));
    }

    public function writeForbidden(): ResponseInterface
    {
        $message = lang('Admin.warehouses.flash_write_forbidden');
        if ($this->request->isAJAX() || str_contains((string) $this->request->getHeaderLine('Accept'), 'application/json')) {
            return $this->apiError('VAL-023', $message, 403);
        }

        return $this->response
            ->setStatusCode(403)
            ->setContentType('text/html', 'utf-8')
            ->setBody('<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>' . esc(lang('Admin.warehouses.forbidden_title')) . '</title></head><body style="font-family:sans-serif;padding:40px;color:#2B2622;"><h1>' . esc(lang('Admin.warehouses.forbidden_heading')) . '</h1><p>' . esc($message) . '</p></body></html>');
    }

    /**
     * @return array<string, mixed>
     */
    private function extractPayload(): array
    {
        if (str_contains((string) $this->request->getHeaderLine('Content-Type'), 'application/json')) {
            $decoded = $this->request->getJSON(true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $raw = $this->request->getRawInput();
        if ($raw !== []) {
            return $raw;
        }

        $post = $this->request->getPost();

        return is_array($post) ? $post : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveActor(): array
    {
        $session = Services::session();

        return [
            'user_id'        => (int) ($session->get('user_id') ?? 0),
            'username'       => (string) ($session->get('username') ?? ''),
            'actor_username' => (string) ($session->get('username') ?? ''),
            'role_code'      => (string) ($session->get('role_code') ?? ''),
            'source'         => 'app',
        ];
    }

    private function withCsrfHeader(ResponseInterface $response): ResponseInterface
    {
        if (function_exists('csrf_hash')) {
            $response->setHeader('X-CSRF-TOKEN', csrf_hash());
        }

        return $response;
    }
}

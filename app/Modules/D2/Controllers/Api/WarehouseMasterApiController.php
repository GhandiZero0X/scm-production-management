<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D2\Services\WarehouseMasterService;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * REST API v1 write controller for Master Gudang & Lokasi (Domain D2).
 * Strictly restricted to `admin_master` via RBAC filter + WarehouseMasterService.
 */
class WarehouseMasterApiController extends BaseController
{
    use ApiResponseTrait;

    private WarehouseMasterService $service;

    public function __construct(?WarehouseMasterService $service = null)
    {
        $this->service = $service ?? Services::warehouseMaster();
    }

    public function storeWarehouse(): ResponseInterface
    {
        try {
            $created = $this->service->createWarehouse($this->extractPayload(), $this->resolveActor());

            return $this->apiCreated($created, lang('Admin.warehouses.flash_wh_created'));
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function updateWarehouse(int $id): ResponseInterface
    {
        try {
            $updated = $this->service->updateWarehouse($id, $this->extractPayload(), $this->resolveActor());

            return $this->apiSuccess($updated, lang('Admin.warehouses.flash_wh_updated'));
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function updateWarehouseStatus(int $id): ResponseInterface
    {
        try {
            $payload  = $this->extractPayload();
            $isActive = filter_var($payload['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $updated  = $this->service->setWarehouseStatus($id, $isActive, $this->resolveActor());
            $msg      = $isActive ? lang('Admin.warehouses.flash_wh_activated') : lang('Admin.warehouses.flash_wh_deactivated');

            return $this->apiSuccess($updated, $msg);
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function toggleWarehouseStatus(int $id): ResponseInterface
    {
        try {
            $updated = $this->service->toggleWarehouseStatus($id, $this->resolveActor());
            $msg     = ! empty($updated['is_active']) ? lang('Admin.warehouses.flash_wh_activated') : lang('Admin.warehouses.flash_wh_deactivated');

            return $this->apiSuccess($updated, $msg);
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function storeLocation(): ResponseInterface
    {
        try {
            $created = $this->service->createLocation($this->extractPayload(), $this->resolveActor());

            return $this->apiCreated($created, lang('Admin.warehouses.flash_loc_created'));
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function updateLocation(int $id): ResponseInterface
    {
        try {
            $updated = $this->service->updateLocation($id, $this->extractPayload(), $this->resolveActor());

            return $this->apiSuccess($updated, lang('Admin.warehouses.flash_loc_updated'));
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function updateLocationStatus(int $id): ResponseInterface
    {
        try {
            $payload  = $this->extractPayload();
            $isActive = filter_var($payload['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $updated  = $this->service->setLocationStatus($id, $isActive, $this->resolveActor());
            $msg      = $isActive ? lang('Admin.warehouses.flash_loc_activated') : lang('Admin.warehouses.flash_loc_deactivated');

            return $this->apiSuccess($updated, $msg);
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function toggleLocationStatus(int $id): ResponseInterface
    {
        try {
            $updated = $this->service->toggleLocationStatus($id, $this->resolveActor());
            $msg     = ! empty($updated['is_active']) ? lang('Admin.warehouses.flash_loc_activated') : lang('Admin.warehouses.flash_loc_deactivated');

            return $this->apiSuccess($updated, $msg);
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function deleteNotAllowed(): ResponseInterface
    {
        return $this->apiError(
            'VAL-003',
            lang('Admin.warehouses.flash_delete_forbidden'),
            405
        );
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
            'source'         => 'api',
        ];
    }
}

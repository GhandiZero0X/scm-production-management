<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Api\V1;

use App\Contracts\Sys\RbacServiceInterface;
use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Modules\Core\Services\IdempotencyGuard;
use Modules\Core\Traits\ApiResponseTrait;

class RbacApiController extends BaseController
{
    use ApiResponseTrait;

    private RbacServiceInterface $rbac;
    private IdempotencyGuard $idempotencyGuard;

    public function __construct(
        ?RbacServiceInterface $rbac = null,
        ?IdempotencyGuard $idempotencyGuard = null
    ) {
        $this->rbac             = $rbac ?? Services::rbacService();
        $this->idempotencyGuard = $idempotencyGuard ?? Services::coreIdempotencyGuard();
    }

    public function rolePermissions(int $roleId): ResponseInterface
    {
        try {
            $items = $this->rbac->getPermissionsByRole($roleId);

            return $this->jsonSuccess([
                'role_id'     => $roleId,
                'permissions' => $items,
            ], 'Daftar hak akses peran berhasil dimuat.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    public function syncRolePermissions(int $roleId): ResponseInterface
    {
        try {
            $idempotencyKey = (string) $this->request->getHeaderLine('Idempotency-Key');
            $this->idempotencyGuard->ensureUnique('rbac_sync_' . $roleId, $idempotencyKey);

            $body          = $this->request->getJSON(true) ?? $this->request->getPost();
            $permissionIds = is_array($body) ? (array) ($body['permission_ids'] ?? []) : [];

            $this->rbac->syncRolePermissions($roleId, $permissionIds);

            return $this->jsonSuccess([
                'role_id'        => $roleId,
                'permission_ids' => array_map('intval', $permissionIds),
            ], 'Pembagian hak akses berhasil diperbarui.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }
}

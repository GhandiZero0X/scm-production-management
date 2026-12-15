<?php

namespace Modules\Core\Controllers\Api\V1;

use App\Controllers\BaseController;
use Modules\Core\Contracts\RbacContractInterface;
use Modules\Core\Exceptions\DomainException;
use Modules\Core\Services\RolePermissionService;

class RbacApiController extends BaseController
{
    public function __construct(
        private readonly RbacContractInterface $rbac = new RolePermissionService()
    ) {}

    public function rolePermissions(int $roleId)
    {
        try {
            $items = $this->rbac->getPermissionsByRole($roleId);

            return $this->response->setStatusCode(200)->setJSON([
                'status'  => 'success',
                'message' => 'Daftar hak akses peran berhasil dimuat.',
                'data'    => [
                    'role_id'     => $roleId,
                    'permissions' => $items,
                ],
                'meta'    => [
                    'timestamp' => date('c'),
                    'domain'    => 'SYS',
                ],
            ]);
        } catch (DomainException $e) {
            return $this->response->setStatusCode($e->httpStatus)->setJSON([
                'status'     => 'error',
                'error_code' => $e->errorCode,
                'message'    => $e->getMessage(),
                'errors'     => [],
            ]);
        } catch (\Throwable) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'VAL-004',
                'message'    => 'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
                'errors'     => [],
            ]);
        }
    }

    public function syncRolePermissions(int $roleId)
    {
        $idempotencyKey = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
        if ($idempotencyKey === '') {
            return $this->response->setStatusCode(400)->setJSON([
                'status'     => 'error',
                'error_code' => 'VAL-001',
                'message'    => 'Header Idempotency-Key wajib disertakan pada operasi tulis.',
                'errors'     => ['Idempotency-Key' => ['Wajib diisi.']],
            ]);
        }

        $cache    = cache();
        $cacheKey = 'idem_rbac_sync_' . hash('sha256', $roleId . '_' . $idempotencyKey);
        if ($cache->get($cacheKey)) {
            return $this->response->setStatusCode(409)->setJSON([
                'status'     => 'error',
                'error_code' => 'VAL-086',
                'message'    => 'Permintaan duplikat ditolak (Idempotency-Key sudah diproses).',
                'errors'     => [],
            ]);
        }

        $body          = $this->request->getJSON(true) ?? $this->request->getPost();
        $permissionIds = $body['permission_ids'] ?? [];

        try {
            $this->rbac->syncRolePermissions($roleId, (array) $permissionIds);
            $cache->save($cacheKey, 1, 300);

            return $this->response->setStatusCode(200)->setJSON([
                'status'  => 'success',
                'message' => 'Pembagian hak akses berhasil diperbarui.',
                'data'    => [
                    'role_id'        => $roleId,
                    'permission_ids' => array_map('intval', (array) $permissionIds),
                ],
                'meta'    => [
                    'timestamp' => date('c'),
                    'domain'    => 'SYS',
                ],
            ]);
        } catch (DomainException $e) {
            return $this->response->setStatusCode($e->httpStatus)->setJSON([
                'status'     => 'error',
                'error_code' => $e->errorCode,
                'message'    => $e->getMessage(),
                'errors'     => [],
            ]);
        } catch (\Throwable) {
            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'VAL-004',
                'message'    => 'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
                'errors'     => [],
            ]);
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\RbacServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\RolePermissionRepository;
use Modules\Core\Traits\TransactionalServiceTrait;

class RolePermissionService implements RbacServiceInterface
{
    use TransactionalServiceTrait;

    /**
     * SRS v11 Tabel 2.3: Admin Master Data dilarang memiliki hak akses tulis pada UC-06 Master BOM.
     *
     * @var list<string>
     */
    private const ADMIN_FORBIDDEN_BOM_PERMISSIONS = [
        'd3.ppic.manage',
        'd3.bom.create',
        'd3.bom.update',
        'd3.bom.write',
        'd3.bom.manage',
    ];

    private RolePermissionRepository $repo;
    private AuditLogServiceInterface $audit;
    private BaseConnection $db;

    public function __construct(
        ?RolePermissionRepository $repo = null,
        ?AuditLogServiceInterface $audit = null,
        ?BaseConnection $db = null
    ) {
        $this->repo  = $repo ?? new RolePermissionRepository($db);
        $this->db    = $db ?? $this->repo->connection();
        $this->audit = $audit ?? Services::auditLog();
    }

    public function hasPermission(int $roleId, string $permissionCode): bool
    {
        $codes = array_column($this->getPermissionsByRole($roleId), 'code');

        return in_array($permissionCode, $codes, true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getPermissionsByRole(int $roleId): array
    {
        $role = $this->repo->getRoleById($roleId);
        if ($role === null) {
            throw DomainValidationException::unprocessable('VAL-012', 'Level tidak valid.');
        }

        $assignedIds = $this->repo->getPermissionIdsByRole($roleId);
        if ($assignedIds === []) {
            return [];
        }

        return array_values(array_filter(
            $this->repo->getAllPermissions(),
            static fn(array $p): bool => in_array((int) $p['id'], $assignedIds, true)
        ));
    }

    /**
     * @param list<int|string>          $permissionIds
     * @param array<string, mixed>|null $actor
     */
    public function syncRolePermissions(int $roleId, array $permissionIds, ?array $actor = null): void
    {
        $role = $this->repo->getRoleById($roleId);
        if ($role === null) {
            throw DomainValidationException::unprocessable('VAL-012', 'Level tidak valid.');
        }

        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $permissionIds),
            static fn(int $id): bool => $id > 0
        )));

        $allPerms    = $this->repo->getAllPermissions();
        $permCodeMap = [];
        foreach ($allPerms as $perm) {
            $permCodeMap[(int) $perm['id']] = (string) $perm['code'];
        }

        foreach ($cleanIds as $pid) {
            if (! array_key_exists($pid, $permCodeMap)) {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'Terdapat hak akses yang tidak valid.',
                    ['permission_ids' => ["Permission ID {$pid} tidak ditemukan."]]
                );
            }
        }

        if ((string) $role['code'] === 'admin_master') {
            foreach ($cleanIds as $pid) {
                $code = $permCodeMap[$pid];
                if (
                    in_array($code, self::ADMIN_FORBIDDEN_BOM_PERMISSIONS, true)
                    || preg_match('/^d3\.bom\.(create|update|write|manage|delete)$/', $code) === 1
                ) {
                    throw DomainValidationException::forbidden(
                        'VAL-033',
                        'Admin Master Data tidak diperbolehkan memiliki hak akses tulis pada Master BOM.'
                    );
                }
            }
        }

        $oldIds = $this->repo->getPermissionIdsByRole($roleId);

        $this->runInTransaction(function (BaseConnection $db) use ($roleId, $role, $cleanIds, $oldIds, $actor): void {
            $db->query('DELETE FROM role_permissions WHERE role_id = ?', [$roleId]);

            foreach ($cleanIds as $pid) {
                $db->query(
                    'INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
                    [$roleId, $pid]
                );
            }

            $userId   = $actor['user_id'] ?? null;
            $username = $actor['actor_username'] ?? null;
            $roleCode = $actor['role_code'] ?? null;

            if ($userId === null) {
                try {
                    $session  = session();
                    $userId   = $session->get('user_id');
                    $username = $session->get('username');
                    $roleCode = $session->get('role_code');
                } catch (\Throwable) {
                    // CLI or isolated test context
                }
            }

            $this->audit->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'SYS',
                'action'         => 'UPDATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'role_permissions',
                'entity_id'      => $roleId,
                'entity_label'   => $role['code'] . ' (' . $role['name'] . ')',
                'old_values'     => ['permission_ids' => $oldIds],
                'new_values'     => ['permission_ids' => $cleanIds],
                'user_id'        => $userId,
                'actor_username' => $username,
                'role_code'      => $roleCode,
            ]);
        }, $this->db);
    }
}

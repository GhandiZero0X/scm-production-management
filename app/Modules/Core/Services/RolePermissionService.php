<?php

namespace Modules\Core\Services;

use Config\Database;
use Modules\Core\Contracts\AuditLogContractInterface;
use Modules\Core\Contracts\RbacContractInterface;
use Modules\Core\Exceptions\DomainException;
use Modules\Core\Repositories\RolePermissionRepository;
use Modules\Core\Traits\TransactionalServiceTrait;

class RolePermissionService implements RbacContractInterface
{
    use TransactionalServiceTrait;

    public function __construct(
        private readonly RolePermissionRepository $repo = new RolePermissionRepository(),
        private readonly AuditLogContractInterface $audit = new AuditLogService()
    ) {}

    public function hasPermission(int $roleId, string $permissionCode): bool
    {
        $codes = array_column($this->getPermissionsByRole($roleId), 'code');
        return in_array($permissionCode, $codes, true);
    }

    public function getPermissionsByRole(int $roleId): array
    {
        $role = $this->repo->getRoleById($roleId);
        if (!$role) {
            throw new DomainException('Level tidak valid.', 'VAL-012', 422);
        }

        $assignedIds = $this->repo->getPermissionIdsByRole($roleId);
        if (empty($assignedIds)) {
            return [];
        }

        return array_values(array_filter(
            $this->repo->getAllPermissions(),
            static fn(array $p) => in_array((int) $p['id'], $assignedIds, true)
        ));
    }

    public function syncRolePermissions(int $roleId, array $permissionIds): void
    {
        $role = $this->repo->getRoleById($roleId);
        if (!$role) {
            throw new DomainException('Level tidak valid.', 'VAL-012', 422);
        }

        $cleanIds = array_values(array_unique(array_map('intval', $permissionIds)));
        $oldIds   = $this->repo->getPermissionIdsByRole($roleId);

        $this->runInTransaction(function () use ($roleId, $role, $cleanIds, $oldIds) {
            $db = Database::connect();
            $db->table('role_permissions')->where('role_id', $roleId)->delete();

            if (!empty($cleanIds)) {
                $allPerms = $this->repo->getAllPermissions();
                $validMap = array_flip(array_map('intval', array_column($allPerms, 'id')));
                $rows     = [];

                foreach ($cleanIds as $pid) {
                    if (isset($validMap[$pid])) {
                        $rows[] = [
                            'role_id'       => $roleId,
                            'permission_id' => $pid,
                        ];
                    }
                }

                if (!empty($rows)) {
                    $db->table('role_permissions')->insertBatch($rows);
                }
            }

            $this->audit->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'SYS',
                'action'         => 'UPDATE',
                'entity_type'    => 'role_permissions',
                'entity_id'      => $roleId,
                'entity_label'   => $role['code'] . ' (' . $role['name'] . ')',
                'old_values'     => ['permission_ids' => $oldIds],
                'new_values'     => ['permission_ids' => $cleanIds],
            ]);
        });
    }
}

<?php

namespace Modules\Core\Contracts;

interface RbacContractInterface
{
    public function hasPermission(int $roleId, string $permissionCode): bool;

    public function getPermissionsByRole(int $roleId): array;

    public function syncRolePermissions(int $roleId, array $permissionIds): void;
}

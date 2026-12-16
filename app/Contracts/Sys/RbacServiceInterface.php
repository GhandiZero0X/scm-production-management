<?php

declare(strict_types=1);

namespace App\Contracts\Sys;

/**
 * Kontrak layanan RBAC Core System (SYS).
 */
interface RbacServiceInterface
{
    public function hasPermission(int $roleId, string $permissionCode): bool;

    /**
     * @return list<array<string, mixed>>
     */
    public function getPermissionsByRole(int $roleId): array;

    /**
     * @param list<int|string> $permissionIds
     */
    public function syncRolePermissions(int $roleId, array $permissionIds): void;
}

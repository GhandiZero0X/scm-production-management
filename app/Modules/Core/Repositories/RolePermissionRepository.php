<?php

namespace Modules\Core\Repositories;

use Config\Database;

class RolePermissionRepository
{
    public function getRolesWithSummary(string $search = ''): array
    {
        $db = Database::connect();
        $builder = $db->table('roles r')
            ->select('r.*, COUNT(DISTINCT u.id) AS user_count, COUNT(DISTINCT rp.permission_id) AS perm_count')
            ->join('users u', 'u.role_id = r.id', 'left')
            ->join('role_permissions rp', 'rp.role_id = r.id', 'left')
            ->groupBy('r.id')
            ->orderBy('r.id', 'ASC');

        if ($search !== '') {
            $builder->groupStart()
                ->like('r.code', $search, 'both', null, true)
                ->orLike('r.name', $search, 'both', null, true)
                ->groupEnd();
        }

        return $builder->get()->getResultArray();
    }

    public function getRoleById(int $roleId): ?array
    {
        return Database::connect()->table('roles')->where('id', $roleId)->get()->getRowArray() ?: null;
    }

    public function getAllPermissions(): array
    {
        return Database::connect()
            ->table('permissions')
            ->orderBy('domain_code', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getPermissionIdsByRole(int $roleId): array
    {
        $rows = Database::connect()
            ->table('role_permissions')
            ->select('permission_id')
            ->where('role_id', $roleId)
            ->get()
            ->getResultArray();

        return array_map('intval', array_column($rows, 'permission_id'));
    }
}

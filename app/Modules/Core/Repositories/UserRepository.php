<?php

namespace Modules\Core\Repositories;

use Config\Database;

class UserRepository
{
    public function searchUsers(array $filters): array
    {
        $db = Database::connect();
        $builder = $db->table('users u')
            ->select('u.*, r.code AS role_code, r.name AS role_name')
            ->join('roles r', 'r.id = u.role_id');

        if (!empty($filters['q'])) {
            $q = $filters['q'];
            $builder->groupStart()
                ->like('u.full_name', $q, 'both', null, true)
                ->orLike('u.username', $q, 'both', null, true)
                ->orLike('u.email', $q, 'both', null, true)
                ->groupEnd();
        }
        if (!empty($filters['role_id'])) {
            $builder->where('u.role_id', (int) $filters['role_id']);
        }
        if (!empty($filters['status'])) {
            match ($filters['status']) {
                'active'      => $builder->where('u.is_active', true),
                'inactive'    => $builder->where('u.is_active', false),
                'pending_pin' => $builder->where('u.mfa_enabled', false),
                'locked'      => $builder->where('u.locked_until >', date('Y-m-d H:i:sP')),
                default       => null,
            };
        }

        $rows = $builder->orderBy('u.id', 'ASC')->get()->getResultArray();

        return array_map(static function (array $row): array {
            foreach (['is_active', 'mfa_enabled'] as $col) {
                if (array_key_exists($col, $row) && ! is_bool($row[$col])) {
                    $row[$col] = in_array(strtolower(trim((string) $row[$col])), ['1', 't', 'true', 'y', 'yes', 'on'], true);
                }
            }

            return $row;
        }, $rows);
    }

    public function getAllRoles(): array
    {
        return Database::connect()->table('roles')->orderBy('id', 'ASC')->get()->getResultArray();
    }

    public function getStats(): array
    {
        $rows = Database::connect()->table('users')->get()->getResultArray();
        $now  = time();

        return [
            'total'       => count($rows),
            'mfa_active'  => count(array_filter($rows, static fn($u) => (bool) $u['mfa_enabled'])),
            'pending_pin' => count(array_filter($rows, static fn($u) => !(bool) $u['mfa_enabled'])),
            'locked'      => count(array_filter($rows, static fn($u) => !empty($u['locked_until']) && strtotime($u['locked_until']) > $now)),
        ];
    }
}

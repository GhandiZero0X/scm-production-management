<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class RolePermissionRepository
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function connection(): BaseConnection
    {
        return $this->db;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getRolesWithSummary(string $search = ''): array
    {
        $where  = '';
        $params = [];

        $search = trim($search);
        if ($search !== '') {
            $like   = '%' . strtolower($search) . '%';
            $where  = "WHERE (LOWER(r.code) LIKE ? OR LOWER(r.name) LIKE ? OR LOWER(COALESCE(r.description, '')) LIKE ?)";
            $params = [$like, $like, $like];
        }

        $sql = <<<SQL
            SELECT
                r.*,
                COUNT(DISTINCT u.id) AS user_count,
                COUNT(DISTINCT rp.permission_id) AS perm_count
            FROM roles r
            LEFT JOIN users u ON u.role_id = r.id
            LEFT JOIN role_permissions rp ON rp.role_id = r.id
            {$where}
            GROUP BY r.id
            ORDER BY r.id ASC
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }

    public function getRoleById(int $roleId): ?array
    {
        $row = $this->db->query('SELECT * FROM roles WHERE id = ? LIMIT 1', [$roleId])->getRowArray();

        return $row ?: null;
    }

    public function existsCode(string $code, ?int $excludeId = null): bool
    {
        $sql    = 'SELECT id FROM roles WHERE LOWER(code) = LOWER(?)' . ($excludeId !== null ? ' AND id <> ?' : '') . ' LIMIT 1';
        $params = $excludeId !== null ? [$code, $excludeId] : [$code];

        return $this->db->query($sql, $params)->getRowArray() !== null;
    }

    public function countUsersByRole(int $roleId): int
    {
        $row = $this->db->query('SELECT COUNT(*) AS cnt FROM users WHERE role_id = ?', [$roleId])->getRowArray();

        return (int) ($row['cnt'] ?? 0);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAllPermissions(): array
    {
        return $this->db->query('SELECT * FROM permissions ORDER BY domain_code ASC, id ASC')->getResultArray();
    }

    /**
     * @return list<int>
     */
    public function getPermissionIdsByRole(int $roleId): array
    {
        $rows = $this->db->query(
            'SELECT permission_id FROM role_permissions WHERE role_id = ? ORDER BY permission_id ASC',
            [$roleId]
        )->getResultArray();

        return array_map('intval', array_column($rows, 'permission_id'));
    }
}

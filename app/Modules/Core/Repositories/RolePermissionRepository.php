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
            $where  = 'WHERE (LOWER(r.code) LIKE ? OR LOWER(r.name) LIKE ?)';
            $params = [$like, $like];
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

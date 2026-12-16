<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class UserRepository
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
     * @param array{q?: string, role_id?: string, status?: string} $filters
     *
     * @return list<array<string, mixed>>
     */
    public function searchUsers(array $filters = []): array
    {
        $where  = [];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like     = '%' . strtolower($q) . '%';
            $where[]  = '(LOWER(u.full_name) LIKE ? OR LOWER(u.username) LIKE ? OR LOWER(u.email) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if (! empty($filters['role_id'])) {
            $where[]  = 'u.role_id = ?';
            $params[] = (int) $filters['role_id'];
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'u.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'u.is_active = FALSE';
        } elseif ($status === 'pending_pin') {
            $where[] = 'u.mfa_enabled = FALSE';
        } elseif ($status === 'locked') {
            $where[] = 'u.locked_until IS NOT NULL AND u.locked_until > NOW()';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $sql = <<<SQL
            SELECT u.*, r.code AS role_code, r.name AS role_name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            {$whereSql}
            ORDER BY u.id ASC
            SQL;

        $rows = $this->db->query($sql, $params)->getResultArray();

        return array_map(fn(array $row): array => $this->normalizeRow($row), $rows);
    }

    public function findById(int $id): ?array
    {
        $row = $this->db->query(
            'SELECT u.*, r.code AS role_code, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1',
            [$id]
        )->getRowArray();

        return $row ? $this->normalizeRow($row) : null;
    }

    public function existsUsername(string $username, ?int $excludeId = null): bool
    {
        $sql    = 'SELECT id FROM users WHERE LOWER(username) = LOWER(?)' . ($excludeId !== null ? ' AND id <> ?' : '') . ' LIMIT 1';
        $params = $excludeId !== null ? [$username, $excludeId] : [$username];

        return $this->db->query($sql, $params)->getRowArray() !== null;
    }

    public function existsEmail(string $email, ?int $excludeId = null): bool
    {
        $sql    = 'SELECT id FROM users WHERE LOWER(email) = LOWER(?)' . ($excludeId !== null ? ' AND id <> ?' : '') . ' LIMIT 1';
        $params = $excludeId !== null ? [$email, $excludeId] : [$email];

        return $this->db->query($sql, $params)->getRowArray() !== null;
    }

    public function roleExists(int $roleId): bool
    {
        if ($roleId <= 0) {
            return false;
        }

        return $this->db->query('SELECT id FROM roles WHERE id = ? LIMIT 1', [$roleId])->getRowArray() !== null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAllRoles(): array
    {
        return $this->db->query('SELECT * FROM roles ORDER BY id ASC')->getResultArray();
    }

    /**
     * @return array{total: int, mfa_active: int, pending_pin: int, locked: int}
     */
    public function getStats(): array
    {
        $row = $this->db->query(
            <<<'SQL'
            SELECT
                COUNT(*) AS total,
                COUNT(*) FILTER (WHERE mfa_enabled = TRUE) AS mfa_active,
                COUNT(*) FILTER (WHERE mfa_enabled = FALSE) AS pending_pin,
                COUNT(*) FILTER (WHERE locked_until IS NOT NULL AND locked_until > NOW()) AS locked
            FROM users
            SQL
        )->getRowArray();

        return [
            'total'       => (int) ($row['total'] ?? 0),
            'mfa_active'  => (int) ($row['mfa_active'] ?? 0),
            'pending_pin' => (int) ($row['pending_pin'] ?? 0),
            'locked'      => (int) ($row['locked'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        foreach (['is_active', 'mfa_enabled'] as $col) {
            if (array_key_exists($col, $row) && ! is_bool($row[$col])) {
                $row[$col] = in_array(strtolower(trim((string) $row[$col])), ['1', 't', 'true', 'y', 'yes', 'on'], true);
            }
        }

        return $row;
    }
}

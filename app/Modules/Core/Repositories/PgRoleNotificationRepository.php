<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

/**
 * Implementasi PostgreSQL read-only untuk polling notifikasi lintas peran.
 */
class PgRoleNotificationRepository implements RoleNotificationRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @return array{count: int, max_id: int}
     */
    public function fetchSummary(string $countSql, string $maxSql): array
    {
        $count = 0;
        $maxId = 0;

        try {
            $row   = $this->db->query($countSql)->getRowArray();
            $count = (int) ($row['cnt'] ?? 0);
        } catch (Throwable) {
            $count = 0;
        }

        try {
            $row   = $this->db->query($maxSql)->getRowArray();
            $maxId = (int) ($row['max_id'] ?? 0);
        } catch (Throwable) {
            $maxId = 0;
        }

        return ['count' => $count, 'max_id' => $maxId];
    }

    /**
     * @param list<mixed> $binds
     *
     * @return list<array<string, mixed>>
     */
    public function fetchRows(string $sql, array $binds = []): array
    {
        try {
            return $this->db->query($sql, $binds)->getResultArray();
        } catch (Throwable) {
            return [];
        }
    }
}

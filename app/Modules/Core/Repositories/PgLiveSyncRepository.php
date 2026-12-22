<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

/**
 * Implementasi PostgreSQL read-only untuk badge sidebar dan signature transaksi lintas domain.
 */
class PgLiveSyncRepository implements LiveSyncRepositoryInterface
{
    private ?BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db;
    }

    private function db(): BaseConnection
    {
        return $this->db ??= Database::connect();
    }

    public function fetchCount(string $sql): int
    {
        try {
            $row = $this->db()->query($sql)->getRowArray();

            return max(0, (int) ($row['cnt'] ?? 0));
        } catch (Throwable) {
            return 0;
        }
    }

    public function fetchSignaturePart(string $sql): string
    {
        try {
            $row = $this->db()->query($sql)->getRowArray();
            if (! is_array($row)) {
                return '0:0:0';
            }

            $cnt   = (string) ($row['cnt'] ?? '0');
            $maxId = (string) ($row['max_id'] ?? '0');
            $maxTs = (string) ($row['max_ts'] ?? '0');

            return "{$cnt}:{$maxId}:{$maxTs}";
        } catch (Throwable) {
            return '0:0:0';
        }
    }
}

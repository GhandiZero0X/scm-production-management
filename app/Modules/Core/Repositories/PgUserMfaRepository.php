<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

use App\Models\Core\UserModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Modules\Core\Exceptions\DomainValidationException;

class PgUserMfaRepository implements UserMfaRepositoryInterface
{
    private BaseConnection $db;
    private UserModel $userModel;

    public function __construct(?BaseConnection $db = null, ?UserModel $userModel = null)
    {
        $this->db        = $db ?? Database::connect();
        $this->userModel = $userModel ?? new UserModel($this->db);
    }

    public function transaction(callable $callback): mixed
    {
        $this->db->transBegin();

        try {
            $result = $callback();
            if ($this->db->transStatus() === false) {
                throw new DomainValidationException(
                    'VAL-004',
                    'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
                    500
                );
            }
            $this->db->transCommit();

            return $result;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function findUserById(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $row = $this->db->query(
            <<<'SQL'
            SELECT
                u.id,
                u.full_name,
                u.username,
                u.email,
                u.password_hash,
                u.role_id,
                u.is_active,
                u.pin_hash,
                u.pin_set_at,
                u.totp_secret_encrypted,
                u.totp_enabled_at,
                u.totp_last_used_timestep,
                u.first_login_completed_at,
                u.mfa_enabled,
                u.failed_login_count,
                u.locked_until,
                u.last_login_at,
                u.auto_logout_enabled,
                u.created_at,
                u.updated_at,
                r.code AS role_code,
                r.name AS role_name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE u.id = ?
            LIMIT 1
            SQL,
            [$userId]
        )->getRowArray();

        return $row ? $this->normalizeRow($row) : null;
    }

    public function findUserByIdForUpdate(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $locked = $this->db->query(
            'SELECT id FROM users WHERE id = ? FOR UPDATE',
            [$userId]
        )->getRowArray();

        if ($locked === null) {
            return null;
        }

        return $this->findUserById($userId);
    }

    public function updateUserMfa(int $userId, array $data): void
    {
        if ($data === []) {
            return;
        }

        $this->userModel->update($userId, $data);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        $row['id']                 = (int) $row['id'];
        $row['role_id']            = (int) $row['role_id'];
        $row['failed_login_count'] = (int) ($row['failed_login_count'] ?? 0);
        $row['totp_last_used_timestep'] = $row['totp_last_used_timestep'] !== null
            ? (int) $row['totp_last_used_timestep']
            : null;
        $row['is_active']           = $this->toBool($row['is_active'] ?? false);
        $row['mfa_enabled']         = $this->toBool($row['mfa_enabled'] ?? false);
        $row['auto_logout_enabled'] = $this->toBool($row['auto_logout_enabled'] ?? true);

        return $row;
    }

    private function toBool(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 't', 'true'], true);
    }
}

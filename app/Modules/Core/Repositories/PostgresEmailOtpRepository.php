<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

use App\Models\Core\EmailOtpModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Modules\Core\Exceptions\DomainException;

class PostgresEmailOtpRepository implements EmailOtpRepositoryInterface
{
    private BaseConnection $db;
    private EmailOtpModel $otpModel;

    public function __construct(?BaseConnection $db = null, ?EmailOtpModel $otpModel = null)
    {
        $this->db       = $db ?? Database::connect();
        $this->otpModel = $otpModel ?? model(EmailOtpModel::class);
    }

    public function transaction(callable $callback): mixed
    {
        $this->db->transBegin();

        try {
            $result = $callback();
            if ($this->db->transStatus() === false) {
                throw new DomainException(
                    'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
                    'VAL-004',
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
        $row = $this->db->query(
            <<<'SQL'
            SELECT
                u.id,
                u.full_name,
                u.username,
                u.email,
                u.role_id,
                u.is_active,
                u.mfa_enabled,
                u.failed_login_count,
                u.locked_until,
                u.last_login_at,
                u.first_login_completed_at,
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

        return $row ? $this->normalizeUser($row) : null;
    }

    public function findUserByIdForUpdate(int $userId): ?array
    {
        $locked = $this->db->query(
            'SELECT id FROM users WHERE id = ? FOR UPDATE',
            [$userId]
        )->getRowArray();

        if ($locked === null) {
            return null;
        }

        return $this->findUserById($userId);
    }

    public function updateUser(int $userId, array $data): void
    {
        if ($data === []) {
            return;
        }

        $this->db->table('users')
            ->where('id', $userId)
            ->update($data);
    }

    public function findLatestByUserId(int $userId): ?array
    {
        $row = $this->db->query(
            'SELECT * FROM email_otp_codes WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 1',
            [$userId]
        )->getRowArray();

        return $row ?: null;
    }

    public function invalidateUnusedByUserId(int $userId, string $usedAt): void
    {
        $this->db->query(
            'UPDATE email_otp_codes SET used_at = ? WHERE user_id = ? AND used_at IS NULL',
            [$usedAt, $userId]
        );
    }

    public function insertOtp(int $userId, string $otpHash, string $expiresAt, string $createdAt): int
    {
        $id = $this->otpModel->insert([
            'user_id'    => $userId,
            'otp_hash'   => $otpHash,
            'expires_at' => $expiresAt,
            'used_at'    => null,
            'created_at' => $createdAt,
        ], true);

        return (int) $id;
    }

    public function findLatestUnusedForUpdate(int $userId): ?array
    {
        $row = $this->db->query(
            'SELECT * FROM email_otp_codes WHERE user_id = ? AND used_at IS NULL ORDER BY created_at DESC, id DESC LIMIT 1 FOR UPDATE',
            [$userId]
        )->getRowArray();

        return $row ?: null;
    }

    public function markOtpUsed(int $otpId, string $usedAt): void
    {
        $this->otpModel->update($otpId, ['used_at' => $usedAt]);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeUser(array $row): array
    {
        $row['id']                 = (int) $row['id'];
        $row['role_id']            = (int) $row['role_id'];
        $row['failed_login_count'] = (int) ($row['failed_login_count'] ?? 0);
        $row['is_active']          = $this->toBool($row['is_active'] ?? false);
        $row['mfa_enabled']        = $this->toBool($row['mfa_enabled'] ?? false);

        return $row;
    }

    private function toBool(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 't', 'true'], true);
    }
}

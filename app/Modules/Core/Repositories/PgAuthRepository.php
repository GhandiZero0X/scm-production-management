<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Modules\Core\Exceptions\DomainException;

class PgAuthRepository implements AuthRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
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

    public function findUserByIdentity(string $identity): ?array
    {
        $normalized = strtolower(trim($identity));
        if ($normalized === '') {
            return null;
        }

        $row = $this->db->query(
            <<<'SQL'
            SELECT u.*, r.code AS role_code, r.name AS role_name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE LOWER(u.username) = ? OR LOWER(u.email) = ?
            LIMIT 1
            SQL,
            [$normalized, $normalized]
        )->getRowArray();

        return $row ? $this->normalizeUser($row) : null;
    }

    public function findUserById(int $userId): ?array
    {
        $row = $this->db->query(
            <<<'SQL'
            SELECT u.*, r.code AS role_code, r.name AS role_name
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

    public function getPermissionsForRole(int $roleId): array
    {
        $rows = $this->db->query(
            <<<'SQL'
            SELECT p.code
            FROM permissions p
            JOIN role_permissions rp ON rp.permission_id = p.id
            WHERE rp.role_id = ?
            ORDER BY p.code ASC
            SQL,
            [$roleId]
        )->getResultArray();

        return array_values(array_map(static fn (array $r): string => (string) $r['code'], $rows));
    }

    public function countActiveRecoveryCodes(int $userId): int
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS cnt FROM user_recovery_codes WHERE user_id = ? AND used_at IS NULL',
            [$userId]
        )->getRowArray();

        return (int) ($row['cnt'] ?? 0);
    }

    public function insertRecoveryCodes(int $userId, array $codeHashes, string $createdAt): void
    {
        foreach ($codeHashes as $hash) {
            $this->db->query(
                'INSERT INTO user_recovery_codes (user_id, code_hash, used_at, created_at) VALUES (?, ?, NULL, ?)',
                [$userId, $hash, $createdAt]
            );
        }
    }

    public function findActiveRecoveryCodesForUpdate(int $userId): array
    {
        $rows = $this->db->query(
            'SELECT id, code_hash FROM user_recovery_codes WHERE user_id = ? AND used_at IS NULL ORDER BY id ASC FOR UPDATE',
            [$userId]
        )->getResultArray();

        return array_values(array_map(static fn (array $r): array => [
            'id'        => (int) $r['id'],
            'code_hash' => (string) $r['code_hash'],
        ], $rows));
    }

    public function markRecoveryCodeUsed(int $codeId, string $usedAt): void
    {
        $this->db->query(
            'UPDATE user_recovery_codes SET used_at = ? WHERE id = ?',
            [$usedAt, $codeId]
        );
    }

    public function invalidateUnusedRecoveryCodes(int $userId, string $usedAt): void
    {
        $this->db->query(
            'UPDATE user_recovery_codes SET used_at = ? WHERE user_id = ? AND used_at IS NULL',
            [$usedAt, $userId]
        );
    }

    public function findLatestEmailOtp(int $userId): ?array
    {
        $row = $this->db->query(
            'SELECT * FROM email_otp_codes WHERE user_id = ? ORDER BY created_at DESC LIMIT 1',
            [$userId]
        )->getRowArray();

        return $row ?: null;
    }

    public function invalidateUnusedEmailOtps(int $userId, string $usedAt): void
    {
        $this->db->query(
            'UPDATE email_otp_codes SET used_at = ? WHERE user_id = ? AND used_at IS NULL',
            [$usedAt, $userId]
        );
    }

    public function insertEmailOtp(int $userId, string $otpHash, string $expiresAt, string $createdAt): int
    {
        $row = $this->db->query(
            'INSERT INTO email_otp_codes (user_id, otp_hash, expires_at, used_at, created_at) VALUES (?, ?, ?, NULL, ?) RETURNING id',
            [$userId, $otpHash, $expiresAt, $createdAt]
        )->getRowArray();

        return (int) ($row['id'] ?? 0);
    }

    public function findActiveEmailOtpForUpdate(int $userId, string $now): ?array
    {
        $row = $this->db->query(
            'SELECT * FROM email_otp_codes WHERE user_id = ? AND used_at IS NULL AND expires_at > ? ORDER BY created_at DESC LIMIT 1 FOR UPDATE',
            [$userId, $now]
        )->getRowArray();

        return $row ?: null;
    }

    public function markEmailOtpUsed(int $otpId, string $usedAt): void
    {
        $this->db->query(
            'UPDATE email_otp_codes SET used_at = ? WHERE id = ?',
            [$usedAt, $otpId]
        );
    }

    public function insertAuthToken(int $userId, string $tokenType, string $tokenHash, string $expiresAt, string $createdAt): int
    {
        $row = $this->db->query(
            'INSERT INTO user_auth_tokens (user_id, token_type, token_hash, expires_at, used_at, revoked_at, created_at) VALUES (?, ?, ?, ?, NULL, NULL, ?) RETURNING id',
            [$userId, $tokenType, $tokenHash, $expiresAt, $createdAt]
        )->getRowArray();

        return (int) ($row['id'] ?? 0);
    }

    public function findValidAuthToken(int $tokenId, string $tokenType, string $now): ?array
    {
        $row = $this->db->query(
            'SELECT * FROM user_auth_tokens WHERE id = ? AND token_type = ? AND used_at IS NULL AND revoked_at IS NULL AND expires_at > ? LIMIT 1',
            [$tokenId, $tokenType, $now]
        )->getRowArray();

        return $row ?: null;
    }

    public function findValidAuthTokenForUpdate(int $tokenId, string $tokenType, string $now): ?array
    {
        $row = $this->db->query(
            'SELECT * FROM user_auth_tokens WHERE id = ? AND token_type = ? AND used_at IS NULL AND revoked_at IS NULL AND expires_at > ? LIMIT 1 FOR UPDATE',
            [$tokenId, $tokenType, $now]
        )->getRowArray();

        return $row ?: null;
    }

    public function markAuthTokenUsed(int $tokenId, string $usedAt): void
    {
        $this->db->query(
            'UPDATE user_auth_tokens SET used_at = ? WHERE id = ?',
            [$usedAt, $tokenId]
        );
    }

    public function revokeAuthToken(int $tokenId, string $revokedAt): void
    {
        $this->db->query(
            'UPDATE user_auth_tokens SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL',
            [$revokedAt, $tokenId]
        );
    }

    public function revokeUserAuthTokens(int $userId, string $tokenType, string $revokedAt): void
    {
        $this->db->query(
            'UPDATE user_auth_tokens SET revoked_at = ? WHERE user_id = ? AND token_type = ? AND revoked_at IS NULL',
            [$revokedAt, $userId, $tokenType]
        );
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeUser(array $row): array
    {
        $row['id']                      = (int) $row['id'];
        $row['role_id']                 = (int) $row['role_id'];
        $row['failed_login_count']      = (int) ($row['failed_login_count'] ?? 0);
        $row['totp_last_used_timestep'] = isset($row['totp_last_used_timestep']) && $row['totp_last_used_timestep'] !== null
            ? (int) $row['totp_last_used_timestep']
            : null;
        $row['is_active']               = $this->toBool($row['is_active'] ?? false);
        $row['mfa_enabled']             = $this->toBool($row['mfa_enabled'] ?? false);
        $row['auto_logout_enabled']     = $this->toBool($row['auto_logout_enabled'] ?? true);

        return $row;
    }

    private function toBool(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 't', 'true'], true);
    }
}

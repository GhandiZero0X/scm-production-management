<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

interface AuthRepositoryInterface
{
    public function transaction(callable $callback): mixed;

    public function findUserByIdentity(string $identity): ?array;

    public function findUserById(int $userId): ?array;

    public function findUserByIdForUpdate(int $userId): ?array;

    /**
     * @param array<string, mixed> $data
     */
    public function updateUser(int $userId, array $data): void;

    /**
     * @return list<string>
     */
    public function getPermissionsForRole(int $roleId): array;

    public function countActiveRecoveryCodes(int $userId): int;

    /**
     * @param list<string> $codeHashes
     */
    public function insertRecoveryCodes(int $userId, array $codeHashes, string $createdAt): void;

    /**
     * @return list<array{id: int, code_hash: string}>
     */
    public function findActiveRecoveryCodesForUpdate(int $userId): array;

    public function markRecoveryCodeUsed(int $codeId, string $usedAt): void;

    public function invalidateUnusedRecoveryCodes(int $userId, string $usedAt): void;

    public function findLatestEmailOtp(int $userId): ?array;

    public function invalidateUnusedEmailOtps(int $userId, string $usedAt): void;

    public function insertEmailOtp(int $userId, string $otpHash, string $expiresAt, string $createdAt): int;

    public function findActiveEmailOtpForUpdate(int $userId, string $now): ?array;

    public function markEmailOtpUsed(int $otpId, string $usedAt): void;

    public function insertAuthToken(int $userId, string $tokenType, string $tokenHash, string $expiresAt, string $createdAt): int;

    public function findValidAuthToken(int $tokenId, string $tokenType, string $now): ?array;

    public function findValidAuthTokenForUpdate(int $tokenId, string $tokenType, string $now): ?array;

    public function markAuthTokenUsed(int $tokenId, string $usedAt): void;

    public function revokeAuthToken(int $tokenId, string $revokedAt): void;

    public function revokeUserAuthTokens(int $userId, string $tokenType, string $revokedAt): void;
}

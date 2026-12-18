<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

interface EmailOtpRepositoryInterface
{
    public function transaction(callable $callback): mixed;

    public function findUserById(int $userId): ?array;

    public function findUserByIdForUpdate(int $userId): ?array;

    /**
     * @param array<string, mixed> $data
     */
    public function updateUser(int $userId, array $data): void;

    public function findLatestByUserId(int $userId): ?array;

    public function invalidateUnusedByUserId(int $userId, string $usedAt): void;

    public function insertOtp(int $userId, string $otpHash, string $expiresAt, string $createdAt): int;

    public function findLatestUnusedForUpdate(int $userId): ?array;

    public function markOtpUsed(int $otpId, string $usedAt): void;
}

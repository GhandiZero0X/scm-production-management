<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

interface UserMfaRepositoryInterface
{
    public function transaction(callable $callback): mixed;

    /**
     * @return array<string, mixed>|null
     */
    public function findUserById(int $userId): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function findUserByIdForUpdate(int $userId): ?array;

    /**
     * @param array<string, mixed> $data
     */
    public function updateUserMfa(int $userId, array $data): void;
}

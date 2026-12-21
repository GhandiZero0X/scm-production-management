<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

/**
 * Kontrak repository read-only untuk polling notifikasi lintas peran.
 */
interface RoleNotificationRepositoryInterface
{
    /**
     * @return array{count: int, max_id: int}
     */
    public function fetchSummary(string $countSql, string $maxSql): array;

    /**
     * @param list<mixed> $binds
     *
     * @return list<array<string, mixed>>
     */
    public function fetchRows(string $sql, array $binds = []): array;
}

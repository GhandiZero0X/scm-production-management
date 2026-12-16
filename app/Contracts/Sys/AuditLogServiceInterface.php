<?php

declare(strict_types=1);

namespace App\Contracts\Sys;

/**
 * API-01 (POST /api/v1/logs/activities) & API-02 (GET /api/v1/logs/activities).
 * Pemilik: Core System (SYS).
 */
interface AuditLogServiceInterface
{
    /**
     * @param array<string, mixed> $dto
     *
     * @return array{log_id: int, created_at: string}
     */
    public function record(array $dto): array;

    /**
     * @param array<string, mixed> $filter
     *
     * @return array{items: list<array<string, mixed>>, pagination: array{page: int, per_page: int, total: int}}
     */
    public function search(array $filter = []): array;
}

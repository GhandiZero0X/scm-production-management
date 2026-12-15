<?php

declare(strict_types=1);

namespace App\Contracts\D3;

/**
 * API-21 (GET /api/v1/production/work-orders).
 * Pemilik: Domain D3 (Production).
 */
interface WorkOrderQueryServiceInterface
{
    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listByFilter(array $filter = []): array;

    /**
     * @return array<string, mixed>
     */
    public function getById(int $woId): array;
}

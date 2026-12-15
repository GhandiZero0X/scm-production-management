<?php

declare(strict_types=1);

namespace App\Contracts\D3;

/**
 * API-26 (GET /api/v1/production/pro-results).
 * Pemilik: Domain D3 (Production).
 */
interface ProResultQueryServiceInterface
{
    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listPendingQc(array $filter = []): array;

    /**
     * @return array<string, mixed>
     */
    public function getById(int $proResultId): array;
}

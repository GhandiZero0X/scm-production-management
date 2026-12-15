<?php

declare(strict_types=1);

namespace App\Contracts\D3;

/**
 * API-27 (PATCH /api/v1/production/pro-results/{id}/status).
 * Pemilik: Domain D3 (Production).
 */
interface ProResultServiceInterface
{
    /**
     * @return array<string, mixed>
     */
    public function markInspected(int $proResultId, int $irId, ?string $idempotencyKey = null): array;
}

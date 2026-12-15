<?php

declare(strict_types=1);

namespace App\Contracts\D4;

/**
 * API-28 (POST /api/v1/qc/pro-results).
 * Pemilik: Domain D4 (Quality & Logistics).
 */
interface QcQueueServiceInterface
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function registerProResult(array $payload, ?string $idempotencyKey = null): array;
}

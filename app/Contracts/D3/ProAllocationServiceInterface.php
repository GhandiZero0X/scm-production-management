<?php

declare(strict_types=1);

namespace App\Contracts\D3;

/**
 * API-24 (GET /api/v1/production/pro/{id}/so-allocations) & API-25 (PATCH /api/v1/production/pro/{id}/so-allocations/fulfillment).
 * Pemilik: Domain D3 (Production).
 */
interface ProAllocationServiceInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getOrderedAllocations(int $proId): array;

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function recordFulfillment(int $proId, array $payload, ?string $idempotencyKey = null): array;
}

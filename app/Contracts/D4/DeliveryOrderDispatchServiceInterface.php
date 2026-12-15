<?php

declare(strict_types=1);

namespace App\Contracts\D4;

/**
 * API-33 (PATCH /api/v1/delivery-orders/{id}/status).
 * Pemilik: Domain D4 (Quality & Logistics).
 */
interface DeliveryOrderDispatchServiceInterface
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function markDispatched(int $doId, array $payload, ?string $idempotencyKey = null): array;
}

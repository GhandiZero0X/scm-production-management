<?php

declare(strict_types=1);

namespace App\Contracts\D2;

/**
 * API-10 (POST /api/v1/inventory/spbb-requests).
 * Pemilik: Domain D2 (Warehouse & Inventory).
 */
interface SpbbRequestServiceInterface
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function createRequest(array $payload, ?string $idempotencyKey = null): array;
}

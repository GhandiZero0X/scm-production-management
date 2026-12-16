<?php

declare(strict_types=1);

namespace App\Contracts\D2;

/**
 * API-12 (POST /api/v1/inventory/wh-prod/consume).
 * Pemilik: Domain D2 (Warehouse & Inventory).
 */
interface WhProdConsumptionServiceInterface
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function consumeNet(array $payload, ?string $idempotencyKey = null): array;
}

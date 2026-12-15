<?php

declare(strict_types=1);

namespace App\Contracts\D2;

/**
 * API-13 (POST /api/v1/inventory/qc-receipt).
 * Pemilik: Domain D2 (Warehouse & Inventory).
 */
interface IrReceiptQueueServiceInterface
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function enqueueOrPost(array $payload, ?string $idempotencyKey = null): array;
}

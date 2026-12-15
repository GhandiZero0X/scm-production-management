<?php

declare(strict_types=1);

namespace App\Contracts\D2;

/**
 * API-14 (PATCH /api/v1/inventory/batches/{id}/reject-disposition).
 * Pemilik: Domain D2 (Warehouse & Inventory).
 */
interface BatchDispositionServiceInterface
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function markSellableReject(int $batchId, array $payload, ?string $idempotencyKey = null): array;
}

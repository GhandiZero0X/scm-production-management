<?php

declare(strict_types=1);

namespace App\Contracts\D2;

/**
 * API-09 (GET /api/v1/inventory/rm-availability).
 * Pemilik: Domain D2 (Warehouse & Inventory).
 */
interface InventoryAvailabilityServiceInterface
{
    /**
     * @param list<array{item_id: int, qty_required: string|float|int}> $requiredItems
     *
     * @return array<string, mixed>
     */
    public function checkRmStock(array $requiredItems): array;
}

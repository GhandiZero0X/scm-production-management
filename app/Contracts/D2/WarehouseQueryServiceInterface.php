<?php

declare(strict_types=1);

namespace App\Contracts\D2;

/**
 * API-08 (GET /api/v1/inventory/warehouses).
 * Pemilik: Domain D2 (Warehouse & Inventory).
 */
interface WarehouseQueryServiceInterface
{
    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listWithLocations(array $filter = []): array;
}

<?php

declare(strict_types=1);

namespace App\Contracts\D2;

/**
 * API-18 (GET /api/v1/inventory/do-dispatch-allocations).
 * Pemilik: Domain D2 (Warehouse & Inventory).
 */
interface DispatchTraceServiceInterface
{
    /**
     * @return list<array<string, mixed>>
     */
    public function getByDeliveryOrder(int $deliveryOrderId): array;
}

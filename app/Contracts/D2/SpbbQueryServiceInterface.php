<?php

declare(strict_types=1);

namespace App\Contracts\D2;

/**
 * API-11 (GET /api/v1/inventory/spbb-documents).
 * Pemilik: Domain D2 (Warehouse & Inventory).
 */
interface SpbbQueryServiceInterface
{
    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listByWorkOrder(array $filter = []): array;
}

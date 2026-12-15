<?php

declare(strict_types=1);

namespace App\Contracts\D2;

/**
 * API-17 (GET /api/v1/inventory/return-receipts).
 * Pemilik: Domain D2 (Warehouse & Inventory).
 */
interface ReturnReceiptQueryServiceInterface
{
    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listPosted(array $filter = []): array;
}

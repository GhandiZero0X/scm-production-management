<?php

declare(strict_types=1);

namespace App\Contracts\D2;

/**
 * API-15 (GET /api/v1/inventory/balances).
 * Pemilik: Domain D2 (Warehouse & Inventory).
 */
interface StockBalanceQueryServiceInterface
{
    /**
     * @param array<string, mixed> $filter
     *
     * @return array<string, mixed>
     */
    public function getAvailableBalances(array $filter = []): array;
}

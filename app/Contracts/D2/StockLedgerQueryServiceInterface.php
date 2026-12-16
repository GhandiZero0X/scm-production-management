<?php

declare(strict_types=1);

namespace App\Contracts\D2;

/**
 * API-16 (GET /api/v1/inventory/stock-ledger).
 * Pemilik: Domain D2 (Warehouse & Inventory).
 */
interface StockLedgerQueryServiceInterface
{
    /**
     * @param array<string, mixed> $filter
     *
     * @return array<string, mixed>
     */
    public function getStockCard(array $filter = []): array;
}

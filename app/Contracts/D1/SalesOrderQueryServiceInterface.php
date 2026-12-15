<?php

declare(strict_types=1);

namespace App\Contracts\D1;

/**
 * API-04 (GET /api/v1/sales-orders).
 * Pemilik: Domain D1 (Sales & Procurement).
 */
interface SalesOrderQueryServiceInterface
{
    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function getOpenOrders(array $filter = []): array;

    /**
     * @return array<string, mixed>
     */
    public function getOrderDetail(int $soId): array;
}

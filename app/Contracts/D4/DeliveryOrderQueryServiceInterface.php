<?php

declare(strict_types=1);

namespace App\Contracts\D4;

/**
 * API-32 (GET /api/v1/delivery-orders).
 * Pemilik: Domain D4 (Quality & Logistics).
 */
interface DeliveryOrderQueryServiceInterface
{
    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listByStatus(array $filter = []): array;

    /**
     * @return array<string, mixed>
     */
    public function getById(int $doId): array;
}

<?php

declare(strict_types=1);

namespace App\Contracts\D1;

/**
 * API-05 (PATCH /api/v1/sales-orders/{id}/delivery-progress).
 * Pemilik: Domain D1 (Sales & Procurement).
 */
interface SalesOrderProgressServiceInterface
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function adjustProgress(int $soId, array $payload, ?string $idempotencyKey = null): array;
}

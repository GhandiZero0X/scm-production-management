<?php

declare(strict_types=1);

namespace App\Contracts\D1;

/**
 * API-07 (PATCH /api/v1/returns/{id}/status).
 * Pemilik: Domain D1 (Sales & Procurement).
 */
interface SalesReturnStateServiceInterface
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function updateStatus(int $retId, array $payload, ?string $idempotencyKey = null): array;
}

<?php

declare(strict_types=1);

namespace App\Contracts\D3;

/**
 * API-22 (PATCH /api/v1/production/work-orders/{id}/qc-status).
 * Pemilik: Domain D3 (Production).
 */
interface WorkOrderQcGateServiceInterface
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function updateQcStatus(int $woId, array $payload, ?string $idempotencyKey = null): array;
}

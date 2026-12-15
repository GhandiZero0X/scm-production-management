<?php

declare(strict_types=1);

namespace App\Contracts\D3;

/**
 * API-23 (PATCH /api/v1/production/work-orders/{id}/spbb-sync).
 * Pemilik: Domain D3 (Production).
 */
interface WorkOrderMaterialSyncServiceInterface
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function syncPostedSpbb(int $woId, array $payload, ?string $idempotencyKey = null): array;
}

<?php

declare(strict_types=1);

namespace App\Contracts\D4;

/**
 * API-29 (GET /api/v1/qc/wo-requirements).
 * Pemilik: Domain D4 (Quality & Logistics).
 */
interface WoQcRequirementServiceInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getByWorkOrder(int $workOrderId): array;
}

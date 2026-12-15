<?php

declare(strict_types=1);

namespace App\Contracts\D4;

/**
 * API-30 (GET /api/v1/qc/wo-inspections).
 * Pemilik: Domain D4 (Quality & Logistics).
 */
interface WoQcInspectionQueryServiceInterface
{
    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listByWorkOrder(array $filter = []): array;
}

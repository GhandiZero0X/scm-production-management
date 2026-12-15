<?php

declare(strict_types=1);

namespace App\Contracts\D3;

/**
 * API-20 (GET /api/v1/production/hpp-summary).
 * Pemilik: Domain D3 (Production).
 */
interface HppReportServiceInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getPeriodSummary(string $startDate, string $endDate, ?int $itemFgId = null): array;
}

<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\HppReportServiceInterface;

/**
 * API-20 (GET /api/v1/production/hpp-summary).
 */
class HppReportService implements HppReportServiceInterface
{
    private ProductionReportService $delegate;

    public function __construct(?ProductionReportService $delegate = null)
    {
        $this->delegate = $delegate ?? new ProductionReportService();
    }

    /** @return array<string, mixed> */
    public function getPeriodSummary(string $startDate, string $endDate, ?int $itemFgId = null): array
    {
        return $this->delegate->getPeriodSummary($startDate, $endDate, $itemFgId);
    }
}

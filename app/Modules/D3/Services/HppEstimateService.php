<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\HppEstimateServiceInterface;

/**
 * API-19 (GET /api/v1/production/hpp-estimate).
 */
class HppEstimateService implements HppEstimateServiceInterface
{
    private PpicMasterService $delegate;

    public function __construct(?PpicMasterService $delegate = null)
    {
        $this->delegate = $delegate ?? new PpicMasterService();
    }

    /** @return array<string, mixed> */
    public function getLatestUnitHpp(int $itemFgId): array
    {
        return $this->delegate->getLatestUnitHpp($itemFgId);
    }
}

<?php

declare(strict_types=1);

namespace App\Contracts\D3;

/**
 * API-19 (GET /api/v1/production/hpp-estimate).
 * Pemilik: Domain D3 (Production).
 */
interface HppEstimateServiceInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getLatestUnitHpp(int $itemFgId): array;
}

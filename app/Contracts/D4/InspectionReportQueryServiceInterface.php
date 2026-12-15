<?php

declare(strict_types=1);

namespace App\Contracts\D4;

/**
 * API-31 (GET /api/v1/qc/inspection-reports & GET /api/v1/qc/inspection-reports/{id}).
 * Pemilik: Domain D4 (Quality & Logistics).
 */
interface InspectionReportQueryServiceInterface
{
    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listOrGetEvidence(array $filter = []): array;

    /**
     * @return array<string, mixed>
     */
    public function getEvidence(int $irId): array;
}

<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\ProResultQueryServiceInterface;

/**
 * API-26 (GET /api/v1/production/pro-results).
 */
class ProResultQueryService implements ProResultQueryServiceInterface
{
    private ProResultService $delegate;

    public function __construct(?ProResultService $delegate = null)
    {
        $this->delegate = $delegate ?? new ProResultService();
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listPendingQc(array $filter = []): array
    {
        return $this->delegate->listPendingQc($filter);
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listPendingQcPage(array $filter = []): array
    {
        return $this->delegate->listPendingQcPage($filter);
    }

    /** @return array<string, mixed> */
    public function getById(int $proResultId): array
    {
        return $this->delegate->getById($proResultId);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\WorkOrderQcGateServiceInterface;

/**
 * API-22 (PATCH /api/v1/production/work-orders/{id}/qc-status).
 */
class WorkOrderQcGateService implements WorkOrderQcGateServiceInterface
{
    private WorkOrderService $delegate;

    public function __construct(?WorkOrderService $delegate = null)
    {
        $this->delegate = $delegate ?? new WorkOrderService();
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function updateQcStatus(int $woId, array $payload, ?string $idempotencyKey = null): array
    {
        return $this->delegate->updateQcStatus($woId, $payload, $idempotencyKey);
    }
}

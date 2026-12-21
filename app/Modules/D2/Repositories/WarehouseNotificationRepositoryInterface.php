<?php

declare(strict_types=1);

namespace App\Modules\D2\Repositories;

/**
 * Read-only data access contract for Warehouse (D2) real-time notifications.
 */
interface WarehouseNotificationRepositoryInterface
{
    /**
     * @return array{
     *     counts: array{spbb: int, ir_receipt: int, delivery_order: int, return_receipt: int, total: int},
     *     max_ids: array{spbb_last_id: int, ir_last_id: int, hold_last_id: int, do_last_id: int, ret_last_id: int}
     * }
     */
    public function fetchQueueSummary(): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchPendingSpbb(int $afterId = 0, int $limit = 10): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchPendingInitialIr(int $afterId = 0, int $limit = 10): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchPendingHoldResolutions(int $afterId = 0, int $limit = 10): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchReadyDeliveryOrders(int $afterId = 0, int $limit = 10): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchPendingSalesReturns(int $afterId = 0, int $limit = 10): array;
}

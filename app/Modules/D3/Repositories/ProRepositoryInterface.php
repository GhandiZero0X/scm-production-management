<?php

declare(strict_types=1);

namespace App\Modules\D3\Repositories;

use CodeIgniter\Database\BaseConnection;

interface ProRepositoryInterface
{
    public function connection(): BaseConnection;

    /** @return list<array<string, mixed>> */
    public function listPros(array $filters = []): array;

    /** @return array<string, mixed>|null */
    public function findProHeader(int $proId): ?array;

    /** @return list<array<string, mixed>> */
    public function findProAllocations(int $proId): array;

    /** @return list<array<string, mixed>> */
    public function findProWorkOrders(int $proId): array;

    /** @return list<array<string, mixed>> */
    public function findWoSnapshots(int $proId): array;

    /** @return array<string, mixed>|null */
    public function findActiveBomForProduct(int $itemFgId): ?array;

    public function lockSalesOrderItems(array $salesOrderItemIds): void;

    /** @return array<string, mixed>|null */
    public function findSalesOrderItemForAllocation(int $salesOrderItemId): ?array;

    /** @return array<string, mixed>|null */
    public function findReturnItemForAllocation(int $salesReturnId, int $salesOrderItemId): ?array;

    /** @param array<string, mixed> $data */
    public function insertPro(array $data): int;

    /** @param array<string, mixed> $data */
    public function insertAllocation(array $data): int;

    /** @param array<string, mixed> $data */
    public function insertWorkOrder(array $data): int;

    /** @param array<string, mixed> $data */
    public function insertWoSnapshot(array $data): int;
}

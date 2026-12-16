<?php

declare(strict_types=1);

namespace App\Modules\D2\Repositories;

/**
 * Repository contract for Master Warehouse & Location persistence (UC-04, FR-D2-01).
 */
interface WarehouseMasterRepositoryInterface
{
    public function transaction(callable $callback): mixed;

    /**
     * @return array<string, mixed>|null
     */
    public function findWarehouseById(int $id): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function findWarehouseByIdForUpdate(int $id): ?array;

    public function warehouseCodeExists(string $code, ?int $excludeId = null): bool;

    /**
     * @param array{code: string, name: string, is_active: bool} $data
     */
    public function insertWarehouse(array $data): int;

    /**
     * @param array{code?: string, name?: string, is_active?: bool} $data
     */
    public function updateWarehouse(int $id, array $data): bool;

    public function countActiveLocationsByWarehouse(int $warehouseId): int;

    public function sumStockByWarehouse(int $warehouseId): string;

    /**
     * @return array<string, mixed>|null
     */
    public function findLocationById(int $id): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function findLocationByIdForUpdate(int $id): ?array;

    public function locationCodeExists(string $code, ?int $excludeId = null): bool;

    /**
     * @param array{warehouse_id: int, code: string, name: string, is_active: bool} $data
     */
    public function insertLocation(array $data): int;

    /**
     * @param array{warehouse_id?: int, code?: string, name?: string, is_active?: bool} $data
     */
    public function updateLocation(int $id, array $data): bool;

    public function sumStockByLocation(int $locationId): string;
}

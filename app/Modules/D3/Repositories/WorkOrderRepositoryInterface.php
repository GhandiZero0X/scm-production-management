<?php

declare(strict_types=1);

namespace App\Modules\D3\Repositories;

use CodeIgniter\Database\BaseConnection;

interface WorkOrderRepositoryInterface
{
    public function connection(): BaseConnection;

    /** @return list<array<string, mixed>> */
    public function listWorkOrders(array $filters = []): array;

    /** @return array<string, mixed>|null */
    public function findWorkOrder(int $woId): ?array;

    /** @return list<array<string, mixed>> */
    public function findProWorkOrders(int $proId): array;

    /** @return list<array<string, mixed>> */
    public function findWoSnapshots(int $woId): array;

    /** @return array<string, mixed>|null */
    public function lockWorkOrder(int $woId): ?array;

    /** @param array<string, mixed> $data */
    public function updateWorkOrder(int $woId, array $data): void;

    /** @param array<string, mixed> $data */
    public function updateWoSnapshot(int $snapId, array $data): void;

    /** @param array<string, mixed> $data */
    public function updatePro(int $proId, array $data): void;

    public function recalculateProHpp(int $proId): void;
}

<?php

declare(strict_types=1);

namespace App\Modules\D3\Repositories;

use CodeIgniter\Database\BaseConnection;

interface ProResultRepositoryInterface
{
    public function connection(): BaseConnection;

    /** @return list<array<string, mixed>> */
    public function listResults(array $filters = []): array;

    /** @return list<array<string, mixed>> */
    public function listReadyPros(): array;

    /** @return array<string, mixed>|null */
    public function findResult(int $id): ?array;

    /** @return array<string, mixed>|null */
    public function lockPro(int $proId): ?array;

    /** @return array<string, mixed>|null */
    public function lockResult(int $id): ?array;

    /** @return list<array<string, mixed>> */
    public function findProWorkOrders(int $proId): array;

    public function hasResultForPro(int $proId): bool;

    /** @param array<string, mixed> $data */
    public function insertResult(array $data): int;

    /** @param array<string, mixed> $data */
    public function updatePro(int $proId, array $data): void;

    /** @param array<string, mixed> $data */
    public function updateResult(int $id, array $data): void;
}

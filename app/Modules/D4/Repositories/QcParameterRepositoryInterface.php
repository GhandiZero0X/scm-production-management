<?php

declare(strict_types=1);

namespace App\Modules\D4\Repositories;

/**
 * Persistence contract for Master Parameter QC (`qc_parameters`).
 */
interface QcParameterRepositoryInterface
{
    public function transaction(callable $callback): mixed;

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function findByIdForUpdate(int $id): ?array;

    public function existsByCodeLower(string $code, ?int $excludeId = null): bool;

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    public function search(array $filters = []): array;

    /**
     * @return array{ALL: int, WO_L1: int, WO_L2: int, WO_L3: int, WO_QC: int, FINAL_IR: int}
     */
    public function countByStage(): array;

    /**
     * @return list<string>
     */
    public function findCodesByPrefix(string $prefix): array;

    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int;

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): bool;

    public function isReferencedInInspections(int $id): bool;
}

<?php

declare(strict_types=1);

namespace App\Modules\D1\Repositories;

interface RejectPriceSchemeRepositoryInterface
{
    public function transaction(callable $callback): mixed;

    /**
     * @return array<string, mixed>|null
     */
    public function findItemById(int $itemId): ?array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listActiveFgItems(): array;

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function findActiveByItemId(int $itemId): ?array;

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    public function search(array $filters = []): array;

    public function lockItemRejectRows(int $itemId): void;

    public function deactivateActiveByItemId(int $itemId, ?int $exceptId = null): int;

    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int;

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): bool;

    public function delete(int $id): bool;

    public function isReferencedInSalesOrderItems(int $id): bool;
}

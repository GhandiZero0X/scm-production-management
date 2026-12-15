<?php

declare(strict_types=1);

namespace App\Modules\D2\Repositories;

/**
 * Persistence contract for StockMutationService (PostgreSQL row-level locking in prod, in-memory double in unit tests).
 */
interface StockMutationRepositoryInterface
{
    public function transBegin(): void;

    public function transCommit(): void;

    public function transRollback(): void;

    /**
     * @return array{id: int, code: string, name: string, item_type: string, is_active: bool}|null
     */
    public function findItem(int $itemId): ?array;

    /**
     * @return array{id: int, code: string, name: string, is_active: bool}|null
     */
    public function findWarehouse(int $warehouseId): ?array;

    /**
     * @return array{id: int, warehouse_id: int, code: string, name: string, is_active: bool}|null
     */
    public function findLocation(int $locationId): ?array;

    /**
     * @return array{id: int, batch_number: string, item_id: int, source_type: string, expired_date: string, reject_disposition: string}|null
     */
    public function findBatch(int $batchId): ?array;

    /**
     * Ensures a stock_balances row exists (utilizing UNIQUE NULLS NOT DISTINCT uq_stock_bal_key)
     * and returns it locked via SELECT ... FOR UPDATE.
     *
     * @return array{id: int, qty_on_hand: string}
     */
    public function ensureAndLockBalance(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId,
        string $updatedAt
    ): array;

    /**
     * Locks an existing stock_balances row via SELECT ... FOR UPDATE (or returns null if absent).
     *
     * @return array{id: int, qty_on_hand: string}|null
     */
    public function lockBalanceForOut(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId
    ): ?array;

    public function updateBalance(int $balanceId, string $newQty, string $updatedAt): void;

    /**
     * @param array<string, mixed> $row
     */
    public function insertLedger(array $row): int;
}

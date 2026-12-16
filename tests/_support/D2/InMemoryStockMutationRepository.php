<?php

declare(strict_types=1);

namespace Tests\Support\D2;

use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use CodeIgniter\Database\BaseConnection;

final class InMemoryStockMutationRepository implements StockMutationRepositoryInterface
{
    /** @var list<array<string, mixed>> */
    public array $ledger = [];

    /** @var array<string, array{id: int, item_id: int, warehouse_id: int, location_id: int, batch_id: int, sales_order_id: ?int, qty_on_hand: string}> */
    public array $balances = [];

    /** @var array<string, array{id: int, item_id: int, warehouse_id: int, location_id: int, batch_id: int, sales_order_id: ?int, qty_on_hand: string}> */
    private array $snapshotBalances = [];

    /** @var list<array<string, mixed>> */
    private array $snapshotLedger = [];

    private int $balSeq = 1;

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<int, array<string, mixed>> $warehouses
     * @param array<int, array<string, mixed>> $locations
     * @param array<int, array<string, mixed>> $batches
     */
    public function __construct(
        private ?BaseConnection $db,
        private array $items,
        private array $warehouses,
        private array $locations,
        private array $batches
    ) {
    }

    public function setBalance(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId, string $qty): void
    {
        $key = $this->key($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
        if (! isset($this->balances[$key])) {
            $this->balances[$key] = [
                'id'             => $this->balSeq++,
                'item_id'        => $itemId,
                'warehouse_id'   => $warehouseId,
                'location_id'    => $locationId,
                'batch_id'       => $batchId,
                'sales_order_id' => $salesOrderId,
                'qty_on_hand'    => bcadd($qty, '0', 4),
            ];

            return;
        }

        $this->balances[$key]['qty_on_hand'] = bcadd($qty, '0', 4);
    }

    public function getBalanceQty(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId = null): string
    {
        $key = $this->key($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);

        return $this->balances[$key]['qty_on_hand'] ?? '0.0000';
    }

    public function findBalance(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): ?array
    {
        return $this->balances[$this->key($itemId, $warehouseId, $locationId, $batchId, $salesOrderId)] ?? null;
    }

    public function addBatch(array $batch): void
    {
        $this->batches[(int) $batch['id']] = $batch;
    }

    public function transBegin(): void
    {
        $this->snapshotBalances = $this->balances;
        $this->snapshotLedger   = $this->ledger;
        $this->db?->transBegin();
    }

    public function transCommit(): void
    {
        $this->db?->transCommit();
    }

    public function transRollback(): void
    {
        $this->balances = $this->snapshotBalances;
        $this->ledger   = $this->snapshotLedger;
        $this->db?->transRollback();
    }

    public function findItem(int $itemId): ?array
    {
        return $this->items[$itemId] ?? null;
    }

    public function findWarehouse(int $warehouseId): ?array
    {
        return $this->warehouses[$warehouseId] ?? null;
    }

    public function findLocation(int $locationId): ?array
    {
        return $this->locations[$locationId] ?? null;
    }

    public function findBatch(int $batchId): ?array
    {
        if ($this->db !== null && property_exists($this->db, 'batches') && is_array($this->db->batches)) {
            if (isset($this->db->batches[$batchId])) {
                return $this->db->batches[$batchId];
            }
        }

        return $this->batches[$batchId] ?? null;
    }

    public function ensureAndLockBalance(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId,
        string $updatedAt
    ): array {
        $key = $this->key($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
        if (! isset($this->balances[$key])) {
            $this->balances[$key] = [
                'id'             => $this->balSeq++,
                'item_id'        => $itemId,
                'warehouse_id'   => $warehouseId,
                'location_id'    => $locationId,
                'batch_id'       => $batchId,
                'sales_order_id' => $salesOrderId,
                'qty_on_hand'    => '0.0000',
            ];
        }

        return $this->balances[$key];
    }

    public function lockBalanceForOut(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): ?array
    {
        return $this->balances[$this->key($itemId, $warehouseId, $locationId, $batchId, $salesOrderId)] ?? null;
    }

    public function updateBalance(int $balanceId, string $newQty, string $updatedAt): void
    {
        foreach ($this->balances as &$bal) {
            if ($bal['id'] === $balanceId) {
                $bal['qty_on_hand'] = $newQty;
            }
        }
    }

    public function insertLedger(array $row): int
    {
        $id             = count($this->ledger) + 1;
        $this->ledger[] = $row + ['id' => $id];

        return $id;
    }

    private function key(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): string
    {
        return "{$itemId}|{$warehouseId}|{$locationId}|{$batchId}|" . ($salesOrderId ?? 'NULL');
    }
}

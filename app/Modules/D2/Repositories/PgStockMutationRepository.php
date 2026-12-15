<?php

declare(strict_types=1);

namespace App\Modules\D2\Repositories;

use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * PostgreSQL 18 implementation of StockMutationRepositoryInterface using SELECT ... FOR UPDATE
 * and UNIQUE NULLS NOT DISTINCT constraint uq_stock_bal_key.
 */
class PgStockMutationRepository implements StockMutationRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function transBegin(): void
    {
        $this->db->transBegin();
    }

    public function transCommit(): void
    {
        $this->db->transCommit();
    }

    public function transRollback(): void
    {
        $this->db->transRollback();
    }

    public function findItem(int $itemId): ?array
    {
        $row = $this->db->query(
            'SELECT id, code, name, item_type, is_active FROM items WHERE id = ? LIMIT 1',
            [$itemId]
        )->getRowArray();

        if ($row === null) {
            return null;
        }

        return [
            'id'        => (int) $row['id'],
            'code'      => (string) $row['code'],
            'name'      => (string) $row['name'],
            'item_type' => (string) $row['item_type'],
            'is_active' => $this->toBool($row['is_active']),
        ];
    }

    public function findWarehouse(int $warehouseId): ?array
    {
        $row = $this->db->query(
            'SELECT id, code, name, is_active FROM warehouses WHERE id = ? LIMIT 1',
            [$warehouseId]
        )->getRowArray();

        if ($row === null) {
            return null;
        }

        return [
            'id'        => (int) $row['id'],
            'code'      => (string) $row['code'],
            'name'      => (string) $row['name'],
            'is_active' => $this->toBool($row['is_active']),
        ];
    }

    public function findLocation(int $locationId): ?array
    {
        $row = $this->db->query(
            'SELECT id, warehouse_id, code, name, is_active FROM warehouse_locations WHERE id = ? LIMIT 1',
            [$locationId]
        )->getRowArray();

        if ($row === null) {
            return null;
        }

        return [
            'id'           => (int) $row['id'],
            'warehouse_id' => (int) $row['warehouse_id'],
            'code'         => (string) $row['code'],
            'name'         => (string) $row['name'],
            'is_active'    => $this->toBool($row['is_active']),
        ];
    }

    public function findBatch(int $batchId): ?array
    {
        $row = $this->db->query(
            'SELECT id, batch_number, item_id, source_type, expired_date, reject_disposition FROM batches WHERE id = ? LIMIT 1',
            [$batchId]
        )->getRowArray();

        if ($row === null) {
            return null;
        }

        return [
            'id'                 => (int) $row['id'],
            'batch_number'       => (string) $row['batch_number'],
            'item_id'            => (int) $row['item_id'],
            'source_type'        => (string) $row['source_type'],
            'expired_date'       => (string) $row['expired_date'],
            'reject_disposition' => (string) $row['reject_disposition'],
        ];
    }

    public function ensureAndLockBalance(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId,
        string $updatedAt
    ): array {
        $this->db->query(
            <<<'SQL'
            INSERT INTO stock_balances (item_id, warehouse_id, location_id, batch_id, sales_order_id, qty_on_hand, updated_at)
            VALUES (?, ?, ?, ?, ?, 0.0000, ?)
            ON CONFLICT ON CONSTRAINT uq_stock_bal_key DO NOTHING
            SQL,
            [$itemId, $warehouseId, $locationId, $batchId, $salesOrderId, $updatedAt]
        );

        $locked = $this->lockBalanceForOut($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
        if ($locked === null) {
            throw DomainValidationException::unprocessable(
                'VAL-004',
                'Gagal mengunci baris stock_balances untuk mutasi IN.'
            );
        }

        return $locked;
    }

    public function lockBalanceForOut(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId
    ): ?array {
        $row = $this->db->query(
            <<<'SQL'
            SELECT id, qty_on_hand
            FROM stock_balances
            WHERE item_id = ?
              AND warehouse_id = ?
              AND location_id = ?
              AND batch_id = ?
              AND sales_order_id IS NOT DISTINCT FROM ?
            FOR UPDATE
            SQL,
            [$itemId, $warehouseId, $locationId, $batchId, $salesOrderId]
        )->getRowArray();

        if ($row === null) {
            return null;
        }

        return [
            'id'          => (int) $row['id'],
            'qty_on_hand' => number_format((float) $row['qty_on_hand'], 4, '.', ''),
        ];
    }

    public function updateBalance(int $balanceId, string $newQty, string $updatedAt): void
    {
        $this->db->query(
            'UPDATE stock_balances SET qty_on_hand = ?, updated_at = ? WHERE id = ?',
            [$newQty, $updatedAt, $balanceId]
        );
    }

    public function insertLedger(array $row): int
    {
        $inserted = $this->db->query(
            <<<'SQL'
            INSERT INTO stock_ledger (
                movement_type, item_id, warehouse_id, location_id, batch_id, sales_order_id,
                qty_change, reference_type, reference_id, reference_number, notes, created_by, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            RETURNING id
            SQL,
            [
                $row['movement_type'],
                $row['item_id'],
                $row['warehouse_id'],
                $row['location_id'],
                $row['batch_id'],
                $row['sales_order_id'],
                $row['qty_change'],
                $row['reference_type'],
                $row['reference_id'],
                $row['reference_number'],
                $row['notes'],
                $row['created_by'],
                $row['created_at'],
            ]
        )->getRowArray();

        return (int) ($inserted['id'] ?? 0);
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array($value, [true, 1, '1', 't', 'true', 'TRUE'], true);
    }
}

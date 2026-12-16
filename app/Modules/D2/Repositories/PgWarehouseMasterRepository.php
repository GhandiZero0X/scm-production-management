<?php

declare(strict_types=1);

namespace App\Modules\D2\Repositories;

use App\Models\D2\WarehouseLocationModel;
use App\Models\D2\WarehouseModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use RuntimeException;
use Throwable;

/**
 * PostgreSQL repository for Master Warehouse & Location reusing D2 Models.
 */
class PgWarehouseMasterRepository implements WarehouseMasterRepositoryInterface
{
    private BaseConnection $db;
    private WarehouseModel $warehouseModel;
    private WarehouseLocationModel $locationModel;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db             = $db ?? Database::connect();
        $this->warehouseModel = new WarehouseModel($this->db);
        $this->locationModel  = new WarehouseLocationModel($this->db);
    }

    public function transaction(callable $callback): mixed
    {
        $this->db->transBegin();

        try {
            $result = $callback();
            if ($this->db->transStatus() === false) {
                $this->db->transRollback();

                throw new RuntimeException('Transaksi database gagal diselesaikan.');
            }
            $this->db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    public function findWarehouseById(int $id): ?array
    {
        $row = $this->warehouseModel->find($id);

        return is_array($row) ? $this->normalizeWarehouse($row) : null;
    }

    public function findWarehouseByIdForUpdate(int $id): ?array
    {
        $row = $this->db->query(
            'SELECT id, code, name, is_active, created_at, updated_at FROM warehouses WHERE id = ? FOR UPDATE',
            [$id]
        )->getRowArray();

        return is_array($row) ? $this->normalizeWarehouse($row) : null;
    }

    public function warehouseCodeExists(string $code, ?int $excludeId = null): bool
    {
        $sql   = 'SELECT 1 AS found FROM warehouses WHERE LOWER(code) = LOWER(?)';
        $binds = [$code];

        if ($excludeId !== null && $excludeId > 0) {
            $sql    .= ' AND id <> ?';
            $binds[] = $excludeId;
        }

        $sql .= ' LIMIT 1';

        return $this->db->query($sql, $binds)->getRowArray() !== null;
    }

    public function insertWarehouse(array $data): int
    {
        $payload = [
            'code'      => (string) $data['code'],
            'name'      => (string) $data['name'],
            'is_active' => $this->toBool($data['is_active'] ?? true),
        ];

        $insertedId = $this->warehouseModel->insert($payload, true);

        return (int) $insertedId;
    }

    public function updateWarehouse(int $id, array $data): bool
    {
        $payload = [];
        if (array_key_exists('code', $data)) {
            $payload['code'] = (string) $data['code'];
        }
        if (array_key_exists('name', $data)) {
            $payload['name'] = (string) $data['name'];
        }
        if (array_key_exists('is_active', $data)) {
            $payload['is_active'] = $this->toBool($data['is_active']);
        }

        if ($payload === []) {
            return true;
        }

        return (bool) $this->warehouseModel->update($id, $payload);
    }

    public function countActiveLocationsByWarehouse(int $warehouseId): int
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS cnt FROM warehouse_locations WHERE warehouse_id = ? AND is_active = TRUE',
            [$warehouseId]
        )->getRowArray();

        return (int) ($row['cnt'] ?? 0);
    }

    public function sumStockByWarehouse(int $warehouseId): string
    {
        $row = $this->db->query(
            'SELECT COALESCE(SUM(qty_on_hand), 0) AS total_qty FROM stock_balances WHERE warehouse_id = ?',
            [$warehouseId]
        )->getRowArray();

        return bcadd((string) ($row['total_qty'] ?? '0'), '0', 4);
    }

    public function findLocationById(int $id): ?array
    {
        $row = $this->locationModel->find($id);

        return is_array($row) ? $this->normalizeLocation($row) : null;
    }

    public function findLocationByIdForUpdate(int $id): ?array
    {
        $row = $this->db->query(
            'SELECT id, warehouse_id, code, name, is_active, created_at, updated_at FROM warehouse_locations WHERE id = ? FOR UPDATE',
            [$id]
        )->getRowArray();

        return is_array($row) ? $this->normalizeLocation($row) : null;
    }

    public function locationCodeExists(string $code, ?int $excludeId = null): bool
    {
        $sql   = 'SELECT 1 AS found FROM warehouse_locations WHERE LOWER(code) = LOWER(?)';
        $binds = [$code];

        if ($excludeId !== null && $excludeId > 0) {
            $sql    .= ' AND id <> ?';
            $binds[] = $excludeId;
        }

        $sql .= ' LIMIT 1';

        return $this->db->query($sql, $binds)->getRowArray() !== null;
    }

    public function insertLocation(array $data): int
    {
        $payload = [
            'warehouse_id' => (int) $data['warehouse_id'],
            'code'         => (string) $data['code'],
            'name'         => (string) $data['name'],
            'is_active'    => $this->toBool($data['is_active'] ?? true),
        ];

        $insertedId = $this->locationModel->insert($payload, true);

        return (int) $insertedId;
    }

    public function updateLocation(int $id, array $data): bool
    {
        $payload = [];
        if (array_key_exists('warehouse_id', $data)) {
            $payload['warehouse_id'] = (int) $data['warehouse_id'];
        }
        if (array_key_exists('code', $data)) {
            $payload['code'] = (string) $data['code'];
        }
        if (array_key_exists('name', $data)) {
            $payload['name'] = (string) $data['name'];
        }
        if (array_key_exists('is_active', $data)) {
            $payload['is_active'] = $this->toBool($data['is_active']);
        }

        if ($payload === []) {
            return true;
        }

        return (bool) $this->locationModel->update($id, $payload);
    }

    public function sumStockByLocation(int $locationId): string
    {
        $row = $this->db->query(
            'SELECT COALESCE(SUM(qty_on_hand), 0) AS total_qty FROM stock_balances WHERE location_id = ?',
            [$locationId]
        )->getRowArray();

        return bcadd((string) ($row['total_qty'] ?? '0'), '0', 4);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeWarehouse(array $row): array
    {
        return [
            'id'         => (int) ($row['id'] ?? 0),
            'code'       => (string) ($row['code'] ?? ''),
            'name'       => (string) ($row['name'] ?? ''),
            'is_active'  => $this->toBool($row['is_active'] ?? false),
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeLocation(array $row): array
    {
        return [
            'id'           => (int) ($row['id'] ?? 0),
            'warehouse_id' => (int) ($row['warehouse_id'] ?? 0),
            'code'         => (string) ($row['code'] ?? ''),
            'name'         => (string) ($row['name'] ?? ''),
            'is_active'    => $this->toBool($row['is_active'] ?? false),
            'created_at'   => $row['created_at'] ?? null,
            'updated_at'   => $row['updated_at'] ?? null,
        ];
    }

    private function toBool(mixed $value): bool
    {
        return is_bool($value) ? $value : in_array($value, [true, 1, '1', 't', 'true', 'TRUE'], true);
    }
}

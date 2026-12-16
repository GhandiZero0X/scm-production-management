<?php

declare(strict_types=1);

namespace App\Modules\D1\Repositories;

use App\Modules\D1\Services\PricingMathHelper;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

class PgDiscountSchemeRepository implements DiscountSchemeRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function transaction(callable $callback): mixed
    {
        $this->db->transBegin();

        try {
            $result = $callback();
            if ($this->db->transStatus() === false) {
                $this->db->transRollback();

                throw new \RuntimeException('Transaksi database gagal diselesaikan.');
            }
            $this->db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    public function findItemById(int $itemId): ?array
    {
        $row = $this->db->query(
            'SELECT i.id, i.code, i.name, i.item_type, i.unit_id, i.is_active, u.code AS unit_code, u.name AS unit_name
             FROM items i
             JOIN units u ON u.id = i.unit_id
             WHERE i.id = ?
             LIMIT 1',
            [$itemId]
        )->getRowArray();

        if (! is_array($row)) {
            return null;
        }

        $row['is_active'] = PricingMathHelper::toBool($row['is_active'] ?? false);

        return $row;
    }

    public function listActiveFgItems(): array
    {
        $rows = $this->db->query(
            "SELECT i.id, i.code, i.name, i.item_type, i.unit_id, u.code AS unit_code, u.name AS unit_name
             FROM items i
             JOIN units u ON u.id = i.unit_id
             WHERE i.item_type = 'FG' AND i.is_active = TRUE
             ORDER BY i.code ASC"
        )->getResultArray();

        return array_values($rows);
    }

    public function findById(int $id): ?array
    {
        $row = $this->db->query(
            'SELECT ds.*, i.code AS item_code, i.name AS item_name
             FROM discount_schemes ds
             LEFT JOIN items i ON i.id = ds.item_id
             WHERE ds.id = ?
             LIMIT 1',
            [$id]
        )->getRowArray();

        if (! is_array($row)) {
            return null;
        }

        return $this->hydrateRow($row);
    }

    public function search(array $filters = []): array
    {
        $sql = 'SELECT ds.*, i.code AS item_code, i.name AS item_name
                FROM discount_schemes ds
                LEFT JOIN items i ON i.id = ds.item_id
                WHERE 1=1';

        $binds = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $sql    .= ' AND (LOWER(ds.name) LIKE LOWER(?) OR LOWER(COALESCE(i.code, \'\')) LIKE LOWER(?) OR LOWER(COALESCE(i.name, \'\')) LIKE LOWER(?))';
            $like    = '%' . $q . '%';
            $binds[] = $like;
            $binds[] = $like;
            $binds[] = $like;
        }

        $method = strtoupper(trim((string) ($filters['method'] ?? '')));
        if (in_array($method, ['PROGRESIF', 'ALL_UNIT'], true)) {
            $sql    .= ' AND ds.method = ?';
            $binds[] = $method;
        }

        $dangerAction = strtoupper(trim((string) ($filters['danger_zone_action'] ?? '')));
        if (in_array($dangerAction, ['AUTO_CAP', 'HARD_BLOCK'], true)) {
            $sql    .= ' AND ds.danger_zone_action = ?';
            $binds[] = $dangerAction;
        }

        $itemId = (int) ($filters['item_id'] ?? 0);
        if ($itemId > 0) {
            $sql    .= ' AND ds.item_id = ?';
            $binds[] = $itemId;
        }

        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status === 'active') {
            $sql .= ' AND ds.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $sql .= ' AND ds.is_active = FALSE';
        }

        $sql .= ' ORDER BY ds.is_active DESC, ds.item_id IS NOT NULL ASC, ds.id ASC';

        $rows = $this->db->query($sql, $binds)->getResultArray();

        return array_values(array_map(fn(array $row): array => $this->hydrateRow($row), $rows));
    }

    public function findMinActiveStandardMarginForScope(?int $itemId): ?string
    {
        if ($itemId !== null) {
            $row = $this->db->query(
                'SELECT standard_margin_pct AS min_std_margin
                 FROM item_selling_prices
                 WHERE item_id = ? AND is_active = TRUE
                 LIMIT 1',
                [$itemId]
            )->getRowArray();
        } else {
            $row = $this->db->query(
                'SELECT MIN(standard_margin_pct) AS min_std_margin
                 FROM item_selling_prices
                 WHERE is_active = TRUE'
            )->getRowArray();
        }

        if (! is_array($row) || $row['min_std_margin'] === null || $row['min_std_margin'] === '') {
            return null;
        }

        return bcadd((string) $row['min_std_margin'], '0', 2);
    }

    public function insert(array $data): int
    {
        $tiersJson = json_encode(array_values((array) ($data['tiers'] ?? [])), JSON_UNESCAPED_UNICODE);
        if ($tiersJson === false) {
            throw new \RuntimeException('Gagal melakukan encode JSON tiers.');
        }

        $row = $this->db->query(
            'INSERT INTO discount_schemes (name, item_id, method, min_margin_pct, danger_zone_action, tiers, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?::jsonb, ?, NOW(), NOW())
             RETURNING id',
            [
                (string) $data['name'],
                $data['item_id'] !== null ? (int) $data['item_id'] : null,
                (string) $data['method'],
                (string) $data['min_margin_pct'],
                (string) $data['danger_zone_action'],
                $tiersJson,
                PricingMathHelper::toBool($data['is_active'] ?? true),
            ]
        )->getRowArray();

        return (int) ($row['id'] ?? 0);
    }

    public function update(int $id, array $data): bool
    {
        $tiersJson = json_encode(array_values((array) ($data['tiers'] ?? [])), JSON_UNESCAPED_UNICODE);
        if ($tiersJson === false) {
            throw new \RuntimeException('Gagal melakukan encode JSON tiers.');
        }

        $this->db->query(
            'UPDATE discount_schemes
             SET name = ?, item_id = ?, method = ?, min_margin_pct = ?, danger_zone_action = ?, tiers = ?::jsonb, is_active = ?, updated_at = NOW()
             WHERE id = ?',
            [
                (string) $data['name'],
                $data['item_id'] !== null ? (int) $data['item_id'] : null,
                (string) $data['method'],
                (string) $data['min_margin_pct'],
                (string) $data['danger_zone_action'],
                $tiersJson,
                PricingMathHelper::toBool($data['is_active'] ?? true),
                $id,
            ]
        );

        return $this->db->affectedRows() > 0;
    }

    public function delete(int $id): bool
    {
        $this->db->query('DELETE FROM discount_schemes WHERE id = ?', [$id]);

        return $this->db->affectedRows() > 0;
    }

    public function isReferencedInSalesOrderItems(int $id): bool
    {
        $row = $this->db->query(
            'SELECT 1 AS used FROM sales_order_items WHERE discount_scheme_id = ? LIMIT 1',
            [$id]
        )->getRowArray();

        return $row !== null;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function hydrateRow(array $row): array
    {
        $row['is_active'] = PricingMathHelper::toBool($row['is_active'] ?? false);

        $tiers = $row['tiers'] ?? [];
        if (is_string($tiers)) {
            $decoded = json_decode($tiers, true);
            $tiers   = is_array($decoded) ? $decoded : [];
        }
        $row['tiers'] = is_array($tiers) ? array_values($tiers) : [];

        return $row;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D1\Repositories;

use App\Modules\D1\Services\PricingMathHelper;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

class PgItemSellingPriceRepository implements ItemSellingPriceRepositoryInterface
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
            'SELECT isp.*, i.code AS item_code, i.name AS item_name, i.item_type,
                    u.code AS unit_code, u.name AS unit_name,
                    usr.full_name AS created_by_name
             FROM item_selling_prices isp
             JOIN items i ON i.id = isp.item_id
             JOIN units u ON u.id = i.unit_id
             LEFT JOIN users usr ON usr.id = isp.created_by
             WHERE isp.id = ?
             LIMIT 1',
            [$id]
        )->getRowArray();

        if (! is_array($row)) {
            return null;
        }

        $row['is_active'] = PricingMathHelper::toBool($row['is_active'] ?? false);

        return $row;
    }

    public function findActiveByItemId(int $itemId): ?array
    {
        $row = $this->db->query(
            'SELECT isp.*, i.code AS item_code, i.name AS item_name, i.item_type,
                    u.code AS unit_code, u.name AS unit_name
             FROM item_selling_prices isp
             JOIN items i ON i.id = isp.item_id
             JOIN units u ON u.id = i.unit_id
             WHERE isp.item_id = ? AND isp.is_active = TRUE
             LIMIT 1',
            [$itemId]
        )->getRowArray();

        if (! is_array($row)) {
            return null;
        }

        $row['is_active'] = true;

        return $row;
    }

    public function search(array $filters = []): array
    {
        $sql = 'SELECT isp.*, i.code AS item_code, i.name AS item_name, i.item_type,
                       u.code AS unit_code, u.name AS unit_name,
                       usr.full_name AS created_by_name
                FROM item_selling_prices isp
                JOIN items i ON i.id = isp.item_id
                JOIN units u ON u.id = i.unit_id
                LEFT JOIN users usr ON usr.id = isp.created_by
                WHERE 1=1';

        $binds = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $sql     .= ' AND (LOWER(i.code) LIKE LOWER(?) OR LOWER(i.name) LIKE LOWER(?))';
            $like     = '%' . $q . '%';
            $binds[]  = $like;
            $binds[]  = $like;
        }

        $itemId = (int) ($filters['item_id'] ?? 0);
        if ($itemId > 0) {
            $sql    .= ' AND isp.item_id = ?';
            $binds[] = $itemId;
        }

        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status === 'active') {
            $sql .= ' AND isp.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $sql .= ' AND isp.is_active = FALSE';
        }

        $sql .= ' ORDER BY isp.is_active DESC, i.code ASC, isp.effective_date DESC, isp.id DESC';

        $rows = $this->db->query($sql, $binds)->getResultArray();
        foreach ($rows as &$row) {
            $row['is_active'] = PricingMathHelper::toBool($row['is_active'] ?? false);
        }

        return array_values($rows);
    }

    public function lockItemPricingRows(int $itemId): void
    {
        $this->db->query(
            'SELECT id FROM item_selling_prices WHERE item_id = ? FOR UPDATE',
            [$itemId]
        );
    }

    public function deactivateActiveByItemId(int $itemId, ?int $exceptId = null): int
    {
        $sql   = 'UPDATE item_selling_prices SET is_active = FALSE, updated_at = NOW() WHERE item_id = ? AND is_active = TRUE';
        $binds = [$itemId];

        if ($exceptId !== null) {
            $sql    .= ' AND id <> ?';
            $binds[] = $exceptId;
        }

        $this->db->query($sql, $binds);

        return (int) $this->db->affectedRows();
    }

    public function insert(array $data): int
    {
        $row = $this->db->query(
            'INSERT INTO item_selling_prices (item_id, standard_margin_pct, effective_date, is_active, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())
             RETURNING id',
            [
                (int) $data['item_id'],
                (string) $data['standard_margin_pct'],
                (string) $data['effective_date'],
                PricingMathHelper::toBool($data['is_active'] ?? true),
                (int) $data['created_by'],
            ]
        )->getRowArray();

        return (int) ($row['id'] ?? 0);
    }

    public function update(int $id, array $data): bool
    {
        $this->db->query(
            'UPDATE item_selling_prices
             SET item_id = ?, standard_margin_pct = ?, effective_date = ?, is_active = ?, updated_at = NOW()
             WHERE id = ?',
            [
                (int) $data['item_id'],
                (string) $data['standard_margin_pct'],
                (string) $data['effective_date'],
                PricingMathHelper::toBool($data['is_active'] ?? true),
                $id,
            ]
        );

        return $this->db->affectedRows() > 0;
    }

    public function findMaxActiveMinMarginForItem(int $itemId): ?string
    {
        $row = $this->db->query(
            'SELECT MAX(min_margin_pct) AS max_min_margin
             FROM discount_schemes
             WHERE is_active = TRUE AND (item_id = ? OR item_id IS NULL)',
            [$itemId]
        )->getRowArray();

        if (! is_array($row) || $row['max_min_margin'] === null || $row['max_min_margin'] === '') {
            return null;
        }

        return bcadd((string) $row['max_min_margin'], '0', 2);
    }

    public function isReferencedInSalesOrderItems(int $id): bool
    {
        $row = $this->db->query(
            'SELECT 1 AS used FROM sales_order_items WHERE selling_price_id = ? LIMIT 1',
            [$id]
        )->getRowArray();

        return $row !== null;
    }
}

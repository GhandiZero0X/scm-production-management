<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class CoreMasterDataRepository
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function connection(): BaseConnection
    {
        return $this->db;
    }

    /**
     * @param array{q?: string, status?: string} $filters
     *
     * @return list<array<string, mixed>>
     */
    public function searchUnits(array $filters = []): array
    {
        $where  = [];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like     = '%' . strtolower($q) . '%';
            $where[]  = '(LOWER(u.code) LIKE ? OR LOWER(u.name) LIKE ? OR LOWER(COALESCE(u.description, \'\')) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'u.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'u.is_active = FALSE';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $sql = <<<SQL
            SELECT
                u.id, u.code, u.name, u.description, u.is_active, u.created_at, u.updated_at,
                COUNT(DISTINCT i.id) AS item_count
            FROM units u
            LEFT JOIN items i ON i.unit_id = u.id
            {$whereSql}
            GROUP BY u.id
            ORDER BY u.id ASC
            SQL;

        $rows = $this->db->query($sql, $params)->getResultArray();

        return array_map(fn(array $r): array => $this->normalizeRow($r), $rows);
    }

    public function findUnit(int $id): ?array
    {
        $row = $this->db->table('units')->where('id', $id)->get()->getRowArray();

        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getActiveUnits(): array
    {
        return $this->db->table('units')
            ->where('is_active', true)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @param array{q?: string, status?: string} $filters
     *
     * @return list<array<string, mixed>>
     */
    public function searchCustomers(array $filters = []): array
    {
        $where  = [];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like     = '%' . strtolower($q) . '%';
            $where[]  = '(LOWER(c.code) LIKE ? OR LOWER(c.name) LIKE ? OR LOWER(c.shipping_address) LIKE ? OR LOWER(c.contact_info) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'c.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'c.is_active = FALSE';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $rows = $this->db->query(
            "SELECT c.* FROM customers c {$whereSql} ORDER BY c.id ASC",
            $params
        )->getResultArray();

        return array_map(fn(array $r): array => $this->normalizeRow($r), $rows);
    }

    public function findCustomer(int $id): ?array
    {
        $row = $this->db->table('customers')->where('id', $id)->get()->getRowArray();

        return $row ? $this->normalizeRow($row) : null;
    }

    public function nextCustomerCode(): string
    {
        $rows = $this->db->query("SELECT code FROM customers WHERE code ~ '^CUST-[0-9]+$'")->getResultArray();
        $max  = 0;
        foreach ($rows as $r) {
            $num = (int) substr((string) $r['code'], 5);
            if ($num > $max) {
                $max = $num;
            }
        }

        return sprintf('CUST-%03d', $max + 1);
    }

    /**
     * @param array{q?: string, item_type?: string, unit_id?: string, status?: string} $filters
     *
     * @return list<array<string, mixed>>
     */
    public function searchItems(array $filters = []): array
    {
        $where  = [];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like     = '%' . strtolower($q) . '%';
            $where[]  = '(LOWER(i.code) LIKE ? OR LOWER(i.name) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
        }

        $itemType = trim((string) ($filters['item_type'] ?? ''));
        if ($itemType !== '') {
            $where[]  = 'i.item_type = ?';
            $params[] = $itemType;
        }

        $unitId = trim((string) ($filters['unit_id'] ?? ''));
        if ($unitId !== '') {
            $where[]  = 'i.unit_id = ?';
            $params[] = (int) $unitId;
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'i.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'i.is_active = FALSE';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $sql = <<<SQL
            SELECT i.*, u.code AS unit_code, u.name AS unit_name
            FROM items i
            JOIN units u ON u.id = i.unit_id
            {$whereSql}
            ORDER BY i.id ASC
            SQL;

        $rows = $this->db->query($sql, $params)->getResultArray();

        return array_map(fn(array $r): array => $this->normalizeRow($r), $rows);
    }

    /**
     * @return array{all: int, FG: int, RM: int, QC_CONSUMABLE: int, JASA: int}
     */
    public function getItemTypeStats(): array
    {
        $row = $this->db->query(
            <<<'SQL'
            SELECT
                COUNT(*) AS total_all,
                COUNT(*) FILTER (WHERE item_type = 'FG') AS cnt_fg,
                COUNT(*) FILTER (WHERE item_type = 'RM') AS cnt_rm,
                COUNT(*) FILTER (WHERE item_type = 'QC_CONSUMABLE') AS cnt_qc,
                COUNT(*) FILTER (WHERE item_type = 'JASA') AS cnt_jasa
            FROM items
            SQL
        )->getRowArray();

        return [
            'all'           => (int) ($row['total_all'] ?? 0),
            'FG'            => (int) ($row['cnt_fg'] ?? 0),
            'RM'            => (int) ($row['cnt_rm'] ?? 0),
            'QC_CONSUMABLE' => (int) ($row['cnt_qc'] ?? 0),
            'JASA'          => (int) ($row['cnt_jasa'] ?? 0),
        ];
    }

    public function findItem(int $id): ?array
    {
        $row = $this->db->query(
            'SELECT i.*, u.code AS unit_code, u.name AS unit_name FROM items i JOIN units u ON u.id = i.unit_id WHERE i.id = ? LIMIT 1',
            [$id]
        )->getRowArray();

        return $row ? $this->normalizeRow($row) : null;
    }

    public function nextItemCode(string $itemType): string
    {
        $prefix = match ($itemType) {
            'FG'            => 'FG',
            'RM'            => 'RM',
            'JASA'          => 'JSA',
            'QC_CONSUMABLE' => 'QC',
            default         => 'ITM',
        };

        $pattern = '^' . $prefix . '-[0-9]+$';
        $rows    = $this->db->query('SELECT code FROM items WHERE code ~ ?', [$pattern])->getResultArray();
        $max     = 0;
        $offset  = strlen($prefix) + 1;
        foreach ($rows as $r) {
            $num = (int) substr((string) $r['code'], $offset);
            if ($num > $max) {
                $max = $num;
            }
        }

        return sprintf('%s-%04d', $prefix, $max + 1);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getActiveFgItems(): array
    {
        return $this->db->query(
            <<<'SQL'
            SELECT i.id, i.code, i.name, i.unit_id, u.code AS base_unit_code, u.name AS base_unit_name
            FROM items i
            JOIN units u ON u.id = i.unit_id
            WHERE i.item_type = 'FG' AND i.is_active = TRUE
            ORDER BY i.id ASC
            SQL
        )->getResultArray();
    }

    /**
     * @param array{q?: string, item_id?: string, unit_id?: string, status?: string} $filters
     *
     * @return list<array<string, mixed>>
     */
    public function searchConversions(array $filters = []): array
    {
        $where  = [];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like     = '%' . strtolower($q) . '%';
            $where[]  = '(LOWER(i.code) LIKE ? OR LOWER(i.name) LIKE ? OR LOWER(su.code) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $itemId = trim((string) ($filters['item_id'] ?? ''));
        if ($itemId !== '') {
            $where[]  = 'c.item_id = ?';
            $params[] = (int) $itemId;
        }

        $unitId = trim((string) ($filters['unit_id'] ?? ''));
        if ($unitId !== '') {
            $where[]  = 'c.unit_id = ?';
            $params[] = (int) $unitId;
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'c.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'c.is_active = FALSE';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $sql = <<<SQL
            SELECT
                c.*,
                i.code AS item_code,
                i.name AS item_name,
                bu.code AS base_unit_code,
                bu.name AS base_unit_name,
                su.code AS sales_unit_code,
                su.name AS sales_unit_name
            FROM item_unit_conversions c
            JOIN items i ON i.id = c.item_id
            JOIN units bu ON bu.id = i.unit_id
            JOIN units su ON su.id = c.unit_id
            {$whereSql}
            ORDER BY i.id ASC, c.conversion_factor ASC, c.id ASC
            SQL;

        $rows = $this->db->query($sql, $params)->getResultArray();

        return array_map(fn(array $r): array => $this->normalizeRow($r), $rows);
    }

    public function findConversion(int $id): ?array
    {
        $row = $this->db->query(
            <<<'SQL'
            SELECT
                c.*,
                i.code AS item_code,
                i.name AS item_name,
                bu.code AS base_unit_code,
                bu.name AS base_unit_name,
                su.code AS sales_unit_code,
                su.name AS sales_unit_name
            FROM item_unit_conversions c
            JOIN items i ON i.id = c.item_id
            JOIN units bu ON bu.id = i.unit_id
            JOIN units su ON su.id = c.unit_id
            WHERE c.id = ?
            LIMIT 1
            SQL,
            [$id]
        )->getRowArray();

        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        foreach (['is_active', 'is_default_sales'] as $boolCol) {
            if (array_key_exists($boolCol, $row)) {
                $row[$boolCol] = $this->normalizeBool($row[$boolCol]);
            }
        }

        return $row;
    }

    private function normalizeBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 't', 'true', 'y', 'yes', 'on'], true);
    }
}

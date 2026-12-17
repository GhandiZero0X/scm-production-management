<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class PgMasterDataExportRepository implements MasterDataExportRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    public function fetchRows(string $type, array $filters = [], int $limit = 10001): array
    {
        $limit = max(1, $limit);

        return match ($type) {
            'users'            => $this->fetchUsers($filters, $limit),
            'roles'            => $this->fetchRoles($filters, $limit),
            'units'            => $this->fetchUnits($filters, $limit),
            'unit_conversions' => $this->fetchUnitConversions($filters, $limit),
            'customers'        => $this->fetchCustomers($filters, $limit),
            'items'            => $this->fetchItems($filters, $limit),
            'selling_prices'   => $this->fetchSellingPrices($filters, $limit),
            'discount_schemes' => $this->fetchDiscountSchemes($filters, $limit),
            'reject_prices'    => $this->fetchRejectPrices($filters, $limit),
            'warehouses'       => $this->fetchWarehouses($filters, $limit),
            'standard_costs'   => $this->fetchStandardCosts($filters, $limit),
            'qc_parameters'    => $this->fetchQcParameters($filters, $limit),
            default            => [],
        };
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function fetchUsers(array $filters, int $limit): array
    {
        $where  = [];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like     = '%' . strtolower($q) . '%';
            $where[]  = '(LOWER(u.full_name) LIKE ? OR LOWER(u.username) LIKE ? OR LOWER(u.email) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if (! empty($filters['role_id'])) {
            $where[]  = 'u.role_id = ?';
            $params[] = (int) $filters['role_id'];
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'u.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'u.is_active = FALSE';
        } elseif ($status === 'mfa_active') {
            $where[] = 'u.mfa_enabled = TRUE';
        } elseif ($status === 'totp_active') {
            $where[] = 'u.totp_enabled_at IS NOT NULL';
        } elseif ($status === 'totp_inactive') {
            $where[] = 'u.totp_enabled_at IS NULL';
        } elseif ($status === 'pending_pin') {
            $where[] = 'u.mfa_enabled = FALSE';
        } elseif ($status === 'locked') {
            $where[] = 'u.locked_until IS NOT NULL AND u.locked_until > NOW()';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $params[] = $limit;

        $sql = <<<SQL
            SELECT
                u.id,
                u.full_name,
                u.username,
                u.email,
                r.code AS role_code,
                r.name AS role_name,
                u.mfa_enabled,
                u.totp_enabled_at,
                u.is_active,
                u.last_login_at,
                u.created_at
            FROM users u
            JOIN roles r ON r.id = u.role_id
            {$whereSql}
            ORDER BY u.id ASC
            LIMIT ?
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function fetchRoles(array $filters, int $limit): array
    {
        $where  = [];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like     = '%' . strtolower($q) . '%';
            $where[]  = '(LOWER(r.code) LIKE ? OR LOWER(r.name) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $params[] = $limit;

        $sql = <<<SQL
            SELECT
                r.id,
                r.code,
                r.name,
                r.description,
                COUNT(DISTINCT u.id) AS user_count,
                COUNT(DISTINCT rp.permission_id) AS perm_count
            FROM roles r
            LEFT JOIN users u ON u.role_id = r.id
            LEFT JOIN role_permissions rp ON rp.role_id = r.id
            {$whereSql}
            GROUP BY r.id
            ORDER BY r.id ASC
            LIMIT ?
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function fetchUnits(array $filters, int $limit): array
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
        $params[] = $limit;

        $sql = <<<SQL
            SELECT
                u.id,
                u.code,
                u.name,
                u.description,
                COUNT(DISTINCT i.id) AS item_count,
                u.is_active
            FROM units u
            LEFT JOIN items i ON i.unit_id = u.id
            {$whereSql}
            GROUP BY u.id
            ORDER BY u.id ASC
            LIMIT ?
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function fetchUnitConversions(array $filters, int $limit): array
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

        if (! empty($filters['item_id'])) {
            $where[]  = 'c.item_id = ?';
            $params[] = (int) $filters['item_id'];
        }

        if (! empty($filters['unit_id'])) {
            $where[]  = 'c.unit_id = ?';
            $params[] = (int) $filters['unit_id'];
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'c.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'c.is_active = FALSE';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $params[] = $limit;

        $sql = <<<SQL
            SELECT
                c.id,
                i.code AS item_code,
                i.name AS item_name,
                su.code AS sales_unit_code,
                c.conversion_factor,
                bu.code AS base_unit_code,
                c.is_default_sales,
                c.is_active
            FROM item_unit_conversions c
            JOIN items i ON i.id = c.item_id
            JOIN units bu ON bu.id = i.unit_id
            JOIN units su ON su.id = c.unit_id
            {$whereSql}
            ORDER BY i.id ASC, c.conversion_factor ASC, c.id ASC
            LIMIT ?
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function fetchCustomers(array $filters, int $limit): array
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
        $params[] = $limit;

        $sql = <<<SQL
            SELECT
                c.id,
                c.code,
                c.name,
                c.contact_info,
                c.shipping_address,
                c.is_active
            FROM customers c
            {$whereSql}
            ORDER BY c.id ASC
            LIMIT ?
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function fetchItems(array $filters, int $limit): array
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

        if (! empty($filters['unit_id'])) {
            $where[]  = 'i.unit_id = ?';
            $params[] = (int) $filters['unit_id'];
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'i.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'i.is_active = FALSE';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $params[] = $limit;

        $sql = <<<SQL
            SELECT
                i.id,
                i.code,
                i.name,
                i.item_type,
                u.code AS unit_code,
                u.name AS unit_name,
                i.is_active
            FROM items i
            JOIN units u ON u.id = i.unit_id
            {$whereSql}
            ORDER BY i.id ASC
            LIMIT ?
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function fetchSellingPrices(array $filters, int $limit): array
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

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'sp.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'sp.is_active = FALSE';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $params[] = $limit;

        $sql = <<<SQL
            SELECT
                sp.id,
                i.code AS item_code,
                i.name AS item_name,
                u.code AS unit_code,
                sp.standard_margin_pct,
                sp.effective_date,
                sp.is_active,
                sp.updated_at
            FROM item_selling_prices sp
            JOIN items i ON i.id = sp.item_id
            JOIN units u ON u.id = i.unit_id
            {$whereSql}
            ORDER BY sp.is_active DESC, i.code ASC, sp.id DESC
            LIMIT ?
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function fetchDiscountSchemes(array $filters, int $limit): array
    {
        $where  = [];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like     = '%' . strtolower($q) . '%';
            $where[]  = '(LOWER(ds.name) LIKE ? OR LOWER(COALESCE(i.code, \'\')) LIKE ? OR LOWER(COALESCE(i.name, \'\')) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $method = trim((string) ($filters['method'] ?? ''));
        if ($method !== '') {
            $where[]  = 'ds.method = ?';
            $params[] = strtoupper($method);
        }

        $danger = trim((string) ($filters['danger_zone_action'] ?? ''));
        if ($danger !== '') {
            $where[]  = 'ds.danger_zone_action = ?';
            $params[] = strtoupper($danger);
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'ds.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'ds.is_active = FALSE';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $params[] = $limit;

        $sql = <<<SQL
            SELECT
                ds.id,
                ds.name,
                ds.item_id,
                i.code AS item_code,
                i.name AS item_name,
                ds.method,
                ds.tiers,
                ds.min_margin_pct,
                ds.danger_zone_action,
                ds.is_active
            FROM discount_schemes ds
            LEFT JOIN items i ON i.id = ds.item_id
            {$whereSql}
            ORDER BY ds.is_active DESC, ds.id ASC
            LIMIT ?
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function fetchRejectPrices(array $filters, int $limit): array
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

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'rp.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'rp.is_active = FALSE';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $params[] = $limit;

        $sql = <<<SQL
            SELECT
                rp.id,
                i.code AS item_code,
                i.name AS item_name,
                u.code AS unit_code,
                rp.reject_price,
                rp.is_active,
                rp.updated_at
            FROM reject_price_schemes rp
            JOIN items i ON i.id = rp.item_id
            JOIN units u ON u.id = i.unit_id
            {$whereSql}
            ORDER BY rp.is_active DESC, i.code ASC, rp.id DESC
            LIMIT ?
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function fetchWarehouses(array $filters, int $limit): array
    {
        $where  = [];
        $params = [];

        $whCode = strtoupper(trim((string) ($filters['warehouse_code'] ?? '')));
        if ($whCode !== '') {
            $where[]  = 'UPPER(w.code) = ?';
            $params[] = $whCode;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like     = '%' . strtolower($q) . '%';
            $where[]  = '(LOWER(w.code) LIKE ? OR LOWER(w.name) LIKE ? OR LOWER(COALESCE(wl.code, \'\')) LIKE ? OR LOWER(COALESCE(wl.name, \'\')) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $isActive = trim((string) ($filters['is_active'] ?? $filters['status'] ?? ''));
        if ($isActive === 'active' || $isActive === '1' || $isActive === 'true') {
            $where[] = 'w.is_active = TRUE';
        } elseif ($isActive === 'inactive' || $isActive === '0' || $isActive === 'false') {
            $where[] = 'w.is_active = FALSE';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $params[] = $limit;

        $sql = <<<SQL
            SELECT
                w.id AS warehouse_id,
                w.code AS warehouse_code,
                w.name AS warehouse_name,
                w.is_active AS warehouse_active,
                wl.id AS location_id,
                wl.code AS location_code,
                wl.name AS location_name,
                wl.is_active AS location_active
            FROM warehouses w
            LEFT JOIN warehouse_locations wl ON wl.warehouse_id = w.id
            {$whereSql}
            ORDER BY w.id ASC, wl.code ASC NULLS LAST
            LIMIT ?
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function fetchStandardCosts(array $filters, int $limit): array
    {
        $where  = ["i.item_type IN ('RM', 'JASA', 'QC_CONSUMABLE')"];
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

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'sc.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'sc.is_active = FALSE';
        }

        $dateFrom = trim((string) ($filters['date_from'] ?? $filters['start_date'] ?? ''));
        if ($dateFrom !== '') {
            $where[]  = 'sc.effective_date >= ?';
            $params[] = $dateFrom;
        }

        $dateTo = trim((string) ($filters['date_to'] ?? $filters['end_date'] ?? ''));
        if ($dateTo !== '') {
            $where[]  = 'sc.effective_date <= ?';
            $params[] = $dateTo;
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $params[] = $limit;

        $sql = <<<SQL
            SELECT
                sc.id,
                i.code AS item_code,
                i.name AS item_name,
                i.item_type,
                u.code AS unit_code,
                sc.standard_cost,
                sc.effective_date,
                sc.is_active,
                COALESCE(u2.full_name, u1.full_name, '-') AS actor_name
            FROM item_standard_costs sc
            JOIN items i ON i.id = sc.item_id
            JOIN units u ON u.id = i.unit_id
            LEFT JOIN users u1 ON u1.id = sc.created_by
            LEFT JOIN users u2 ON u2.id = sc.updated_by
            {$whereSql}
            ORDER BY sc.effective_date DESC, sc.id DESC
            LIMIT ?
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    private function fetchQcParameters(array $filters, int $limit): array
    {
        $where  = [];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like     = '%' . strtolower($q) . '%';
            $where[]  = '(LOWER(q.code) LIKE ? OR LOWER(q.name) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
        }

        $stage = trim((string) ($filters['stage'] ?? $filters['inspection_stage'] ?? ''));
        if ($stage !== '') {
            $where[]  = 'q.inspection_stage = ?';
            $params[] = strtoupper($stage);
        }

        $dataType = trim((string) ($filters['data_type'] ?? ''));
        if ($dataType !== '') {
            $where[]  = 'q.data_type = ?';
            $params[] = strtoupper($dataType);
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status === 'active') {
            $where[] = 'q.is_active = TRUE';
        } elseif ($status === 'inactive') {
            $where[] = 'q.is_active = FALSE';
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $params[] = $limit;

        $sql = <<<SQL
            SELECT
                q.id,
                q.code,
                q.name,
                q.inspection_stage,
                q.data_type,
                q.min_value,
                q.max_value,
                q.unit_label,
                q.pass_label,
                q.fail_label,
                q.is_mandatory,
                q.is_active
            FROM qc_parameters q
            {$whereSql}
            ORDER BY q.inspection_stage ASC, q.code ASC
            LIMIT ?
            SQL;

        return $this->db->query($sql, $params)->getResultArray();
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\WarehouseQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * API-08: Read-only Master Warehouse & Location query with has_active_stock flag.
 */
class WarehouseQueryService implements WarehouseQueryServiceInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listWithLocations(array $filter = []): array
    {
        $includeLocations = ! array_key_exists('include_locations', $filter)
            || filter_var($filter['include_locations'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false;

        $where  = [];
        $params = [];

        if (array_key_exists('is_active', $filter) && $filter['is_active'] !== '' && $filter['is_active'] !== null) {
            $isActive = filter_var($filter['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $where[]  = 'w.is_active = ?';
                $params[] = $isActive;
            }
        }

        if (! empty($filter['warehouse_code'])) {
            $code = strtoupper(trim((string) $filter['warehouse_code']));
            if (strlen($code) > 20 || preg_match('/^[A-Z0-9][A-Z0-9_-]*$/', $code) !== 1) {
                throw DomainValidationException::badRequest(
                    'VAL-002',
                    'Parameter warehouse_code tidak valid.',
                    ['warehouse_code' => ['Kode gudang maksimal 20 karakter (huruf, angka, tanda hubung, atau garis bawah).']]
                );
            }
            $where[]  = 'w.code = ?';
            $params[] = $code;
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $warehouses = $this->db->query(
            <<<SQL
            SELECT w.id, w.code, w.name, w.is_active,
                   (
                       SELECT COUNT(*)
                       FROM warehouse_locations wl_act
                       WHERE wl_act.warehouse_id = w.id AND wl_act.is_active = TRUE
                   ) AS active_location_count,
                   EXISTS (
                       SELECT 1 FROM stock_balances sb
                       WHERE sb.warehouse_id = w.id AND sb.qty_on_hand > 0
                   ) AS has_active_stock
            FROM warehouses w
            {$whereSql}
            ORDER BY w.id ASC
            SQL,
            $params
        )->getResultArray();

        $locationsByWh = [];
        if ($includeLocations && $warehouses !== []) {
            $whIds        = array_map(static fn (array $w): int => (int) $w['id'], $warehouses);
            $placeholders = implode(',', array_fill(0, count($whIds), '?'));
            $locWhere     = ["wl.warehouse_id IN ({$placeholders})"];
            $locParams    = $whIds;

            if (array_key_exists('is_active', $filter) && $filter['is_active'] !== '' && $filter['is_active'] !== null) {
                $isActive = filter_var($filter['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($isActive !== null) {
                    $locWhere[]  = 'wl.is_active = ?';
                    $locParams[] = $isActive;
                }
            }

            $locSql = 'WHERE ' . implode(' AND ', $locWhere);
            $locs   = $this->db->query(
                <<<SQL
                SELECT wl.id, wl.warehouse_id, wl.code, wl.name, wl.is_active,
                       COALESCE(COUNT(DISTINCT sb.batch_id) FILTER (WHERE sb.qty_on_hand > 0), 0) AS active_batch_count,
                       EXISTS (
                           SELECT 1 FROM stock_balances sb2
                           WHERE sb2.location_id = wl.id AND sb2.qty_on_hand > 0
                       ) AS has_active_stock
                FROM warehouse_locations wl
                LEFT JOIN stock_balances sb ON sb.location_id = wl.id
                {$locSql}
                GROUP BY wl.id, wl.warehouse_id, wl.code, wl.name, wl.is_active
                ORDER BY wl.id ASC
                SQL,
                $locParams
            )->getResultArray();

            foreach ($locs as $loc) {
                $whId                   = (int) $loc['warehouse_id'];
                $locationsByWh[$whId][] = [
                    'location_id'        => (int) $loc['id'],
                    'warehouse_id'       => $whId,
                    'code'               => (string) $loc['code'],
                    'name'               => (string) $loc['name'],
                    'is_active'          => $this->toBool($loc['is_active']),
                    'has_active_stock'   => $this->toBool($loc['has_active_stock']),
                    'active_batch_count' => (int) $loc['active_batch_count'],
                ];
            }
        }

        $result = [];
        foreach ($warehouses as $wh) {
            $whId = (int) $wh['id'];
            $row  = [
                'warehouse_id'          => $whId,
                'code'                  => (string) $wh['code'],
                'name'                  => (string) $wh['name'],
                'is_active'             => $this->toBool($wh['is_active']),
                'has_active_stock'      => $this->toBool($wh['has_active_stock']),
                'active_location_count' => (int) ($wh['active_location_count'] ?? 0),
            ];
            if ($includeLocations) {
                $row['locations'] = $locationsByWh[$whId] ?? [];
            }
            $result[] = $row;
        }

        return $result;
    }

    private function toBool(mixed $value): bool
    {
        return is_bool($value) ? $value : in_array($value, [true, 1, '1', 't', 'true', 'TRUE'], true);
    }
}

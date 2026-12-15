<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\StockBalanceQueryServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * API-15: Read-only query for stock balances with batch age classification and FEFO sorting.
 */
class StockBalanceQueryService implements StockBalanceQueryServiceInterface
{
    private BaseConnection $db;
    private StockMutationService $stockMutation;

    public function __construct(?BaseConnection $db = null, ?StockMutationService $stockMutation = null)
    {
        $this->db            = $db ?? Database::connect();
        $this->stockMutation = $stockMutation ?? new StockMutationService(null, $this->db);
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return array<string, mixed>
     */
    public function getAvailableBalances(array $filter = []): array
    {
        $page    = max(1, (int) ($filter['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filter['per_page'] ?? 25)));
        $offset  = ($page - 1) * $perPage;

        $where  = ['1=1'];
        $params = [];

        if (! empty($filter['warehouse_id'])) {
            $where[]  = 'sb.warehouse_id = ?';
            $params[] = (int) $filter['warehouse_id'];
        }

        if (! empty($filter['warehouse_code'])) {
            $where[]  = 'w.code = ?';
            $params[] = trim((string) $filter['warehouse_code']);
        }

        if (! empty($filter['item_id'])) {
            $where[]  = 'sb.item_id = ?';
            $params[] = (int) $filter['item_id'];
        }

        if (! empty($filter['item_type'])) {
            $where[]  = 'i.item_type = ?';
            $params[] = trim((string) $filter['item_type']);
        }

        if (! empty($filter['batch_id'])) {
            $where[]  = 'sb.batch_id = ?';
            $params[] = (int) $filter['batch_id'];
        }

        if (! empty($filter['sales_order_id'])) {
            $where[]  = 'sb.sales_order_id = ?';
            $params[] = (int) $filter['sales_order_id'];
        }

        if (! isset($filter['include_zero']) || ! filter_var($filter['include_zero'], FILTER_VALIDATE_BOOLEAN)) {
            $where[] = 'sb.qty_on_hand > 0';
        }

        $todayStr = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        if (isset($filter['exclude_expired']) && filter_var($filter['exclude_expired'], FILTER_VALIDATE_BOOLEAN)) {
            $where[]  = '(b.expired_date IS NULL OR b.expired_date > ?)';
            $params[] = $todayStr;
        }

        $whereSql = implode(' AND ', $where);

        $countRow = $this->db->query(
            "SELECT COUNT(*) AS total
             FROM stock_balances sb
             INNER JOIN items i ON i.id = sb.item_id
             INNER JOIN warehouses w ON w.id = sb.warehouse_id
             INNER JOIN batches b ON b.id = sb.batch_id
             WHERE {$whereSql}",
            $params
        )->getRowArray();

        $total = (int) ($countRow['total'] ?? 0);

        $rows = $this->db->query(
            "SELECT sb.id, sb.item_id, i.code AS item_code, i.name AS item_name, i.item_type,
                    u.code AS unit_code, u.name AS unit_name,
                    sb.warehouse_id, w.code AS warehouse_code, w.name AS warehouse_name,
                    sb.location_id, wl.code AS location_code, wl.name AS location_name,
                    sb.batch_id, b.batch_number, b.source_type, b.expired_date, b.reject_disposition,
                    sb.sales_order_id, sb.qty_on_hand, sb.updated_at
             FROM stock_balances sb
             INNER JOIN items i ON i.id = sb.item_id
             INNER JOIN units u ON u.id = i.unit_id
             INNER JOIN warehouses w ON w.id = sb.warehouse_id
             INNER JOIN warehouse_locations wl ON wl.id = sb.location_id
             INNER JOIN batches b ON b.id = sb.batch_id
             WHERE {$whereSql}
             ORDER BY b.expired_date ASC NULLS LAST, sb.id ASC
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        )->getResultArray();

        $items = [];
        foreach ($rows as $row) {
            $batchAgeStatus = $row['expired_date'] !== null
                ? $this->stockMutation->classifyBatchAge((string) $row['expired_date'], $todayStr)
                : 'AKTIF';

            $items[] = [
                'id'                 => (int) $row['id'],
                'item_id'            => (int) $row['item_id'],
                'item_code'          => $row['item_code'],
                'item_name'          => $row['item_name'],
                'item_type'          => $row['item_type'],
                'unit_code'          => $row['unit_code'],
                'unit_name'          => $row['unit_name'],
                'warehouse_id'       => (int) $row['warehouse_id'],
                'warehouse_code'     => $row['warehouse_code'],
                'warehouse_name'     => $row['warehouse_name'],
                'location_id'        => (int) $row['location_id'],
                'location_code'      => $row['location_code'],
                'location_name'      => $row['location_name'],
                'batch_id'           => (int) $row['batch_id'],
                'batch_number'       => $row['batch_number'],
                'source_type'        => $row['source_type'],
                'expired_date'       => $row['expired_date'],
                'reject_disposition' => $row['reject_disposition'],
                'batch_age_status'   => $batchAgeStatus,
                'sales_order_id'     => $row['sales_order_id'] !== null ? (int) $row['sales_order_id'] : null,
                'qty_on_hand'        => (string) $row['qty_on_hand'],
                'updated_at'         => $row['updated_at'],
            ];
        }

        return [
            'items' => $items,
            'meta'  => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }
}

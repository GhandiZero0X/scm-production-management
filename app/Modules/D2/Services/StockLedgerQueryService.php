<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\StockLedgerQueryServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * API-16: Read-only query for append-only stock ledger (kartu stok).
 */
class StockLedgerQueryService implements StockLedgerQueryServiceInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return array<string, mixed>
     */
    public function getStockCard(array $filter = []): array
    {
        $page    = max(1, (int) ($filter['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filter['per_page'] ?? 25)));
        $offset  = ($page - 1) * $perPage;

        $where  = ['1=1'];
        $params = [];

        if (! empty($filter['item_id'])) {
            $where[]  = 'sl.item_id = ?';
            $params[] = (int) $filter['item_id'];
        }

        if (! empty($filter['warehouse_id'])) {
            $where[]  = 'sl.warehouse_id = ?';
            $params[] = (int) $filter['warehouse_id'];
        }

        if (! empty($filter['batch_id'])) {
            $where[]  = 'sl.batch_id = ?';
            $params[] = (int) $filter['batch_id'];
        }

        if (! empty($filter['movement_type'])) {
            $where[]  = 'sl.movement_type = ?';
            $params[] = trim((string) $filter['movement_type']);
        }

        if (! empty($filter['reference_type'])) {
            $where[]  = 'sl.reference_type = ?';
            $params[] = trim((string) $filter['reference_type']);
        }

        if (! empty($filter['date_from'])) {
            $where[]  = 'sl.created_at >= ?';
            $params[] = trim((string) $filter['date_from']) . ' 00:00:00';
        }

        if (! empty($filter['date_to'])) {
            $where[]  = 'sl.created_at <= ?';
            $params[] = trim((string) $filter['date_to']) . ' 23:59:59';
        }

        $whereSql = implode(' AND ', $where);

        $countRow = $this->db->query(
            "SELECT COUNT(*) AS total FROM stock_ledger sl WHERE {$whereSql}",
            $params
        )->getRowArray();

        $total = (int) ($countRow['total'] ?? 0);

        $rows = $this->db->query(
            "SELECT sl.id, sl.item_id, i.code AS item_code, i.name AS item_name, u.code AS unit_code,
                    sl.warehouse_id, w.code AS warehouse_code,
                    sl.location_id, wl.code AS location_code,
                    sl.batch_id, b.batch_number,
                    sl.sales_order_id, sl.movement_type, sl.qty_change,
                    sl.reference_type, sl.reference_id, sl.reference_number,
                    sl.notes, sl.created_at, sl.created_by
             FROM stock_ledger sl
             INNER JOIN items i ON i.id = sl.item_id
             INNER JOIN units u ON u.id = i.unit_id
             INNER JOIN warehouses w ON w.id = sl.warehouse_id
             INNER JOIN warehouse_locations wl ON wl.id = sl.location_id
             INNER JOIN batches b ON b.id = sl.batch_id
             WHERE {$whereSql}
             ORDER BY sl.created_at DESC, sl.id DESC
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        )->getResultArray();

        return [
            'items' => $rows,
            'meta'  => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }
}

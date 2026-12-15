<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\ReturnReceiptQueryServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * API-17: Lists posted return receipts (penerimaan barang retur dari D1).
 */
class ReturnReceiptQueryService implements ReturnReceiptQueryServiceInterface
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
    public function listPosted(array $filter = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (! empty($filter['sales_return_id'])) {
            $where[]  = 'rr.sales_return_id = ?';
            $params[] = (int) $filter['sales_return_id'];
        }

        if (! empty($filter['warehouse_id'])) {
            $where[]  = 'rr.warehouse_id = ?';
            $params[] = (int) $filter['warehouse_id'];
        }

        if (! empty($filter['date_from'])) {
            $where[]  = 'rr.receipt_date >= ?';
            $params[] = trim((string) $filter['date_from']);
        }

        if (! empty($filter['date_to'])) {
            $where[]  = 'rr.receipt_date <= ?';
            $params[] = trim((string) $filter['date_to']);
        }

        $limit    = min(100, max(1, (int) ($filter['limit'] ?? 50)));
        $whereSql = implode(' AND ', $where);

        $rows = $this->db->query(
            "SELECT rr.id, rr.rr_number, rr.sales_return_id, rr.receipt_date,
                    rr.warehouse_id, w.code AS warehouse_code, rr.notes,
                    rr.posted_by, rr.created_at
             FROM return_receipts rr
             INNER JOIN warehouses w ON w.id = rr.warehouse_id
             WHERE {$whereSql}
             ORDER BY rr.receipt_date DESC, rr.id DESC
             LIMIT ?",
            array_merge($params, [$limit])
        )->getResultArray();

        if ($rows === []) {
            return [];
        }

        $rrIds        = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $placeholders = implode(', ', array_fill(0, count($rrIds), '?'));

        $itemRows = $this->db->query(
            "SELECT rri.id, rri.return_receipt_id, rri.sales_return_item_id,
                    rri.item_id, i.code AS item_code, i.name AS item_name,
                    rri.location_id, wl.code AS location_code,
                    rri.source_batch_id, rri.batch_id, b.batch_number,
                    rri.qty_received, rri.expired_date
             FROM return_receipt_items rri
             INNER JOIN items i ON i.id = rri.item_id
             INNER JOIN warehouse_locations wl ON wl.id = rri.location_id
             INNER JOIN batches b ON b.id = rri.batch_id
             WHERE rri.return_receipt_id IN ({$placeholders})
             ORDER BY rri.id ASC",
            $rrIds
        )->getResultArray();

        $itemsByRr = [];
        foreach ($itemRows as $item) {
            $itemsByRr[(int) $item['return_receipt_id']][] = $item;
        }

        foreach ($rows as &$row) {
            $row['items'] = $itemsByRr[(int) $row['id']] ?? [];
        }
        unset($row);

        return $rows;
    }
}

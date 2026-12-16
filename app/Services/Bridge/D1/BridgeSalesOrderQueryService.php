<?php

declare(strict_types=1);

namespace App\Services\Bridge\D1;

use App\Contracts\D1\SalesOrderQueryServiceInterface;
use App\Modules\D3\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Bridge adapter for API-04 (GET /api/v1/sales-orders).
 * Used by Domain D3 (PRO creation) and D4 until Domain D1 implements its module.
 */
class BridgeSalesOrderQueryService implements SalesOrderQueryServiceInterface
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
    public function getOpenOrders(array $filter = []): array
    {
        $where  = ["so.status IN ('Approved', 'Partially Delivered')", "so.so_type = 'REGULER'"];
        $params = [];

        if (! empty($filter['status'])) {
            $where[]  = 'so.status = ?';
            $params[] = trim((string) $filter['status']);
        }

        if (! empty($filter['item_fg_id'])) {
            $where[]  = 'soi.item_id = ?';
            $params[] = (int) $filter['item_fg_id'];
        }

        if (! empty($filter['q'])) {
            $like     = '%' . trim((string) $filter['q']) . '%';
            $where[]  = '(so.so_number ILIKE ? OR c.name ILIKE ? OR i.code ILIKE ? OR i.name ILIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $limit    = min(100, max(1, (int) ($filter['limit'] ?? 50)));
        $whereSql = implode(' AND ', $where);

        $rows = $this->db->query(
            <<<SQL
            SELECT so.id AS sales_order_id,
                   so.so_number,
                   so.so_type,
                   so.so_date,
                   so.status,
                   so.customer_id,
                   c.name AS customer_name,
                   soi.id AS sales_order_item_id,
                   soi.item_id AS item_fg_id,
                   i.code AS item_code,
                   i.name AS item_name,
                   u.code AS unit_code,
                   soi.conversion_factor_snapshot,
                   soi.qty_ordered,
                   soi.qty_ordered_base,
                   soi.qty_delivered_base,
                   COALESCE((
                       SELECT SUM(psa.qty_allocated)
                       FROM pro_so_allocations psa
                       WHERE psa.sales_order_item_id = soi.id
                         AND psa.sales_return_id IS NULL
                   ), 0) AS qty_already_allocated
            FROM sales_orders so
            INNER JOIN customers c ON c.id = so.customer_id
            INNER JOIN sales_order_items soi ON soi.sales_order_id = so.id
            INNER JOIN items i ON i.id = soi.item_id
            INNER JOIN units u ON u.id = soi.unit_id
            WHERE {$whereSql}
            ORDER BY so.so_date ASC, so.id ASC, soi.id ASC
            LIMIT {$limit}
            SQL,
            $params
        )->getResultArray();

        $result = [];
        foreach ($rows as $row) {
            $orderedBase   = bcadd((string) $row['qty_ordered_base'], '0', 4);
            $deliveredBase = bcadd((string) $row['qty_delivered_base'], '0', 4);
            $allocatedBase = bcadd((string) $row['qty_already_allocated'], '0', 4);
            $remainingBase = bcsub($orderedBase, $deliveredBase, 4);
            $unallocated   = bcsub($orderedBase, $allocatedBase, 4);
            if (bccomp($unallocated, $remainingBase, 4) > 0) {
                $unallocated = $remainingBase;
            }
            if (bccomp($unallocated, '0.0000', 4) <= 0) {
                continue;
            }
            $row['qty_remaining_base']   = $remainingBase;
            $row['qty_unallocated_base'] = $unallocated;
            $result[] = $row;
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOrderDetail(int $soId): array
    {
        if ($soId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'sales_order_id tidak valid.');
        }

        $header = $this->db->query(
            <<<'SQL'
            SELECT so.id, so.so_number, so.so_type, so.so_date, so.status,
                   so.customer_id, c.code AS customer_code, c.name AS customer_name
            FROM sales_orders so
            INNER JOIN customers c ON c.id = so.customer_id
            WHERE so.id = ?
            LIMIT 1
            SQL,
            [$soId]
        )->getRowArray();

        if ($header === null) {
            throw DomainValidationException::notFound('VAL-004', 'Sales Order tidak ditemukan.');
        }

        $items = $this->db->query(
            <<<'SQL'
            SELECT soi.*, i.code AS item_code, i.name AS item_name, u.code AS unit_code
            FROM sales_order_items soi
            INNER JOIN items i ON i.id = soi.item_id
            INNER JOIN units u ON u.id = soi.unit_id
            WHERE soi.sales_order_id = ?
            ORDER BY soi.id ASC
            SQL,
            [$soId]
        )->getResultArray();

        $header['items'] = $items;

        return $header;
    }
}

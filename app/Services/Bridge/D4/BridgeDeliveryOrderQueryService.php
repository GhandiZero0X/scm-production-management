<?php

declare(strict_types=1);

namespace App\Services\Bridge\D4;

use App\Contracts\D4\DeliveryOrderQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Bridge adapter for API-32 (GET /api/v1/delivery-orders).
 */
class BridgeDeliveryOrderQueryService implements DeliveryOrderQueryServiceInterface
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
    public function listByStatus(array $filter = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (! empty($filter['status'])) {
            $where[]  = 'do_hdr.status = ?';
            $params[] = trim((string) $filter['status']);
        }

        if (! empty($filter['sales_order_id'])) {
            $where[]  = 'do_hdr.sales_order_id = ?';
            $params[] = (int) $filter['sales_order_id'];
        }

        if (! empty($filter['do_type'])) {
            $where[]  = 'do_hdr.do_type = ?';
            $params[] = trim((string) $filter['do_type']);
        }

        $limit    = min(100, max(1, (int) ($filter['limit'] ?? 50)));
        $whereSql = implode(' AND ', $where);

        return $this->db->query(
            "SELECT do_hdr.id, do_hdr.do_number, do_hdr.do_type, do_hdr.sales_order_id,
                    so.so_number, do_hdr.sales_return_id, do_hdr.is_billable,
                    do_hdr.status, do_hdr.shipping_address, do_hdr.dispatched_at, do_hdr.created_at
             FROM delivery_orders do_hdr
             INNER JOIN sales_orders so ON so.id = do_hdr.sales_order_id
             WHERE {$whereSql}
             ORDER BY do_hdr.id DESC
             LIMIT ?",
            array_merge($params, [$limit])
        )->getResultArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function getById(int $doId): array
    {
        $header = $this->db->query(
            'SELECT do_hdr.*, so.so_number
             FROM delivery_orders do_hdr
             INNER JOIN sales_orders so ON so.id = do_hdr.sales_order_id
             WHERE do_hdr.id = ?
             LIMIT 1',
            [$doId]
        )->getRowArray();

        if ($header === null) {
            throw DomainValidationException::notFound('VAL-004', 'Delivery Order tidak ditemukan.');
        }

        $header['items'] = $this->db->query(
            'SELECT doi.*, i.code AS item_code, i.name AS item_name, u.code AS unit_code
             FROM delivery_order_items doi
             INNER JOIN items i ON i.id = doi.item_id
             INNER JOIN units u ON u.id = doi.unit_id
             WHERE doi.delivery_order_id = ?
             ORDER BY doi.id ASC',
            [$doId]
        )->getResultArray();

        return $header;
    }
}

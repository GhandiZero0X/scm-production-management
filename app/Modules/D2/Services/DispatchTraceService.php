<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\DispatchTraceServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * API-18: Returns batch/location dispatch allocations for a Delivery Order.
 */
class DispatchTraceService implements DispatchTraceServiceInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getByDeliveryOrder(int $deliveryOrderId): array
    {
        if ($deliveryOrderId <= 0) {
            return [];
        }

        return $this->db->query(
            'SELECT dda.id, dda.delivery_order_id, dda.delivery_order_item_id,
                    dda.item_id, i.code AS item_code, i.name AS item_name, u.code AS unit_code,
                    dda.batch_id, b.batch_number, b.expired_date,
                    dda.warehouse_id, w.code AS warehouse_code,
                    dda.location_id, wl.code AS location_code,
                    dda.sales_order_id, dda.qty_picked, dda.dispatched_by, dda.dispatched_at
             FROM do_dispatch_allocations dda
             INNER JOIN items i ON i.id = dda.item_id
             INNER JOIN units u ON u.id = i.unit_id
             INNER JOIN batches b ON b.id = dda.batch_id
             INNER JOIN warehouses w ON w.id = dda.warehouse_id
             INNER JOIN warehouse_locations wl ON wl.id = dda.location_id
             WHERE dda.delivery_order_id = ?
             ORDER BY dda.id ASC',
            [$deliveryOrderId]
        )->getResultArray();
    }
}

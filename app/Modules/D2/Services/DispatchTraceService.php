<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\DispatchTraceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * API-18: Returns batch/location dispatch allocations for a Delivery Order
 * along with origin_inspection_report_id for return verification (D4).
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
            throw DomainValidationException::badRequest(
                'VAL-002',
                'Parameter delivery_order_id wajib diisi dan lebih dari 0.',
                ['delivery_order_id' => ['delivery_order_id wajib lebih dari 0.']]
            );
        }

        $rows = $this->db->query(
            <<<'SQL'
            SELECT dda.id, dda.delivery_order_id, dda.delivery_order_item_id,
                   dda.item_id, i.code AS item_code, i.name AS item_name, u.code AS unit_code,
                   dda.batch_id, b.batch_number, b.expired_date,
                   dda.warehouse_id, w.code AS warehouse_code,
                   dda.location_id, wl.code AS location_code,
                   dda.sales_order_id, dda.qty_picked, dda.dispatched_by, dda.dispatched_at,
                   COALESCE(ir_direct.inspection_report_id, ir_via_ret.inspection_report_id) AS origin_inspection_report_id
            FROM do_dispatch_allocations dda
            INNER JOIN items i ON i.id = dda.item_id
            INNER JOIN units u ON u.id = i.unit_id
            INNER JOIN batches b ON b.id = dda.batch_id
            INNER JOIN warehouses w ON w.id = dda.warehouse_id
            INNER JOIN warehouse_locations wl ON wl.id = dda.location_id
            LEFT JOIN LATERAL (
                SELECT ir.inspection_report_id
                FROM ir_receipt_items iri
                INNER JOIN ir_receipts ir ON ir.id = iri.ir_receipt_id
                WHERE iri.batch_id = dda.batch_id
                ORDER BY iri.id ASC
                LIMIT 1
            ) ir_direct ON TRUE
            LEFT JOIN LATERAL (
                SELECT ir2.inspection_report_id
                FROM return_receipt_items rri
                INNER JOIN ir_receipt_items iri2 ON iri2.batch_id = rri.source_batch_id
                INNER JOIN ir_receipts ir2 ON ir2.id = iri2.ir_receipt_id
                WHERE rri.batch_id = dda.batch_id
                ORDER BY rri.id ASC
                LIMIT 1
            ) ir_via_ret ON TRUE
            WHERE dda.delivery_order_id = ?
            ORDER BY dda.id ASC
            SQL,
            [$deliveryOrderId]
        )->getResultArray();

        if ($rows === []) {
            throw DomainValidationException::notFound(
                'VAL-004',
                'DO belum pernah dikeluarkan oleh gudang (belum ada catatan picking).',
                ['delivery_order_id' => ["Delivery Order ID {$deliveryOrderId} belum memiliki catatan picking."]]
            );
        }

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'allocation_id'               => (int) $row['id'],
                'delivery_order_id'           => (int) $row['delivery_order_id'],
                'delivery_order_item_id'      => (int) $row['delivery_order_item_id'],
                'item_id'                     => (int) $row['item_id'],
                'item_code'                   => (string) $row['item_code'],
                'item_name'                   => (string) $row['item_name'],
                'unit_code'                   => (string) $row['unit_code'],
                'batch_id'                    => (int) $row['batch_id'],
                'batch_number'                => (string) $row['batch_number'],
                'warehouse_id'                => (int) $row['warehouse_id'],
                'warehouse_code'              => (string) $row['warehouse_code'],
                'location_id'                 => (int) $row['location_id'],
                'location_code'               => (string) $row['location_code'],
                'sales_order_id'              => $row['sales_order_id'] !== null ? (int) $row['sales_order_id'] : null,
                'expired_date'                => (string) $row['expired_date'],
                'qty_picked'                  => bcadd((string) $row['qty_picked'], '0', 4),
                'origin_inspection_report_id' => $row['origin_inspection_report_id'] !== null
                    ? (int) $row['origin_inspection_report_id']
                    : null,
                'dispatched_by'               => (int) $row['dispatched_by'],
                'dispatched_at'               => $this->formatIsoWib((string) $row['dispatched_at']),
            ];
        }

        return $result;
    }

    private function formatIsoWib(string $timestamp): string
    {
        try {
            return (new DateTimeImmutable($timestamp))
                ->setTimezone(new DateTimeZone('Asia/Jakarta'))
                ->format(DateTimeImmutable::ATOM);
        } catch (\Throwable) {
            return $timestamp;
        }
    }
}

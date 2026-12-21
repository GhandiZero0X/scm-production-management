<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\D1\SalesOrderQueryServiceInterface;
use App\Modules\D1\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

class SalesOrderQueryService implements SalesOrderQueryServiceInterface
{
    public function __construct(
        private readonly ?BaseConnection $db = null
    ) {}

    private function conn(): BaseConnection
    {
        return $this->db ?? Database::connect();
    }

    /**
     * API-04: Mengambil daftar open Sales Order (Approved / Partially Delivered)
     * beserta detail item multi-satuan dan sisa kuantitasnya.
     *
     * @param array<string, mixed> $filter
     * @return list<array<string, mixed>>
     */
    public function getOpenOrders(array $filter = []): array
    {
        $db = $this->conn();
        $allowedStatuses = ['Approved', 'Partially Delivered'];

        $rawStatus = $filter['status'] ?? $allowedStatuses;
        $statuses = is_array($rawStatus)
            ? $rawStatus
            : array_values(array_filter(array_map('trim', explode(',', (string) $rawStatus))));

        if ($statuses === []) {
            $statuses = $allowedStatuses;
        }

        foreach ($statuses as $st) {
            if (! in_array($st, $allowedStatuses, true)) {
                throw DomainValidationException::badRequest('VAL-400', "Parameter status '{$st}' tidak valid.");
            }
        }

        $soType = isset($filter['so_type']) && $filter['so_type'] !== ''
            ? strtoupper(trim((string) $filter['so_type']))
            : null;

        if ($soType !== null && ! in_array($soType, ['REGULER', 'REJECT'], true)) {
            throw DomainValidationException::badRequest('VAL-400', "Parameter so_type '{$soType}' tidak valid.");
        }

        $builder = $db->table('sales_orders so')
            ->select('so.id AS sales_order_id, so.so_number, so.so_type, so.so_date, so.status, so.hpp_zone, so.customer_id, so.created_at, so.approved_at, c.code AS customer_code, c.name AS customer_name, c.shipping_address')
            ->join('customers c', 'c.id = so.customer_id', 'left')
            ->whereIn('so.status', $statuses);

        if ($soType !== null) {
            $builder->where('so.so_type', $soType);
        }

        if (! empty($filter['sales_order_id'])) {
            $builder->where('so.id', (int) $filter['sales_order_id']);
        }

        if (! empty($filter['customer_id'])) {
            $builder->where('so.customer_id', (int) $filter['customer_id']);
        }

        if (($filter['order'] ?? '') === 'created_desc') {
            $builder->orderBy('so.created_at', 'DESC')->orderBy('so.id', 'DESC');
        } else {
            $builder->orderBy('so.id', 'ASC');
        }
        $orders = $builder->get()->getResultArray();
        if ($orders === []) {
            return [];
        }

        $soIds = array_column($orders, 'sales_order_id');
        $itemsBuilder = $db->table('sales_order_items soi')
            ->select(
                'soi.id AS sales_order_item_id, '
                    . 'soi.sales_order_id, '
                    . 'soi.item_id, '
                    . 'i.code AS item_code, '
                    . 'i.name AS item_name, '
                    . 'soi.unit_id, '
                    . 'u.code AS unit_code, '
                    . 'u.name AS unit_name, '
                    . 'soi.conversion_factor_snapshot, '
                    . 'soi.qty_ordered, '
                    . 'soi.qty_ordered_base, '
                    . 'soi.qty_delivered, '
                    . 'soi.qty_delivered_base, '
                    . 'soi.base_unit_price, '
                    . 'soi.net_unit_price, '
                    . 'soi.subtotal_net, '
                    . 'soi.hpp_zone'
            )
            ->join('items i', 'i.id = soi.item_id', 'left')
            ->join('units u', 'u.id = soi.unit_id', 'left')
            ->whereIn('soi.sales_order_id', $soIds);

        if (! empty($filter['item_fg_id'])) {
            $itemsBuilder->where('soi.item_id', (int) $filter['item_fg_id']);
        }

        $itemsBySo = [];
        foreach ($itemsBuilder->orderBy('soi.id', 'ASC')->get()->getResultArray() as $row) {
            $ord = bcadd((string) ($row['qty_ordered'] ?? '0'), '0', 4);
            $del = bcadd((string) ($row['qty_delivered'] ?? '0'), '0', 4);
            $ordBase = bcadd((string) ($row['qty_ordered_base'] ?? '0'), '0', 4);
            $delBase = bcadd((string) ($row['qty_delivered_base'] ?? '0'), '0', 4);

            $rem = bcsub($ord, $del, 4);
            $remBase = bcsub($ordBase, $delBase, 4);

            $itemsBySo[(int) $row['sales_order_id']][] = [
                'sales_order_item_id'        => (int) $row['sales_order_item_id'],
                'item_id'                    => (int) $row['item_id'],
                'item_code'                  => (string) ($row['item_code'] ?? ''),
                'item_name'                  => (string) ($row['item_name'] ?? ''),
                'unit_id'                    => (int) $row['unit_id'],
                'unit_code'                  => (string) ($row['unit_code'] ?? 'PCS'),
                'unit_name'                  => (string) ($row['unit_name'] ?? 'Pieces'),
                'conversion_factor_snapshot' => bcadd((string) ($row['conversion_factor_snapshot'] ?? '1'), '0', 4),
                'qty_ordered'                => $ord,
                'qty_ordered_base'           => $ordBase,
                'qty_delivered'              => $del,
                'qty_delivered_base'         => $delBase,
                'qty_remaining'              => bccomp($rem, '0.0000', 4) < 0 ? '0.0000' : $rem,
                'qty_remaining_base'         => bccomp($remBase, '0.0000', 4) < 0 ? '0.0000' : $remBase,
                'base_unit_price'            => bcadd((string) ($row['base_unit_price'] ?? '0'), '0', 2),
                'net_unit_price'             => bcadd((string) ($row['net_unit_price'] ?? '0'), '0', 2),
                'subtotal_net'               => bcadd((string) ($row['subtotal_net'] ?? '0'), '0', 2),
                'hpp_zone'                   => $row['hpp_zone'],
            ];
        }

        /** @var list<array<string, mixed>> $result */
        $result = [];
        foreach ($orders as $ord) {
            $sid = (int) $ord['sales_order_id'];
            $lines = $itemsBySo[$sid] ?? [];
            if (! empty($filter['item_fg_id']) && $lines === []) {
                continue;
            }

            $result[] = [
                'sales_order_id'   => $sid,
                'so_number'        => (string) $ord['so_number'],
                'so_type'          => (string) $ord['so_type'],
                'so_date'          => (string) $ord['so_date'],
                'created_at'       => \App\Libraries\AppClock::toIsoWib($ord['created_at'] ?? null) ?? '',
                'approved_at'      => \App\Libraries\AppClock::toIsoWib($ord['approved_at'] ?? null),
                'status'           => (string) $ord['status'],
                'hpp_zone'         => $ord['hpp_zone'],
                'customer_id'      => (int) $ord['customer_id'],
                'customer_code'    => (string) ($ord['customer_code'] ?? ''),
                'customer_name'    => (string) ($ord['customer_name'] ?? ''),
                'shipping_address' => (string) ($ord['shipping_address'] ?? ''),
                'items'            => $lines,
            ];
        }

        return $result;
    }

    /**
     * Mengambil detail satu Sales Order berdasarkan ID.
     *
     * @return array<string, mixed>
     */
    public function getOrderDetail(int $soId): array
    {
        $orders = $this->getOpenOrders(['sales_order_id' => $soId]);
        if ($orders !== []) {
            return $orders[0];
        }

        throw DomainValidationException::notFound('Data Sales Order tidak ditemukan.');
    }
}

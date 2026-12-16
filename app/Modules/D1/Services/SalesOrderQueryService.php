<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\D1\SalesOrderQueryServiceInterface;
use App\Modules\D1\Exceptions\DomainValidationException;
use Config\Database;

class SalesOrderQueryService implements SalesOrderQueryServiceInterface
{
    public function getOpenOrders(array $filter = []): array
    {
        $db = Database::connect();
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
            ->select('so.id AS sales_order_id, so.so_number, so.so_date, so.so_type, so.status, so.customer_id, c.name AS customer_name, c.shipping_address')
            ->join('customers c', 'c.id = so.customer_id', 'left')
            ->whereIn('so.status', $statuses);

        if ($soType !== null) {
            $builder->where('so.so_type', $soType);
        }
        if (! empty($filter['sales_order_id'])) {
            $builder->where('so.id', (int) $filter['sales_order_id']);
        }

        $orders = $builder->orderBy('so.id', 'ASC')->get()->getResultArray();
        if ($orders === []) {
            return [];
        }

        $soIds = array_column($orders, 'sales_order_id');
        $itemsBuilder = $db->table('sales_order_items soi')
            ->select('soi.id AS sales_order_item_id, soi.sales_order_id, soi.item_id, soi.unit_id, u.code AS unit_code, soi.conversion_factor_snapshot, soi.qty_ordered, soi.qty_ordered_base, soi.qty_delivered, soi.qty_delivered_base, i.code AS item_code, i.name AS item_name')
            ->join('units u', 'u.id = soi.unit_id', 'left')
            ->join('items i', 'i.id = soi.item_id', 'left')
            ->whereIn('soi.sales_order_id', $soIds);

        if (! empty($filter['item_fg_id'])) {
            $itemsBuilder->where('soi.item_id', (int) $filter['item_fg_id']);
        }

        $itemsBySo = [];
        foreach ($itemsBuilder->orderBy('soi.id', 'ASC')->get()->getResultArray() as $row) {
            $ord = bcadd((string) $row['qty_ordered'], '0', 4);
            $del = bcadd((string) $row['qty_delivered'], '0', 4);
            $ordBase = bcadd((string) $row['qty_ordered_base'], '0', 4);
            $delBase = bcadd((string) $row['qty_delivered_base'], '0', 4);

            $rem = bcsub($ord, $del, 4);
            $remBase = bcsub($ordBase, $delBase, 4);

            $itemsBySo[(int) $row['sales_order_id']][] = [
                'sales_order_item_id'        => (int) $row['sales_order_item_id'],
                'item_id'                    => (int) $row['item_id'],
                'unit_id'                    => (int) $row['unit_id'],
                'unit_code'                  => (string) ($row['unit_code'] ?? 'PCS'),
                'conversion_factor_snapshot' => bcadd((string) $row['conversion_factor_snapshot'], '0', 4),
                'qty_ordered'                => $ord,
                'qty_ordered_base'           => $ordBase,
                'qty_delivered'              => $del,
                'qty_delivered_base'         => $delBase,
                'qty_remaining'              => bccomp($rem, '0', 4) < 0 ? '0.0000' : $rem,
                'qty_remaining_base'         => bccomp($remBase, '0', 4) < 0 ? '0.0000' : $remBase,
                'item_code'                  => (string) ($row['item_code'] ?? ''),
                'item_name'                  => (string) ($row['item_name'] ?? ''),
            ];
        }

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
                'so_date'          => (string) ($ord['so_date'] ?? ''),
                'so_type'          => (string) $ord['so_type'],
                'status'           => (string) $ord['status'],
                'customer_id'      => (int) $ord['customer_id'],
                'customer_name'    => (string) ($ord['customer_name'] ?? ''),
                'shipping_address' => (string) ($ord['shipping_address'] ?? ''),
                'items'            => $lines,
            ];
        }

        return $result;
    }

    public function getOrderDetail(int $soId): array
    {
        $repo = new \App\Modules\D1\Repositories\SalesOrderRepository();
        $detail = $repo->findDetailById($soId);

        if ($detail === null) {
            throw DomainValidationException::notFound('SO-404', 'Sales Order tidak ditemukan.');
        }

        return $detail;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D4\Services;

use App\Contracts\D4\DeliveryOrderQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Bridge adapter for API-32 (GET /api/v1/delivery-orders).
 */
class DeliveryOrderQueryService implements DeliveryOrderQueryServiceInterface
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
            $rawStatuses = is_array($filter['status'])
                ? $filter['status']
                : explode(',', (string) $filter['status']);
            $statuses = array_values(array_filter(array_map(
                static fn ($v): string => trim((string) $v),
                $rawStatuses
            ), static fn (string $v): bool => $v !== ''));

            $allowedStatuses = ['Siap Kirim', 'Kirim', 'Diterima'];
            foreach ($statuses as $st) {
                if (! in_array($st, $allowedStatuses, true)) {
                    throw DomainValidationException::badRequest(
                        'VAL-002',
                        "Nilai status '{$st}' tidak valid. Gunakan: Siap Kirim, Kirim, atau Diterima."
                    );
                }
            }

            if (count($statuses) === 1) {
                $where[]  = 'do_hdr.status = ?';
                $params[] = $statuses[0];
            } elseif (count($statuses) > 1) {
                $placeholders = implode(', ', array_fill(0, count($statuses), '?'));
                $where[]      = "do_hdr.status IN ({$placeholders})";
                $params       = array_merge($params, $statuses);
            }
        }

        if (! empty($filter['sales_order_id'])) {
            $where[]  = 'do_hdr.sales_order_id = ?';
            $params[] = (int) $filter['sales_order_id'];
        }

        if (! empty($filter['do_type'])) {
            $where[]  = 'do_hdr.do_type = ?';
            $params[] = strtoupper(trim((string) $filter['do_type']));
        }

        if (! empty($filter['warehouse_code'])) {
            $whCode = strtoupper(trim((string) $filter['warehouse_code']));
            if ($whCode === 'WH-DEFECT') {
                $where[] = "do_hdr.do_type = 'REJECT'";
            } elseif ($whCode === 'WH-FG') {
                $where[] = "do_hdr.do_type IN ('REGULER', 'PENGGANTI')";
            }
        }

        if (! empty($filter['start_date'])) {
            $where[]  = "(do_hdr.dispatched_at AT TIME ZONE 'Asia/Jakarta')::date >= ?";
            $params[] = trim((string) $filter['start_date']);
        }

        if (! empty($filter['end_date'])) {
            $where[]  = "(do_hdr.dispatched_at AT TIME ZONE 'Asia/Jakarta')::date <= ?";
            $params[] = trim((string) $filter['end_date']);
        }

        if (isset($filter['within_24h']) && filter_var($filter['within_24h'], FILTER_VALIDATE_BOOLEAN)) {
            $where[] = "do_hdr.received_at IS NOT NULL AND do_hdr.received_at >= NOW() - INTERVAL '24 hours'";
        }

        if (! empty($filter['q'])) {
            $like     = '%' . trim((string) $filter['q']) . '%';
            $where[]  = "(do_hdr.do_number ILIKE ? OR so.so_number ILIKE ? OR c.name ILIKE ? OR COALESCE(sr.return_number, '') ILIKE ?)";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $limit    = min(500, max(1, (int) ($filter['limit'] ?? 50)));
        $whereSql = implode(' AND ', $where);

        $rows = $this->db->query(
            <<<SQL
            SELECT do_hdr.id,
                   do_hdr.id AS delivery_order_id,
                   do_hdr.do_number,
                   do_hdr.do_type,
                   do_hdr.sales_order_id,
                   so.so_number,
                   so.customer_id,
                   c.name AS customer_name,
                   c.contact_info AS customer_contact,
                   do_hdr.sales_return_id,
                   sr.return_number,
                   do_hdr.is_billable,
                   do_hdr.status,
                   do_hdr.shipping_address,
                   do_hdr.delivery_notes,
                   do_hdr.dispatched_by,
                   u_disp.full_name AS dispatched_by_name,
                   do_hdr.dispatched_at,
                   do_hdr.received_at,
                   do_hdr.payment_status,
                   do_hdr.payment_due_date,
                   do_hdr.payment_reference,
                   do_hdr.paid_at,
                   do_hdr.paid_confirmed_by,
                   u_paid.full_name AS paid_confirmed_by_name,
                   do_hdr.created_by,
                   u_cre.full_name AS created_by_name,
                   do_hdr.created_at
            FROM delivery_orders do_hdr
            INNER JOIN sales_orders so ON so.id = do_hdr.sales_order_id
            INNER JOIN customers c ON c.id = so.customer_id
            LEFT JOIN sales_returns sr ON sr.id = do_hdr.sales_return_id
            LEFT JOIN users u_disp ON u_disp.id = do_hdr.dispatched_by
            LEFT JOIN users u_paid ON u_paid.id = do_hdr.paid_confirmed_by
            LEFT JOIN users u_cre ON u_cre.id = do_hdr.created_by
            WHERE {$whereSql}
            ORDER BY do_hdr.id DESC
            LIMIT ?
            SQL,
            array_merge($params, [$limit])
        )->getResultArray();

        if ($rows === []) {
            return [];
        }

        $doIds       = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $itemsByDoId = $this->loadItemsByDoIds($doIds);

        foreach ($rows as &$row) {
            $id            = (int) $row['id'];
            $row['items']  = $itemsByDoId[$id] ?? [];
            $row           = $this->normalizeTimestamps($row);
        }
        unset($row);

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function getById(int $doId): array
    {
        $header = $this->db->query(
            <<<'SQL'
            SELECT do_hdr.*,
                   do_hdr.id AS delivery_order_id,
                   so.so_number,
                   so.customer_id,
                   c.name AS customer_name,
                   c.contact_info AS customer_contact,
                   sr.return_number,
                   u_disp.full_name AS dispatched_by_name,
                   u_rcv.full_name AS received_confirmed_by_name,
                   u_paid.full_name AS paid_confirmed_by_name,
                   u_cre.full_name AS created_by_name
            FROM delivery_orders do_hdr
            INNER JOIN sales_orders so ON so.id = do_hdr.sales_order_id
            INNER JOIN customers c ON c.id = so.customer_id
            LEFT JOIN sales_returns sr ON sr.id = do_hdr.sales_return_id
            LEFT JOIN users u_disp ON u_disp.id = do_hdr.dispatched_by
            LEFT JOIN users u_rcv ON u_rcv.id = do_hdr.received_confirmed_by
            LEFT JOIN users u_paid ON u_paid.id = do_hdr.paid_confirmed_by
            LEFT JOIN users u_cre ON u_cre.id = do_hdr.created_by
            WHERE do_hdr.id = ?
            LIMIT 1
            SQL,
            [$doId]
        )->getRowArray();

        if ($header === null) {
            throw DomainValidationException::notFound('VAL-004', 'Delivery Order tidak ditemukan.');
        }

        $itemsByDoId     = $this->loadItemsByDoIds([$doId]);
        $header['items'] = $itemsByDoId[$doId] ?? [];

        return $this->normalizeTimestamps($header);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeTimestamps(array $row): array
    {
        foreach (['dispatched_at', 'received_at', 'paid_at', 'created_at', 'updated_at'] as $col) {
            if (isset($row[$col]) && is_string($row[$col]) && trim($row[$col]) !== '') {
                $row[$col] = \App\Libraries\AppClock::toIsoWib($row[$col]) ?? $row[$col];
            }
        }

        return $row;
    }

    /**
     * @param list<int> $doIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function loadItemsByDoIds(array $doIds): array
    {
        if ($doIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($doIds), '?'));
        $rows         = $this->db->query(
            <<<SQL
            SELECT doi.*,
                   doi.id AS delivery_order_item_id,
                   i.code AS item_code,
                   i.name AS item_name,
                   u.code AS unit_code,
                   u.name AS unit_name,
                   bu.code AS base_unit_code
            FROM delivery_order_items doi
            INNER JOIN items i ON i.id = doi.item_id
            INNER JOIN units u ON u.id = doi.unit_id
            INNER JOIN units bu ON bu.id = i.unit_id
            WHERE doi.delivery_order_id IN ({$placeholders})
            ORDER BY doi.id ASC
            SQL,
            $doIds
        )->getResultArray();

        $grouped = [];
        foreach ($rows as $row) {
            $doId             = (int) $row['delivery_order_id'];
            $grouped[$doId][] = $row;
        }

        return $grouped;
    }
}

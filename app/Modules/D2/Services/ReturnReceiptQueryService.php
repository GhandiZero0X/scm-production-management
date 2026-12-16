<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\ReturnReceiptQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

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
        $startDate = trim((string) ($filter['start_date'] ?? $filter['date_from'] ?? ''));
        $endDate   = trim((string) ($filter['end_date'] ?? $filter['date_to'] ?? ''));

        if ($startDate !== '') {
            $this->assertValidDate($startDate, 'start_date');
        }
        if ($endDate !== '') {
            $this->assertValidDate($endDate, 'end_date');
        }

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            throw DomainValidationException::unprocessable(
                'VAL-091',
                'Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.',
                ['start_date' => ['Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.']]
            );
        }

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

        if (isset($filter['uninspected_only']) && filter_var($filter['uninspected_only'], FILTER_VALIDATE_BOOLEAN)) {
            $where[] = 'NOT EXISTS (SELECT 1 FROM return_inspections ri WHERE ri.return_receipt_id = rr.id)';
        }

        if ($startDate !== '') {
            $where[]  = 'rr.receipt_date >= ?';
            $params[] = $startDate;
        }

        if ($endDate !== '') {
            $where[]  = 'rr.receipt_date <= ?';
            $params[] = $endDate;
        }

        $limit    = min(100, max(1, (int) ($filter['limit'] ?? 50)));
        $whereSql = implode(' AND ', $where);

        $rows = $this->db->query(
            <<<SQL
            SELECT rr.id, rr.rr_number, rr.sales_return_id, rr.receipt_date,
                   rr.warehouse_id, w.code AS warehouse_code, rr.notes,
                   rr.posted_by, rr.created_at,
                   EXISTS (SELECT 1 FROM return_inspections ri WHERE ri.return_receipt_id = rr.id) AS is_inspected
            FROM return_receipts rr
            INNER JOIN warehouses w ON w.id = rr.warehouse_id
            WHERE {$whereSql}
            ORDER BY rr.receipt_date DESC, rr.id DESC
            LIMIT ?
            SQL,
            array_merge($params, [$limit])
        )->getResultArray();

        if ($rows === []) {
            return [];
        }

        $rrIds        = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $placeholders = implode(', ', array_fill(0, count($rrIds), '?'));

        $itemRows = $this->db->query(
            <<<SQL
            SELECT rri.id, rri.return_receipt_id, rri.sales_return_item_id,
                   rri.item_id, i.code AS item_code, i.name AS item_name, u.code AS unit_code,
                   rri.location_id, wl.code AS location_code,
                   rri.source_batch_id, rri.batch_id, b.batch_number,
                   rri.qty_received, rri.expired_date
            FROM return_receipt_items rri
            INNER JOIN items i ON i.id = rri.item_id
            INNER JOIN units u ON u.id = i.unit_id
            INNER JOIN warehouse_locations wl ON wl.id = rri.location_id
            INNER JOIN batches b ON b.id = rri.batch_id
            WHERE rri.return_receipt_id IN ({$placeholders})
            ORDER BY rri.id ASC
            SQL,
            $rrIds
        )->getResultArray();

        $itemsByRr = [];
        foreach ($itemRows as $item) {
            $rrId                 = (int) $item['return_receipt_id'];
            $itemsByRr[$rrId][]   = [
                'return_receipt_item_id' => (int) $item['id'],
                'sales_return_item_id'   => (int) $item['sales_return_item_id'],
                'item_id'                => (int) $item['item_id'],
                'item_code'              => (string) $item['item_code'],
                'item_name'              => (string) $item['item_name'],
                'unit_code'              => (string) $item['unit_code'],
                'location_id'            => (int) $item['location_id'],
                'location_code'          => (string) $item['location_code'],
                'source_batch_id'        => $item['source_batch_id'] !== null ? (int) $item['source_batch_id'] : null,
                'batch_id'               => (int) $item['batch_id'],
                'batch_number'           => (string) $item['batch_number'],
                'qty_received'           => bcadd((string) $item['qty_received'], '0', 4),
                'expired_date'           => (string) $item['expired_date'],
            ];
        }

        $result = [];
        foreach ($rows as $row) {
            $id       = (int) $row['id'];
            $result[] = [
                'return_receipt_id' => $id,
                'rr_number'         => (string) $row['rr_number'],
                'sales_return_id'   => (int) $row['sales_return_id'],
                'receipt_date'      => (string) $row['receipt_date'],
                'warehouse_id'      => (int) $row['warehouse_id'],
                'warehouse_code'    => (string) $row['warehouse_code'],
                'notes'             => $row['notes'],
                'posted_by'         => (int) $row['posted_by'],
                'is_inspected'      => is_bool($row['is_inspected'])
                    ? $row['is_inspected']
                    : in_array($row['is_inspected'], [true, 1, '1', 't', 'true', 'TRUE'], true),
                'created_at'        => $this->formatIsoWib((string) $row['created_at']),
                'items'             => $itemsByRr[$id] ?? [],
            ];
        }

        return $result;
    }

    private function assertValidDate(string $date, string $field): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw DomainValidationException::badRequest(
                'VAL-091',
                "Format {$field} tidak valid (wajib YYYY-MM-DD).",
                [$field => ['Format tanggal wajib YYYY-MM-DD.']]
            );
        }

        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($dt === false || $dt->format('Y-m-d') !== $date) {
            throw DomainValidationException::badRequest(
                'VAL-091',
                "Tanggal {$field} tidak valid.",
                [$field => ['Tanggal tidak valid.']]
            );
        }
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

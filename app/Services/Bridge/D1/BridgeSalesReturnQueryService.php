<?php

declare(strict_types=1);

namespace App\Services\Bridge\D1;

use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Bridge adapter for API-06 (GET /api/v1/returns & GET /api/v1/returns/{id}).
 */
class BridgeSalesReturnQueryService implements SalesReturnQueryServiceInterface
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
            $where[]  = 'sr.status = ?';
            $params[] = trim((string) $filter['status']);
        }

        if (! empty($filter['sales_order_id'])) {
            $where[]  = 'sr.sales_order_id = ?';
            $params[] = (int) $filter['sales_order_id'];
        }

        if (isset($filter['pending_receipt']) && filter_var($filter['pending_receipt'], FILTER_VALIDATE_BOOLEAN)) {
            $where[] = 'NOT EXISTS (SELECT 1 FROM return_receipts rr WHERE rr.sales_return_id = sr.id)';
        }

        if (! empty($filter['q'])) {
            $like     = '%' . trim((string) $filter['q']) . '%';
            $where[]  = '(sr.return_number ILIKE ? OR do_ref.do_number ILIKE ? OR so.so_number ILIKE ? OR c.name ILIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if (! empty($filter['approved_date'])) {
            $where[]  = "(sr.approved_at AT TIME ZONE 'Asia/Jakarta')::date = ?";
            $params[] = trim((string) $filter['approved_date']);
        }

        $limit    = min(100, max(1, (int) ($filter['limit'] ?? 50)));
        $whereSql = implode(' AND ', $where);

        $rows = $this->db->query(
            <<<SQL
            SELECT sr.id, sr.id AS sales_return_id, sr.return_number,
                   sr.delivery_order_id, do_ref.do_number,
                   sr.sales_order_id, so.so_number,
                   so.customer_id, c.name AS customer_name,
                   sr.status, sr.do_received_at_snapshot, sr.submitted_at,
                   sr.claim_notes, sr.ir_evidence_id,
                   sr.qc_verification_notes, sr.qc_verified_by, u_qc.full_name AS qc_verified_by_name, sr.qc_verified_at,
                   sr.approved_by, u_app.full_name AS approved_by_name, sr.approved_at,
                   sr.created_at
            FROM sales_returns sr
            INNER JOIN sales_orders so ON so.id = sr.sales_order_id
            INNER JOIN customers c ON c.id = so.customer_id
            LEFT JOIN delivery_orders do_ref ON do_ref.id = sr.delivery_order_id
            LEFT JOIN users u_qc ON u_qc.id = sr.qc_verified_by
            LEFT JOIN users u_app ON u_app.id = sr.approved_by
            WHERE {$whereSql}
            ORDER BY sr.approved_at DESC NULLS LAST, sr.submitted_at DESC, sr.id DESC
            LIMIT ?
            SQL,
            array_merge($params, [$limit])
        )->getResultArray();

        if ($rows === []) {
            return [];
        }

        $retIds       = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $itemsByRet   = $this->loadItemsByReturnIds($retIds);

        foreach ($rows as &$row) {
            $retId        = (int) $row['id'];
            $row['items'] = $itemsByRet[$retId] ?? [];
            $row          = $this->normalizeTimestamps($row);
        }
        unset($row);

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function getById(int $retId): array
    {
        if ($retId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'sales_return_id tidak valid.');
        }

        $header = $this->db->query(
            <<<'SQL'
            SELECT sr.*, sr.id AS sales_return_id,
                   so.so_number, so.customer_id, c.name AS customer_name,
                   do_ref.do_number,
                   u_qc.full_name AS qc_verified_by_name,
                   u_app.full_name AS approved_by_name,
                   u_cre.full_name AS created_by_name
            FROM sales_returns sr
            INNER JOIN sales_orders so ON so.id = sr.sales_order_id
            INNER JOIN customers c ON c.id = so.customer_id
            LEFT JOIN delivery_orders do_ref ON do_ref.id = sr.delivery_order_id
            LEFT JOIN users u_qc ON u_qc.id = sr.qc_verified_by
            LEFT JOIN users u_app ON u_app.id = sr.approved_by
            LEFT JOIN users u_cre ON u_cre.id = sr.created_by
            WHERE sr.id = ?
            LIMIT 1
            SQL,
            [$retId]
        )->getRowArray();

        if ($header === null) {
            throw DomainValidationException::notFound('VAL-004', 'Dokumen Sales Return tidak ditemukan.');
        }

        $itemsByRet      = $this->loadItemsByReturnIds([$retId]);
        $header['items'] = $itemsByRet[$retId] ?? [];

        return $this->normalizeTimestamps($header);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeTimestamps(array $row): array
    {
        foreach (['do_received_at_snapshot', 'submitted_at', 'qc_verified_at', 'approved_at', 'created_at', 'updated_at'] as $col) {
            if (isset($row[$col]) && is_string($row[$col]) && trim($row[$col]) !== '') {
                $row[$col] = \App\Libraries\AppClock::toIsoWib($row[$col]) ?? $row[$col];
            }
        }

        return $row;
    }

    /**
     * @param list<int> $retIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function loadItemsByReturnIds(array $retIds): array
    {
        if ($retIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($retIds), '?'));
        $rows         = $this->db->query(
            <<<SQL
            SELECT sri.*, sri.id AS sales_return_item_id,
                   i.code AS item_code, i.name AS item_name,
                   u.code AS unit_code,
                   bu.code AS base_unit_code,
                   su.code AS so_unit_code,
                   soi.conversion_factor_snapshot AS so_conversion_factor
            FROM sales_return_items sri
            INNER JOIN items i ON i.id = sri.item_id
            INNER JOIN units u ON u.id = sri.unit_id
            INNER JOIN units bu ON bu.id = i.unit_id
            LEFT JOIN sales_order_items soi ON soi.id = sri.sales_order_item_id
            LEFT JOIN units su ON su.id = soi.unit_id
            WHERE sri.sales_return_id IN ({$placeholders})
            ORDER BY sri.id ASC
            SQL,
            $retIds
        )->getResultArray();

        $grouped = [];
        foreach ($rows as $row) {
            $retId             = (int) $row['sales_return_id'];
            $grouped[$retId][] = $row;
        }

        return $grouped;
    }
}

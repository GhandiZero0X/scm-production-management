<?php

declare(strict_types=1);

namespace App\Services\Bridge\D1;

use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Bridge adapter for API-06 (GET /api/v1/returns).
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

        $limit    = min(100, max(1, (int) ($filter['limit'] ?? 50)));
        $whereSql = implode(' AND ', $where);

        return $this->db->query(
            "SELECT sr.id, sr.return_number, sr.delivery_order_id, sr.sales_order_id,
                    so.so_number, sr.status, sr.do_received_at_snapshot, sr.submitted_at,
                    sr.claim_notes, sr.ir_evidence_id, sr.created_at
             FROM sales_returns sr
             INNER JOIN sales_orders so ON so.id = sr.sales_order_id
             WHERE {$whereSql}
             ORDER BY sr.submitted_at DESC, sr.id DESC
             LIMIT ?",
            array_merge($params, [$limit])
        )->getResultArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function getById(int $retId): array
    {
        $header = $this->db->query(
            'SELECT sr.*, so.so_number
             FROM sales_returns sr
             INNER JOIN sales_orders so ON so.id = sr.sales_order_id
             WHERE sr.id = ?
             LIMIT 1',
            [$retId]
        )->getRowArray();

        if ($header === null) {
            throw DomainValidationException::notFound('VAL-004', 'Dokumen Sales Return tidak ditemukan.');
        }

        $items = $this->db->query(
            'SELECT sri.*, i.code AS item_code, i.name AS item_name, u.code AS unit_code
             FROM sales_return_items sri
             INNER JOIN items i ON i.id = sri.item_id
             INNER JOIN units u ON u.id = sri.unit_id
             WHERE sri.sales_return_id = ?
             ORDER BY sri.id ASC',
            [$retId]
        )->getResultArray();

        $header['items'] = $items;

        return $header;
    }
}

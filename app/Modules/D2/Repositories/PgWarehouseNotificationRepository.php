<?php

declare(strict_types=1);

namespace App\Modules\D2\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * PostgreSQL read-only repository for Warehouse (D2) real-time notification polling.
 */
class PgWarehouseNotificationRepository implements WarehouseNotificationRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @return array{
     *     counts: array{spbb: int, ir_receipt: int, delivery_order: int, return_receipt: int, total: int},
     *     max_ids: array{spbb_last_id: int, ir_last_id: int, hold_last_id: int, do_last_id: int, ret_last_id: int}
     * }
     */
    public function fetchQueueSummary(): array
    {
        $spbbRow = $this->db->query(
            <<<'SQL'
            SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id
            FROM spbb_documents
            WHERE status = 'Requested'
            SQL
        )->getRowArray();

        $irRow = $this->db->query(
            <<<'SQL'
            SELECT COUNT(*) AS cnt, COALESCE(MAX(ir.id), 0) AS max_id
            FROM inspection_reports ir
            WHERE (ir.qty_accepted > 0 OR ir.qty_rejected > 0)
              AND NOT EXISTS (
                  SELECT 1
                  FROM ir_receipts irr
                  WHERE irr.inspection_report_id = ir.id
                    AND irr.hold_resolution_id IS NULL
              )
            SQL
        )->getRowArray();

        $holdRow = $this->db->query(
            <<<'SQL'
            SELECT COUNT(*) AS cnt, COALESCE(MAX(ihr.id), 0) AS max_id
            FROM ir_hold_resolutions ihr
            WHERE NOT EXISTS (
                SELECT 1
                FROM ir_receipts irr
                WHERE irr.hold_resolution_id = ihr.id
            )
            SQL
        )->getRowArray();

        $doRow = $this->db->query(
            <<<'SQL'
            SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id
            FROM delivery_orders
            WHERE status = 'Siap Kirim'
            SQL
        )->getRowArray();

        $retRow = $this->db->query(
            <<<'SQL'
            SELECT COUNT(*) AS cnt, COALESCE(MAX(sr.id), 0) AS max_id
            FROM sales_returns sr
            WHERE sr.status = 'Approved'
              AND NOT EXISTS (
                  SELECT 1
                  FROM return_receipts rr
                  WHERE rr.sales_return_id = sr.id
              )
            SQL
        )->getRowArray();

        $spbbCount = (int) ($spbbRow['cnt'] ?? 0);
        $irCount   = (int) ($irRow['cnt'] ?? 0) + (int) ($holdRow['cnt'] ?? 0);
        $doCount   = (int) ($doRow['cnt'] ?? 0);
        $retCount  = (int) ($retRow['cnt'] ?? 0);

        return [
            'counts' => [
                'spbb'           => $spbbCount,
                'ir_receipt'     => $irCount,
                'delivery_order' => $doCount,
                'return_receipt' => $retCount,
                'total'          => $spbbCount + $irCount + $doCount + $retCount,
            ],
            'max_ids' => [
                'spbb_last_id' => (int) ($spbbRow['max_id'] ?? 0),
                'ir_last_id'   => (int) ($irRow['max_id'] ?? 0),
                'hold_last_id' => (int) ($holdRow['max_id'] ?? 0),
                'do_last_id'   => (int) ($doRow['max_id'] ?? 0),
                'ret_last_id'  => (int) ($retRow['max_id'] ?? 0),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchPendingSpbb(int $afterId = 0, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));

        return $this->db->query(
            <<<'SQL'
            SELECT id, spbb_number, spbb_type, created_at
            FROM spbb_documents
            WHERE status = 'Requested'
              AND id > ?
            ORDER BY id DESC
            LIMIT ?
            SQL,
            [max(0, $afterId), $limit]
        )->getResultArray();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchPendingInitialIr(int $afterId = 0, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));

        return $this->db->query(
            <<<'SQL'
            SELECT ir.id, ir.ir_number, ir.qty_accepted, ir.qty_rejected,
                   ir.inspected_at AS event_at
            FROM inspection_reports ir
            WHERE (ir.qty_accepted > 0 OR ir.qty_rejected > 0)
              AND ir.id > ?
              AND NOT EXISTS (
                  SELECT 1
                  FROM ir_receipts irr
                  WHERE irr.inspection_report_id = ir.id
                    AND irr.hold_resolution_id IS NULL
              )
            ORDER BY ir.id DESC
            LIMIT ?
            SQL,
            [max(0, $afterId), $limit]
        )->getResultArray();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchPendingHoldResolutions(int $afterId = 0, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));

        return $this->db->query(
            <<<'SQL'
            SELECT ihr.id, ihr.inspection_report_id, ir.ir_number,
                   ihr.resolution_type, ihr.qty_resolved,
                   ihr.resolved_at AS event_at
            FROM ir_hold_resolutions ihr
            INNER JOIN inspection_reports ir ON ir.id = ihr.inspection_report_id
            WHERE ihr.id > ?
              AND NOT EXISTS (
                  SELECT 1
                  FROM ir_receipts irr
                  WHERE irr.hold_resolution_id = ihr.id
              )
            ORDER BY ihr.id DESC
            LIMIT ?
            SQL,
            [max(0, $afterId), $limit]
        )->getResultArray();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchReadyDeliveryOrders(int $afterId = 0, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));

        return $this->db->query(
            <<<'SQL'
            SELECT id, do_number, do_type, created_at
            FROM delivery_orders
            WHERE status = 'Siap Kirim'
              AND id > ?
            ORDER BY id DESC
            LIMIT ?
            SQL,
            [max(0, $afterId), $limit]
        )->getResultArray();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchPendingSalesReturns(int $afterId = 0, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));

        return $this->db->query(
            <<<'SQL'
            SELECT sr.id, sr.return_number,
                   COALESCE(sr.approved_at, sr.created_at) AS event_at
            FROM sales_returns sr
            WHERE sr.status = 'Approved'
              AND sr.id > ?
              AND NOT EXISTS (
                  SELECT 1
                  FROM return_receipts rr
                  WHERE rr.sales_return_id = sr.id
              )
            ORDER BY sr.id DESC
            LIMIT ?
            SQL,
            [max(0, $afterId), $limit]
        )->getResultArray();
    }
}

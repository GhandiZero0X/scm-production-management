<?php

declare(strict_types=1);

namespace App\Modules\D3\Repositories;

use App\Modules\D3\Services\PpicMasterService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

class PgProRepository implements ProRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function connection(): BaseConnection
    {
        return $this->db;
    }

    public function listPros(array $filters = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (! empty($filters['q'])) {
            $like     = '%' . addcslashes(mb_substr(trim((string) $filters['q']), 0, 100), '\\%_') . '%';
            $where[]  = '(po.pro_number ILIKE ? ESCAPE \'\\\' OR po.batch_number ILIKE ? ESCAPE \'\\\' OR i.code ILIKE ? ESCAPE \'\\\' OR i.name ILIKE ? ESCAPE \'\\\')';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if (! empty($filters['pro_type'])) {
            $where[]  = 'po.pro_type = ?';
            $params[] = trim((string) $filters['pro_type']);
        }

        if (! empty($filters['date_from'])) {
            $where[]  = "(po.created_at AT TIME ZONE 'Asia/Jakarta')::date >= DATE ?";
            $params[] = trim((string) $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $where[]  = "(po.created_at AT TIME ZONE 'Asia/Jakarta')::date <= DATE ?";
            $params[] = trim((string) $filters['date_to']);
        }

        if (! empty($filters['status'])) {
            $where[]  = 'po.status = ?';
            $params[] = trim((string) $filters['status']);
        }

        $whereSql = implode(' AND ', $where);

        return $this->db->query(
            <<<SQL
            SELECT po.id, po.pro_number, po.batch_number, po.batch_started_at, po.pro_type, po.item_fg_id, po.bom_header_id,
                   po.qty_target, po.status, po.total_hpp_material, po.total_hpp_overhead,
                   po.total_hpp_spbb_lanjutan, po.total_hpp_leftover_deduction,
                   po.total_hpp, po.hpp_per_unit, po.created_by, po.created_at,
                   i.code AS item_code, i.name AS item_name,
                   bh.version AS bom_version,
                   u.full_name AS created_by_name,
                   COUNT(wo.id) AS wo_total_count,
                   COALESCE(SUM(CASE WHEN wo.status = 'Completed' AND wo.qc_status = 'LULUS' THEN 1 ELSE 0 END), 0) AS wo_passed_count,
                   COALESCE(MAX(CASE WHEN wo.status = 'Rework' THEN 1 ELSE 0 END), 0) AS has_rework,
                   COALESCE(MAX(CASE WHEN wo.status = 'Pending Material' THEN 1 ELSE 0 END), 0) AS has_pending_material,
                   (SELECT COUNT(*) FROM pro_results pr WHERE pr.pro_id = po.id) AS has_result
            FROM production_orders po
            INNER JOIN items i ON i.id = po.item_fg_id
            INNER JOIN bom_headers bh ON bh.id = po.bom_header_id
            LEFT JOIN users u ON u.id = po.created_by
            LEFT JOIN work_orders wo ON wo.pro_id = po.id
            WHERE {$whereSql}
            GROUP BY po.id, i.code, i.name, bh.version, u.full_name
            ORDER BY po.created_at DESC, po.id DESC
            LIMIT 1000
            SQL,
            $params
        )->getResultArray();
    }

    public function findProHeader(int $proId): ?array
    {
        $row = $this->db->query(
            <<<'SQL'
            SELECT po.*,
                   i.code AS item_code, i.name AS item_name, i.net_weight_grams,
                   un.code AS unit_code,
                   bh.version AS bom_version,
                   u.full_name AS created_by_name
            FROM production_orders po
            INNER JOIN items i ON i.id = po.item_fg_id
            INNER JOIN units un ON un.id = i.unit_id
            INNER JOIN bom_headers bh ON bh.id = po.bom_header_id
            LEFT JOIN users u ON u.id = po.created_by
            WHERE po.id = ?
            LIMIT 1
            SQL,
            [$proId]
        )->getRowArray();

        return $row ?: null;
    }

    public function findProAllocations(int $proId): array
    {
        return $this->db->query(
            <<<'SQL'
            SELECT psa.*,
                   so.so_number, so.status AS so_status, so.created_at AS so_created_at, so.approved_at AS so_approved_at,
                   c.name AS customer_name,
                   soi.qty_ordered, soi.qty_ordered_base, soi.qty_delivered_base,
                   soi.conversion_factor_snapshot,
                   u.code AS so_unit_code,
                   sr.return_number, sr.created_at AS return_created_at,
                   sr.submitted_at AS return_submitted_at, sr.approved_at AS return_approved_at
            FROM pro_so_allocations psa
            INNER JOIN sales_orders so ON so.id = psa.sales_order_id
            INNER JOIN customers c ON c.id = so.customer_id
            INNER JOIN sales_order_items soi ON soi.id = psa.sales_order_item_id
            INNER JOIN units u ON u.id = soi.unit_id
            LEFT JOIN sales_returns sr ON sr.id = psa.sales_return_id
            WHERE psa.pro_id = ?
            ORDER BY psa.priority_order ASC, psa.id ASC
            SQL,
            [$proId]
        )->getResultArray();
    }

    public function findProWorkOrders(int $proId): array
    {
        return $this->db->query(
            <<<'SQL'
            SELECT wo.*, u.full_name AS released_by_name
            FROM work_orders wo
            LEFT JOIN users u ON u.id = wo.released_by
            WHERE wo.pro_id = ?
            ORDER BY CASE wo.wo_type
                WHEN 'L1' THEN 1
                WHEN 'L2' THEN 2
                WHEN 'L3' THEN 3
                ELSE 4
            END ASC
            SQL,
            [$proId]
        )->getResultArray();
    }

    public function findWoSnapshots(int $proId): array
    {
        return $this->db->query(
            <<<'SQL'
            SELECT wbs.*, wo.wo_type, wo.wo_number, wo.level_name,
                   i.code AS item_code, i.name AS item_name, u.code AS unit_code
            FROM wo_bom_snapshots wbs
            INNER JOIN work_orders wo ON wo.id = wbs.work_order_id
            INNER JOIN items i ON i.id = wbs.item_id
            INNER JOIN units u ON u.id = i.unit_id
            WHERE wo.pro_id = ?
            ORDER BY CASE wo.wo_type WHEN 'L1' THEN 1 WHEN 'L2' THEN 2 WHEN 'L3' THEN 3 ELSE 4 END ASC,
                     wbs.item_type_snapshot ASC,
                     i.code ASC
            SQL,
            [$proId]
        )->getResultArray();
    }

    public function findProHistory(int $proId): array
    {
        return $this->db->query(
            <<<'SQL'
            SELECT occurred_at, event_label, document_number, detail_label, pro_id, pro_number, wo_id, wo_number
            FROM (
                SELECT so.created_at AS occurred_at,
                       'SO dibuat' AS event_label,
                       so.so_number AS document_number,
                       c.name AS detail_label,
                       10 AS sort_order,
                       po.id AS pro_id, po.pro_number,
                       NULL::integer AS wo_id, NULL::varchar AS wo_number
                FROM pro_so_allocations psa
                INNER JOIN production_orders po ON po.id = psa.pro_id
                INNER JOIN sales_orders so ON so.id = psa.sales_order_id
                INNER JOIN customers c ON c.id = so.customer_id
                WHERE psa.pro_id = ?

                UNION ALL

                SELECT so.approved_at, 'SO disetujui', so.so_number, c.name, 20,
                       po.id, po.pro_number, NULL::integer, NULL::varchar
                FROM pro_so_allocations psa
                INNER JOIN production_orders po ON po.id = psa.pro_id
                INNER JOIN sales_orders so ON so.id = psa.sales_order_id
                INNER JOIN customers c ON c.id = so.customer_id
                WHERE psa.pro_id = ? AND so.approved_at IS NOT NULL

                UNION ALL

                SELECT sr.created_at, 'Retur dibuat', sr.return_number, so.so_number, 25,
                       po.id, po.pro_number, NULL::integer, NULL::varchar
                FROM pro_so_allocations psa
                INNER JOIN production_orders po ON po.id = psa.pro_id
                INNER JOIN sales_returns sr ON sr.id = psa.sales_return_id
                INNER JOIN sales_orders so ON so.id = sr.sales_order_id
                WHERE psa.pro_id = ?

                UNION ALL

                SELECT sr.approved_at, 'Retur disetujui', sr.return_number, so.so_number, 26,
                       po.id, po.pro_number, NULL::integer, NULL::varchar
                FROM pro_so_allocations psa
                INNER JOIN production_orders po ON po.id = psa.pro_id
                INNER JOIN sales_returns sr ON sr.id = psa.sales_return_id
                INNER JOIN sales_orders so ON so.id = sr.sales_order_id
                WHERE psa.pro_id = ? AND sr.approved_at IS NOT NULL

                UNION ALL

                SELECT po.created_at, 'PRO dibuat', po.pro_number,
                       i.code || ' - ' || i.name, 30,
                       po.id, po.pro_number, NULL::integer, NULL::varchar
                FROM production_orders po
                INNER JOIN items i ON i.id = po.item_fg_id
                WHERE po.id = ?

                UNION ALL

                SELECT spbb.created_at,
                       CASE WHEN spbb.spbb_type = 'LANJUTAN' THEN 'SPBB Lanjutan diajukan' ELSE 'SPBB diterbitkan' END,
                       spbb.spbb_number,
                       wo.wo_type || ' - ' || wo.level_name,
                       40,
                       spbb.pro_id, po.pro_number, wo.id, wo.wo_number
                FROM spbb_documents spbb
                INNER JOIN work_orders wo ON wo.id = spbb.wo_id
                INNER JOIN production_orders po ON po.id = spbb.pro_id
                WHERE spbb.pro_id = ?

                UNION ALL

                SELECT spbb.posted_at, 'SPBB diserahkan gudang', spbb.spbb_number,
                       wo.wo_type || ' - ' || wo.level_name,
                       41,
                       spbb.pro_id, po.pro_number, wo.id, wo.wo_number
                FROM spbb_documents spbb
                INNER JOIN work_orders wo ON wo.id = spbb.wo_id
                INNER JOIN production_orders po ON po.id = spbb.pro_id
                WHERE spbb.pro_id = ? AND spbb.posted_at IS NOT NULL

                UNION ALL

                SELECT wo.released_at, 'WO dirilis', wo.wo_number,
                       wo.wo_type || ' - ' || wo.level_name, 50,
                       po.id, po.pro_number, wo.id, wo.wo_number
                FROM work_orders wo
                INNER JOIN production_orders po ON po.id = wo.pro_id
                WHERE wo.pro_id = ? AND wo.released_at IS NOT NULL

                UNION ALL

                SELECT wo.started_at, 'WO mulai dikerjakan', wo.wo_number,
                       wo.wo_type || ' - ' || wo.level_name ||
                       CASE WHEN COALESCE(wo.operator_name, '') <> '' THEN ' oleh ' || wo.operator_name ELSE '' END,
                       51,
                       po.id, po.pro_number, wo.id, wo.wo_number
                FROM work_orders wo
                INNER JOIN production_orders po ON po.id = wo.pro_id
                WHERE wo.pro_id = ? AND wo.started_at IS NOT NULL

                UNION ALL

                SELECT wo.completed_at, 'WO selesai', wo.wo_number,
                       wo.wo_type || ' - ' || wo.level_name, 52,
                       po.id, po.pro_number, wo.id, wo.wo_number
                FROM work_orders wo
                INNER JOIN production_orders po ON po.id = wo.pro_id
                WHERE wo.pro_id = ? AND wo.completed_at IS NOT NULL

                UNION ALL

                SELECT qc.inspected_at,
                       CASE WHEN qc.result_status = 'LULUS' THEN 'QC lulus' ELSE 'QC tidak lulus, Rework' END,
                       qc.inspection_number,
                       wo.wo_type || ' - ' || wo.level_name ||
                       CASE WHEN COALESCE(qc.notes, '') <> '' THEN ' - ' || qc.notes ELSE '' END,
                       60,
                       po.id, po.pro_number, wo.id, wo.wo_number
                FROM wo_qc_inspections qc
                INNER JOIN work_orders wo ON wo.id = qc.work_order_id
                INNER JOIN production_orders po ON po.id = wo.pro_id
                WHERE qc.pro_id = ?

                UNION ALL

                SELECT pr.created_at, 'PRO Result dibuat', po.pro_number,
                       pr.qty_produced::text || ' pcs', 70,
                       po.id, po.pro_number, NULL::integer, NULL::varchar
                FROM pro_results pr
                INNER JOIN production_orders po ON po.id = pr.pro_id
                WHERE pr.pro_id = ?
            ) history
            WHERE occurred_at IS NOT NULL
            ORDER BY occurred_at DESC, sort_order DESC, document_number DESC
            SQL,
            array_fill(0, 12, $proId)
        )->getResultArray();
    }

    public function findActiveBomForProduct(int $itemFgId): ?array
    {
        return (new PpicMasterService())->activeBomForProduct($itemFgId, '1.0000');
    }

    public function findBomById(int $bomHeaderId): ?array
    {
        return (new PpicMasterService())->bomDetail($bomHeaderId, '1.0000');
    }

    public function lockBomHeadersForProduct(int $itemFgId): void
    {
        $this->db->query('SELECT id FROM items WHERE id = ? FOR UPDATE', [$itemFgId]);
        $this->db->query('SELECT id FROM bom_headers WHERE item_fg_id = ? FOR UPDATE', [$itemFgId]);
    }

    public function lockSalesOrderItems(array $salesOrderItemIds): void
    {
        if ($salesOrderItemIds === []) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($salesOrderItemIds), '?'));
        $this->db->query("SELECT id FROM sales_order_items WHERE id IN ({$placeholders}) FOR UPDATE", array_values($salesOrderItemIds));
    }

    public function findSalesOrderItemForAllocation(int $salesOrderItemId): ?array
    {
        return $this->db->query(
            <<<'SQL'
            SELECT so.status AS so_status, so.so_type,
                   soi.sales_order_id, soi.item_id,
                   soi.qty_ordered_base, soi.qty_delivered_base,
                   COALESCE((
                       SELECT SUM(psa.qty_allocated) FROM pro_so_allocations psa
                       WHERE psa.sales_order_item_id = soi.id AND psa.sales_return_id IS NULL
                   ), 0) AS qty_already_allocated
            FROM sales_order_items soi
            INNER JOIN sales_orders so ON so.id = soi.sales_order_id
            WHERE soi.id = ?
            SQL,
            [$salesOrderItemId]
        )->getRowArray();
    }

    public function findReturnItemForAllocation(int $salesReturnId, int $salesOrderItemId): ?array
    {
        // Kunci baris retur dan itemnya, lalu agregasi per
        // sales_order_item_id supaya alokasi item lain pada retur yang
        // sama tidak ikut mengurangi sisa item ini.
        $locked = $this->db->query(
            'SELECT sr.id FROM sales_returns sr
             INNER JOIN sales_return_items sri ON sri.sales_return_id = sr.id
             WHERE sr.id = ? AND sri.sales_order_item_id = ?
             FOR UPDATE OF sr, sri',
            [$salesReturnId, $salesOrderItemId]
        )->getResultArray();
        if ($locked === []) {
            return null;
        }

        return $this->db->query(
            <<<'SQL'
            SELECT sr.status, sr.sales_order_id,
                   sri.sales_order_item_id, MIN(sri.item_id) AS item_id,
                   SUM(sri.qty_return_base) AS qty_return_base,
                   SUM(sri.qty_replaced_base) AS qty_replaced_base,
                   COALESCE((
                       SELECT SUM(psa.qty_allocated) FROM pro_so_allocations psa
                       WHERE psa.sales_return_id = sr.id
                         AND psa.sales_order_item_id = sri.sales_order_item_id
                   ), 0) AS qty_already_allocated
            FROM sales_returns sr
            INNER JOIN sales_return_items sri ON sri.sales_return_id = sr.id
            WHERE sr.id = ? AND sri.sales_order_item_id = ?
            GROUP BY sr.id, sr.status, sr.sales_order_id, sri.sales_order_item_id
            SQL,
            [$salesReturnId, $salesOrderItemId]
        )->getRowArray();
    }

    public function insertPro(array $data): int
    {
        $this->db->table('production_orders')->insert($data);

        return (int) $this->db->insertID();
    }

    public function insertAllocation(array $data): int
    {
        $this->db->table('pro_so_allocations')->insert($data);

        return (int) $this->db->insertID();
    }

    public function insertWorkOrder(array $data): int
    {
        $this->db->table('work_orders')->insert($data);

        return (int) $this->db->insertID();
    }

    public function insertWoSnapshot(array $data): int
    {
        $this->db->table('wo_bom_snapshots')->insert($data);

        return (int) $this->db->insertID();
    }
}

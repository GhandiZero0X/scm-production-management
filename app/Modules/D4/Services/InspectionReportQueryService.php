<?php

declare(strict_types=1);

namespace App\Modules\D4\Services;

use App\Contracts\D4\InspectionReportQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Bridge adapter for API-31 (GET /api/v1/qc/inspection-reports & GET /api/v1/qc/inspection-reports/{id}).
 */
class InspectionReportQueryService implements InspectionReportQueryServiceInterface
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
    public function listOrGetEvidence(array $filter = []): array
    {
        if (isset($filter['pending_receipt']) && filter_var($filter['pending_receipt'], FILTER_VALIDATE_BOOLEAN)) {
            return $this->listPendingReceiptQueue($filter);
        }

        $where  = ['1=1'];
        $params = [];

        if (! empty($filter['status'])) {
            $where[]  = 'ir.status = ?';
            $params[] = trim((string) $filter['status']);
        }

        if (! empty($filter['pro_result_id'])) {
            $where[]  = 'ir.pro_result_id = ?';
            $params[] = (int) $filter['pro_result_id'];
        }

        $limit    = min(100, max(1, (int) ($filter['limit'] ?? 50)));
        $whereSql = implode(' AND ', $where);

        $rows = $this->db->query(
            <<<SQL
            SELECT ir.id, ir.ir_number, ir.pro_result_id,
                   ir.qty_inspected, ir.qty_accepted,
                   ir.qty_hold, ir.hold_notes, ir.qty_rejected, ir.qty_hold_remaining,
                   ir.status, ir.inspector_id, u_ins.full_name AS inspector_name,
                   ir.inspected_at,
                   pr.pro_id, pr.qty_produced, pr.expired_date, pr.shelf_life_months_snapshot,
                   po.pro_number, po.pro_type, po.batch_number, po.item_fg_id, po.item_fg_id AS item_id,
                   po.qty_target,
                   (SELECT wo.completed_at FROM work_orders wo WHERE wo.pro_id = po.id AND wo.wo_type = 'L3') AS l3_completed_at,
                   i.code AS item_code, i.name AS item_name, un.code AS unit_code
            FROM inspection_reports ir
            INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
            INNER JOIN production_orders po ON po.id = pr.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            INNER JOIN units un ON un.id = i.unit_id
            LEFT JOIN users u_ins ON u_ins.id = ir.inspector_id
            WHERE {$whereSql}
            ORDER BY ir.inspected_at DESC, ir.id DESC
            LIMIT ?
            SQL,
            array_merge($params, [$limit])
        )->getResultArray();

        if ($rows === []) {
            return [];
        }

        $irIds       = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $resByIr     = $this->loadHoldResolutionsByIr($irIds);
        $paramsByIr  = $this->loadParametersByIr($irIds);

        foreach ($rows as &$row) {
            $irId                        = (int) $row['id'];
            $row['inspection_report_id'] = $irId;
            $row['parameters']           = $paramsByIr[$irId] ?? [];
            $row['hold_resolutions']     = $resByIr[$irId] ?? [];
            $row                         = $this->normalizeTimestamps($row);
        }
        unset($row);

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function getEvidence(int $irId): array
    {
        if ($irId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'inspection_report_id tidak valid.');
        }

        $row = $this->db->query(
            <<<'SQL'
            SELECT ir.*,
                   pr.pro_id, pr.qty_produced, pr.expired_date, pr.shelf_life_months_snapshot,
                   po.pro_number, po.pro_type, po.batch_number, po.item_fg_id, po.item_fg_id AS item_id,
                   po.qty_target,
                   (SELECT wo.completed_at FROM work_orders wo WHERE wo.pro_id = po.id AND wo.wo_type = 'L3') AS l3_completed_at,
                   i.code AS item_code, i.name AS item_name, un.code AS unit_code,
                   u_ins.full_name AS inspector_name
            FROM inspection_reports ir
            INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
            INNER JOIN production_orders po ON po.id = pr.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            INNER JOIN units un ON un.id = i.unit_id
            LEFT JOIN users u_ins ON u_ins.id = ir.inspector_id
            WHERE ir.id = ?
            LIMIT 1
            SQL,
            [$irId]
        )->getRowArray();

        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', 'Inspection Report tidak ditemukan.');
        }

        $row['inspection_report_id'] = (int) $row['id'];

        $paramsByIr         = $this->loadParametersByIr([$irId]);
        $row['parameters']  = $paramsByIr[$irId] ?? [];

        $resByIr                  = $this->loadHoldResolutionsByIr([$irId]);
        $row['hold_resolutions']  = $resByIr[$irId] ?? [];

        return $this->normalizeTimestamps($row);
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    private function listPendingReceiptQueue(array $filter): array
    {
        $limit = min(100, max(1, (int) ($filter['limit'] ?? 50)));
        $q     = trim((string) ($filter['q'] ?? ''));

        $whereClause = '';
        $params      = [];
        if ($q !== '') {
            $like        = '%' . $q . '%';
            $whereClause = 'AND (ir.ir_number ILIKE ? OR po.pro_number ILIKE ? OR i.code ILIKE ? OR i.name ILIKE ?)';
            $params      = [$like, $like, $like, $like];
        }

        $initialRows = $this->db->query(
            <<<SQL
            SELECT 'IR_INITIAL' AS queue_type,
                   ir.id AS inspection_report_id,
                   ir.id,
                   ir.ir_number,
                   ir.pro_result_id,
                   NULL::integer AS hold_resolution_id,
                   NULL::varchar AS resolution_type,
                   ir.qty_inspected,
                   ir.qty_accepted,
                   ir.qty_hold,
                   ir.hold_notes,
                   ir.qty_rejected,
                   ir.qty_accepted AS postable_accepted,
                   ir.qty_rejected AS postable_rejected,
                   ir.status,
                   ir.inspector_id,
                   u_ins.full_name AS inspector_name,
                   ir.inspected_at,
                   NULL::text AS resolution_notes,
                   NULL::timestamptz AS resolved_at,
                   NULL::varchar AS resolved_by_name,
                   pr.pro_id,
                   pr.qty_produced,
                   pr.expired_date,
                   pr.shelf_life_months_snapshot,
                   po.pro_number,
                   po.pro_type,
                   po.batch_number,
                   po.item_fg_id,
                   po.item_fg_id AS item_id,
                   po.qty_target,
                   (SELECT wo.completed_at FROM work_orders wo WHERE wo.pro_id = po.id AND wo.wo_type = 'L3') AS l3_completed_at,
                   i.code AS item_code,
                   i.name AS item_name,
                   un.code AS unit_code,
                   ir.inspected_at AS sort_ts
            FROM inspection_reports ir
            INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
            INNER JOIN production_orders po ON po.id = pr.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            INNER JOIN units un ON un.id = i.unit_id
            LEFT JOIN users u_ins ON u_ins.id = ir.inspector_id
            WHERE (ir.qty_accepted > 0 OR ir.qty_rejected > 0)
              AND NOT EXISTS (
                  SELECT 1
                  FROM ir_receipts irr
                  WHERE irr.inspection_report_id = ir.id
                    AND irr.hold_resolution_id IS NULL
              )
              {$whereClause}
            SQL,
            $params
        )->getResultArray();

        $holdRows = $this->db->query(
            <<<SQL
            SELECT 'HOLD_RESOLUTION' AS queue_type,
                   ir.id AS inspection_report_id,
                   ir.id,
                   ir.ir_number,
                   ir.pro_result_id,
                   ihr.id AS hold_resolution_id,
                   ihr.resolution_type,
                   ir.qty_inspected,
                   ir.qty_accepted,
                   ir.qty_hold,
                   ir.hold_notes,
                   ir.qty_rejected,
                   CASE WHEN ihr.resolution_type = 'RELEASE_ACCEPTED' THEN ihr.qty_resolved ELSE 0 END AS postable_accepted,
                   CASE WHEN ihr.resolution_type = 'CONFIRM_REJECTED' THEN ihr.qty_resolved ELSE 0 END AS postable_rejected,
                   ir.status,
                   ir.inspector_id,
                   u_ins.full_name AS inspector_name,
                   ir.inspected_at,
                   ihr.notes AS resolution_notes,
                   ihr.resolved_at,
                   u_res.full_name AS resolved_by_name,
                   pr.pro_id,
                   pr.qty_produced,
                   pr.expired_date,
                   pr.shelf_life_months_snapshot,
                   po.pro_number,
                   po.pro_type,
                   po.batch_number,
                   po.item_fg_id,
                   po.item_fg_id AS item_id,
                   po.qty_target,
                   (SELECT wo.completed_at FROM work_orders wo WHERE wo.pro_id = po.id AND wo.wo_type = 'L3') AS l3_completed_at,
                   i.code AS item_code,
                   i.name AS item_name,
                   un.code AS unit_code,
                   ihr.resolved_at AS sort_ts
            FROM ir_hold_resolutions ihr
            INNER JOIN inspection_reports ir ON ir.id = ihr.inspection_report_id
            INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
            INNER JOIN production_orders po ON po.id = pr.pro_id
            INNER JOIN items i ON i.id = po.item_fg_id
            INNER JOIN units un ON un.id = i.unit_id
            LEFT JOIN users u_ins ON u_ins.id = ir.inspector_id
            LEFT JOIN users u_res ON u_res.id = ihr.resolved_by
            WHERE NOT EXISTS (
                SELECT 1
                FROM ir_receipts irr
                WHERE irr.hold_resolution_id = ihr.id
            )
              {$whereClause}
            SQL,
            $params
        )->getResultArray();

        $combined = array_merge($initialRows, $holdRows);

        usort($combined, static function (array $a, array $b): int {
            $cmp = strcmp((string) ($b['sort_ts'] ?? ''), (string) ($a['sort_ts'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }

            return (int) ($b['inspection_report_id'] ?? 0) <=> (int) ($a['inspection_report_id'] ?? 0);
        });

        $sliced = array_slice($combined, 0, $limit);
        $irIds  = array_values(array_unique(array_map(
            static fn (array $r): int => (int) ($r['inspection_report_id'] ?? $r['id'] ?? 0),
            $sliced
        )));
        $paramsByIr = $this->loadParametersByIr($irIds);

        foreach ($sliced as &$item) {
            $irId               = (int) ($item['inspection_report_id'] ?? $item['id'] ?? 0);
            $item['parameters'] = $paramsByIr[$irId] ?? [];
            $item               = $this->normalizeTimestamps($item);
        }
        unset($item);

        return $sliced;
    }

    /**
     * @param list<int> $irIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function loadParametersByIr(array $irIds): array
    {
        $irIds = array_values(array_filter($irIds, static fn (int $id): bool => $id > 0));
        if ($irIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($irIds), '?'));
        $rows = $this->db->query(
            <<<SQL
            SELECT ipr.*, qp.code AS param_code, qp.name AS param_name,
                   qp.data_type, qp.unit_label
            FROM ir_parameter_results ipr
            INNER JOIN qc_parameters qp ON qp.id = ipr.qc_parameter_id
            WHERE ipr.inspection_report_id IN ({$placeholders})
            ORDER BY ipr.id ASC
            SQL,
            $irIds
        )->getResultArray();

        $grouped = [];
        foreach ($rows as $row) {
            $irId             = (int) $row['inspection_report_id'];
            $row['is_passed'] = $row['is_passed'] === true || $row['is_passed'] === 't' || $row['is_passed'] === '1' || $row['is_passed'] === 1;
            $grouped[$irId][] = $row;
        }

        return $grouped;
    }

    /**
     * @param list<int> $irIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function loadHoldResolutionsByIr(array $irIds): array
    {
        if ($irIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($irIds), '?'));
        $rows         = $this->db->query(
            <<<SQL
            SELECT ihr.id, ihr.id AS hold_resolution_id, ihr.inspection_report_id,
                   ihr.resolution_type, ihr.qty_resolved, ihr.notes,
                   ihr.resolved_by, u.full_name AS resolved_by_name, ihr.resolved_at,
                   irr.id AS ir_receipt_id, irr.ir_receipt_number
            FROM ir_hold_resolutions ihr
            LEFT JOIN users u ON u.id = ihr.resolved_by
            LEFT JOIN ir_receipts irr ON irr.hold_resolution_id = ihr.id
            WHERE ihr.inspection_report_id IN ({$placeholders})
            ORDER BY ihr.resolved_at ASC, ihr.id ASC
            SQL,
            $irIds
        )->getResultArray();

        $grouped = [];
        foreach ($rows as $row) {
            $irId              = (int) $row['inspection_report_id'];
            $row['is_posted']  = $row['ir_receipt_id'] !== null;
            $grouped[$irId][]  = $this->normalizeTimestamps($row);
        }

        return $grouped;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeTimestamps(array $row): array
    {
        foreach (['inspected_at', 'resolved_at', 'created_at', 'updated_at', 'sort_ts'] as $col) {
            if (isset($row[$col]) && is_string($row[$col]) && trim($row[$col]) !== '') {
                $row[$col] = \App\Libraries\AppClock::toIsoWib($row[$col]) ?? $row[$col];
            }
        }

        return $row;
    }
}

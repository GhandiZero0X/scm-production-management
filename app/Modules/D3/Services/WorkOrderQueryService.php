<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Modules\D3\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * API-21 (GET /api/v1/production/work-orders).
 */
class WorkOrderQueryService implements WorkOrderQueryServiceInterface
{
    private const WO_STATUSES = ['Draft', 'Pending Material', 'Released', 'In Progress', 'Rework', 'Completed'];
    private const WO_TYPES = ['L1', 'L2', 'L3'];
    private const QC_STATUSES = ['PENDING', 'LULUS', 'TIDAK_LULUS'];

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
    public function listByFilter(array $filter = []): array
    {
        $where  = ['1=1'];
        $params = [];

        $statuses = $this->filterValues($filter['status'] ?? null, self::WO_STATUSES, 'status');
        if ($statuses !== []) {
            $where[] = 'wo.status IN (' . $this->placeholders(count($statuses)) . ')';
            $params  = array_merge($params, $statuses);
        }

        if (isset($filter['pro_id']) && $filter['pro_id'] !== '') {
            $proId = filter_var($filter['pro_id'], FILTER_VALIDATE_INT);
            if ($proId === false || $proId <= 0) {
                throw DomainValidationException::badRequest('VAL-002', 'Filter pro_id tidak valid.', ['pro_id' => ['Filter pro_id tidak valid.']]);
            }
            $where[]  = 'wo.pro_id = ?';
            $params[] = $proId;
        }

        $woTypes = [];
        if (isset($filter['wo_type']) && $filter['wo_type'] !== '') {
            $woTypes = array_merge($woTypes, $this->filterValues($filter['wo_type'], self::WO_TYPES, 'wo_type'));
        }
        if (isset($filter['wo_types']) && $filter['wo_types'] !== '') {
            $woTypes = array_merge($woTypes, $this->filterValues($filter['wo_types'], self::WO_TYPES, 'wo_type'));
        }
        $woTypes = array_values(array_unique($woTypes));
        if ($woTypes !== []) {
            $where[] = 'wo.wo_type IN (' . $this->placeholders(count($woTypes)) . ')';
            $params  = array_merge($params, $woTypes);
        }

        $qcStatuses = $this->filterValues($filter['qc_status'] ?? null, self::QC_STATUSES, 'qc_status', true);
        if ($qcStatuses !== []) {
            $where[] = 'wo.qc_status IN (' . $this->placeholders(count($qcStatuses)) . ')';
            $params  = array_merge($params, $qcStatuses);
        }

        if (! empty($filter['inspection_ready'])) {
            $where[] = "wo.status = 'Completed' AND wo.qc_status = 'PENDING'";
        }
        $limit    = min(500, max(1, (int) ($filter['limit'] ?? 100)));
        $whereSql = implode(' AND ', $where);
        $orderSql = (($filter['order'] ?? '') === 'oldest')
            ? 'wo.completed_at ASC NULLS LAST, wo.created_at ASC, wo.id ASC'
            : 'wo.pro_id DESC, CASE wo.wo_type WHEN \'L1\' THEN 1 WHEN \'L2\' THEN 2 ELSE 3 END ASC';

        $rows = $this->db->query(
            "SELECT wo.id, wo.pro_id, po.pro_number, po.pro_type, po.status AS pro_status,
                    po.qty_target AS pro_qty_target, po.item_fg_id, po.batch_number, po.batch_started_at,
                    fg.code AS fg_code, fg.name AS fg_name, fg.net_weight_grams, fg.shelf_life_months,
                    wo.wo_number, wo.wo_type, wo.level_name,
                    wo.status, wo.qc_status, wo.qty_target, wo.qty_output, wo.execution_notes,
                    wo.output_uom, wo.output_item_name, wo.created_at, wo.completed_at,
                    l3.status AS l3_status, l3.qc_status AS l3_qc_status, l3.qty_output AS l3_qty_output
             FROM work_orders wo
             INNER JOIN production_orders po ON po.id = wo.pro_id
             INNER JOIN items fg ON fg.id = po.item_fg_id
             LEFT JOIN work_orders l3 ON l3.pro_id = wo.pro_id AND l3.wo_type = 'L3'
             WHERE {$whereSql}
             ORDER BY {$orderSql}
             LIMIT {$limit}",
            $params
        )->getResultArray();

        if ($rows === []) {
            return [];
        }

        $snapshotsByWo = $this->snapshotsForWorkOrders(array_map(static fn (array $row): int => (int) $row['id'], $rows));

        return array_map(
            fn (array $row): array => $this->normalizeWorkOrder($row, $snapshotsByWo[(int) $row['id']] ?? []),
            $rows
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getById(int $woId): array
    {
        if ($woId <= 0) {
            throw DomainValidationException::badRequest('VAL-002', 'work_order_id tidak valid.', ['work_order_id' => ['work_order_id tidak valid.']]);
        }

        $header = $this->db->query(
            'SELECT wo.*, po.pro_number, po.pro_type, po.status AS pro_status,
                    po.qty_target AS pro_qty_target, po.item_fg_id, po.batch_number, po.batch_started_at,
                    fg.code AS fg_code, fg.name AS fg_name, fg.net_weight_grams, fg.shelf_life_months,
                    l3.status AS l3_status, l3.qc_status AS l3_qc_status, l3.qty_output AS l3_qty_output
             FROM work_orders wo
             INNER JOIN production_orders po ON po.id = wo.pro_id
             INNER JOIN items fg ON fg.id = po.item_fg_id
             LEFT JOIN work_orders l3 ON l3.pro_id = wo.pro_id AND l3.wo_type = \'L3\'
             WHERE wo.id = ?
             LIMIT 1',
            [$woId]
        )->getRowArray();

        if ($header === null) {
            throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
        }

        $bom = $this->db->query(
            'SELECT wbs.*, i.code AS item_code, i.name AS item_name, u.code AS unit_code
             FROM wo_bom_snapshots wbs
             INNER JOIN items i ON i.id = wbs.item_id
             INNER JOIN units u ON u.id = i.unit_id
             WHERE wbs.work_order_id = ?
             ORDER BY wbs.id ASC',
            [$woId]
        )->getResultArray();

        // API-21 dipakai D2 dan D4: harga dan HPP tidak dibawa sama sekali.
        $bom = array_map(static function (array $row): array {
            foreach (array_keys($row) as $key) {
                if (str_contains(strtolower((string) $key), 'cost') || str_contains(strtolower((string) $key), 'hpp')) {
                    unset($row[$key]);
                }
            }
            return $row;
        }, $bom);
        $normalized                = $this->normalizeWorkOrder($header, $this->contractSnapshots($bom));
        $normalized['bom_items']   = $bom;
        $normalized['bom_snapshots'] = $bom;

        return $normalized;
    }

    /**
     * @param list<int> $workOrderIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function snapshotsForWorkOrders(array $workOrderIds): array
    {
        if ($workOrderIds === []) {
            return [];
        }

        $rows = $this->db->query(
            'SELECT work_order_id, item_id, item_type_snapshot, qty_recipe, qty_reserve, qty_reserve_used, qty_required,
                    qty_from_wh_prod, qty_leftover, qty_consumed, id AS snapshot_id
             FROM wo_bom_snapshots
             WHERE work_order_id IN (' . $this->placeholders(count($workOrderIds)) . ")
               AND item_type_snapshot IN ('RM', 'QC_CONSUMABLE')
             ORDER BY work_order_id ASC, id ASC",
            $workOrderIds
        )->getResultArray();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['work_order_id']][] = $row;
        }

        return $grouped;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function contractSnapshots(array $rows): array
    {
        return array_values(array_filter($rows, static fn (array $row): bool => in_array((string) ($row['item_type_snapshot'] ?? ''), ['RM', 'QC_CONSUMABLE'], true)));
    }

    /**
     * @param array<string, mixed> $row
     * @param list<array<string, mixed>> $snapshots
     *
     * @return array<string, mixed>
     */
    private function normalizeWorkOrder(array $row, array $snapshots): array
    {
        $woType       = (string) ($row['wo_type'] ?? '');
        $status       = (string) ($row['status'] ?? '');
        $qcStatus     = (string) ($row['qc_status'] ?? '');
        $l3Status     = isset($row['l3_status']) && $row['l3_status'] !== null ? (string) $row['l3_status'] : null;
        $l3QcStatus   = isset($row['l3_qc_status']) && $row['l3_qc_status'] !== null ? (string) $row['l3_qc_status'] : null;
        $outputUom    = strtoupper(trim((string) ($row['output_uom'] ?? '')));
        $outputName   = trim((string) ($row['output_item_name'] ?? ''));
        $netWeight    = PpicMasterService::decimal($row['net_weight_grams'] ?? '0', 2);

        if ($outputUom === '') {
            $outputUom = in_array($woType, ['L1', 'L2'], true) ? 'KG' : 'PCS';
        }
        if ($outputName === '') {
            $outputName = match ($woType) {
                'L1'    => 'WIP-L1 Keripik Kentang Tawar',
                'L2'    => 'WIP-L2 Keripik Kentang Berbumbu',
                default => (string) ($row['fg_name'] ?? ''),
            };
        }
        if (bccomp($netWeight, '0.00', 2) <= 0) {
            $netWeight = '100.00';
        }

        $inspectionReady = in_array($woType, ['L1', 'L2', 'L3'], true)
            && $status === 'Completed'
            && $qcStatus === 'PENDING';

        $row['id']                 = (int) $row['id'];
        $row['work_order_id']      = (int) $row['id'];
        $row['pro_id']             = (int) $row['pro_id'];
        $row['item_fg_id']         = isset($row['item_fg_id']) ? (int) $row['item_fg_id'] : null;
        $row['net_weight_grams']   = $netWeight;
        $shelfLifeMonths           = \App\Modules\D3\Support\FgExpiryCalculator::resolveShelfLifeMonths($row['shelf_life_months'] ?? null);
        $row['shelf_life_months']  = $shelfLifeMonths;
        $row['calculated_expired_date'] = ($woType === 'L3' && ! empty($row['completed_at']))
            ? \App\Modules\D3\Support\FgExpiryCalculator::calculateOrNull((string) $row['completed_at'], $shelfLifeMonths)
            : null;
        $row['output_uom']         = $outputUom;
        $row['output_item_name']   = $outputName;
        $row['qty_target']         = PpicMasterService::decimal($row['qty_target'] ?? '0', 4);
        $row['qty_output']         = PpicMasterService::decimal($row['qty_output'] ?? '0', 4);
        $row['variance_qty']       = bcsub($row['qty_output'], $row['qty_target'], 4);
        $row['finished_variance_qty'] = bcsub($row['qty_output'], $row['qty_target'], 4);
        $row['inspection_ready']   = $inspectionReady;
        $row['display_status']     = match ($status) {
            'Draft' => 'Belum Dirilis',
            'Pending Material' => 'Menunggu Bahan',
            'Released' => 'Siap Dikerjakan',
            'In Progress' => 'Sedang Dikerjakan',
            'Rework' => 'Rework',
            'Completed' => $qcStatus === 'PENDING' ? 'Menunggu QC Inspector' : ($qcStatus === 'TIDAK_LULUS' ? 'Tidak Lulus QC' : 'Selesai'),
            default => $status,
        };
        $row['l3_status']          = $l3Status;
        $row['l3_qc_status']       = $l3QcStatus;
        $row['l3_qty_output']      = PpicMasterService::decimal($row['l3_qty_output'] ?? '0', 4);
        $rmSnapshots = [];
        $qcSnapshots = [];
        foreach ($snapshots as $snap) {
            if (($snap['item_type_snapshot'] ?? '') === 'QC_CONSUMABLE') {
                $qcSnapshots[] = [
                    'snapshot_id' => (int) ($snap['snapshot_id'] ?? $snap['id'] ?? 0),
                    'wo_bom_snapshot_id' => (int) ($snap['snapshot_id'] ?? $snap['id'] ?? 0),
                    'item_id' => (int) ($snap['item_id'] ?? 0),
                    'item_type_snapshot' => 'QC_CONSUMABLE',
                    'qty_recipe' => PpicMasterService::decimal($snap['qty_recipe'] ?? '0', 4),
                    'qty_reserve' => PpicMasterService::decimal($snap['qty_reserve'] ?? '0', 4),
                    'qty_reserve_used' => PpicMasterService::decimal($snap['qty_reserve_used'] ?? '0', 4),
                    'qty_required' => PpicMasterService::decimal($snap['qty_required'] ?? '0', 4),
                    'qty_additional' => PpicMasterService::decimal($snap['qty_additional'] ?? '0', 4),
                    'qty_consumed' => PpicMasterService::decimal($snap['qty_consumed'] ?? '0', 4),
                    'qty_leftover' => PpicMasterService::decimal($snap['qty_leftover'] ?? '0', 4),
                ];
            } elseif (isset($snap['qty_recipe']) || isset($snap['item_id'])) {
                $rmSnapshots[] = isset($snap['net_spbb_qty']) ? $snap : $this->normalizeSnapshot($snap);
            }
        }
        $row['rm_bom_snapshots']   = $rmSnapshots;
        $row['qc_consumables']     = $qcSnapshots;
        $row['variance_reason']    = trim((string) ($row['execution_notes'] ?? '')) !== '' ? (string) $row['execution_notes'] : null;
        foreach (array_keys($row) as $key) {
            $lower = strtolower((string) $key);
            if (str_contains($lower, 'hpp') || str_contains($lower, 'cost') || str_contains($lower, 'overhead')) {
                unset($row[$key]);
            }
        }
        if (isset($row['created_at']) && is_string($row['created_at'])) {
            $row['created_at'] = $this->formatIsoWib($row['created_at']);
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeSnapshot(array $row): array
    {
        $qtyRecipe   = PpicMasterService::decimal($row['qty_recipe'] ?? $row['qty_required'] ?? '0', 4);
        $qtyReserve  = PpicMasterService::decimal($row['qty_reserve'] ?? '0', 4);
        $qtyReserveUsed = PpicMasterService::decimal($row['qty_reserve_used'] ?? '0', 4);
        $qtyRequired = PpicMasterService::decimal($row['qty_required'] ?? bcadd($qtyRecipe, $qtyReserve, 4), 4);
        $qtyFromWh   = PpicMasterService::decimal($row['qty_from_wh_prod'] ?? '0', 4);
        $netSpbbQty  = bcsub($qtyRequired, $qtyFromWh, 4);
        if (bccomp($netSpbbQty, '0.0000', 4) < 0) {
            $netSpbbQty = '0.0000';
        }

        return [
            'item_id'                => (int) $row['item_id'],
            'item_type_snapshot'     => (string) ($row['item_type_snapshot'] ?? ''),
            'qty_recipe'             => $qtyRecipe,
            'qty_reserve'            => $qtyReserve,
            'qty_reserve_initial'    => $qtyReserve,
            'qty_reserve_used'       => $qtyReserveUsed,
            'qty_reserve_remaining'  => bccomp($qtyReserve, $qtyReserveUsed, 4) > 0 ? bcsub($qtyReserve, $qtyReserveUsed, 4) : '0.0000',
            'qty_leftover'           => PpicMasterService::decimal($row['qty_leftover'] ?? '0', 4),
            'qty_consumed'           => PpicMasterService::decimal($row['qty_consumed'] ?? '0', 4),
            'qty_required'           => $qtyRequired,
            'qty_from_wh_prod'       => $qtyFromWh,
            'net_spbb_qty'           => $netSpbbQty,
        ];
    }

    /**
     * @param list<string> $allowed
     *
     * @return list<string>
     */
    private function filterValues(mixed $value, array $allowed, string $field, bool $uppercase = false): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $rawValues = is_array($value) ? $value : explode(',', (string) $value);
        $values    = [];
        foreach ($rawValues as $rawValue) {
            if (! is_scalar($rawValue)) {
                throw DomainValidationException::badRequest('VAL-002', "Filter {$field} tidak valid.", [$field => ["Filter {$field} tidak valid."]]);
            }
            $candidate = trim((string) $rawValue);
            if ($uppercase) {
                $candidate = strtoupper($candidate);
            }
            if ($candidate === '') {
                continue;
            }
            if (! in_array($candidate, $allowed, true)) {
                throw DomainValidationException::badRequest('VAL-002', "Filter {$field} tidak valid.", [$field => ["Filter {$field} tidak valid."]]);
            }
            $values[] = $candidate;
        }

        return array_values(array_unique($values));
    }

    private function placeholders(int $count): string
    {
        return implode(', ', array_fill(0, $count, '?'));
    }

    private function formatIsoWib(string $timestamp): string
    {
        return \App\Libraries\AppClock::toIsoWib($timestamp) ?? $timestamp;
    }
}

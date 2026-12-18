<?php

declare(strict_types=1);

namespace App\Modules\D4\Services;

use App\Contracts\D4\WoQcInspectionQueryServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Bridge adapter for API-30 (GET /api/v1/qc/wo-inspections).
 */
class WoQcInspectionQueryService implements WoQcInspectionQueryServiceInterface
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
    public function listByWorkOrder(array $filter = []): array
    {
        $workOrderId = (int) ($filter['work_order_id'] ?? 0);
        $proId       = (int) ($filter['pro_id'] ?? 0);
        $woType      = strtoupper(trim((string) ($filter['wo_type'] ?? '')));
        $limit       = min(200, max(1, (int) ($filter['limit'] ?? 100)));

        $sql = 'SELECT wqi.*, wo.pro_id, wo.wo_number
                FROM wo_qc_inspections wqi
                INNER JOIN work_orders wo ON wo.id = wqi.work_order_id
                WHERE 1=1';
        $params = [];

        if ($workOrderId > 0) {
            $sql      .= ' AND wqi.work_order_id = ?';
            $params[]  = $workOrderId;
        }

        if ($proId > 0) {
            $sql      .= ' AND wo.pro_id = ?';
            $params[]  = $proId;
        }

        if ($woType !== '' && in_array($woType, ['L1', 'L2', 'L3', 'QC'], true)) {
            $sql      .= ' AND wqi.wo_type = ?';
            $params[]  = $woType;
        }

        $sql      .= ' ORDER BY wqi.inspected_at DESC, wqi.id DESC LIMIT ?';
        $params[]  = $limit;

        $rows = $this->db->query($sql, $params)->getResultArray();
        if ($rows === []) {
            return [];
        }

        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);

        $detailRows = $this->db->table('wo_qc_inspection_details d')
            ->select('d.*, qcp.code AS parameter_code, qcp.name AS parameter_name, qcp.unit_label')
            ->join('qc_parameters qcp', 'qcp.id = d.qc_parameter_id', 'left')
            ->whereIn('d.wo_qc_inspection_id', $ids)
            ->orderBy('d.id', 'ASC')
            ->get()
            ->getResultArray();

        $detailMap = [];
        foreach ($detailRows as $d) {
            $inspId = (int) $d['wo_qc_inspection_id'];
            $isPassed = $d['is_passed'] === true || $d['is_passed'] === 't' || $d['is_passed'] === '1' || $d['is_passed'] === 1;
            $detailMap[$inspId][] = [
                'qc_parameter_id' => (int) ($d['qc_parameter_id'] ?? 0),
                'parameter_code'  => (string) ($d['parameter_code'] ?? ''),
                'parameter_name'  => (string) ($d['parameter_name'] ?? ''),
                'measured_value'  => $d['measured_value'] !== null ? (string) $d['measured_value'] : null,
                'unit_label'      => (string) ($d['unit_label'] ?? ''),
                'result_label'    => (string) ($d['result_label'] ?? ''),
                'is_passed'       => $isPassed,
                'notes'           => $d['notes'] !== null ? (string) $d['notes'] : null,
            ];
        }

        $result = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $result[] = [
                'wo_qc_inspection_id' => $id,
                'inspection_number'   => (string) ($row['inspection_number'] ?? ''),
                'work_order_id'       => (int) $row['work_order_id'],
                'pro_id'              => (int) ($row['pro_id'] ?? 0),
                'wo_number'           => (string) ($row['wo_number'] ?? ''),
                'wo_type'             => (string) ($row['wo_type'] ?? ''),
                'check_sequence'      => (int) ($row['check_sequence'] ?? 1),
                'result_status'       => (string) ($row['result_status'] ?? ''),
                'notes'               => $row['notes'] !== null ? (string) $row['notes'] : null,
                'inspected_at'        => \App\Libraries\AppClock::toIsoWib(isset($row['inspected_at']) ? (string) $row['inspected_at'] : null) ?? '',
                'details'             => $detailMap[$id] ?? [],
            ];
        }

        return $result;
    }
}

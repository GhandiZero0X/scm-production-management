<?php

namespace App\Modules\D4\Models;

use CodeIgniter\Model;

class WoQcInspectionDetailModel extends Model
{
    protected $table            = 'wo_qc_inspection_details';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'wo_qc_inspection_id',
        'qc_parameter_id',
        'measured_value',
        'result_label',
        'is_passed',
        'notes',
    ];

    protected $useTimestamps = false;

    /**
     * Ambil rincian parameter untuk kumpulan id wo_qc_inspections.
     *
     * @param list<int> $inspectionIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    public function getDetailsByInspectionIds(array $inspectionIds): array
    {
        if ($inspectionIds === []) {
            return [];
        }

        $rows = $this->db->table('wo_qc_inspection_details det')
            ->select([
                'det.id',
                'det.wo_qc_inspection_id',
                'det.qc_parameter_id',
                'det.measured_value',
                'det.result_label',
                'det.is_passed',
                'det.notes',
                'qcp.code AS param_code',
                'qcp.name AS param_name',
                'qcp.data_type',
                'qcp.unit_label',
            ])
            ->join('qc_parameters qcp', 'qcp.id = det.qc_parameter_id')
            ->whereIn('det.wo_qc_inspection_id', $inspectionIds)
            ->orderBy('det.wo_qc_inspection_id', 'ASC')
            ->orderBy('qcp.id', 'ASC')
            ->get()
            ->getResultArray();

        $grouped = [];
        foreach ($rows as $row) {
            $qciId             = (int) $row['wo_qc_inspection_id'];
            $grouped[$qciId][] = [
                'qc_parameter_id' => (int) $row['qc_parameter_id'],
                'param_code'      => (string) $row['param_code'],
                'param_name'      => (string) $row['param_name'],
                'data_type'       => (string) $row['data_type'],
                'unit_label'      => (string) ($row['unit_label'] ?? ''),
                'measured_value'  => $row['measured_value'] !== null ? (float) $row['measured_value'] : null,
                'result_label'    => (string) $row['result_label'],
                'is_passed'       => $row['is_passed'] === true || $row['is_passed'] === 't' || $row['is_passed'] === '1' || $row['is_passed'] === 1,
                'notes'           => (string) ($row['notes'] ?? ''),
            ];
        }

        return $grouped;
    }
}

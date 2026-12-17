<?php

declare(strict_types=1);

namespace App\Models\D4;

use CodeIgniter\Model;

class QcParameterModel extends Model
{
    protected $table            = 'qc_parameters';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'code',
        'name',
        'inspection_stage',
        'data_type',
        'min_value',
        'max_value',
        'unit_label',
        'pass_label',
        'fail_label',
        'description',
        'is_mandatory',
        'is_active',
        'created_at',
        'updated_at',
    ];

    protected $useTimestamps = false;

    /**
     * Ambil parameter QC aktif untuk lini WO L1, L2, L3, dan QC dikelompokkan per tahap ('L1', 'L2', 'L3', 'QC').
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function getActiveGroupedByLineStage(): array
    {
        $rows = $this->whereIn('inspection_stage', ['WO_L1', 'WO_L2', 'WO_L3', 'WO_QC'])
            ->where('is_active', true)
            ->orderBy('inspection_stage', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $stageMap = [
            'WO_L1' => 'L1',
            'WO_L2' => 'L2',
            'WO_L3' => 'L3',
            'WO_QC' => 'QC',
        ];

        $grouped = [
            'L1' => [],
            'L2' => [],
            'L3' => [],
            'QC' => [],
        ];

        $orderCounter = ['L1' => 1, 'L2' => 1, 'L3' => 1, 'QC' => 1];

        foreach ($rows as $row) {
            $woType = $stageMap[$row['inspection_stage']] ?? null;
            if ($woType === null) {
                continue;
            }

            $grouped[$woType][] = $this->normalizeRow($row, $orderCounter[$woType]++);
        }

        return $grouped;
    }

    /**
     * Ambil parameter QC aktif untuk satu wo_type ('L1' | 'L2' | 'L3').
     *
     * @return list<array<string, mixed>>
     */
    public function getActiveByWoType(string $woType): array
    {
        $stage = $this->mapWoTypeToStage($woType);
        if ($stage === null) {
            return [];
        }

        $rows = $this->where('inspection_stage', $stage)
            ->where('is_active', true)
            ->orderBy('id', 'ASC')
            ->findAll();

        $result = [];
        foreach ($rows as $idx => $row) {
            $result[] = $this->normalizeRow($row, $idx + 1);
        }

        return $result;
    }

    /**
     * Ambil parameter QC aktif berdasarkan inspection_stage (misal: 'FINAL_IR', 'WO_QC').
     *
     * @return list<array<string, mixed>>
     */
    public function getActiveByInspectionStage(string $stage): array
    {
        $rows = $this->where('inspection_stage', strtoupper(trim($stage)))
            ->where('is_active', true)
            ->orderBy('id', 'ASC')
            ->findAll();

        $result = [];
        foreach ($rows as $idx => $row) {
            $result[] = $this->normalizeRow($row, $idx + 1);
        }

        return $result;
    }

    /**
     * Ambil parameter QC aktif untuk tahap FINAL_IR.
     *
     * @return list<array<string, mixed>>
     */
    public function getActiveFinalIr(): array
    {
        return $this->getActiveByInspectionStage('FINAL_IR');
    }

    public function mapWoTypeToStage(string $woType): ?string
    {
        return match (strtoupper(trim($woType))) {
            'L1'    => 'WO_L1',
            'L2'    => 'WO_L2',
            'L3'    => 'WO_L3',
            'QC'    => 'WO_QC',
            default => null,
        };
    }

    /**
     * Evaluasi nilai input parameter terhadap standar master qc_parameters.
     *
     * @param array<string, mixed> $param
     * @param mixed                $rawValue
     *
     * @return array{passed: bool, measured_value: ?string, result_label: string, error: ?string}
     */
    public function evaluateParameterValue(array $param, mixed $rawValue): array
    {
        $dataType  = (string) ($param['data_type'] ?? 'BOOLEAN_STATUS');
        $passLabel = (string) ($param['pass_label'] ?? 'Lulus');
        $failLabel = (string) ($param['fail_label'] ?? 'Tidak Lulus');

        if ($dataType === 'BOOLEAN_STATUS') {
            $val = trim((string) $rawValue);
            if ($val === '' || ($val !== $passLabel && $val !== $failLabel)) {
                return [
                    'passed'         => false,
                    'measured_value' => null,
                    'result_label'   => $failLabel,
                    'error'          => "Nilai parameter {$param['name']} harus '{$passLabel}' atau '{$failLabel}'.",
                ];
            }

            $passed = ($val === $passLabel);

            return [
                'passed'         => $passed,
                'measured_value' => null,
                'result_label'   => $passed ? $passLabel : $failLabel,
                'error'          => null,
            ];
        }

        if ($rawValue === null || trim((string) $rawValue) === '' || ! is_numeric($rawValue)) {
            return [
                'passed'         => false,
                'measured_value' => null,
                'result_label'   => 'Belum Diisi',
                'error'          => "Nilai numerik untuk {$param['name']} wajib diisi dengan angka valid.",
            ];
        }

        $num = round((float) $rawValue, 2);
        if ($num < 0) {
            return [
                'passed'         => false,
                'measured_value' => number_format($num, 2, '.', ''),
                'result_label'   => $failLabel,
                'error'          => "Nilai numerik untuk {$param['name']} tidak boleh negatif.",
            ];
        }

        $min = $param['min_value'] !== null ? (float) $param['min_value'] : null;
        $max = $param['max_value'] !== null ? (float) $param['max_value'] : null;

        $passed = match ($dataType) {
            'NUMERIC_MIN'   => $min !== null && $num >= $min,
            'NUMERIC_MAX'   => $max !== null && $num <= $max,
            'NUMERIC_RANGE' => $min !== null && $max !== null && $num >= $min && $num <= $max,
            default         => false,
        };

        return [
            'passed'         => $passed,
            'measured_value' => number_format($num, 2, '.', ''),
            'result_label'   => $passed ? $passLabel : $failLabel,
            'error'          => null,
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row, int $order): array
    {
        $minVal = $row['min_value'] !== null ? (float) $row['min_value'] : null;
        $maxVal = $row['max_value'] !== null ? (float) $row['max_value'] : null;
        $unit   = trim((string) ($row['unit_label'] ?? ''));

        $ruleLabel = match ($row['data_type']) {
            'NUMERIC_MIN'   => 'Minimal: ≥ ' . $this->formatIdDecimal($minVal ?? 0.0) . ($unit !== '' ? ' ' . $unit : ''),
            'NUMERIC_MAX'   => 'Maksimal: ≤ ' . $this->formatIdDecimal($maxVal ?? 0.0) . ($unit !== '' ? ' ' . $unit : ''),
            'NUMERIC_RANGE' => 'Rentang: ' . $this->formatIdDecimal($minVal ?? 0.0) . ' – ' . $this->formatIdDecimal($maxVal ?? 0.0) . ($unit !== '' ? ' ' . $unit : ''),
            default         => $row['pass_label'] . ' / ' . $row['fail_label'],
        };

        return [
            'id'           => (int) $row['id'],
            'code'         => (string) $row['code'],
            'order'        => $order,
            'name'         => (string) $row['name'],
            'stage'        => (string) $row['inspection_stage'],
            'data_type'    => (string) $row['data_type'],
            'min_value'    => $minVal,
            'max_value'    => $maxVal,
            'unit_label'   => $unit,
            'pass_label'   => (string) $row['pass_label'],
            'fail_label'   => (string) $row['fail_label'],
            'description'  => (string) ($row['description'] ?? ''),
            'rule_label'   => $ruleLabel,
            'is_mandatory' => $this->toBool($row['is_mandatory'] ?? true),
            'is_active'    => $this->toBool($row['is_active'] ?? true),
        ];
    }

    private function formatIdDecimal(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array($value, ['t', 'true', '1', 1], true);
    }
}

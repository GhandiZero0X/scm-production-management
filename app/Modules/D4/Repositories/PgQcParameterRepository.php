<?php

declare(strict_types=1);

namespace App\Modules\D4\Repositories;

use App\Modules\D4\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

/**
 * PostgreSQL implementation for Master Parameter QC (`qc_parameters`).
 */
class PgQcParameterRepository implements QcParameterRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function transaction(callable $callback): mixed
    {
        $this->db->transBegin();
        try {
            $result = $callback();
            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                throw new \RuntimeException('Transaksi database gagal.');
            }
            $this->db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();
            $msg = $e->getMessage();
            if (
                str_contains($msg, 'uq_qc_param_code_lower')
                || str_contains($msg, 'qc_parameters_code_key')
                || str_contains($msg, '23505')
            ) {
                throw DomainValidationException::unprocessable(
                    'VAL-134',
                    'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                    ['code' => ['Kode parameter QC sudah digunakan.']]
                );
            }

            throw $e;
        }
    }

    public function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $row = $this->db->table('qc_parameters')
            ->where('id', $id)
            ->get()
            ->getRowArray();

        return $row !== null ? $this->normalizeRow($row) : null;
    }

    public function findByIdForUpdate(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $row = $this->db->query('SELECT * FROM qc_parameters WHERE id = ? FOR UPDATE', [$id])
            ->getRowArray();

        return $row !== null ? $this->normalizeRow($row) : null;
    }

    public function existsByCodeLower(string $code, ?int $excludeId = null): bool
    {
        $sql    = 'SELECT 1 FROM qc_parameters WHERE LOWER(code) = LOWER(?)';
        $params = [trim($code)];

        if ($excludeId !== null && $excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }

        $sql .= ' LIMIT 1';

        return $this->db->query($sql, $params)->getRowArray() !== null;
    }

    public function search(array $filters = []): array
    {
        $builder = $this->db->table('qc_parameters');

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $builder->groupStart()
                ->ilike('code', $q)
                ->orIlike('name', $q)
                ->groupEnd();
        }

        $stage = strtoupper(trim((string) ($filters['inspection_stage'] ?? '')));
        if (in_array($stage, ['WO_L1', 'WO_L2', 'WO_L3', 'WO_QC', 'FINAL_IR'], true)) {
            $builder->where('inspection_stage', $stage);
        }

        $dataType = strtoupper(trim((string) ($filters['data_type'] ?? '')));
        if (in_array($dataType, ['BOOLEAN_STATUS', 'NUMERIC_MIN', 'NUMERIC_MAX', 'NUMERIC_RANGE'], true)) {
            $builder->where('data_type', $dataType);
        }

        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status === 'active') {
            $builder->where('is_active', true);
        } elseif ($status === 'inactive') {
            $builder->where('is_active', false);
        }

        $rows = $builder
            ->orderBy(
                "CASE inspection_stage WHEN 'WO_L1' THEN 1 WHEN 'WO_L2' THEN 2 WHEN 'WO_L3' THEN 3 WHEN 'WO_QC' THEN 4 WHEN 'FINAL_IR' THEN 5 ELSE 6 END",
                '',
                false
            )
            ->orderBy('code', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        return array_map(fn (array $row): array => $this->normalizeRow($row), $rows);
    }

    public function countByStage(): array
    {
        $counts = [
            'ALL'      => 0,
            'WO_L1'    => 0,
            'WO_L2'    => 0,
            'WO_L3'    => 0,
            'WO_QC'    => 0,
            'FINAL_IR' => 0,
        ];

        $rows = $this->db->table('qc_parameters')
            ->select('inspection_stage, COUNT(*) AS total')
            ->groupBy('inspection_stage')
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $stage = (string) ($row['inspection_stage'] ?? '');
            $total = (int) ($row['total'] ?? 0);
            if (array_key_exists($stage, $counts)) {
                $counts[$stage] = $total;
            }
            $counts['ALL'] += $total;
        }

        return $counts;
    }

    public function findCodesByPrefix(string $prefix): array
    {
        $rows = $this->db->table('qc_parameters')
            ->select('code')
            ->like('code', $prefix, 'after')
            ->get()
            ->getResultArray();

        return array_values(array_map(static fn (array $r): string => (string) ($r['code'] ?? ''), $rows));
    }

    public function insert(array $data): int
    {
        $now = \App\Libraries\AppClock::dbNowWib();
        $row = [
            'code'             => (string) $data['code'],
            'name'             => (string) $data['name'],
            'inspection_stage' => (string) $data['inspection_stage'],
            'data_type'        => (string) $data['data_type'],
            'min_value'        => $data['min_value'] !== null ? bcadd((string) $data['min_value'], '0', 2) : null,
            'max_value'        => $data['max_value'] !== null ? bcadd((string) $data['max_value'], '0', 2) : null,
            'unit_label'       => $data['unit_label'] ?? null,
            'pass_label'       => (string) $data['pass_label'],
            'fail_label'       => (string) $data['fail_label'],
            'description'      => $data['description'] ?? null,
            'is_mandatory'     => (bool) ($data['is_mandatory'] ?? true),
            'is_active'        => (bool) ($data['is_active'] ?? true),
            'created_at'       => $now,
            'updated_at'       => $now,
        ];

        $this->db->table('qc_parameters')->insert($row);

        return (int) $this->db->insertID();
    }

    public function update(int $id, array $data): bool
    {
        $payload = [
            'updated_at' => \App\Libraries\AppClock::dbNowWib(),
        ];

        $fields = [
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
        ];

        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = $data[$field];
            }
        }

        if (array_key_exists('min_value', $payload) && $payload['min_value'] !== null) {
            $payload['min_value'] = bcadd((string) $payload['min_value'], '0', 2);
        }

        if (array_key_exists('max_value', $payload) && $payload['max_value'] !== null) {
            $payload['max_value'] = bcadd((string) $payload['max_value'], '0', 2);
        }

        return $this->db->table('qc_parameters')
            ->where('id', $id)
            ->update($payload);
    }

    public function isReferencedInInspections(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        $woUsed = $this->db->table('wo_qc_inspection_details')
            ->where('qc_parameter_id', $id)
            ->countAllResults() > 0;

        if ($woUsed) {
            return true;
        }

        return $this->db->table('ir_parameter_results')
            ->where('qc_parameter_id', $id)
            ->countAllResults() > 0;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        $row['id']           = (int) $row['id'];
        $row['min_value']    = $row['min_value'] !== null && $row['min_value'] !== '' ? bcadd((string) $row['min_value'], '0', 2) : null;
        $row['max_value']    = $row['max_value'] !== null && $row['max_value'] !== '' ? bcadd((string) $row['max_value'], '0', 2) : null;
        $row['unit_label']   = isset($row['unit_label']) && trim((string) $row['unit_label']) !== '' ? trim((string) $row['unit_label']) : null;
        $row['description']  = isset($row['description']) && trim((string) $row['description']) !== '' ? trim((string) $row['description']) : null;
        $row['is_mandatory'] = $this->toBool($row['is_mandatory'] ?? true);
        $row['is_active']    = $this->toBool($row['is_active'] ?? true);

        return $row;
    }

    private function toBool(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
    }
}

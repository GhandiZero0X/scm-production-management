<?php

namespace App\Models;

use App\Exceptions\QcValidationException;
use CodeIgniter\Model;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

class WoQcInspectionModel extends Model
{
    protected $table            = 'wo_qc_inspections';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'inspection_number',
        'pro_id',
        'work_order_id',
        'wo_type',
        'check_sequence',
        'result_status',
        'notes',
        'inspector_id',
        'inspected_at',
        'created_at',
        'updated_at',
    ];

    protected $useTimestamps = false;

    /**
     * Ambil daftar riwayat inspeksi QCI untuk lini WO L1, L2, dan L3.
     *
     * @param array{wo_type?: string, result_status?: string, search?: string} $filters
     *
     * @return list<array<string, mixed>>
     */
    public function getHistoryList(array $filters = []): array
    {
        $builder = $this->db->table('wo_qc_inspections qci')
            ->select([
                'qci.id',
                'qci.inspection_number',
                'qci.pro_id',
                'qci.work_order_id',
                'qci.wo_type',
                'qci.check_sequence',
                'qci.result_status',
                'qci.notes',
                'qci.inspector_id',
                'qci.inspected_at',
                'wo.wo_number',
                'wo.level_name',
                'pro.pro_number',
                'fg.code AS fg_code',
                'fg.name AS fg_name',
                'u.full_name AS inspector_name',
            ])
            ->join('work_orders wo', 'wo.id = qci.work_order_id')
            ->join('production_orders pro', 'pro.id = qci.pro_id')
            ->join('items fg', 'fg.id = pro.item_fg_id')
            ->join('users u', 'u.id = qci.inspector_id')
            ->whereIn('qci.wo_type', WorkOrderModel::LINE_WO_TYPES);

        $woType = strtoupper(trim((string) ($filters['wo_type'] ?? '')));
        if (in_array($woType, WorkOrderModel::LINE_WO_TYPES, true)) {
            $builder->where('qci.wo_type', $woType);
        }

        $resultStatus = strtoupper(trim((string) ($filters['result_status'] ?? '')));
        if (in_array($resultStatus, ['LULUS', 'TIDAK_LULUS'], true)) {
            $builder->where('qci.result_status', $resultStatus);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $builder->groupStart()
                ->like('qci.inspection_number', $search, 'both', null, true)
                ->orLike('wo.wo_number', $search, 'both', null, true)
                ->orLike('pro.pro_number', $search, 'both', null, true)
                ->orLike('fg.name', $search, 'both', null, true)
                ->orLike('u.full_name', $search, 'both', null, true)
                ->groupEnd();
        }

        $rows = $builder
            ->orderBy('qci.inspected_at', 'DESC')
            ->orderBy('qci.id', 'DESC')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return [];
        }

        $inspectionIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $detailModel   = new WoQcInspectionDetailModel();
        $detailsMap    = $detailModel->getDetailsByInspectionIds($inspectionIds);

        $result = [];
        foreach ($rows as $row) {
            $id      = (int) $row['id'];
            $details = $detailsMap[$id] ?? [];

            $result[] = [
                'id'                => $id,
                'inspection_number' => (string) $row['inspection_number'],
                'pro_id'            => (int) $row['pro_id'],
                'work_order_id'     => (int) $row['work_order_id'],
                'wo_number'         => (string) $row['wo_number'],
                'wo_type'           => (string) $row['wo_type'],
                'level_name'        => (string) $row['level_name'],
                'pro_number'        => (string) $row['pro_number'],
                'fg_code'           => (string) $row['fg_code'],
                'fg_name'           => (string) $row['fg_name'],
                'check_sequence'    => (int) $row['check_sequence'],
                'result_status'     => (string) $row['result_status'],
                'notes'             => (string) ($row['notes'] ?? ''),
                'inspector_name'    => (string) $row['inspector_name'],
                'inspected_at'      => (string) $row['inspected_at'],
                'inspected_at_fmt'  => $this->formatIndoTimestamp((string) $row['inspected_at']),
                'details'           => $details,
                'param_summary'     => $this->buildParameterSummary($details),
            ];
        }

        return $result;
    }

    /**
     * Pratinjau nomor QCI berikutnya tanpa memutasi document_sequences.
     */
    public function previewNextQciNumber(?string $periodYm = null): string
    {
        $ym = $periodYm ?? $this->nowJakarta()->format('Ym');

        $seqRow = $this->db->table('document_sequences')
            ->select('last_number')
            ->where('doc_type', 'QCI')
            ->where('period_ym', $ym)
            ->get()
            ->getRowArray();

        $nextNumber = ((int) ($seqRow['last_number'] ?? 0)) + 1;

        return sprintf('QCI-%s-%04d', $ym, $nextNumber);
    }

    /**
     * Simpan hasil inspeksi QC lini WO secara atomik dalam satu transaksi database.
     *
     * @param array<string, mixed>                                          $payload
     * @param array{id: int, username: string, full_name: string, role_code: string} $actor
     * @param array{ip_address: string, user_agent: string}                 $requestMeta
     *
     * @return array<string, mixed>
     */
    public function createInspectionTransaction(array $payload, array $actor, array $requestMeta): array
    {
        $workOrderId = (int) ($payload['work_order_id'] ?? 0);
        if ($workOrderId <= 0) {
            throw new InvalidArgumentException('Work Order wajib dipilih.');
        }

        $paramInputs = $payload['parameters'] ?? null;
        if (! is_array($paramInputs) || $paramInputs === []) {
            throw new InvalidArgumentException('Data parameter pemeriksaan mutu wajib diisi.');
        }

        $notes = trim((string) ($payload['notes'] ?? ''));

        $paramModel = new QcParameterModel();
        $nowWib     = $this->nowJakarta();
        $nowSql     = $nowWib->format('Y-m-d H:i:sP');
        $periodYm   = $nowWib->format('Ym');

        $this->db->transException(true)->transStart();

        // Kunci baris work_orders untuk mencegah double-posting urutan cek yang sama secara bersamaan
        $wo = $this->db->query(
            "SELECT wo.*, pro.pro_number
             FROM work_orders wo
             INNER JOIN production_orders pro ON pro.id = wo.pro_id
             WHERE wo.id = ? AND wo.wo_type IN ('L1', 'L2', 'L3')
             FOR UPDATE OF wo",
            [$workOrderId]
        )->getRowArray();

        if (! $wo) {
            throw new InvalidArgumentException('Work Order lini (L1/L2/L3) tidak ditemukan.');
        }

        $activeParams = $paramModel->getActiveByWoType((string) $wo['wo_type']);
        if ($activeParams === []) {
            throw new RuntimeException("Master parameter QC aktif untuk tahap WO_{$wo['wo_type']} belum tersedia.");
        }

        // Indeks input berdasarkan qc_parameter_id
        $inputByParamId = [];
        foreach ($paramInputs as $item) {
            if (! is_array($item)) {
                continue;
            }
            $pId = (int) ($item['qc_parameter_id'] ?? 0);
            if ($pId > 0) {
                $inputByParamId[$pId] = $item;
            }
        }

        $evaluatedDetails   = [];
        $mandatoryTotal     = 0;
        $mandatoryPassCount = 0;
        $validationErrors   = [];

        foreach ($activeParams as $param) {
            $paramId = (int) $param['id'];
            $input   = $inputByParamId[$paramId] ?? null;

            if ($input === null) {
                $validationErrors["param_{$paramId}"] = "Parameter {$param['name']} wajib diisi.";
                continue;
            }

            $eval = $paramModel->evaluateParameterValue($param, $input['value'] ?? null);
            if ($eval['error'] !== null) {
                $validationErrors["param_{$paramId}"] = $eval['error'];
                continue;
            }

            if ($param['is_mandatory']) {
                $mandatoryTotal++;
                if ($eval['passed']) {
                    $mandatoryPassCount++;
                }
            }

            $paramNote = trim((string) ($input['notes'] ?? ''));

            $evaluatedDetails[] = [
                'qc_parameter_id' => $paramId,
                'measured_value'  => $eval['measured_value'],
                'result_label'    => $eval['result_label'],
                'is_passed'       => (bool) $eval['passed'],
                'notes'           => $paramNote !== '' ? $paramNote : null,
                'param_code'      => $param['code'],
                'param_name'      => $param['name'],
            ];
        }

        if ($validationErrors !== []) {
            throw new QcValidationException('Validasi parameter QC gagal.', $validationErrors);
        }

        $allMandatoryPassed = ($mandatoryTotal > 0 && $mandatoryPassCount === $mandatoryTotal)
            || ($mandatoryTotal === 0 && ! in_array(false, array_column($evaluatedDetails, 'is_passed'), true));

        $resultStatus = $allMandatoryPassed ? 'LULUS' : 'TIDAK_LULUS';

        if ($resultStatus === 'TIDAK_LULUS' && $notes === '') {
            throw new QcValidationException('Catatan temuan QC wajib diisi ketika status TIDAK LULUS.', [
                'notes' => 'Catatan temuan QC wajib diisi apabila status otomatis TIDAK LULUS.',
            ]);
        }

        // Hitung check_sequence berikutnya secara otoritatif di server
        $seqRow = $this->db->query(
            'SELECT COALESCE(MAX(check_sequence), 0) AS max_seq FROM wo_qc_inspections WHERE work_order_id = ?',
            [$workOrderId]
        )->getRowArray();
        $nextSequence = ((int) ($seqRow['max_seq'] ?? 0)) + 1;

        // Alokasikan nomor dokumen QCI-YYYYMM-XXXX secara atomik
        $inspectionNumber = $this->allocateNextQciNumber($periodYm);

        // 1. Insert header wo_qc_inspections
        $this->db->table('wo_qc_inspections')->insert([
            'inspection_number' => $inspectionNumber,
            'pro_id'            => (int) $wo['pro_id'],
            'work_order_id'     => $workOrderId,
            'wo_type'           => (string) $wo['wo_type'],
            'check_sequence'    => $nextSequence,
            'result_status'     => $resultStatus,
            'notes'             => $notes !== '' ? $notes : null,
            'inspector_id'      => $actor['id'],
            'inspected_at'      => $nowSql,
            'created_at'        => $nowSql,
            'updated_at'        => $nowSql,
        ]);
        $qciId = (int) $this->db->insertID();

        // 2. Insert rincian wo_qc_inspection_details
        $detailRows = [];
        $failedCodes = [];
        foreach ($evaluatedDetails as $det) {
            if (! $det['is_passed']) {
                $failedCodes[] = $det['param_code'];
            }
            $detailRows[] = [
                'wo_qc_inspection_id' => $qciId,
                'qc_parameter_id'     => $det['qc_parameter_id'],
                'measured_value'      => $det['measured_value'],
                'result_label'        => $det['result_label'],
                'is_passed'           => $det['is_passed'],
                'notes'               => $det['notes'],
            ];
        }
        $this->db->table('wo_qc_inspection_details')->insertBatch($detailRows);

        // 3. Perbarui work_orders.qc_status & work_orders.status (Rework jika TIDAK_LULUS)
        $oldWoStatus   = (string) $wo['status'];
        $oldWoQcStatus = (string) $wo['qc_status'];
        $newWoStatus   = $oldWoStatus;

        if ($resultStatus === 'TIDAK_LULUS') {
            $newWoStatus = 'Rework';
        } elseif ($oldWoStatus === 'Rework') {
            $newWoStatus = ((float) $wo['qty_output'] > 0) ? 'Completed' : 'In Progress';
        }

        $woUpdate = [
            'qc_status'  => $resultStatus,
            'status'     => $newWoStatus,
            'updated_at' => $nowSql,
        ];
        $this->db->table('work_orders')->where('id', $workOrderId)->update($woUpdate);

        // 4. Catat audit trail ke master_log_activities
        $this->db->table('master_log_activities')->insert([
            'event_category'  => 'TRANSACTION',
            'domain_code'     => 'D4',
            'action'          => $resultStatus === 'LULUS' ? 'QC_PASS' : 'QC_FAIL',
            'status'          => 'SUCCESS',
            'entity_type'     => 'wo_qc_inspections',
            'entity_id'       => $qciId,
            'entity_label'    => $inspectionNumber,
            'document_number' => $inspectionNumber,
            'parent_spbb_id'  => null,
            'old_values'      => json_encode([
                'wo_status'    => $oldWoStatus,
                'wo_qc_status' => $oldWoQcStatus,
            ]),
            'new_values'      => json_encode([
                'result_status'  => $resultStatus,
                'check_sequence' => $nextSequence,
                'wo_status'      => $newWoStatus,
                'wo_qc_status'   => $resultStatus,
            ]),
            'payload'         => json_encode([
                'wo_number'     => (string) $wo['wo_number'],
                'pro_number'    => (string) $wo['pro_number'],
                'wo_type'       => (string) $wo['wo_type'],
                'failed_params' => $failedCodes,
            ]),
            'source'          => 'app',
            'user_id'         => $actor['id'],
            'actor_username'  => $actor['username'],
            'role_code'       => $actor['role_code'],
            'ip_address'      => $requestMeta['ip_address'] ?? null,
            'user_agent'      => substr((string) ($requestMeta['user_agent'] ?? ''), 0, 255),
            'created_at'      => $nowSql,
        ]);

        $this->db->transComplete();

        return [
            'id'                => $qciId,
            'inspection_number' => $inspectionNumber,
            'work_order_id'     => $workOrderId,
            'wo_number'         => (string) $wo['wo_number'],
            'pro_number'        => (string) $wo['pro_number'],
            'wo_type'           => (string) $wo['wo_type'],
            'check_sequence'    => $nextSequence,
            'result_status'     => $resultStatus,
            'wo_status'         => $newWoStatus,
            'inspected_at'      => $nowSql,
            'inspected_at_fmt'  => $nowWib->format('d/m/Y H:i'),
        ];
    }

    /**
     * Alokasi nomor dokumen QCI-YYYYMM-XXXX secara atomik di PostgreSQL.
     */
    private function allocateNextQciNumber(string $periodYm): string
    {
        $row = $this->db->query(
            "INSERT INTO document_sequences (doc_type, period_ym, last_number, updated_at)
             VALUES ('QCI', ?, 1, NOW())
             ON CONFLICT (doc_type, period_ym)
             DO UPDATE SET
                last_number = document_sequences.last_number + 1,
                updated_at  = NOW()
             RETURNING last_number",
            [$periodYm]
        )->getRowArray();

        $nextNum = (int) ($row['last_number'] ?? 1);

        return sprintf('QCI-%s-%04d', $periodYm, $nextNum);
    }

    /**
     * @param list<array<string, mixed>> $details
     */
    private function buildParameterSummary(array $details): string
    {
        if ($details === []) {
            return '—';
        }

        $parts = [];
        foreach ($details as $det) {
            $shortName = $this->shortenParamName((string) $det['param_name']);
            if ($det['measured_value'] !== null) {
                $valFormatted = number_format((float) $det['measured_value'], 2, ',', '.');
                $unit         = trim((string) ($det['unit_label'] ?? ''));
                $parts[]      = $shortName . ': ' . $valFormatted . ($unit !== '' ? ' ' . $unit : '');
            } else {
                $parts[] = $shortName . ': ' . $det['result_label'];
            }
        }

        return implode(' • ', $parts);
    }

    private function shortenParamName(string $name): string
    {
        $cleaned = preg_replace('/\s*\([^)]*\)/', '', $name) ?? $name;
        $words   = preg_split('/\s+/', trim($cleaned)) ?: [$name];

        return implode(' ', array_slice($words, 0, 2));
    }

    private function formatIndoTimestamp(string $ts): string
    {
        try {
            $dt = new DateTimeImmutable($ts);

            return $dt->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i');
        } catch (\Throwable) {
            return $ts;
        }
    }

    private function nowJakarta(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    }
}

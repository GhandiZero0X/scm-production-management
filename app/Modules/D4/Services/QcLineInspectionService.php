<?php

declare(strict_types=1);

namespace App\Modules\D4\Services;

use App\Contracts\D3\WorkOrderQcGateServiceInterface;
use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Models\D4\QcParameterModel;
use App\Models\D4\WoQcInspectionDetailModel;
use App\Models\D4\WoQcInspectionModel;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D4\Exceptions\QcValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Core service Domain D4 untuk Inspeksi QC Lini Work Order L1, L2, L3.
 * Hasil inspeksi berlaku untuk seluruh batch. LULUS melanjutkan semua
 * hasil jadi, TIDAK_LULUS mengerjakan ulang semuanya. Tidak ada
 * pembagian qty bagus, reject, atau rework per inspeksi.
 * Akses lintas domain melalui kontrak Service (API-01, API-03, API-21, API-22).
 */
class QcLineInspectionService
{
    public const LINE_WO_TYPES = ['L1', 'L2', 'L3'];

    private BaseConnection $db;
    private WorkOrderQueryServiceInterface $workOrderQuery;
    private WorkOrderQcGateServiceInterface $workOrderQcGate;
    private DocumentSequenceServiceInterface $sequence;
    private AuditLogServiceInterface $auditLog;

    private QcParameterModel $qcParameterModel;
    private WoQcInspectionModel $inspectionModel;
    private WoQcInspectionDetailModel $detailModel;

    public function __construct(
        ?BaseConnection $db,
        WorkOrderQueryServiceInterface $workOrderQuery,
        WorkOrderQcGateServiceInterface $workOrderQcGate,
        DocumentSequenceServiceInterface $sequence,
        AuditLogServiceInterface $auditLog
    ) {
        $this->db               = $db ?? Database::connect();
        $this->workOrderQuery   = $workOrderQuery;
        $this->workOrderQcGate  = $workOrderQcGate;
        $this->sequence         = $sequence;
        $this->auditLog         = $auditLog;
        $this->qcParameterModel = new QcParameterModel($this->db);
        $this->inspectionModel  = new WoQcInspectionModel($this->db);
        $this->detailModel      = new WoQcInspectionDetailModel($this->db);
    }

    /**
     * Daftar Work Order lini (L1/L2/L3) berstatus PENDING (diambil melalui API-21).
     *
     * @return list<array<string, mixed>>
     */
    public function getPendingWorkOrders(): array
    {
        $wos = $this->workOrderQuery->listByFilter([
            'wo_types'  => self::LINE_WO_TYPES,
            'status'    => 'Completed',
            'qc_status' => 'PENDING',
            'inspection_ready' => true,
            'order'     => 'oldest',
            'limit'     => 500,
        ]);

        $seqMap = $this->getMaxSequenceByWo();
        $result = [];

        foreach ($wos as $wo) {
            if (! $this->isInspectable($wo)) {
                continue;
            }
            $woId = (int) $wo['id'];
            if (($seqMap[$woId] ?? 0) > 0) {
                continue;
            }
            $result[] = [
                'id'         => $woId,
                'pro_id'     => (int) $wo['pro_id'],
                'wo_number'  => (string) $wo['wo_number'],
                'wo_type'    => (string) $wo['wo_type'],
                'level_name' => (string) $wo['level_name'],
                'status'     => (string) $wo['status'],
                'qc_status'  => (string) $wo['qc_status'],
                'qty_target' => (float) $wo['qty_target'],
                'qty_output' => (float) $wo['qty_output'],
                'batch_number' => (string) ($wo['batch_number'] ?? ''),
                'display_status' => (string) ($wo['display_status'] ?? ''),
                'inspection_ready' => (bool) ($wo['inspection_ready'] ?? false),
                'pro_number' => (string) ($wo['pro_number'] ?? ''),
                'pro_type'   => (string) ($wo['pro_type'] ?? ''),
                'pro_status' => (string) ($wo['pro_status'] ?? ''),
                'fg_code'    => (string) ($wo['fg_code'] ?? ''),
                'fg_name'    => (string) ($wo['fg_name'] ?? ''),
                'next_seq'   => ($seqMap[$woId] ?? 0) + 1,
            ];
        }

        return $result;
    }

    /**
     * Antrean Work Order yang berstatus TIDAK_LULUS (diambil melalui API-21) & menunggu inspeksi ulang.
     *
     * @return list<array<string, mixed>>
     */
    public function getRecheckQueue(): array
    {
        // Recheck hanya WO yang sudah selesai perbaikan dan siap diperiksa
        // lagi (Completed + PENDING dengan riwayat inspeksi), bukan WO
        // Rework yang masih dikerjakan.
        $pending = $this->workOrderQuery->listByFilter([
            'wo_types'  => self::LINE_WO_TYPES,
            'status'    => 'Completed',
            'qc_status' => 'PENDING',
            'inspection_ready' => true,
            'order'     => 'oldest',
            'limit'     => 500,
        ]);

        $seqMap   = $this->getMaxSequenceByWo();
        $byWoId   = [];

        foreach ($pending as $wo) {
            $woId = (int) $wo['id'];
            if (($seqMap[$woId] ?? 0) > 0 && $this->isInspectable($wo)) {
                $byWoId[$woId] = $wo;
            }
        }

        $wos = array_values($byWoId);

        if ($wos === []) {
            return [];
        }

        $woIds      = array_map(static fn (array $w): int => (int) $w['id'], $wos);
        $lastQciMap = $this->getLatestInspectionHeaderByWoIds($woIds);

        $result = [];
        foreach ($wos as $wo) {
            $woId    = (int) $wo['id'];
            $lastQci = $lastQciMap[$woId] ?? null;
            $lastSeq = (int) ($lastQci['check_sequence'] ?? 0);

            $result[] = [
                'work_order_id'       => $woId,
                'wo_number'           => (string) $wo['wo_number'],
                'wo_type'             => (string) $wo['wo_type'],
                'level_name'          => (string) $wo['level_name'],
                'wo_status'           => (string) $wo['status'],
                'qc_status'           => (string) $wo['qc_status'],
                'pro_id'              => (int) $wo['pro_id'],
                'pro_number'          => (string) ($wo['pro_number'] ?? ''),
                'fg_code'             => (string) ($wo['fg_code'] ?? ''),
                'fg_name'             => (string) ($wo['fg_name'] ?? ''),
                'last_qci_number'     => (string) ($lastQci['inspection_number'] ?? '-'),
                'last_check_sequence' => $lastSeq > 0 ? $lastSeq : 1,
                'next_check_sequence' => $lastSeq + 1,
                'last_notes'          => (string) ($lastQci['notes'] ?? 'Parameter wajib tidak memenuhi standar.'),
                'last_inspected_at'   => $lastQci['inspected_at'] ?? null,
            ];
        }

        return $result;
    }

    /**
     * Detail 1 Work Order lini untuk halaman form inspeksi (API-21 + riwayat D4).
     *
     * @return array<string, mixed>|null
     */
    public function getWorkOrderForInspection(int $workOrderId): ?array
    {
        try {
            $wo = $this->workOrderQuery->getById($workOrderId);
        } catch (DomainValidationException) {
            return null;
        }

        if (! in_array((string) ($wo['wo_type'] ?? ''), self::LINE_WO_TYPES, true)) {
            return null;
        }

        $proId       = (int) $wo['pro_id'];
        $seqMap      = $this->getMaxSequenceByWo([$workOrderId]);
        $lastDetails = $this->getLastInspectionDetailsByWo($workOrderId);
        $qcItems     = $this->qcConsumablesForWorkOrder($workOrderId);

        return [
            'id'             => $workOrderId,
            'pro_id'         => $proId,
            'wo_number'      => (string) $wo['wo_number'],
            'wo_type'        => (string) $wo['wo_type'],
            'level_name'     => (string) $wo['level_name'],
            'status'         => (string) $wo['status'],
            'qc_status'      => (string) $wo['qc_status'],
            'qty_target'     => (float) $wo['qty_target'],
            'qty_output'     => (float) $wo['qty_output'],
            'batch_number'   => (string) ($wo['batch_number'] ?? ''),
            'display_status' => (string) ($wo['display_status'] ?? ''),
            'inspection_ready' => $this->isInspectable($wo),
            'l3_status'      => (string) ($wo['l3_status'] ?? ''),
            'l3_qc_status'   => (string) ($wo['l3_qc_status'] ?? ''),
            'l3_qty_output'  => (string) ($wo['l3_qty_output'] ?? '0.0000'),
            'net_weight_grams' => (string) ($wo['net_weight_grams'] ?? '100.00'),
            'pro_number'     => (string) ($wo['pro_number'] ?? ''),
            'pro_type'       => (string) ($wo['pro_type'] ?? ''),
            'pro_status'     => (string) ($wo['pro_status'] ?? ''),
            'fg_code'        => (string) ($wo['fg_code'] ?? ''),
            'fg_name'        => (string) ($wo['fg_name'] ?? ''),
            'next_seq'       => ($seqMap[$workOrderId] ?? 0) + 1,
            'last_details'   => $lastDetails,
            'qc_items'       => $qcItems,
            'qc_consumables' => $qcItems,
        ];
    }

    /**
     * Daftar & Riwayat QCI lini L1-L3 (menggabungkan tabel D4 + metadata WO/PRO dari API-21).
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
                'qci.sample_weight_min_g', 'qci.sample_weight_avg_g',
                'qci.notes',
                'qci.inspector_id',
                'qci.inspected_at',
                'u.full_name AS inspector_name',
            ])
            ->join('users u', 'u.id = qci.inspector_id')
            ->whereIn('qci.wo_type', self::LINE_WO_TYPES);

        $woType = strtoupper(trim((string) ($filters['wo_type'] ?? '')));
        if (in_array($woType, self::LINE_WO_TYPES, true)) {
            $builder->where('qci.wo_type', $woType);
        }

        $resultStatus = strtoupper(trim((string) ($filters['result_status'] ?? '')));
        if (in_array($resultStatus, ['LULUS', 'TIDAK_LULUS'], true)) {
            $builder->where('qci.result_status', $resultStatus);
        }

        $rows = $builder
            ->orderBy('qci.inspected_at', 'DESC')
            ->orderBy('qci.id', 'DESC')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return [];
        }

        // Ambil metadata WO & PRO melalui API-21
        $wos   = $this->workOrderQuery->listByFilter(['wo_types' => self::LINE_WO_TYPES, 'limit' => 500]);
        $woMap = [];
        foreach ($wos as $w) {
            $woMap[(int) $w['id']] = $w;
        }

        $inspectionIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $detailsMap    = $this->detailModel->getDetailsByInspectionIds($inspectionIds);
        $usageMap      = $this->qcUsageByInspectionIds($inspectionIds);
        $search        = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        $result = [];
        foreach ($rows as $row) {
            $id      = (int) $row['id'];
            $woId    = (int) $row['work_order_id'];
            $woMeta  = $woMap[$woId] ?? [];
            $details = $detailsMap[$id] ?? [];

            $item = [
                'id'                => $id,
                'inspection_number' => (string) $row['inspection_number'],
                'pro_id'            => (int) $row['pro_id'],
                'work_order_id'     => $woId,
                'wo_number'         => (string) ($woMeta['wo_number'] ?? ('WO #' . $woId)),
                'wo_type'           => (string) $row['wo_type'],
                'level_name'        => (string) ($woMeta['level_name'] ?? $row['wo_type']),
                'pro_number'        => (string) ($woMeta['pro_number'] ?? ('PRO #' . $row['pro_id'])),
                'fg_code'           => (string) ($woMeta['fg_code'] ?? ''),
                'fg_name'           => (string) ($woMeta['fg_name'] ?? ''),
                'check_sequence'    => (int) $row['check_sequence'],
                'result_status'     => (string) $row['result_status'],
                'qty_output'        => (string) ($woMeta['qty_output'] ?? '0.0000'),
                'sample_weight_min_g' => $row['sample_weight_min_g'] ?? null,
                'sample_weight_avg_g' => $row['sample_weight_avg_g'] ?? null,
                'batch_number'      => (string) ($woMeta['batch_number'] ?? ''),
                'notes'             => (string) ($row['notes'] ?? ''),
                'inspector_id'      => (int) ($row['inspector_id'] ?? 0),
                'inspector_name'    => (string) $row['inspector_name'],
                'inspected_at'      => (string) $row['inspected_at'],
                'inspected_at_fmt'  => $this->formatIndoTimestamp((string) $row['inspected_at']),
                'details'           => $details,
                'qc_consumables'    => $usageMap[$id] ?? [],
                'param_summary'     => $this->buildParameterSummary($details),
            ];

            if ($search !== '') {
                $hay = mb_strtolower(
                    $item['inspection_number'] . ' ' .
                    $item['wo_number'] . ' ' .
                    $item['pro_number'] . ' ' .
                    $item['fg_name'] . ' ' .
                    $item['inspector_name']
                );
                if (! str_contains($hay, $search)) {
                    continue;
                }
            }

            $result[] = $item;
        }

        return $result;
    }

    /**
     * Hitung jumlah WO lini (PENDING + TIDAK_LULUS) melalui API-21 untuk badge sidebar.
     */
    public function countPendingBadge(): int
    {
        $row = $this->db->query(
            "SELECT COUNT(*) AS total FROM work_orders WHERE wo_type IN ('L1', 'L2', 'L3') AND status = 'Completed' AND qc_status = 'PENDING'"
        )->getRowArray();

        return (int) ($row['total'] ?? 0);
    }

    public function previewNextQciNumber(): string
    {
        return $this->inspectionModel->previewNextQciNumber();
    }

    /**
     * Posting hasil inspeksi QC lini WO dalam 1 transaksi atomik:
     * - Validasi WO via API-21
     * - Alokasi nomor QCI via API-03
     * - Simpan wo_qc_inspections & wo_qc_inspection_details (D4)
     * - Update gate status WO & tulis audit log via API-22 (yang memanggil API-01)
     *
     * @param array<string, mixed>                                                  $payload
     * @param array{id: int, username: string, full_name: string, role_code: string} $actor
     * @param array{ip_address: string, user_agent: string}                          $requestMeta
     *
     * @return array<string, mixed>
     */
    public function postInspection(array $payload, array $actor, array $requestMeta): array
    {
        $this->requireQcInspector($actor);
        $workOrderId = (int) ($payload['work_order_id'] ?? 0);
        if ($workOrderId <= 0) {
            throw new InvalidArgumentException('Work Order wajib dipilih.');
        }

        $paramInputs = $payload['parameters'] ?? null;
        if (! is_array($paramInputs) || $paramInputs === []) {
            throw new InvalidArgumentException('Data parameter pemeriksaan mutu wajib diisi.');
        }

        $notes = trim((string) ($payload['notes'] ?? ''));

        try {
            $wo = $this->workOrderQuery->getById($workOrderId);
        } catch (DomainValidationException) {
            throw new InvalidArgumentException('Work Order lini (L1/L2/L3) tidak ditemukan.');
        }

        if (! in_array((string) ($wo['wo_type'] ?? ''), self::LINE_WO_TYPES, true)) {
            throw new InvalidArgumentException('Work Order bukan merupakan lini L1/L2/L3.');
        }

        if (! $this->isInspectable($wo)) {
            throw new QcValidationException(
                'Inspeksi QC hanya dapat dilakukan setelah Work Order Completed dan menunggu QC, atau sesudah perbaikan Rework selesai.',
                ['work_order_id' => 'Status WO ' . ($wo['status'] ?? '-') . ' / QC ' . ($wo['qc_status'] ?? '-') . ' belum siap diinspeksi.']
            );
        }

        if ((string) $wo['qc_status'] === 'LULUS') {
            throw new QcValidationException(
                "Work Order {$wo['wo_number']} sudah berstatus LULUS dan bersifat final (tidak dapat diubah lagi).",
                ['work_order_id' => 'Work Order sudah LULUS QC.']
            );
        }

        $activeParams = $this->qcParameterModel->getActiveByWoType((string) $wo['wo_type']);
        if ($activeParams === []) {
            throw new RuntimeException("Master parameter QC aktif untuk tahap WO_{$wo['wo_type']} belum tersedia.");
        }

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

            $eval = $this->qcParameterModel->evaluateParameterValue($param, $input['value'] ?? null);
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
            ];
        }

        if ($validationErrors !== []) {
            throw new QcValidationException('Validasi parameter QC gagal.', $validationErrors);
        }

        $allMandatoryPassed = ($mandatoryTotal > 0 && $mandatoryPassCount === $mandatoryTotal)
            || ($mandatoryTotal === 0 && ! in_array(false, array_column($evaluatedDetails, 'is_passed'), true));

        $parameterStatus = $allMandatoryPassed ? 'LULUS' : 'TIDAK_LULUS';
        $finishedQty = bcadd((string) ($wo['qty_output'] ?? '0'), '0', 4);
        if (bccomp($finishedQty, '0.0000', 4) <= 0) {
            throw new QcValidationException('Hasil jadi Work Order masih 0, inspeksi QC belum dapat diproses.', [
                'work_order_id' => 'Hasil jadi masih 0.',
            ]);
        }
        $parseQty = static function (mixed $value, string $label): string {
            if (! is_scalar($value) || ! preg_match('/^-?\d+(\.\d+)?$/', str_replace(',', '.', trim((string) $value)))) {
                throw new QcValidationException($label . ' harus berupa angka yang valid.', [$label => 'Angka tidak valid.']);
            }
            return bcadd(str_replace(',', '.', trim((string) $value)), '0', 4);
        };
        // Field disposition lama dari form/JS lama diabaikan. Keputusan QC
        // hanya lulus atau tidak lulus untuk seluruh hasil jadi.
        $sampleMin = null;
        $sampleAvg = null;
        if ((string) $wo['wo_type'] === 'L3') {
            $rawMin = $payload['sample_weight_min_g'] ?? null;
            $rawAvg = $payload['sample_weight_avg_g'] ?? null;
            $sampleErrors = [];
            if ($rawMin === null || trim((string) $rawMin) === '') {
                $sampleErrors['sample_weight_min_g'] = 'Berat sampel minimum wajib diisi untuk tahap L3.';
            }
            if ($rawAvg === null || trim((string) $rawAvg) === '') {
                $sampleErrors['sample_weight_avg_g'] = 'Berat sampel rata-rata wajib diisi untuk tahap L3.';
            }
            if ($sampleErrors !== []) {
                throw new QcValidationException('Berat sampel minimum dan rata-rata wajib diisi untuk inspeksi L3.', $sampleErrors);
            }
            $sampleMin = bcadd($parseQty($rawMin, 'sample_weight_min_g'), '0', 2);
            $sampleAvg = bcadd($parseQty($rawAvg, 'sample_weight_avg_g'), '0', 2);
            foreach (['sample_weight_min_g' => $sampleMin, 'sample_weight_avg_g' => $sampleAvg] as $field => $value) {
                if (bccomp($value, '0.00', 2) <= 0) {
                    throw new QcValidationException($field . ' harus lebih dari 0.', [$field => 'Harus lebih dari 0.']);
                }
            }
            if (bccomp($sampleAvg, $sampleMin, 2) < 0) {
                throw new QcValidationException('Berat sampel rata rata tidak boleh lebih kecil dari minimum.', [
                    'sample_weight_avg_g' => 'Rata rata lebih kecil dari minimum.',
                ]);
            }
        }
        $resultStatus = $parameterStatus;
        if ((string) $wo['wo_type'] === 'L3' && $sampleMin !== null) {
            $netWeight = bcadd((string) ($wo['net_weight_grams'] ?? '100'), '0', 2);
            if (bccomp($netWeight, '0.00', 2) <= 0) {
                $netWeight = '100.00';
            }
            if (bccomp($sampleMin, $netWeight, 2) < 0) {
                $resultStatus = 'TIDAK_LULUS';
                if ($notes === '') {
                    $notes = 'Berat sampel minimum ' . $sampleMin . 'g di bawah standar ' . $netWeight . 'g.';
                }
            }
        }

        if ($resultStatus === 'TIDAK_LULUS' && $notes === '') {
            throw new QcValidationException('Catatan temuan QC wajib diisi ketika status TIDAK LULUS.', [
                'notes' => 'Catatan temuan QC wajib diisi apabila status otomatis TIDAK LULUS.',
            ]);
        }

        $nowWib = $this->nowJakarta();
        $nowSql = $nowWib->format('Y-m-d H:i:sP');

        $this->db->transBegin();

        try {
            $lockedWo = $this->db->query(
                'SELECT id, pro_id, wo_type, status, qc_status FROM work_orders WHERE id = ? FOR UPDATE',
                [$workOrderId]
            )->getRowArray();
            if ($lockedWo === null || ! $this->isInspectable($lockedWo)) {
                throw new QcValidationException(
                    'Status Work Order berubah dan belum siap diinspeksi QC.',
                    ['work_order_id' => 'Muat ulang antrean QC lalu coba lagi.']
                );
            }
            $seqRow = $this->db->query(
                'SELECT COALESCE(MAX(check_sequence), 0) AS max_seq FROM wo_qc_inspections WHERE work_order_id = ?',
                [$workOrderId]
            )->getRowArray();
            $nextSequence = ((int) ($seqRow['max_seq'] ?? 0)) + 1;

            // Alokasi nomor dokumen QCI-YYYYMM-XXXX melalui API-03
            $docSeq           = $this->sequence->generateNext('QCI', $nowWib->format('Ym'));
            $inspectionNumber = $docSeq['document_number'];

            // Simpan header & detail ke tabel milik D4
            $this->db->table('wo_qc_inspections')->insert([
                'inspection_number' => $inspectionNumber,
                'pro_id'            => (int) $wo['pro_id'],
                'work_order_id'     => $workOrderId,
                'wo_type'           => (string) $wo['wo_type'],
                'check_sequence'    => $nextSequence,
                'result_status'     => $resultStatus,
                'sample_weight_min_g' => $sampleMin,
                'sample_weight_avg_g' => $sampleAvg,
                'notes'             => $notes !== '' ? $notes : null,
                'inspector_id'      => $actor['id'],
                'inspected_at'      => $nowSql,
                'created_at'        => $nowSql,
                'updated_at'        => $nowSql,
            ]);
            $qciId = (int) $this->db->insertID();

            $detailRows  = [];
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

            // Perbarui gate status pada D3 melalui API-22 (otomatis mencatat audit log via API-01).
            // Kuantitas terpakai nyata Perlengkapan QC diteruskan apa adanya dari
            // QC Inspector, D3 yang memvalidasi alokasi, mengurangi stok
            // WH-PROD, dan mencatat usage per inspeksi.
            $gateResult = $this->workOrderQcGate->updateQcStatus($workOrderId, [
                'wo_qc_inspection_id' => $qciId,
                'inspection_number'   => $inspectionNumber,
                'wo_type'             => (string) $wo['wo_type'],
                'check_sequence'      => $nextSequence,
                'qc_status'           => $resultStatus,
                'inspector_id'        => $actor['id'],
                'actor_username'      => $actor['username'],
                'role_code'           => $actor['role_code'],
                'inspected_at'        => $nowSql,
                'notes'               => $notes,
                'sample_weight_min_g' => $sampleMin,
                'sample_weight_avg_g' => $sampleAvg,
                'failed_params'       => $failedCodes,
                'qc_consumables'      => $payload['qc_consumables'] ?? $payload['qc_items'] ?? null,
                'ip_address'          => $requestMeta['ip_address'] ?? null,
                'user_agent'          => substr((string) ($requestMeta['user_agent'] ?? ''), 0, 255),
            ], isset($requestMeta['idempotency_key']) && trim((string) $requestMeta['idempotency_key']) !== ''
                ? (string) $requestMeta['idempotency_key']
                : null);

            $this->db->transCommit();

            return [
                'id'                => $qciId,
                'inspection_number' => $inspectionNumber,
                'work_order_id'     => $workOrderId,
                'wo_number'         => (string) $wo['wo_number'],
                'pro_number'        => (string) ($wo['pro_number'] ?? ''),
                'wo_type'           => (string) $wo['wo_type'],
                'check_sequence'    => $nextSequence,
                'result_status'     => $resultStatus,
                'batch_number'      => (string) ($gateResult['batch_number'] ?? $wo['batch_number'] ?? ''),
                'qty_output'        => (string) ($gateResult['qty_output'] ?? $finishedQty),
                'sample_weight_min_g' => $sampleMin,
                'sample_weight_avg_g' => $sampleAvg,
                'wo_status'         => (string) ($gateResult['wo_status'] ?? $wo['status']),
                'qc_consumables'    => $gateResult['qc_consumables'] ?? [],
                'inspected_at'      => $nowSql,
                'inspected_at_fmt'  => $nowWib->format('d/m/Y H:i'),
            ];
        } catch (Throwable $e) {
            if ($this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            throw $e;
        }
    }

    /**
     * Perlengkapan QC snapshot WO untuk form inspeksi. Hanya qty
     * operasional, tanpa harga atau HPP.
     *
     * @return list<array<string, mixed>>
     */
    private function qcConsumablesForWorkOrder(int $workOrderId): array
    {
        try {
            $rows = $this->db->query(
                <<<'SQL'
                SELECT wbs.id AS snapshot_id, wbs.item_id, i.code AS item_code, i.name AS item_name,
                       u.code AS unit_code, wbs.usage_basis_snapshot,
                       wbs.qty_recipe AS qty_standard, wbs.qty_reserve, wbs.qty_reserve_used,
                       wbs.qty_required, wbs.qty_additional, wbs.qty_consumed, wbs.qty_leftover
                FROM wo_bom_snapshots wbs
                INNER JOIN items i ON i.id = wbs.item_id
                INNER JOIN units u ON u.id = i.unit_id
                WHERE wbs.work_order_id = ? AND wbs.item_type_snapshot = 'QC_CONSUMABLE'
                ORDER BY i.code ASC, wbs.id ASC
                SQL,
                [$workOrderId]
            )->getResultArray();
        } catch (Throwable) {
            return [];
        }

        $decimal = static fn (mixed $value): string => bcadd(str_replace(',', '.', trim((string) ($value ?? '0'))), '0', 4);
        $items = [];
        foreach ($rows as $row) {
            $qtyStandard = $decimal($row['qty_standard'] ?? '0');
            $qtyReserve = $decimal($row['qty_reserve'] ?? '0');
            $qtyReserveUsed = $decimal($row['qty_reserve_used'] ?? '0');
            $qtyConsumed = $decimal($row['qty_consumed'] ?? '0');
            $allocation = bcadd($decimal($row['qty_required'] ?? '0'), $decimal($row['qty_additional'] ?? '0'), 4);
            $remaining = bcsub($allocation, $qtyConsumed, 4);
            if (bccomp($remaining, '0.0000', 4) < 0) {
                $remaining = '0.0000';
            }
            $reserveRemaining = bcsub($qtyReserve, $qtyReserveUsed, 4);
            if (bccomp($reserveRemaining, '0.0000', 4) < 0) {
                $reserveRemaining = '0.0000';
            }
            $basis = strtoupper(trim((string) ($row['usage_basis_snapshot'] ?? 'PER_INSPECTION')));
            $defaultUsed = $qtyStandard;
            if ($basis === 'PER_BATCH' && bccomp($qtyConsumed, '0.0000', 4) > 0) {
                $defaultUsed = '0.0000';
            }
            if (bccomp($defaultUsed, $remaining, 4) > 0) {
                $defaultUsed = $remaining;
            }
            $items[] = [
                'snapshot_id' => (int) $row['snapshot_id'],
                'wo_bom_snapshot_id' => (int) $row['snapshot_id'],
                'item_id' => (int) $row['item_id'],
                'item_code' => (string) $row['item_code'],
                'item_name' => (string) $row['item_name'],
                'unit_code' => (string) $row['unit_code'],
                'usage_basis' => $basis,
                'usage_basis_snapshot' => $basis,
                'usage_basis_label' => $basis === 'PER_BATCH' ? 'per batch' : 'per pemeriksaan',
                'qty_standard' => $qtyStandard,
                'qty_reserve' => $qtyReserve,
                'qty_reserve_remaining' => $reserveRemaining,
                'qty_consumed' => $qtyConsumed,
                'qty_leftover' => $remaining,
                'qty_allocation_remaining' => $remaining,
                'qty_used_default' => $defaultUsed,
            ];
        }

        return $items;
    }

    /**
     * @param list<int> $inspectionIds
     * @return array<int, list<array<string, mixed>>>
     */
    private function qcUsageByInspectionIds(array $inspectionIds): array
    {
        if ($inspectionIds === []) {
            return [];
        }
        try {
            $placeholders = implode(',', array_fill(0, count($inspectionIds), '?'));
            $rows = $this->db->query(
                "SELECT usage.wo_qc_inspection_id, usage.wo_bom_snapshot_id, usage.item_id,
                        i.code AS item_code, i.name AS item_name, u.code AS unit_code,
                        usage.batch_number, usage.usage_basis_snapshot,
                        usage.qty_standard, usage.qty_used, usage.created_at
                 FROM wo_qc_consumable_usages usage
                 INNER JOIN items i ON i.id = usage.item_id
                 INNER JOIN units u ON u.id = i.unit_id
                 WHERE usage.wo_qc_inspection_id IN ({$placeholders})
                 ORDER BY usage.id ASC",
                $inspectionIds
            )->getResultArray();
        } catch (Throwable) {
            return [];
        }

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['wo_qc_inspection_id']][] = [
                'wo_bom_snapshot_id' => (int) $row['wo_bom_snapshot_id'],
                'item_id' => (int) $row['item_id'],
                'item_code' => (string) $row['item_code'],
                'item_name' => (string) $row['item_name'],
                'unit_code' => (string) $row['unit_code'],
                'batch_number' => (string) $row['batch_number'],
                'usage_basis_snapshot' => (string) $row['usage_basis_snapshot'],
                'qty_standard' => bcadd((string) $row['qty_standard'], '0', 4),
                'qty_used' => bcadd((string) $row['qty_used'], '0', 4),
                'created_at' => (string) $row['created_at'],
            ];
        }

        return $map;
    }

    /** @param array<string, mixed> $actor */
    private function requireQcInspector(array $actor): void
    {
        $actorId = (int) ($actor['id'] ?? $actor['user_id'] ?? 0);
        if ($actorId <= 0 || (string) ($actor['role_code'] ?? '') !== 'qc_inspector') {
            throw QcValidationException::forbidden('Hanya QC Inspector yang dapat mengisi hasil inspeksi QC dan qty terpakai nyata Perlengkapan QC. Production dan PPIC tidak mengisi pemakaian ini, PPIC hanya menetapkan takaran standar Master BOM.');
        }
    }

    /**
     * Siap diinspeksi: WO L1-L3 Completed yang menunggu keputusan QC.
     * Sesudah TIDAK_LULUS, Production mengerjakan ulang lalu menyelesaikan
     * WO lagi sehingga qc_status kembali PENDING.
     *
     * @param array<string, mixed> $wo
     */
    private function isInspectable(array $wo): bool
    {
        return in_array((string) ($wo['wo_type'] ?? ''), self::LINE_WO_TYPES, true)
            && (string) ($wo['status'] ?? '') === 'Completed'
            && (string) ($wo['qc_status'] ?? '') === 'PENDING';
    }

    /**
     * Catat aktivitas ekspor melalui API-01 (AuditLogServiceInterface).
     *
     * @param array<string, string>                                                  $filters
     * @param array{id: int, username: string, full_name: string, role_code: string} $actor
     * @param array{ip_address: string, user_agent: string}                          $requestMeta
     */
    public function recordExportLog(string $format, array $filters, int $rowCount, array $actor, array $requestMeta): void
    {
        try {
            $this->auditLog->record([
                'event_category'  => 'EXPORT',
                'domain_code'     => 'D4',
                'action'          => 'EXPORT',
                'status'          => 'SUCCESS',
                'entity_type'     => 'wo_qc_inspections',
                'entity_id'       => null,
                'entity_label'    => 'Riwayat Inspeksi QC Lini WO (' . $format . ')',
                'document_number' => null,
                'payload'         => [
                    'format'    => $format,
                    'filters'   => $filters,
                    'row_count' => $rowCount,
                ],
                'source'          => 'app',
                'user_id'         => $actor['id'],
                'actor_username'  => $actor['username'],
                'role_code'       => $actor['role_code'],
                'ip_address'      => $requestMeta['ip_address'] ?? null,
                'user_agent'      => substr((string) ($requestMeta['user_agent'] ?? ''), 0, 255),
            ]);
        } catch (Throwable $e) {
            log_message('warning', '[QcLineInspectionService::recordExportLog] ' . $e->getMessage());
        }
    }

    /**
     * @param list<int>|null $woIds
     *
     * @return array<int, int>
     */
    private function getMaxSequenceByWo(?array $woIds = null): array
    {
        $builder = $this->db->table('wo_qc_inspections')
            ->select('work_order_id, MAX(check_sequence) AS max_seq')
            ->groupBy('work_order_id');

        if ($woIds !== null && $woIds !== []) {
            $builder->whereIn('work_order_id', $woIds);
        }

        $rows = $builder->get()->getResultArray();
        $map  = [];
        foreach ($rows as $row) {
            $map[(int) $row['work_order_id']] = (int) $row['max_seq'];
        }

        return $map;
    }

    /**
     * @param list<int> $woIds
     *
     * @return array<int, array<string, mixed>>
     */
    private function getLatestInspectionHeaderByWoIds(array $woIds): array
    {
        if ($woIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($woIds), '?'));
        $rows         = $this->db->query(
            "SELECT DISTINCT ON (work_order_id)
                id, work_order_id, inspection_number, check_sequence, notes, inspected_at
             FROM wo_qc_inspections
             WHERE work_order_id IN ({$placeholders})
             ORDER BY work_order_id, check_sequence DESC",
            $woIds
        )->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['work_order_id']] = $row;
        }

        return $map;
    }

    /**
     * @return array<int, array{measured_value: ?string, result_label: string, notes: string}>
     */
    private function getLastInspectionDetailsByWo(int $workOrderId): array
    {
        $lastQci = $this->db->table('wo_qc_inspections')
            ->select('id')
            ->where('work_order_id', $workOrderId)
            ->orderBy('check_sequence', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        if (! $lastQci) {
            return [];
        }

        $rows = $this->db->table('wo_qc_inspection_details')
            ->select('qc_parameter_id, measured_value, result_label, notes')
            ->where('wo_qc_inspection_id', (int) $lastQci['id'])
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['qc_parameter_id']] = [
                'measured_value' => $row['measured_value'] !== null ? (string) $row['measured_value'] : null,
                'result_label'   => (string) $row['result_label'],
                'notes'          => (string) ($row['notes'] ?? ''),
            ];
        }

        return $map;
    }

    /**
     * @param list<array<string, mixed>> $details
     */
    private function buildParameterSummary(array $details): string
    {
        if ($details === []) {
            return '-';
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
        return \App\Libraries\AppClock::formatDisplayWib($ts, 'd/m/Y H:i', $ts);
    }

    private function nowJakarta(): DateTimeImmutable
    {
        return \App\Libraries\AppClock::nowWib();
    }
}

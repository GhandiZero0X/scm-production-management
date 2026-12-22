<?php

declare(strict_types=1);

namespace App\Modules\D4\Services;

use App\Contracts\D3\WorkOrderQcGateServiceInterface;
use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\D4\WoQcRequirementServiceInterface;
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
 * Core service Domain D4 untuk Inspeksi QC Lini Work Order (L1, L2, L3).
 * Seluruh akses baca/tulis lintas domain (D3 & SYS) melalui kontrak Service (API-01, API-03, API-21, API-22, API-29).
 */
class QcLineInspectionService
{
    public const LINE_WO_TYPES = ['L1', 'L2', 'L3', 'QC'];

    private BaseConnection $db;
    private WorkOrderQueryServiceInterface $workOrderQuery;
    private WorkOrderQcGateServiceInterface $workOrderQcGate;
    private WoQcRequirementServiceInterface $woQcRequirement;
    private DocumentSequenceServiceInterface $sequence;
    private AuditLogServiceInterface $auditLog;

    private QcParameterModel $qcParameterModel;
    private WoQcInspectionModel $inspectionModel;
    private WoQcInspectionDetailModel $detailModel;

    /** @var array<int, bool> */
    private array $l3CompletedProCache = [];

    public function __construct(
        ?BaseConnection $db,
        WorkOrderQueryServiceInterface $workOrderQuery,
        WorkOrderQcGateServiceInterface $workOrderQcGate,
        WoQcRequirementServiceInterface $woQcRequirement,
        DocumentSequenceServiceInterface $sequence,
        AuditLogServiceInterface $auditLog
    ) {
        $this->db               = $db ?? Database::connect();
        $this->workOrderQuery   = $workOrderQuery;
        $this->workOrderQcGate  = $workOrderQcGate;
        $this->woQcRequirement  = $woQcRequirement;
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
            'qc_status' => 'PENDING',
            'limit'     => 200,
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
                'qty_good' => (string) ($wo['qty_good'] ?? '0.0000'),
                'qty_reject' => (string) ($wo['qty_reject'] ?? '0.0000'),
                'qty_rework' => (string) ($wo['qty_rework'] ?? '0.0000'),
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
        $failed = $this->workOrderQuery->listByFilter([
            'wo_types'  => self::LINE_WO_TYPES,
            'qc_status' => 'TIDAK_LULUS',
            'limit'     => 200,
        ]);
        $pending = $this->workOrderQuery->listByFilter([
            'wo_types'  => self::LINE_WO_TYPES,
            'qc_status' => 'PENDING',
            'limit'     => 200,
        ]);

        $seqMap   = $this->getMaxSequenceByWo();
        $byWoId   = [];

        foreach ($failed as $wo) {
            if ($this->isInspectable($wo)) {
                $byWoId[(int) $wo['id']] = $wo;
            }
        }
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
     * Detail 1 Work Order lini untuk halaman form inspeksi (API-21 + API-29 + riwayat D4).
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

        // Ambil kebutuhan consumable WO-QC milik PRO ini melalui API-21 + API-29
        $qcConsumables = [];
        $qcWos         = $this->workOrderQuery->listByFilter([
            'pro_id'  => $proId,
            'wo_type' => 'QC',
            'limit'   => 1,
        ]);
        if ($qcWos !== []) {
            $reqResp       = $this->woQcRequirement->getByWorkOrder((int) $qcWos[0]['id']);
            $qcConsumables = array_map(static fn (array $r): array => [
                'item_code' => (string) $r['item_code'],
                'item_name' => (string) $r['item_name'],
                'qty'       => (float) $r['qty_required'],
                'unit_code' => (string) $r['unit_code'],
            ], $reqResp['requirements'] ?? []);
        }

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
            'qty_good'       => (string) ($wo['qty_good'] ?? '0.0000'),
            'qty_reject'     => (string) ($wo['qty_reject'] ?? '0.0000'),
            'qty_rework'     => (string) ($wo['qty_rework'] ?? '0.0000'),
            'variance_reason' => (string) ($wo['variance_reason'] ?? ''),
            'batch_number'   => (string) ($wo['batch_number'] ?? ''),
            'display_status' => (string) ($wo['display_status'] ?? ''),
            'inspection_ready' => $this->isInspectable($wo),
            'l3_status'      => (string) ($wo['l3_status'] ?? ''),
            'l3_qc_status'   => (string) ($wo['l3_qc_status'] ?? ''),
            'l3_qty_good'    => (string) ($wo['l3_qty_good'] ?? '0.0000'),
            'net_weight_grams' => (string) ($wo['net_weight_grams'] ?? '100.00'),
            'pro_number'     => (string) ($wo['pro_number'] ?? ''),
            'pro_type'       => (string) ($wo['pro_type'] ?? ''),
            'pro_status'     => (string) ($wo['pro_status'] ?? ''),
            'fg_code'        => (string) ($wo['fg_code'] ?? ''),
            'fg_name'        => (string) ($wo['fg_name'] ?? ''),
            'next_seq'       => ($seqMap[$workOrderId] ?? 0) + 1,
            'qc_consumables' => $qcConsumables,
            'last_details'   => $lastDetails,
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
                'qci.qty_inspected', 'qci.qty_good', 'qci.qty_reject', 'qci.qty_rework',
                'qci.sample_weight_min_g', 'qci.sample_weight_avg_g', 'qci.variance_reason',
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
                'qty_inspected'     => (string) ($row['qty_inspected'] ?? '0.0000'),
                'qty_good'          => (string) ($row['qty_good'] ?? '0.0000'),
                'qty_reject'        => (string) ($row['qty_reject'] ?? '0.0000'),
                'qty_rework'        => (string) ($row['qty_rework'] ?? '0.0000'),
                'sample_weight_min_g' => $row['sample_weight_min_g'] ?? null,
                'sample_weight_avg_g' => $row['sample_weight_avg_g'] ?? null,
                'variance_reason'   => (string) ($row['variance_reason'] ?? ''),
                'batch_number'      => (string) ($woMeta['batch_number'] ?? ''),
                'notes'             => (string) ($row['notes'] ?? ''),
                'inspector_name'    => (string) $row['inspector_name'],
                'inspected_at'      => (string) $row['inspected_at'],
                'inspected_at_fmt'  => $this->formatIndoTimestamp((string) $row['inspected_at']),
                'details'           => $details,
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
        $pending = $this->workOrderQuery->listByFilter([
            'wo_types'  => self::LINE_WO_TYPES,
            'qc_status' => 'PENDING',
            'limit'     => 500,
        ]);
        $recheck = $this->workOrderQuery->listByFilter([
            'wo_types'  => self::LINE_WO_TYPES,
            'qc_status' => 'TIDAK_LULUS',
            'limit'     => 500,
        ]);

        $count = 0;
        foreach (array_merge($pending, $recheck) as $wo) {
            if ($this->isInspectable($wo)) {
                $count++;
            }
        }

        return $count;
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
            throw new InvalidArgumentException('Work Order bukan merupakan lini L1/L2/L3/WO-QC.');
        }

        if (! $this->isInspectable($wo)) {
            throw new QcValidationException(
                ((string) ($wo['wo_type'] ?? '') === 'QC'
                    ? 'WO-QC hanya dapat diinspeksi setelah WO L3 pada PRO ini selesai (Completed) dan dinyatakan LULUS QC.'
                    : 'Inspeksi QC hanya dapat dilakukan setelah Work Order Completed dan menunggu QC, atau sesudah perbaikan Rework selesai.'),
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
        $varianceReason = trim((string) ($payload['variance_reason'] ?? ''));
        $finishedQty = (string) $wo['wo_type'] === 'QC'
            ? bcadd((string) ($wo['l3_qty_good'] ?? $wo['qty_target'] ?? '0'), '0', 4)
            : bcadd((string) ($wo['qty_output'] ?? '0'), '0', 4);
        $remainingQty = bcsub(
            $finishedQty,
            bcadd(bcadd((string) ($wo['qty_good'] ?? '0'), '0', 4), bcadd((string) ($wo['qty_reject'] ?? '0'), '0', 4), 4),
            4
        );
        if (bccomp($remainingQty, '0.0000', 4) < 0) {
            $remainingQty = '0.0000';
        }
        $parseQty = static function (mixed $value, string $label): string {
            if (! is_scalar($value) || ! preg_match('/^-?\d+(\.\d+)?$/', str_replace(',', '.', trim((string) $value)))) {
                throw new QcValidationException($label . ' harus berupa angka yang valid.', [$label => 'Angka tidak valid.']);
            }
            return bcadd(str_replace(',', '.', trim((string) $value)), '0', 4);
        };
        $hasDisposition = array_key_exists('qty_good', $payload)
            || array_key_exists('qty_reject', $payload)
            || array_key_exists('qty_rework', $payload)
            || array_key_exists('qty_inspected', $payload);
        if ($hasDisposition) {
            $qtyGood = $parseQty($payload['qty_good'] ?? '0', 'qty_good');
            $qtyReject = $parseQty($payload['qty_reject'] ?? '0', 'qty_reject');
            $qtyRework = $parseQty($payload['qty_rework'] ?? '0', 'qty_rework');
            $qtyInspected = array_key_exists('qty_inspected', $payload)
                ? $parseQty($payload['qty_inspected'], 'qty_inspected')
                : bcadd(bcadd($qtyGood, $qtyReject, 4), $qtyRework, 4);
        } else {
            $qtyInspected = $remainingQty;
            $qtyGood = $parameterStatus === 'LULUS' ? $remainingQty : '0.0000';
            $qtyReject = '0.0000';
            $qtyRework = $parameterStatus === 'TIDAK_LULUS' ? $remainingQty : '0.0000';
        }
        foreach (['qty_inspected' => $qtyInspected, 'qty_good' => $qtyGood, 'qty_reject' => $qtyReject, 'qty_rework' => $qtyRework] as $field => $value) {
            if (bccomp($value, '0.0000', 4) < 0) {
                throw new QcValidationException($field . ' tidak boleh negatif.', [$field => 'Tidak boleh negatif.']);
            }
            if (in_array((string) $wo['wo_type'], ['L3', 'QC'], true) && preg_match('/\.[0-9]*[1-9]/', $value) === 1) {
                throw new QcValidationException($field . ' (PCS) harus bilangan bulat.', [$field => 'Harus bilangan bulat.']);
            }
        }
        if (bccomp(bcadd(bcadd($qtyGood, $qtyReject, 4), $qtyRework, 4), $qtyInspected, 4) !== 0) {
            throw new QcValidationException('Qty bagus ditambah reject ditambah rework harus sama dengan qty diperiksa.', [
                'qty_inspected' => 'Total disposition tidak sama dengan qty diperiksa.',
            ]);
        }
        if (bccomp($qtyInspected, $remainingQty, 4) !== 0) {
            throw new QcValidationException('Qty diperiksa harus sama dengan sisa hasil jadi yang belum ditetapkan QC (' . $remainingQty . ').', [
                'qty_inspected' => 'Qty diperiksa tidak sama dengan sisa hasil jadi.',
            ]);
        }
        if ($parameterStatus === 'TIDAK_LULUS' && bccomp($qtyGood, '0.0000', 4) > 0) {
            throw new QcValidationException('Parameter QC tidak lulus, qty bagus harus 0.', [
                'qty_good' => 'Qty bagus harus 0 bila parameter tidak lulus.',
            ]);
        }
        $sampleMin = null;
        $sampleAvg = null;
        if (in_array((string) $wo['wo_type'], ['L3', 'QC'], true)) {
            if (isset($payload['sample_weight_min_g']) && $payload['sample_weight_min_g'] !== '') {
                $sampleMin = bcadd($parseQty($payload['sample_weight_min_g'], 'sample_weight_min_g'), '0', 2);
            }
            if (isset($payload['sample_weight_avg_g']) && $payload['sample_weight_avg_g'] !== '') {
                $sampleAvg = bcadd($parseQty($payload['sample_weight_avg_g'], 'sample_weight_avg_g'), '0', 2);
            }
            $netWeight = bcadd((string) ($wo['net_weight_grams'] ?? '100'), '0', 2);
            if (bccomp($netWeight, '0.00', 2) <= 0) {
                $netWeight = '100.00';
            }
            if ($sampleMin !== null && bccomp($sampleMin, $netWeight, 2) < 0 && bccomp($qtyGood, '0.0000', 4) > 0) {
                throw new QcValidationException('Berat sampel minimum di bawah standar ' . $netWeight . 'g, qty bagus tidak boleh lulus.', [
                    'sample_weight_min_g' => 'Berat minimum di bawah standar.',
                ]);
            }
            if ($sampleMin !== null && $sampleAvg !== null && bccomp($sampleAvg, $sampleMin, 2) < 0) {
                throw new QcValidationException('Berat sampel rata rata tidak boleh lebih kecil dari minimum.', [
                    'sample_weight_avg_g' => 'Rata rata lebih kecil dari minimum.',
                ]);
            }
        }
        $aggregateGood = bcadd(bcadd((string) ($wo['qty_good'] ?? '0'), '0', 4), $qtyGood, 4);
        if (bccomp($aggregateGood, bcadd((string) ($wo['qty_target'] ?? '0'), '0', 4), 4) !== 0
            && $varianceReason === '' && trim((string) ($wo['variance_reason'] ?? '')) === '') {
            throw new QcValidationException('Alasan selisih qty bagus QC dari target wajib diisi.', [
                'variance_reason' => 'Alasan variansi wajib diisi.',
            ]);
        }
        $resultStatus = $parameterStatus === 'LULUS'
            && bccomp($qtyRework, '0.0000', 4) === 0
            && bccomp($aggregateGood, '0.0000', 4) > 0
            ? 'LULUS' : 'TIDAK_LULUS';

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
                'qty_inspected'     => $qtyInspected,
                'qty_good'          => $qtyGood,
                'qty_reject'        => $qtyReject,
                'qty_rework'        => $qtyRework,
                'sample_weight_min_g' => $sampleMin,
                'sample_weight_avg_g' => $sampleAvg,
                'variance_reason'   => $varianceReason !== '' ? $varianceReason : null,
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

            // Perbarui gate status pada D3 melalui API-22 (otomatis mencatat audit log via API-01)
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
                'qty_inspected'       => $qtyInspected,
                'qty_good'            => $qtyGood,
                'qty_reject'          => $qtyReject,
                'qty_rework'          => $qtyRework,
                'sample_weight_min_g' => $sampleMin,
                'sample_weight_avg_g' => $sampleAvg,
                'variance_reason'     => $varianceReason,
                'failed_params'       => $failedCodes,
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
                'qty_inspected'     => $qtyInspected,
                'qty_good'          => (string) ($gateResult['qty_good'] ?? $aggregateGood),
                'qty_reject'        => (string) ($gateResult['qty_reject'] ?? $qtyReject),
                'qty_rework'        => (string) ($gateResult['qty_rework'] ?? $qtyRework),
                'sample_weight_min_g' => $sampleMin,
                'sample_weight_avg_g' => $sampleAvg,
                'variance_reason'   => $varianceReason,
                'wo_status'         => (string) ($gateResult['wo_status'] ?? $wo['status']),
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
     * Simpan kebutuhan consumable WO-QC (UC-20). Hanya QC Inspector, hanya
     * saat WO-QC masih Draft; terkunci setelah Production merilisnya.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function saveWoQcRequirements(array $payload, array $actor): array
    {
        $this->requireQcInspector($actor);
        $workOrderId = (int) ($payload['work_order_id'] ?? 0);
        $items       = $payload['items'] ?? [];
        if ($workOrderId <= 0 || ! is_array($items) || $items === []) {
            throw new QcValidationException('work_order_id dan minimal 1 item kebutuhan WO-QC wajib diisi.', [
                'items' => 'Minimal satu item kebutuhan inspeksi wajib diinput pada WO-QC.',
            ], 'VAL-096');
        }

        $clean = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                throw new QcValidationException('Baris kebutuhan WO-QC tidak valid.');
            }
            $itemId = (int) ($item['item_id'] ?? 0);
            $qtyRaw = $item['qty_required'] ?? $item['qty'] ?? null;
            if ($itemId <= 0 || ! is_scalar($qtyRaw)
                || ! preg_match('/^\d+(\.\d+)?$/', str_replace(',', '.', trim((string) $qtyRaw)))) {
                throw new QcValidationException('Item dan qty kebutuhan WO-QC harus valid.', [
                    'items' => 'Kuantitas kebutuhan inspeksi harus berupa angka lebih besar dari 0.',
                ], 'VAL-097');
            }
            $qty = bcadd(str_replace(',', '.', trim((string) $qtyRaw)), '0', 4);
            if (bccomp($qty, '0.0000', 4) <= 0) {
                throw new QcValidationException('Qty kebutuhan WO-QC harus lebih dari 0.', [
                    'items' => 'Kuantitas kebutuhan inspeksi harus berupa angka lebih besar dari 0.',
                ], 'VAL-097');
            }
            $clean[$itemId] = bcadd($clean[$itemId] ?? '0.0000', $qty, 4);
        }

        $this->db->transBegin();
        try {
            $wo = $this->db->query(
                'SELECT id, pro_id, wo_number, wo_type, status FROM work_orders WHERE id = ? FOR UPDATE',
                [$workOrderId]
            )->getRowArray();
            if ($wo === null || (string) $wo['wo_type'] !== 'QC') {
                throw new QcValidationException('WO-QC tidak ditemukan.', ['work_order_id' => 'Work Order bukan WO-QC.'], 'VAL-004', 404);
            }
            if ((string) $wo['status'] !== 'Draft') {
                throw new QcValidationException('Kebutuhan inspeksi tidak dapat diubah karena WO-QC sudah dirilis.', [
                    'work_order_id' => 'Kebutuhan terkunci setelah WO-QC Released.',
                ], 'VAL-098');
            }

            foreach (array_keys($clean) as $itemId) {
                $itemRow = $this->db->query(
                    'SELECT id, code, item_type, is_active FROM items WHERE id = ? LIMIT 1',
                    [$itemId]
                )->getRowArray();
                $isActive = $itemRow !== null && in_array($itemRow['is_active'], [true, 1, '1', 't', 'true', 'TRUE'], true);
                if ($itemRow === null || ! $isActive || (string) $itemRow['item_type'] !== 'QC_CONSUMABLE') {
                    throw new QcValidationException('Item kebutuhan WO-QC harus consumable QC yang aktif.', [
                        'items' => 'Item #' . $itemId . ' bukan QC_CONSUMABLE aktif.',
                    ]);
                }
            }

            $oldRows = $this->db->query(
                'SELECT item_id, qty_required FROM wo_qc_requirements WHERE work_order_id = ? ORDER BY id ASC',
                [$workOrderId]
            )->getResultArray();
            $this->db->table('wo_qc_requirements')->where('work_order_id', $workOrderId)->delete();
            $now = $this->nowJakarta()->format('Y-m-d H:i:sP');
            foreach ($clean as $itemId => $qty) {
                $this->db->table('wo_qc_requirements')->insert([
                    'work_order_id' => $workOrderId,
                    'item_id'       => $itemId,
                    'qty_required'  => $qty,
                    'created_by'    => (int) ($actor['id'] ?? $actor['user_id'] ?? 0),
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
            }

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D4',
                'action'          => 'WO_QC_REQUIREMENTS_SAVED',
                'status'          => 'SUCCESS',
                'entity_type'     => 'wo_qc_requirements',
                'entity_id'       => $workOrderId,
                'entity_label'    => (string) $wo['wo_number'],
                'document_number' => (string) $wo['wo_number'],
                'old_values'      => ['items' => $oldRows],
                'new_values'      => ['items' => array_map(
                    static fn (int $itemId, string $qty): array => ['item_id' => $itemId, 'qty_required' => $qty],
                    array_keys($clean),
                    array_values($clean)
                )],
                'payload'         => ['source' => 'app'],
                'source'          => 'app',
                'user_id'         => (int) ($actor['id'] ?? $actor['user_id'] ?? 0),
                'actor_username'  => (string) ($actor['username'] ?? ''),
                'role_code'       => 'qc_inspector',
            ]);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Transaksi kebutuhan WO-QC gagal.');
            }
            $this->db->transCommit();
        } catch (Throwable $e) {
            if ($this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            throw $e;
        }

        return $this->woQcRequirement->getByWorkOrder($workOrderId);
    }

    /** @param array<string, mixed> $actor */
    private function requireQcInspector(array $actor): void
    {
        $actorId = (int) ($actor['id'] ?? $actor['user_id'] ?? 0);
        if ($actorId <= 0 || (string) ($actor['role_code'] ?? '') !== 'qc_inspector') {
            throw QcValidationException::forbidden('Hanya QC Inspector yang dapat mengisi dan menetapkan hasil inspeksi QC. Production dan PPIC hanya dapat melihat kebutuhan, status, dan hasil QC.');
        }
    }

    /**
     * Siap diinspeksi: L1-L3 Completed menunggu QC; WO-QC sesudah dirilis
     * Production atau Rework menunggu inspeksi ulang QC.
     *
     * @param array<string, mixed> $wo
     */
    private function isInspectable(array $wo): bool
    {
        $type     = (string) ($wo['wo_type'] ?? '');
        $status   = (string) ($wo['status'] ?? '');
        $qcStatus = (string) ($wo['qc_status'] ?? '');

        if ($qcStatus === 'LULUS') {
            return false;
        }
        if ($type === 'QC') {
            $isReadyStatus = in_array($status, ['Released', 'In Progress', 'Rework', 'Completed'], true)
                && in_array($qcStatus, ['PENDING', 'TIDAK_LULUS'], true);

            if (! $isReadyStatus) {
                return false;
            }

            return $this->isL3CompletedForPro((int) ($wo['pro_id'] ?? 0));
        }

        return in_array($type, ['L1', 'L2', 'L3'], true)
            && $status === 'Completed'
            && $qcStatus === 'PENDING';
    }

    /**
     * Memastikan WO L3 pada PRO yang sama sudah selesai (Completed) sebelum WO-QC muncul & dapat diinspeksi.
     */
    private function isL3CompletedForPro(int $proId): bool
    {
        if ($proId <= 0) {
            return false;
        }

        if (array_key_exists($proId, $this->l3CompletedProCache)) {
            return $this->l3CompletedProCache[$proId];
        }

        $l3Wos = $this->workOrderQuery->listByFilter([
            'pro_id'   => $proId,
            'wo_types' => ['L3'],
            'limit'    => 10,
        ]);

        $completed = false;
        foreach ($l3Wos as $l3) {
            if ((string) ($l3['status'] ?? '') === 'Completed' && (string) ($l3['qc_status'] ?? '') === 'LULUS') {
                $completed = true;
                break;
            }
        }

        $this->l3CompletedProCache[$proId] = $completed;

        return $completed;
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
        return \App\Libraries\AppClock::formatDisplayWib($ts, 'd/m/Y H:i', $ts);
    }

    private function nowJakarta(): DateTimeImmutable
    {
        return \App\Libraries\AppClock::nowWib();
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D4\Services;

use App\Contracts\D3\ProResultQueryServiceInterface;
use App\Contracts\D3\ProResultServiceInterface;
use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\D4\WoQcInspectionQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Models\D4\InspectionReportModel;
use App\Models\D4\IrHoldResolutionModel;
use App\Models\D4\IrParameterResultModel;
use App\Models\D4\QcParameterModel;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D4\Exceptions\QcValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Core service Domain D4 untuk Laporan Inspeksi (IR) & Penyelesaian Hold.
 * Seluruh akses lintas domain (D3 & SYS) melalui kontrak Service (API-01, API-03, API-26, API-27).
 */
class InspectionReportService
{
    private const SCALE = 4;

    private BaseConnection $db;
    private ProResultQueryServiceInterface $proResultQuery;
    private ProResultServiceInterface $proResultService;
    private WorkOrderQueryServiceInterface $workOrderQuery;
    private WoQcInspectionQueryServiceInterface $woQcInspectionQuery;
    private DocumentSequenceServiceInterface $sequence;
    private AuditLogServiceInterface $auditLog;

    private InspectionReportModel $irModel;
    private IrParameterResultModel $irParamModel;
    private IrHoldResolutionModel $irHoldModel;
    private QcParameterModel $qcParameterModel;

    public function __construct(
        ?BaseConnection $db = null,
        ?ProResultQueryServiceInterface $proResultQuery = null,
        ?ProResultServiceInterface $proResultService = null,
        ?DocumentSequenceServiceInterface $sequence = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?WorkOrderQueryServiceInterface $workOrderQuery = null,
        ?WoQcInspectionQueryServiceInterface $woQcInspectionQuery = null
    ) {
        $this->db                  = $db ?? Database::connect();
        $this->proResultQuery      = $proResultQuery ?? Services::proResultQuery();
        $this->proResultService    = $proResultService ?? Services::proResult();
        $this->sequence            = $sequence ?? Services::documentSequence();
        $this->auditLog            = $auditLog ?? Services::auditLog();
        $this->workOrderQuery      = $workOrderQuery ?? Services::workOrderQuery();
        $this->woQcInspectionQuery = $woQcInspectionQuery ?? Services::woQcInspectionQuery();

        $this->irModel          = new InspectionReportModel($this->db);
        $this->irParamModel     = new IrParameterResultModel($this->db);
        $this->irHoldModel      = new IrHoldResolutionModel($this->db);
        $this->qcParameterModel = new QcParameterModel($this->db);
    }

    /**
     * Ringkasan KPI Laporan Inspeksi (IR).
     *
     * @return array<string, mixed>
     */
    public function getDashboardKpis(): array
    {
        $nowMonth = \App\Libraries\AppClock::nowWib()->format('Y-m');

        $row = $this->db->query(
            "SELECT
                COUNT(*) AS total_all,
                SUM(CASE WHEN TO_CHAR(inspected_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM') = ? THEN 1 ELSE 0 END) AS total_month,
                SUM(CASE WHEN status = 'Posted' THEN 1 ELSE 0 END) AS posted_count,
                SUM(CASE WHEN status = 'Hold Pending' THEN 1 ELSE 0 END) AS hold_pending_count,
                SUM(CASE WHEN status = 'Closed' THEN 1 ELSE 0 END) AS closed_count,
                COALESCE(SUM(qty_accepted), 0) AS total_accepted,
                COALESCE(SUM(qty_hold_remaining), 0) AS total_hold_remaining,
                COALESCE(SUM(qty_rejected), 0) AS total_rejected
             FROM inspection_reports",
            [$nowMonth]
        )->getRowArray() ?? [];

        return [
            'total_all'            => (int) ($row['total_all'] ?? 0),
            'total_month'          => (int) ($row['total_month'] ?? 0),
            'posted_count'         => (int) ($row['posted_count'] ?? 0),
            'hold_pending_count'   => (int) ($row['hold_pending_count'] ?? 0),
            'closed_count'         => (int) ($row['closed_count'] ?? 0),
            'total_accepted'       => (float) ($row['total_accepted'] ?? 0),
            'total_hold_remaining' => (float) ($row['total_hold_remaining'] ?? 0),
            'total_rejected'       => (float) ($row['total_rejected'] ?? 0),
        ];
    }

    /**
     * Daftar PRO Result berstatus 'Pending QC' via API-26 beserta hasil inspeksi QC L3 terakhir.
     *
     * @return list<array<string, mixed>>
     */
    public function getPendingProResults(): array
    {
        $rows = $this->proResultQuery->listPendingQc([
            'status' => 'Pending QC',
            'limit'  => 100,
        ]);

        if ($rows === []) {
            return [];
        }

        // Ambil inspeksi QC L3 terakhir dan WO L3 melalui kontrak query.
        $qciByPro = [];
        try {
            foreach ($this->woQcInspectionQuery->listByWorkOrder(['wo_type' => 'L3', 'limit' => 200]) as $insp) {
                $pId = (int) ($insp['pro_id'] ?? 0);
                if ($pId > 0 && ! isset($qciByPro[$pId])) {
                    $qciByPro[$pId] = $insp;
                }
            }
        } catch (Throwable) {
            $qciByPro = [];
        }

        $l3ByPro = [];
        try {
            foreach ($this->workOrderQuery->listByFilter(['wo_type' => 'L3', 'limit' => 200]) as $wo) {
                $pId = (int) ($wo['pro_id'] ?? 0);
                if ($pId > 0) {
                    $l3ByPro[$pId] = $wo;
                }
            }
        } catch (Throwable) {
            $l3ByPro = [];
        }

        $result = [];
        foreach ($rows as $row) {
            $proId = (int) $row['pro_id'];
            $qci   = $qciByPro[$proId] ?? null;
            $l3Wo  = $l3ByPro[$proId] ?? null;

            $result[] = [
                'id'                         => (int) $row['id'],
                'pro_id'                     => $proId,
                'pro_number'                 => (string) ($row['pro_number'] ?? ''),
                'batch_number'               => (string) ($row['batch_number'] ?? ($l3Wo['batch_number'] ?? '')),
                'expired_date'               => isset($row['expired_date']) && trim((string) $row['expired_date']) !== '' ? substr(trim((string) $row['expired_date']), 0, 10) : null,
                'shelf_life_months_snapshot' => isset($row['shelf_life_months_snapshot']) ? (int) $row['shelf_life_months_snapshot'] : 6,
                'packaging_date'             => isset($row['packaging_date']) ? (string) $row['packaging_date'] : null,
                'item_id'                    => (int) ($row['item_id'] ?? $row['item_fg_id'] ?? 0),
                'item_code'                  => (string) ($row['item_code'] ?? ''),
                'item_name'                  => (string) ($row['item_name'] ?? ''),
                'qty_produced'               => (float) ($row['qty_produced'] ?? 0),
                'status'                     => (string) ($row['status'] ?? 'Pending QC'),
                'created_at'                 => (string) ($row['created_at'] ?? ''),
                'l3_wo_number'               => (string) ($qci['wo_number'] ?? ($l3Wo['wo_number'] ?? '')),
                'l3_inspection_number'       => (string) ($qci['inspection_number'] ?? ''),
                'l3_qc_result_status'        => (string) ($qci['result_status'] ?? ($l3Wo['qc_status'] ?? '')),
                'l3_inspected_at'            => (string) ($qci['inspected_at'] ?? ''),
                'l3_qc_notes'                => (string) ($qci['notes'] ?? ''),
                'l3_qc_details'              => is_array($qci['details'] ?? null) ? $qci['details'] : [],
                // Alias lama untuk JS publik antrean IR yang belum bisa diubah.
                'wo_qc_number'               => (string) ($qci['wo_number'] ?? ($l3Wo['wo_number'] ?? '')),
                'wo_qc_inspection_number'    => (string) ($qci['inspection_number'] ?? ''),
                'wo_qc_result_status'        => (string) ($qci['result_status'] ?? ($l3Wo['qc_status'] ?? '')),
            ];
        }

        return $result;
    }

    /**
     * Parameter QC aktif untuk tahap FINAL_IR (digunakan pada Input IR).
     *
     * @return list<array<string, mixed>>
     */
    public function getFinalIrParameters(): array
    {
        return $this->qcParameterModel->getActiveFinalIr();
    }

    /**
     * Parameter QC aktif untuk verifikasi ulang Hold (FINAL_IR).
     *
     * @return list<array<string, mixed>>
     */
    public function getHoldCheckParameters(): array
    {
        return $this->getFinalIrParameters();
    }

    /**
     * Daftar IR yang berstatus 'Hold Pending' dan masih memiliki qty_hold_remaining > 0.
     *
     * @return list<array<string, mixed>>
     */
    public function getHoldPendingIrs(): array
    {
        return $this->getIrList([
            'status'          => 'Hold Pending',
            'only_with_hold'  => true,
            'limit'           => 100,
        ]);
    }

    /**
     * Daftar Laporan Inspeksi (IR) beserta detail parameter, resolusi hold, dan metadata PRO.
     *
     * @param array<string, mixed> $filters
     *
     * @return list<array<string, mixed>>
     */
    public function getIrList(array $filters = []): array
    {
        $status       = trim((string) ($filters['status'] ?? ''));
        $search       = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $dateFrom     = trim((string) ($filters['date_from'] ?? ''));
        $dateTo       = trim((string) ($filters['date_to'] ?? ''));
        $onlyWithHold = (bool) ($filters['only_with_hold'] ?? false);
        $limit        = min(200, max(1, (int) ($filters['limit'] ?? 100)));

        $sql = 'SELECT ir.*, u.full_name AS inspector_name
                FROM inspection_reports ir
                LEFT JOIN users u ON u.id = ir.inspector_id
                WHERE 1=1';
        $params = [];

        if ($status !== '' && strtoupper($status) !== 'ALL') {
            $sql      .= ' AND ir.status = ?';
            $params[]  = $status;
        }

        if ($onlyWithHold) {
            $sql .= ' AND ir.qty_hold_remaining > 0';
        }

        if ($dateFrom !== '') {
            $sql      .= " AND (ir.inspected_at AT TIME ZONE 'Asia/Jakarta')::date >= ?";
            $params[]  = $dateFrom;
        }

        if ($dateTo !== '') {
            $sql      .= " AND (ir.inspected_at AT TIME ZONE 'Asia/Jakarta')::date <= ?";
            $params[]  = $dateTo;
        }

        $sql      .= ' ORDER BY ir.inspected_at DESC, ir.id DESC LIMIT ?';
        $params[]  = $limit;

        $rows = $this->db->query($sql, $params)->getResultArray();
        if ($rows === []) {
            return [];
        }

        $irIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);

        $paramMap      = $this->loadParameterResultsByIrIds($irIds);
        $resolutionMap = $this->loadHoldResolutionsByIrIds($irIds);
        $proMap        = $this->loadProResultMap($rows);

        $result = [];
        foreach ($rows as $row) {
            $irId        = (int) $row['id'];
            $proResultId = (int) $row['pro_result_id'];
            $pro         = $proMap[$proResultId] ?? [];

            $item = $this->formatIrRow(
                $row,
                $pro,
                $paramMap[$irId] ?? [],
                $resolutionMap[$irId] ?? []
            );

            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $item['ir_number'],
                    $item['pro_number'],
                    $item['batch_number'] ?? '',
                    $item['item_code'],
                    $item['item_name'],
                    $item['inspector_name'],
                    $item['status'],
                    $item['hold_notes'] ?? '',
                ]));

                if (! str_contains($haystack, $search)) {
                    continue;
                }
            }

            $result[] = $item;
        }

        return $result;
    }

    /**
     * Ambil satu Laporan Inspeksi lengkap berdasarkan ID.
     *
     * @return array<string, mixed>
     */
    public function getIrDetail(int $irId): array
    {
        $row = $this->db->query(
            'SELECT ir.*, u.full_name AS inspector_name
             FROM inspection_reports ir
             LEFT JOIN users u ON u.id = ir.inspector_id
             WHERE ir.id = ?
             LIMIT 1',
            [$irId]
        )->getRowArray();

        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', 'Laporan Inspeksi (IR) tidak ditemukan.');
        }

        $pro = [];
        try {
            $pro = $this->proResultQuery->getById((int) $row['pro_result_id']);
        } catch (Throwable) {
            $pro = [];
        }

        $paramMap      = $this->loadParameterResultsByIrIds([$irId]);
        $resolutionMap = $this->loadHoldResolutionsByIrIds([$irId]);

        return $this->formatIrRow(
            $row,
            $pro,
            $paramMap[$irId] ?? [],
            $resolutionMap[$irId] ?? []
        );
    }

    /**
     * Buat Laporan Inspeksi (IR) baru untuk PRO Result berstatus 'Pending QC'.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $requestMeta
     *
     * @return array<string, mixed>
     */
    public function createIr(array $payload, array $actor, array $requestMeta = []): array
    {
        $this->requireQcInspector($actor);
        $proResultId = (int) ($payload['pro_result_id'] ?? 0);
        if ($proResultId <= 0) {
            throw new QcValidationException('VAL-002', 'Hasil PRO wajib dipilih.', [
                'pro_result_id' => 'Hasil PRO wajib dipilih.',
            ]);
        }

        $proResult = $this->proResultQuery->getById($proResultId);
        if (($proResult['status'] ?? '') !== 'Pending QC') {
            throw new QcValidationException('ST-001', 'Hasil PRO sudah diinspeksi sebelumnya.', [
                'pro_result_id' => 'Status PRO Result bukan Pending QC.',
            ], 409);
        }

        $existingIr = $this->irModel->where('pro_result_id', $proResultId)->first();
        if ($existingIr !== null) {
            throw new QcValidationException('ST-001', 'Laporan Inspeksi untuk PRO Result ini sudah ada.', [
                'pro_result_id' => 'Duplikasi IR untuk PRO Result ini.',
            ], 409);
        }

        // Evaluasi parameter QC tahap FINAL_IR secara dinamis dari master qc_parameters
        $finalParams = $this->getFinalIrParameters();
        if ($finalParams === []) {
            throw new QcValidationException('VAL-004', 'Master parameter QC tahap FINAL_IR tidak ditemukan / tidak aktif.');
        }

        $paramValues = is_array($payload['final_ir_values'] ?? null) ? $payload['final_ir_values'] : [];
        $paramNotes  = is_array($payload['parameter_notes'] ?? null) ? $payload['parameter_notes'] : [];

        $evaluatedParams = [];
        $allParamsPass   = true;

        foreach ($finalParams as $param) {
            $code   = (string) ($param['code'] ?? '');
            $rawVal = $paramValues[$code] ?? null;
                $mandatory = filter_var($param['is_mandatory'] ?? true, FILTER_VALIDATE_BOOLEAN);
                if (! $mandatory && ($rawVal === null || $rawVal === '')) {
                    continue;
                }
            $eval   = $this->qcParameterModel->evaluateParameterValue($param, $rawVal);

            if ($eval['error'] !== null) {
                throw new QcValidationException('VAL-002', ($param['name'] ?? $code) . ': ' . $eval['error'], [
                    'final_ir_values' => $eval['error'],
                ]);
            }

            if (! $eval['passed']) {
                $allParamsPass = false;
            }

            $evaluatedParams[] = [
                'qc_parameter_id' => (int) $param['id'],
                'measured_value'  => $eval['measured_value'],
                'result_label'    => $eval['result_label'],
                'is_passed'       => $eval['passed'],
                'notes'           => trim((string) ($paramNotes[$code] ?? '')),
            ];
        }

        $qtyProduced = $this->normalizeDecimal($proResult['qty_produced'] ?? '0') ?? '0.0000';
        $qtyAccepted = $this->normalizeDecimal($payload['qty_accepted'] ?? '0') ?? '0.0000';
        $qtyHold     = $this->normalizeDecimal($payload['qty_hold'] ?? '0') ?? '0.0000';
        $qtyRejected = $this->normalizeDecimal($payload['qty_rejected'] ?? '0') ?? '0.0000';

        foreach (['qty_accepted' => $qtyAccepted, 'qty_hold' => $qtyHold, 'qty_rejected' => $qtyRejected] as $qtyField => $qtyValue) {
            $this->assertWholePcs($qtyValue, $qtyField);
        }

        if (
            bccomp($qtyAccepted, '0', self::SCALE) < 0
            || bccomp($qtyHold, '0', self::SCALE) < 0
            || bccomp($qtyRejected, '0', self::SCALE) < 0
        ) {
            throw new QcValidationException('VAL-002', 'Kuantitas Accepted, Hold, dan Rejected tidak boleh negatif.');
        }

        $totalAllocated = bcadd(bcadd($qtyAccepted, $qtyHold, self::SCALE), $qtyRejected, self::SCALE);
        if (bccomp($totalAllocated, $qtyProduced, self::SCALE) !== 0) {
            throw new QcValidationException(
                'VAL-003',
                'Total kuantitas Accepted + Hold + Rejected harus sama dengan Kuantitas Produksi (' . number_format((float) $qtyProduced, 0, ',', '.') . ' pack).',
                ['qty_allocation' => 'Jumlah alokasi tidak sama dengan Kuantitas Produksi.']
            );
        }

        if (! $allParamsPass && bccomp($qtyAccepted, '0', self::SCALE) > 0) {
            throw new QcValidationException(
                'VAL-002',
                'Jika ada parameter FINAL_IR yang tidak lolos, Kuantitas Accepted harus 0 (alokasikan ke Hold atau Rejected).',
                ['qty_accepted' => 'Kuantitas Accepted harus 0 karena parameter FINAL_IR tidak memenuhi standar.']
            );
        }

        $holdNotes = trim((string) ($payload['hold_notes'] ?? ''));
        if (mb_strlen($holdNotes) > 1000) {
            throw new QcValidationException(
                'VAL-002',
                lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.inspection_reports.hold_notes_label'), 'max' => 1000]),
                ['hold_notes' => lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.inspection_reports.hold_notes_label'), 'max' => 1000])]
            );
        }
        if (bccomp($qtyHold, '0', self::SCALE) > 0 && $holdNotes === '') {
            throw new QcValidationException(
                'VAL-002',
                'Catatan alasan Hold wajib diisi apabila Kuantitas Hold > 0.',
                ['hold_notes' => 'Alasan hold wajib diisi.']
            );
        }

        $status      = bccomp($qtyHold, '0', self::SCALE) > 0 ? 'Hold Pending' : 'Posted';
        $inspectedBy = (int) ($actor['user_id'] ?? 1);
        $nowIso      = \App\Libraries\AppClock::dbNowWib();

        $this->db->transException(true)->transStart();

        $docSeq   = $this->sequence->generateNext('IR');
        $irNumber = (string) $docSeq['document_number'];

        $irData = [
            'ir_number'          => $irNumber,
            'pro_result_id'      => $proResultId,
            'qty_inspected'      => $qtyProduced,
            'qty_accepted'       => $qtyAccepted,
            'qty_hold'           => $qtyHold,
            'qty_hold_remaining' => $qtyHold,
            'qty_rejected'       => $qtyRejected,
            'hold_notes'         => $holdNotes !== '' ? $holdNotes : null,
            'status'             => $status,
            'inspector_id'       => $inspectedBy,
            'inspected_at'       => $nowIso,
        ];

        $this->irModel->insert($irData);
        $irId = (int) $this->irModel->getInsertID();

        foreach ($evaluatedParams as $ep) {
            if ((int) ($ep['qc_parameter_id'] ?? 0) <= 0) {
                continue;
            }
            $this->irParamModel->insert([
                'inspection_report_id' => $irId,
                'qc_parameter_id'      => $ep['qc_parameter_id'],
                'measured_value'       => $ep['measured_value'] ?? null,
                'result_label'         => $ep['result_label'],
                'is_passed'            => $ep['is_passed'],
                'notes'                => $ep['notes'] !== '' ? $ep['notes'] : null,
            ]);
        }

        $this->proResultService->markInspected(
            $proResultId,
            $irId,
            isset($requestMeta['idempotency_key']) ? (string) $requestMeta['idempotency_key'] : null
        );

        $this->auditLog->record([
            'event_category'  => 'TRANSACTION',
            'domain_code'     => 'D4',
            'action'          => 'IR_CREATED',
            'status'          => 'SUCCESS',
            'entity_type'     => 'inspection_reports',
            'entity_id'       => $irId,
            'entity_label'    => $irNumber,
            'document_number' => $irNumber,
            'user_id'         => $inspectedBy,
            'role_code'       => (string) ($actor['role_code'] ?? 'qc_inspector'),
            'ip_address'      => (string) ($requestMeta['ip_address'] ?? '127.0.0.1'),
            'user_agent'      => (string) ($requestMeta['user_agent'] ?? ''),
            'source'          => 'app',
            'new_values'      => [
                'ir_number'     => $irNumber,
                'pro_result_id' => $proResultId,
                'pro_number'    => (string) ($proResult['pro_number'] ?? ''),
                'status'        => $status,
                'qty_inspected' => $qtyProduced,
                'qty_accepted'  => $qtyAccepted,
                'qty_hold'      => $qtyHold,
                'qty_rejected'  => $qtyRejected,
            ],
        ]);

        $this->db->transComplete();

        return $this->getIrDetail($irId);
    }

    /**
     * Penyelesaian stok Hold pada Laporan Inspeksi (Release Accepted &/or Confirm Rejected).
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $requestMeta
     *
     * @return array<string, mixed>
     */
    public function resolveHold(int $irId, array $payload, array $actor, array $requestMeta = []): array
    {
        $this->requireQcInspector($actor);
        $row = $this->irModel->find($irId);
        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', 'Laporan Inspeksi (IR) tidak ditemukan.');
        }

        if (($row['status'] ?? '') !== 'Hold Pending') {
            throw new QcValidationException('ST-001', 'Hanya IR berstatus Hold Pending yang dapat diselesaikan.', [
                'status' => 'Status IR saat ini: ' . ($row['status'] ?? '-'),
            ], 409);
        }

        $qtyHoldRemaining = $this->normalizeDecimal($row['qty_hold_remaining'] ?? '0') ?? '0.0000';
        if (bccomp($qtyHoldRemaining, '0', self::SCALE) <= 0) {
            throw new QcValidationException('ST-001', 'Tidak ada sisa stok Hold yang perlu diselesaikan.', [], 409);
        }

        $qtyRelease = $this->normalizeDecimal($payload['qty_release'] ?? '0') ?? '0.0000';
        $qtyReject  = $this->normalizeDecimal($payload['qty_reject'] ?? '0') ?? '0.0000';
        $this->assertWholePcs($qtyRelease, 'qty_release');
        $this->assertWholePcs($qtyReject, 'qty_reject');

        if (bccomp($qtyRelease, '0', self::SCALE) < 0 || bccomp($qtyReject, '0', self::SCALE) < 0) {
            throw new QcValidationException('VAL-002', 'Kuantitas Release maupun Reject tidak boleh negatif.');
        }

        $totalResolved = bcadd($qtyRelease, $qtyReject, self::SCALE);
        if (bccomp($totalResolved, '0', self::SCALE) <= 0) {
            throw new QcValidationException('VAL-002', 'Masukkan minimal satu kuantitas keputusan (Release Accepted atau Confirm Rejected).');
        }

        if (bccomp($totalResolved, $qtyHoldRemaining, self::SCALE) > 0) {
            throw new QcValidationException(
                'VAL-003',
                'Total kuantitas keputusan melebihi sisa stok Hold (' . number_format((float) $qtyHoldRemaining, 0, ',', '.') . ' pack).',
                ['qty_resolved' => 'Melebihi sisa stok Hold.']
            );
        }

        $notes = trim((string) ($payload['notes'] ?? ''));
        if (mb_strlen($notes) > 1000) {
            throw new QcValidationException(
                'VAL-002',
                lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.inspection_reports.hold_res_notes_label'), 'max' => 1000]),
                ['notes' => lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.inspection_reports.hold_res_notes_label'), 'max' => 1000])]
            );
        }
        if ($notes === '') {
            throw new QcValidationException('VAL-002', 'Catatan hasil verifikasi ulang Hold wajib diisi.', [
                'notes' => 'Catatan verifikasi wajib diisi.',
            ]);
        }

        $recheckSummary = trim((string) ($payload['recheck_summary'] ?? ''));

        // Evaluasi parameter FINAL_IR jika dikirimkan dari form verifikasi ulang Hold
        $holdParamValues = is_array($payload['final_ir_values'] ?? null) ? $payload['final_ir_values'] : null;
        if ($holdParamValues !== null) {
            $holdParams    = $this->getHoldCheckParameters();
            $allHoldPassed = true;
            $summaryParts  = [];

            foreach ($holdParams as $param) {
                $code   = (string) ($param['code'] ?? '');
                $rawVal = $holdParamValues[$code] ?? null;
                $mandatory = filter_var($param['is_mandatory'] ?? true, FILTER_VALIDATE_BOOLEAN);
                if (! $mandatory && ($rawVal === null || $rawVal === '')) {
                    continue;
                }
                $eval   = $this->qcParameterModel->evaluateParameterValue($param, $rawVal);

                if ($eval['error'] !== null) {
                    throw new QcValidationException('VAL-002', ($param['name'] ?? $code) . ': ' . $eval['error'], [
                        'final_ir_values' => $eval['error'],
                    ]);
                }

                if (! $eval['passed']) {
                    $allHoldPassed = false;
                }

                $unit = trim((string) ($param['unit_label'] ?? ''));
                $valDisplay = (string) $eval['measured_value'] . ($unit !== '' ? ' ' . $unit : '');
                $summaryParts[] = ($param['name'] ?? $code) . ': ' . $valDisplay . ' (' . $eval['result_label'] . ')';
            }

            if (! $allHoldPassed && bccomp($qtyRelease, '0', self::SCALE) > 0) {
                throw new QcValidationException(
                    'VAL-003',
                    'Terdapat parameter FINAL_IR yang tidak memenuhi standar sehingga Kuantitas Release Accepted harus 0 (alokasikan ke Confirm Rejected).',
                    ['qty_release' => 'Harus 0 apabila ada parameter FINAL_IR yang tidak lulus.']
                );
            }

            if ($recheckSummary === '' && $summaryParts !== []) {
                $recheckSummary = implode(' · ', $summaryParts);
            }
        }

        $fullNotes = $recheckSummary !== '' ? ($recheckSummary . ' — ' . $notes) : $notes;

        $resolvedBy = (int) ($actor['user_id'] ?? 1);
        $nowIso     = \App\Libraries\AppClock::dbNowWib();

        $newHoldRemaining = bcsub($qtyHoldRemaining, $totalResolved, self::SCALE);
        $newStatus        = bccomp($newHoldRemaining, '0', self::SCALE) === 0 ? 'Closed' : 'Hold Pending';

        $this->db->transException(true)->transStart();

        if (bccomp($qtyRelease, '0', self::SCALE) > 0) {
            $this->irHoldModel->insert([
                'inspection_report_id' => $irId,
                'resolution_type'      => 'RELEASE_ACCEPTED',
                'qty_resolved'         => $qtyRelease,
                'notes'                => $fullNotes,
                'resolved_by'          => $resolvedBy,
                'resolved_at'          => $nowIso,
            ]);
        }

        if (bccomp($qtyReject, '0', self::SCALE) > 0) {
            $this->irHoldModel->insert([
                'inspection_report_id' => $irId,
                'resolution_type'      => 'CONFIRM_REJECTED',
                'qty_resolved'         => $qtyReject,
                'notes'                => $fullNotes,
                'resolved_by'          => $resolvedBy,
                'resolved_at'          => $nowIso,
            ]);
        }

        // Kolom qty_accepted, qty_hold, qty_rejected pada inspection_reports adalah
        // pembagian awal (dijaga chk_ir_qty_balance = qty_inspected & dipakai terpisah
        // dari ir_hold_resolutions oleh IrReceiptPostingService). Resolve hold hanya
        // menurunkan qty_hold_remaining dan memperbarui status menjadi Closed saat 0.
        $this->irModel->update($irId, [
            'qty_hold_remaining' => $newHoldRemaining,
            'status'             => $newStatus,
        ]);

        $this->auditLog->record([
            'event_category'  => 'TRANSACTION',
            'domain_code'     => 'D4',
            'action'          => 'IR_HOLD_RESOLVED',
            'status'          => 'SUCCESS',
            'entity_type'     => 'inspection_reports',
            'entity_id'       => $irId,
            'entity_label'    => (string) ($row['ir_number'] ?? ('IR-' . $irId)),
            'document_number' => (string) ($row['ir_number'] ?? ('IR-' . $irId)),
            'user_id'         => $resolvedBy,
            'role_code'       => (string) ($actor['role_code'] ?? 'qc_inspector'),
            'ip_address'      => (string) ($requestMeta['ip_address'] ?? '127.0.0.1'),
            'user_agent'      => (string) ($requestMeta['user_agent'] ?? ''),
            'source'          => 'app',
            'old_values'      => [
                'status'             => $row['status'],
                'qty_hold_remaining' => $row['qty_hold_remaining'],
            ],
            'new_values'      => [
                'status'             => $newStatus,
                'qty_hold_remaining' => $newHoldRemaining,
                'qty_release'        => $qtyRelease,
                'qty_reject'         => $qtyReject,
                'notes'              => $fullNotes,
            ],
        ]);

        $this->db->transComplete();

        return $this->getIrDetail($irId);
    }

    /**
     * Catat aktivitas ekspor laporan ke Master Log Activity (API-01).
     *
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $requestMeta
     */
    public function recordExportLog(
        string $format,
        array $filters,
        int $rowCount,
        array $actor,
        array $requestMeta = []
    ): void {
        try {
            $this->auditLog->record([
                'event_category' => 'EXPORT',
                'domain_code'    => 'D4',
                'action'         => 'EXPORT',
                'status'         => 'SUCCESS',
                'entity_type'    => 'inspection_reports',
                'entity_label'   => 'Laporan Inspeksi (' . strtoupper($format) . ')',
                'user_id'        => (int) ($actor['user_id'] ?? 1),
                'actor_username' => (string) ($actor['username'] ?? $actor['actor_username'] ?? ''),
                'role_code'      => (string) ($actor['role_code'] ?? 'qc_inspector'),
                'ip_address'     => (string) ($requestMeta['ip_address'] ?? '127.0.0.1'),
                'user_agent'     => substr((string) ($requestMeta['user_agent'] ?? ''), 0, 255),
                'source'         => 'app',
                'payload'        => [
                    'format'    => strtoupper($format),
                    'filters'   => $filters,
                    'row_count' => $rowCount,
                ],
            ]);
        } catch (Throwable) {
            // Jangan gagalkan ekspor jika audit log gagal.
        }
    }

    /**
     * @param list<int> $irIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function loadParameterResultsByIrIds(array $irIds): array
    {
        if ($irIds === []) {
            return [];
        }

        $rows = $this->db->table('ir_parameter_results ipr')
            ->select('ipr.*, qcp.code AS param_code, qcp.name AS param_name, qcp.data_type, qcp.unit_label')
            ->join('qc_parameters qcp', 'qcp.id = ipr.qc_parameter_id', 'left')
            ->whereIn('ipr.inspection_report_id', $irIds)
            ->orderBy('ipr.id', 'ASC')
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $irId = (int) $row['inspection_report_id'];
            $isPassed = $row['is_passed'] === true || $row['is_passed'] === 't' || $row['is_passed'] === '1' || $row['is_passed'] === 1;
            $map[$irId][] = [
                'id'                  => (int) $row['id'],
                'qc_parameter_id'     => (int) $row['qc_parameter_id'],
                'param_code'          => (string) ($row['param_code'] ?? ''),
                'param_name'          => (string) ($row['param_name'] ?? ''),
                'data_type'           => (string) ($row['data_type'] ?? ''),
                'unit_label'          => (string) ($row['unit_label'] ?? ''),
                'recorded_value_num'  => $row['measured_value'] !== null ? (float) $row['measured_value'] : null,
                'recorded_value_text' => (string) ($row['result_label'] ?? ''),
                'is_passed'           => $isPassed,
                'notes'               => (string) ($row['notes'] ?? ''),
            ];
        }

        return $map;
    }

    /**
     * @param list<int> $irIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function loadHoldResolutionsByIrIds(array $irIds): array
    {
        if ($irIds === []) {
            return [];
        }

        $rows = $this->db->table('ir_hold_resolutions ihr')
            ->select('ihr.*, u.full_name AS resolved_by_name')
            ->join('users u', 'u.id = ihr.resolved_by', 'left')
            ->whereIn('ihr.inspection_report_id', $irIds)
            ->orderBy('ihr.resolved_at', 'DESC')
            ->orderBy('ihr.id', 'DESC')
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $irId = (int) $row['inspection_report_id'];
            $map[$irId][] = [
                'id'               => (int) $row['id'],
                'resolution_type'  => (string) ($row['resolution_type'] ?? ''),
                'qty_resolved'     => (float) ($row['qty_resolved'] ?? 0),
                'notes'            => (string) ($row['notes'] ?? ''),
                'resolved_by'      => (int) ($row['resolved_by'] ?? 0),
                'resolved_by_name' => (string) ($row['resolved_by_name'] ?? 'QC Inspector'),
                'resolved_at'      => (string) ($row['resolved_at'] ?? ''),
            ];
        }

        return $map;
    }

    /**
     * Ambil metadata PRO Result melalui kontrak API-26 untuk daftar IR.
     *
     * @param list<array<string, mixed>> $irRows
     *
     * @return array<int, array<string, mixed>>
     */
    private function loadProResultMap(array $irRows): array
    {
        $map = [];
        foreach (['Inspected', 'Pending QC'] as $status) {
            try {
                foreach ($this->proResultQuery->listPendingQc(['status' => $status, 'limit' => 200]) as $pr) {
                    $map[(int) $pr['id']] = $pr;
                }
            } catch (Throwable) {
                // Abaikan dan fallback per-ID di bawah jika diperlukan.
            }
        }

        foreach ($irRows as $row) {
            $prId = (int) ($row['pro_result_id'] ?? 0);
            if ($prId > 0 && ! isset($map[$prId])) {
                try {
                    $map[$prId] = $this->proResultQuery->getById($prId);
                } catch (Throwable) {
                    $map[$prId] = [];
                }
            }
        }

        return $map;
    }

    /**
     * @param array<string, mixed>       $row
     * @param array<string, mixed>       $pro
     * @param list<array<string, mixed>> $params
     * @param list<array<string, mixed>> $resolutions
     *
     * @return array<string, mixed>
     */
    private function formatIrRow(array $row, array $pro, array $params, array $resolutions): array
    {
        return [
            'id'                         => (int) $row['id'],
            'ir_number'                  => (string) $row['ir_number'],
            'pro_result_id'              => (int) $row['pro_result_id'],
            'pro_id'                     => (int) ($pro['pro_id'] ?? 0),
            'pro_number'                 => (string) ($pro['pro_number'] ?? ('PRO-RES-' . $row['pro_result_id'])),
            'batch_number'               => (string) ($pro['batch_number'] ?? ''),
            'expired_date'               => isset($pro['expired_date']) && trim((string) $pro['expired_date']) !== '' ? substr(trim((string) $pro['expired_date']), 0, 10) : null,
            'shelf_life_months_snapshot' => isset($pro['shelf_life_months_snapshot']) ? (int) $pro['shelf_life_months_snapshot'] : 6,
            'item_code'                  => (string) ($pro['item_code'] ?? ''),
            'item_name'                  => (string) ($pro['item_name'] ?? 'Produk Finish Good'),
            'qty_inspected'              => (float) $row['qty_inspected'],
            'qty_accepted'               => (float) $row['qty_accepted'],
            'qty_hold'                   => (float) $row['qty_hold'],
            'qty_hold_remaining'         => (float) $row['qty_hold_remaining'],
            'qty_rejected'               => (float) $row['qty_rejected'],
            'hold_notes'                 => $row['hold_notes'] !== null ? (string) $row['hold_notes'] : null,
            'status'                     => (string) $row['status'],
            'inspector_id'               => (int) $row['inspector_id'],
            'inspector_name'             => (string) ($row['inspector_name'] ?? 'QC Inspector'),
            'inspected_at'               => (string) $row['inspected_at'],
            'parameters'                 => $params,
            'resolutions'                => $resolutions,
        ];
    }

    /** Qty hasil inspeksi akhir dalam PCS, wajib bilangan bulat. */
    private function assertWholePcs(string $qty, string $field): void
    {
        if (preg_match('/\.[0-9]*[1-9]/', $qty) === 1) {
            throw new QcValidationException(
                'VAL-002',
                'Kuantitas untuk satuan PCS wajib berupa bilangan bulat, tidak boleh desimal.',
                [$field => 'Qty PCS wajib bilangan bulat, tidak boleh desimal.']
            );
        }
    }

    private function normalizeDecimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return number_format((float) $value, self::SCALE, '.', '');
        }

        $str = str_replace([' ', ','], ['', '.'], trim((string) $value));
        if (! is_numeric($str)) {
            return null;
        }

        return number_format((float) $str, self::SCALE, '.', '');
    }

    /** @param array<string, mixed> $actor */
    private function requireQcInspector(array $actor): void
    {
        $actorId = (int) ($actor['user_id'] ?? $actor['id'] ?? 0);
        if ($actorId <= 0 || (string) ($actor['role_code'] ?? '') !== 'qc_inspector') {
            throw QcValidationException::forbidden('Hanya QC Inspector yang dapat membuat Inspection Report dan menyelesaikan Hold. Production dan PPIC hanya dapat melihat hasilnya.');
        }
    }

}

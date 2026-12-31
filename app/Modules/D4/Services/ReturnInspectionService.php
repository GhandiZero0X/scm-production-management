<?php

declare(strict_types=1);

namespace App\Modules\D4\Services;

use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\D1\SalesReturnStateServiceInterface;
use App\Contracts\D2\BatchDispositionServiceInterface;
use App\Contracts\D2\ReturnReceiptQueryServiceInterface;
use App\Contracts\D4\InspectionReportQueryServiceInterface;
use App\Contracts\SYS\AuditLogServiceInterface;
use App\Contracts\SYS\DocumentSequenceServiceInterface;
use App\Models\D4\QcParameterModel;
use App\Models\D4\RejectDispositionModel;
use App\Models\D4\ReturnInspectionModel;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D4\Exceptions\QcValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Layanan Domain D4 untuk Inspeksi Retur (IRR — UC-23 / FR-D4-09 / FR-D4-10):
 * - Tahap 1: Verifikasi IR Historis sebelum barang retur ditarik (API-06, API-07, API-31).
 * - Tahap 2: Pemeriksaan Fisik Retur (IRR) menggunakan parameter FINAL_IR setelah Return Receipt (API-17)
 *            serta disposisi stok reject ke WH-DEFECT (API-14).
 */
class ReturnInspectionService
{
    private const SCALE = 4;

    private BaseConnection $db;
    private ReturnInspectionModel $irrModel;
    private RejectDispositionModel $dispositionModel;
    private QcParameterModel $qcParameterModel;
    private SalesReturnQueryServiceInterface $salesReturnQuery;
    private SalesReturnStateServiceInterface $salesReturnState;
    private ReturnReceiptQueryServiceInterface $returnReceiptQuery;
    private BatchDispositionServiceInterface $batchDisposition;
    private InspectionReportQueryServiceInterface $irQuery;
    private DocumentSequenceServiceInterface $documentSequence;
    private AuditLogServiceInterface $auditLog;

    public function __construct(
        ?BaseConnection $db = null,
        ?ReturnInspectionModel $irrModel = null,
        ?RejectDispositionModel $dispositionModel = null,
        ?QcParameterModel $qcParameterModel = null,
        ?SalesReturnQueryServiceInterface $salesReturnQuery = null,
        ?SalesReturnStateServiceInterface $salesReturnState = null,
        ?ReturnReceiptQueryServiceInterface $returnReceiptQuery = null,
        ?BatchDispositionServiceInterface $batchDisposition = null,
        ?InspectionReportQueryServiceInterface $irQuery = null,
        ?DocumentSequenceServiceInterface $documentSequence = null,
        ?AuditLogServiceInterface $auditLog = null
    ) {
        $this->db                 = $db ?? Database::connect();
        $this->irrModel           = $irrModel ?? new ReturnInspectionModel();
        $this->dispositionModel   = $dispositionModel ?? new RejectDispositionModel();
        $this->qcParameterModel   = $qcParameterModel ?? new QcParameterModel();
        $this->salesReturnQuery   = $salesReturnQuery ?? Services::salesReturnQuery();
        $this->salesReturnState   = $salesReturnState ?? Services::salesReturnState();
        $this->returnReceiptQuery = $returnReceiptQuery ?? Services::returnReceiptQuery();
        $this->batchDisposition   = $batchDisposition ?? Services::batchDisposition();
        $this->irQuery            = $irQuery ?? Services::inspectionReportQuery();
        $this->documentSequence   = $documentSequence ?? Services::documentSequence();
        $this->auditLog           = $auditLog ?? Services::auditLog();
    }

    /**
     * Parameter QC aktif untuk tahap FINAL_IR (digunakan pada pemeriksaan fisik Tahap 2 IRR).
     *
     * @return list<array<string, mixed>>
     */
    public function getFinalIrParameters(): array
    {
        return $this->qcParameterModel->getActiveFinalIr();
    }

    /**
     * Data lengkap untuk halaman Daftar & Form Inspeksi Retur (IRR).
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(): array
    {
        $salesReturns   = $this->salesReturnQuery->listByStatus(['limit' => 200]);
        $returnReceipts = $this->returnReceiptQuery->listPosted(['limit' => 200]);

        $rrBySalesReturn = [];
        foreach ($returnReceipts as $rr) {
            $srId = (int) ($rr['sales_return_id'] ?? 0);
            if ($srId > 0) {
                $rrBySalesReturn[$srId] = $rr;
            }
        }

        $irrRows = $this->db->table('return_inspections ri')
            ->select('ri.*, u.full_name AS inspector_name')
            ->join('users u', 'u.id = ri.inspector_id', 'left')
            ->orderBy('ri.inspected_at', 'DESC')
            ->orderBy('ri.id', 'DESC')
            ->get()
            ->getResultArray();

        $irrBySalesReturn = [];
        $irrIds           = [];
        foreach ($irrRows as $irr) {
            $srId = (int) ($irr['sales_return_id'] ?? 0);
            $id   = (int) ($irr['id'] ?? 0);
            if ($srId > 0) {
                $irrBySalesReturn[$srId] = $irr;
            }
            if ($id > 0) {
                $irrIds[] = $id;
            }
        }

        $dispByIrr = [];
        if ($irrIds !== []) {
            $dispRows = $this->db->table('reject_dispositions rd')
                ->select('rd.*, b.batch_number, b.reject_disposition AS batch_reject_disposition')
                ->join('batches b', 'b.id = rd.batch_id', 'left')
                ->whereIn('rd.return_inspection_id', $irrIds)
                ->get()
                ->getResultArray();

            foreach ($dispRows as $disp) {
                $irrId = (int) ($disp['return_inspection_id'] ?? 0);
                if ($irrId > 0) {
                    $dispByIrr[$irrId] = $disp;
                }
            }
        }

        $irEvidenceCache = [];
        $unifiedRows     = [];

        $pendingStage1Count = 0;
        $readyStage2Count   = 0;
        $completedIrrCount  = 0;

        foreach ($salesReturns as $sr) {
            $srId   = (int) ($sr['sales_return_id'] ?? 0);
            $status = (string) ($sr['status'] ?? '');
            $rr     = $rrBySalesReturn[$srId] ?? null;
            $irr    = $irrBySalesReturn[$srId] ?? null;
            $disp   = ($irr !== null && isset($dispByIrr[(int) $irr['id']])) ? $dispByIrr[(int) $irr['id']] : null;

            $historicalIr = $this->resolveHistoricalIrForReturn($sr, $irEvidenceCache);

            $stageKey = 'tahap2_locked';
            if ($irr !== null) {
                $stageKey = 'completed';
                $completedIrrCount++;
            } elseif ($status === 'Pending QC') {
                $stageKey = 'tahap1';
                $pendingStage1Count++;
            } elseif ($rr !== null) {
                $stageKey = 'tahap2_ready';
                $readyStage2Count++;
            }

            $items      = is_array($sr['items'] ?? null) ? $sr['items'] : [];
            $firstItem  = $items[0] ?? [];
            $totalQty   = 0.0;
            foreach ($items as $it) {
                $qtyBase  = (float) ($it['qty_return_base'] ?? 0);
                $qtyRaw   = (float) ($it['qty_return'] ?? 0);
                $totalQty += ($qtyBase > 0 ? $qtyBase : $qtyRaw);
            }

            $dispositionCode  = 'NONE';
            $dispositionLabel = 'Belum Ada Disposisi';
            if ($irr !== null) {
                if ($disp !== null) {
                    $dispositionCode  = (string) ($disp['disposition_type'] ?? 'DIJUAL_KEMBALI');
                    $dispositionLabel = 'Layak Jual Reject (DO Reject)';
                } else {
                    $dispositionCode  = 'TIDAK_LAYAK_JUAL';
                    $dispositionLabel = 'Tidak Layak Jual / Tanpa Disposisi Jual';
                }
            }

            $unifiedRows[] = [
                'sales_return_id'        => $srId,
                'return_number'          => (string) ($sr['return_number'] ?? ''),
                'status'                 => $status,
                'delivery_order_id'      => (int) ($sr['delivery_order_id'] ?? 0),
                'do_number'              => (string) ($sr['do_number'] ?? '-'),
                'sales_order_id'         => (int) ($sr['sales_order_id'] ?? 0),
                'so_number'              => (string) ($sr['so_number'] ?? '-'),
                'customer_name'          => (string) ($sr['customer_name'] ?? '-'),
                'claim_notes'            => (string) ($sr['claim_notes'] ?? ''),
                'submitted_at'           => (string) ($sr['submitted_at'] ?? ''),
                'qc_verification_notes'  => (string) ($sr['qc_verification_notes'] ?? ''),
                'qc_verified_at'         => (string) ($sr['qc_verified_at'] ?? ''),
                'ir_evidence_id'         => $sr['ir_evidence_id'] !== null ? (int) $sr['ir_evidence_id'] : ($historicalIr !== null ? (int) $historicalIr['inspection_report_id'] : null),
                'historical_ir'          => $historicalIr,
                'item_id'                => (int) ($firstItem['item_id'] ?? 0),
                'item_code'              => (string) ($firstItem['item_code'] ?? 'FG'),
                'item_name'              => (string) ($firstItem['item_name'] ?? 'Produk Finish Good'),
                'unit_code'              => 'PCS',
                'qty_return_total'       => number_format($totalQty, 4, '.', ''),
                'items'                  => $items,
                'return_receipt'         => $rr,
                'return_inspection'      => $irr,
                'reject_disposition'     => $disp,
                'stage_key'              => $stageKey,
                'stage1_completed'       => $status !== 'Pending QC',
                'stage2_editable'        => $status !== 'Pending QC' && $status !== 'Cancelled' && $rr !== null && $irr === null,
                'disposition_code'       => $dispositionCode,
                'disposition_label'      => $dispositionLabel,
            ];
        }

        return [
            'kpis' => [
                'total_returns'       => count($unifiedRows),
                'pending_stage1'      => $pendingStage1Count,
                'ready_stage2'        => $readyStage2Count,
                'completed_irr'       => $completedIrrCount,
            ],
            'rows'              => $unifiedRows,
            'finalIrParameters' => $this->getFinalIrParameters(),
        ];
    }

    /**
     * Tahap 1 (UC-23 / FR-D4-09 / API-07):
     * Verifikasi IR Historis saat dokumen RET berstatus Pending QC.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $requestMeta
     *
     * @return array<string, mixed>
     */
    public function verifyStage1(int $salesReturnId, array $payload, array $actor, array $requestMeta = []): array
    {
        $this->requireQcInspector($actor);

        if ($salesReturnId <= 0) {
            throw new QcValidationException('VAL-002', 'ID dokumen retur tidak valid.');
        }

        $sr = $this->salesReturnQuery->getById($salesReturnId);
        if (($sr['status'] ?? '') !== 'Pending QC') {
            throw new QcValidationException(
                'VAL-106',
                'Verifikasi hanya dapat dilakukan pada dokumen RET berstatus Pending QC.',
                ['status' => 'Status saat ini: ' . ($sr['status'] ?? '-')]
            );
        }

        $decision = strtoupper(trim((string) ($payload['decision'] ?? '')));
        if (! in_array($decision, ['APPROVE', 'REJECT'], true)) {
            throw new QcValidationException('VAL-002', 'Keputusan verifikasi Tahap 1 harus APPROVE atau REJECT.');
        }

        $notes = trim((string) ($payload['qc_verification_notes'] ?? ''));
        if (mb_strlen($notes) > 1000) {
            throw new QcValidationException(
                'VAL-107',
                lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.return_inspections.s1_notes_label'), 'max' => 1000]),
                ['qc_verification_notes' => lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.return_inspections.s1_notes_label'), 'max' => 1000])]
            );
        }
        if ($notes === '') {
            throw new QcValidationException(
                'VAL-107',
                'Hasil pemeriksaan atau catatan verifikasi wajib diisi.',
                ['qc_verification_notes' => 'Catatan verifikasi wajib diisi.']
            );
        }

        $irEvidenceId = (int) ($payload['ir_evidence_id'] ?? 0);
        if ($irEvidenceId <= 0) {
            $cache        = [];
            $historicalIr = $this->resolveHistoricalIrForReturn($sr, $cache);
            $irEvidenceId = $historicalIr !== null ? (int) $historicalIr['inspection_report_id'] : 0;
        }

        $targetStatus = $decision === 'APPROVE' ? 'Verified Defect' : 'Cancelled';
        $actorId      = (int) ($actor['user_id'] ?? 1);

        $updated = $this->salesReturnState->updateStatus($salesReturnId, [
            'target_status'         => $targetStatus,
            'ir_evidence_id'        => $irEvidenceId > 0 ? $irEvidenceId : null,
            'qc_verification_notes' => $notes,
            'actor_id'              => $actorId,
            'items_progress'        => [],
        ], $requestMeta['idempotency_key'] ?? null);

        $this->auditLog->record([
            'event_category'  => 'TRANSACTION',
            'domain_code'     => 'D4',
            'action'          => 'VERIFY_RETURN_STAGE1',
            'status'          => 'SUCCESS',
            'entity_type'     => 'sales_returns',
            'entity_id'       => $salesReturnId,
            'entity_label'    => (string) ($sr['return_number'] ?? ('RET-' . $salesReturnId)),
            'document_number' => (string) ($sr['return_number'] ?? ''),
            'user_id'         => $actorId,
            'role_code'       => (string) ($actor['role_code'] ?? 'qc_inspector'),
            'ip_address'      => (string) ($requestMeta['ip_address'] ?? '127.0.0.1'),
            'user_agent'      => (string) ($requestMeta['user_agent'] ?? ''),
            'source'          => 'app',
            'new_values'      => [
                'return_number'  => $sr['return_number'] ?? '',
                'decision'       => $decision,
                'target_status'  => $targetStatus,
                'ir_evidence_id' => $irEvidenceId > 0 ? $irEvidenceId : null,
            ],
        ]);

        return $updated;
    }

    /**
     * Tahap 2 (UC-23 / FR-D4-10 / API-14 / API-17):
     * Input Pemeriksaan Fisik Retur (IRR) setelah Return Receipt diposting ke WH-DEFECT.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $requestMeta
     *
     * @return array<string, mixed>
     */
    public function createReturnInspection(array $payload, array $actor, array $requestMeta = []): array
    {
        $this->requireQcInspector($actor);

        $salesReturnId   = (int) ($payload['sales_return_id'] ?? 0);
        $returnReceiptId = (int) ($payload['return_receipt_id'] ?? 0);

        if ($salesReturnId <= 0) {
            throw new QcValidationException('VAL-002', 'Dokumen Retur (sales_return_id) wajib dipilih.');
        }

        $sr     = $this->salesReturnQuery->getById($salesReturnId);
        $status = (string) ($sr['status'] ?? '');

        if ($status === 'Pending QC') {
            throw new QcValidationException(
                'VAL-106',
                'Tahap 1 (Verifikasi IR Historis) belum selesai. Selesaikan Tahap 1 sebelum mengisi form Tahap 2.'
            );
        }

        if ($status === 'Cancelled') {
            throw new QcValidationException(
                'ST-001',
                'Dokumen retur berstatus Cancelled (klaim ditolak) tidak dapat diproses ke Tahap 2.',
                [],
                409
            );
        }

        $postedReceipts = $this->returnReceiptQuery->listPosted(['sales_return_id' => $salesReturnId]);
        if ($postedReceipts === []) {
            throw new QcValidationException(
                'VAL-108',
                'IR Retur baru dapat dibuat setelah Return Receipt diposting ke WH-DEFECT.'
            );
        }

        $targetReceipt = null;
        foreach ($postedReceipts as $rr) {
            if ($returnReceiptId <= 0 || (int) ($rr['return_receipt_id'] ?? 0) === $returnReceiptId) {
                $targetReceipt = $rr;
                break;
            }
        }
        if ($targetReceipt === null) {
            throw new QcValidationException('VAL-108', 'Tanda Terima Retur (Return Receipt) tidak ditemukan untuk dokumen retur ini.');
        }
        $returnReceiptId = (int) $targetReceipt['return_receipt_id'];

        $existingIrr = $this->irrModel->where('return_receipt_id', $returnReceiptId)->first();
        if ($existingIrr !== null) {
            throw new QcValidationException(
                'VAL-093',
                'IR Retur sudah pernah diterbitkan untuk tanda terima ' . ($targetReceipt['rr_number'] ?? '') . '.',
                ['return_receipt_id' => 'Duplikasi IRR.'],
                409
            );
        }

        // Evaluasi parameter FINAL_IR dari Master Parameter QC
        $finalParams = $this->getFinalIrParameters();
        if ($finalParams === []) {
            throw new QcValidationException('VAL-004', 'Master parameter QC tahap FINAL_IR tidak ditemukan / tidak aktif.');
        }

        $paramValues  = is_array($payload['final_ir_values'] ?? null) ? $payload['final_ir_values'] : [];
        $summaryParts = [];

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

            $unit           = trim((string) ($param['unit_label'] ?? ''));
            $valDisplay     = (string) $eval['measured_value'] . ($unit !== '' ? ' ' . $unit : '');
            $summaryParts[] = ($param['name'] ?? $code) . ': ' . $valDisplay . ' (' . $eval['result_label'] . ')';
        }

        $defectClass = trim((string) ($payload['defect_classification'] ?? ''));
        $physNotes   = trim((string) ($payload['physical_condition_notes'] ?? ''));
        if (mb_strlen($defectClass) > 100) {
            throw new QcValidationException(
                'VAL-107',
                lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.return_inspections.s2_defect_class_label'), 'max' => 100]),
                ['defect_classification' => lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.return_inspections.s2_defect_class_label'), 'max' => 100])]
            );
        }
        if (mb_strlen($physNotes) > 1000) {
            throw new QcValidationException(
                'VAL-107',
                lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.return_inspections.s2_phys_notes_label'), 'max' => 1000]),
                ['physical_condition_notes' => lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.return_inspections.s2_phys_notes_label'), 'max' => 1000])]
            );
        }
        if ($defectClass === '' || $physNotes === '') {
            throw new QcValidationException(
                'VAL-107',
                'Hasil pemeriksaan atau klasifikasi kerusakan wajib diisi.',
                ['defect_classification' => 'Klasifikasi kerusakan dan catatan kondisi fisik wajib diisi.']
            );
        }

        $dispositionAction = strtoupper(trim((string) ($payload['disposition_action'] ?? 'NONE')));
        if (! in_array($dispositionAction, ['DIJUAL_KEMBALI', 'NONE'], true)) {
            throw new QcValidationException(
                'VAL-104',
                'Pilihan disposisi stok hanya mendukung DIJUAL_KEMBALI atau NONE (Tanpa Disposisi Jual).'
            );
        }

        $rrItems     = is_array($targetReceipt['items'] ?? null) ? $targetReceipt['items'] : [];
        $firstRrItem = $rrItems[0] ?? null;
        $batchId     = (int) ($payload['batch_id'] ?? ($firstRrItem['batch_id'] ?? 0));
        $itemId      = (int) ($firstRrItem['item_id'] ?? 0);
        $maxQty      = (string) ($firstRrItem['qty_received'] ?? '0');
        $qtyDisposed = $this->normalizeDecimal($payload['qty_disposed'] ?? $maxQty) ?? '0.0000';

        if ($dispositionAction === 'DIJUAL_KEMBALI') {
            if ($batchId <= 0 || $itemId <= 0) {
                throw new QcValidationException('VAL-002', 'Batch WH-DEFECT dari Return Receipt tidak ditemukan.');
            }
            if (bccomp($qtyDisposed, '0', self::SCALE) <= 0 || bccomp($qtyDisposed, $maxQty, self::SCALE) > 0) {
                throw new QcValidationException(
                    'VAL-003',
                    'Jumlah disposisi jual reject harus > 0 dan maksimal ' . number_format((float) $maxQty, 0, ',', '.') . ' pcs.'
                );
            }
        }

        $actorId    = (int) ($actor['user_id'] ?? 1);
        $nowIso     = \App\Libraries\AppClock::dbNowWib();
        $seq        = $this->documentSequence->generateNext('IRR');
        $irrNumber  = (string) ($seq['document_number'] ?? '');
        $fullNotes  = $physNotes . ($summaryParts !== [] ? ' | Parameter FINAL_IR: ' . implode(' · ', $summaryParts) : '');
        $dispNotes  = trim((string) ($payload['disposition_notes'] ?? ''));
        if (mb_strlen($dispNotes) > 255) {
            throw new QcValidationException(
                'VAL-107',
                lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.return_inspections.s2_disp_notes_label'), 'max' => 255]),
                ['disposition_notes' => lang('QualityLogistics.validation.max_length', ['field' => lang('QualityLogistics.return_inspections.s2_disp_notes_label'), 'max' => 255])]
            );
        }
        if ($dispNotes === '') {
            $dispNotes = 'Disposisi hasil retur defect (' . $defectClass . ')';
        }

        $this->db->transException(true)->transStart();

        $irrId = (int) $this->irrModel->insert([
            'ir_return_number'         => $irrNumber,
            'sales_return_id'          => $salesReturnId,
            'return_receipt_id'        => $returnReceiptId,
            'defect_classification'    => $defectClass,
            'physical_condition_notes' => $fullNotes,
            'inspector_id'             => $actorId,
            'inspected_at'             => $nowIso,
            'created_at'               => $nowIso,
        ], true);

        if ($dispositionAction === 'DIJUAL_KEMBALI') {
            $dispId = (int) $this->dispositionModel->insert([
                'inspection_report_id' => null,
                'return_inspection_id' => $irrId,
                'batch_id'             => $batchId,
                'item_id'              => $itemId,
                'qty_disposed'         => $qtyDisposed,
                'disposition_type'     => 'DIJUAL_KEMBALI',
                'disposition_notes'    => mb_substr($dispNotes, 0, 255),
                'decided_by'           => $actorId,
                'decided_at'           => $nowIso,
            ], true);

            // API-14: tandai batch WH-DEFECT sebagai SIAP_JUAL_REJECT
            $this->batchDisposition->markSellableReject($batchId, [
                'reject_disposition_id' => $dispId,
                'source_type'           => 'IR_RETUR',
                'disposition_type'      => 'DIJUAL_KEMBALI',
                'disposition_notes'     => mb_substr($dispNotes, 0, 255),
                'decided_by'            => $actorId,
            ], $requestMeta['idempotency_key'] ?? null);
        }

        $this->auditLog->record([
            'event_category'  => 'TRANSACTION',
            'domain_code'     => 'D4',
            'action'          => 'CREATE_IRR',
            'status'          => 'SUCCESS',
            'entity_type'     => 'return_inspections',
            'entity_id'       => $irrId,
            'entity_label'    => $irrNumber,
            'document_number' => $irrNumber,
            'user_id'         => $actorId,
            'role_code'       => (string) ($actor['role_code'] ?? 'qc_inspector'),
            'ip_address'      => (string) ($requestMeta['ip_address'] ?? '127.0.0.1'),
            'user_agent'      => (string) ($requestMeta['user_agent'] ?? ''),
            'source'          => 'app',
            'new_values'      => [
                'ir_return_number'   => $irrNumber,
                'sales_return_id'    => $salesReturnId,
                'return_receipt_id'  => $returnReceiptId,
                'disposition_action' => $dispositionAction,
            ],
        ]);

        $this->db->transComplete();

        return $this->irrModel->find($irrId) ?? ['id' => $irrId, 'ir_return_number' => $irrNumber];
    }

    /**
     * Resolusi bukti IR historis untuk klaim retur (via ir_evidence_id atau pelacakan batch DO asal).
     *
     * @param array<string, mixed>      $sr
     * @param array<int, array<string, mixed>> $cache
     *
     * @return array<string, mixed>|null
     */
    private function resolveHistoricalIrForReturn(array $sr, array &$cache): ?array
    {
        $irId = (int) ($sr['ir_evidence_id'] ?? 0);

        if ($irId <= 0) {
            $doId = (int) ($sr['delivery_order_id'] ?? 0);
            if ($doId > 0) {
                $row = $this->db->query(
                    <<<'SQL'
                    SELECT irc.inspection_report_id AS id
                    FROM do_dispatch_allocations dda
                    INNER JOIN ir_receipt_items iri ON iri.batch_id = dda.batch_id
                    INNER JOIN ir_receipts irc ON irc.id = iri.ir_receipt_id
                    WHERE dda.delivery_order_id = ?
                      AND irc.inspection_report_id IS NOT NULL
                    ORDER BY irc.inspection_report_id DESC
                    LIMIT 1
                    SQL,
                    [$doId]
                )->getRowArray();

                if ($row !== null) {
                    $irId = (int) ($row['id'] ?? 0);
                }
            }
        }

        if ($irId <= 0) {
            $firstItem = is_array($sr['items'] ?? null) && isset($sr['items'][0]) ? $sr['items'][0] : [];
            $itemId    = (int) ($firstItem['item_id'] ?? 0);
            if ($itemId > 0) {
                $row = $this->db->query(
                    <<<'SQL'
                    SELECT ir.id
                    FROM inspection_reports ir
                    INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
                    INNER JOIN production_orders po ON po.id = pr.pro_id
                    WHERE po.item_fg_id = ?
                    ORDER BY ir.inspected_at DESC, ir.id DESC
                    LIMIT 1
                    SQL,
                    [$itemId]
                )->getRowArray();

                if ($row !== null) {
                    $irId = (int) ($row['id'] ?? 0);
                }
            }
        }

        if ($irId <= 0) {
            return null;
        }

        if (! isset($cache[$irId])) {
            try {
                $cache[$irId] = $this->irQuery->getEvidence($irId);
            } catch (DomainValidationException) {
                return null;
            }
        }

        return $cache[$irId];
    }

    /**
     * @param array<string, mixed> $actor
     */
    private function requireQcInspector(array $actor): void
    {
        $role = strtolower(trim((string) ($actor['role_code'] ?? '')));
        if ($role !== 'qc_inspector') {
            throw new QcValidationException(
                'VAL-003',
                'Akses ditolak. Hanya QC Inspector yang berwenang melakukan verifikasi dan input Inspeksi Retur (IRR).',
                [],
                403
            );
        }
    }

    private function normalizeDecimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $str = str_replace([',', ' '], ['.', ''], trim((string) $value));
        if (! is_numeric($str)) {
            return null;
        }

        return number_format((float) $str, self::SCALE, '.', '');
    }
}

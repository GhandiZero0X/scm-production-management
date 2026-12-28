<?php

declare(strict_types=1);

namespace App\Modules\D4\Controllers;

use App\Controllers\BaseController;
use App\Libraries\ExcelExportService;
use App\Models\D4\QcParameterModel;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D4\Exceptions\QcValidationException;
use App\Modules\D4\Services\D4PdfService;
use App\Modules\D4\Services\QcLineInspectionService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

class QcLineInspectionController extends BaseController
{
    private QcParameterModel $qcParameterModel;
    private QcLineInspectionService $qcLineService;

    public function __construct()
    {
        $this->qcParameterModel = new QcParameterModel();
        $this->qcLineService    = Services::qcLineInspection();
    }

    /**
     * Halaman daftar Work Order siap inspeksi, antrean inspeksi ulang, & riwayat QCI (D4).
     */
    public function index(): string
    {
        $actor             = $this->resolveActor();
        $workOrders        = $this->qcLineService->getPendingWorkOrders();
        $recheckQueue      = $this->qcLineService->getRecheckQueue();
        $historyList       = $this->qcLineService->getHistoryList();
        $pendingBadgeCount = $this->qcLineService->countPendingBadge();

        $activeTab = (string) ($this->request->getGet('tab') ?? 'list-wo');
        if (! in_array($activeTab, ['list-wo', 'recheck-qci', 'history-qci'], true)) {
            $activeTab = 'list-wo';
        }

        return view('qc/line_inspections/index', [
            'title'             => lang('QualityLogistics.line_inspections.index_page_title'),
            'domainCode'        => 'D4',
            'activeMenu'        => 'qc_line',
            'roleCode'          => $actor['role_code'],
            'userName'          => $actor['full_name'],
            'canInspect'        => $this->canPerformInspection($actor['role_code']),
            'notifCount'        => count($recheckQueue),
            'badges'            => [
                'pending_qc_line' => $pendingBadgeCount,
            ],
            'breadcrumbs'       => [
                ['label' => lang('QualityLogistics.line_inspections.bc_group'), 'url' => null],
                ['label' => lang('QualityLogistics.line_inspections.index_title'), 'url' => null],
            ],
            'activeTab'         => $activeTab,
            'workOrders'        => $workOrders,
            'recheckQueue'      => $recheckQueue,
            'historyList'       => $historyList,
            'pendingBadgeCount' => $pendingBadgeCount,
        ]);
    }

    /**
     * Halaman Form Input Inspeksi QC untuk Work Order tertentu yang dipilih dari List.
     */
    public function inspect(int $workOrderId): string|ResponseInterface
    {
        $actor      = $this->resolveActor();
        $selectedWo = $this->qcLineService->getWorkOrderForInspection($workOrderId);

        if ($selectedWo === null) {
            return redirect()->to(site_url('qc/line-inspections'))
                ->with('error', lang('QualityLogistics.line_inspections.flash_not_found'));
        }

        if ($selectedWo['qc_status'] === 'LULUS') {
            return redirect()->to(site_url('qc/line-inspections?tab=history-qci'))
                ->with('error', lang('QualityLogistics.line_inspections.flash_already_passed', ['wo' => (string) $selectedWo['wo_number']]));
        }

        $stageParams       = $this->qcParameterModel->getActiveGroupedByLineStage();
        $qcConsumables     = $this->qcConsumablesForWorkOrder($workOrderId);
        $recheckQueue      = $this->qcLineService->getRecheckQueue();
        $nextQciNumber     = $this->qcLineService->previewNextQciNumber();
        $pendingBadgeCount = $this->qcLineService->countPendingBadge();
        $nowWib            = \App\Libraries\AppClock::nowWib();

        return view('qc/line_inspections/inspect', [
            'title'          => lang('QualityLogistics.line_inspections.inspect_page_title', ['wo' => (string) $selectedWo['wo_number']]),
            'domainCode'     => 'D4',
            'activeMenu'     => 'qc_line',
            'roleCode'       => $actor['role_code'],
            'userName'       => $actor['full_name'],
            'canInspect'     => $this->canPerformInspection($actor['role_code']),
            'notifCount'     => count($recheckQueue),
            'badges'         => [
                'pending_qc_line' => $pendingBadgeCount,
            ],
            'breadcrumbs'    => [
                ['label' => lang('QualityLogistics.line_inspections.bc_group'), 'url' => null],
                ['label' => lang('QualityLogistics.line_inspections.index_title'), 'url' => site_url('qc/line-inspections')],
                ['label' => $selectedWo['wo_number'], 'url' => null],
            ],
            'selectedWo'     => $selectedWo,
            'qcConsumables'  => $qcConsumables,
            'stageParams'    => $stageParams[$selectedWo['wo_type']] ?? [],
            'nextQciNumber'  => $nextQciNumber,
            'currentTimeFmt' => $nowWib->format('d/m/Y H:i'),
        ]);
    }

    /**
     * Endpoint JSON untuk menyegarkan daftar WO, antrean inspeksi ulang, dan riwayat QCI.
     */
    public function data(): ResponseInterface
    {
        $filters = [
            'wo_type'       => (string) ($this->request->getGet('wo_type') ?? ''),
            'result_status' => (string) ($this->request->getGet('result_status') ?? ''),
            'search'        => (string) ($this->request->getGet('search') ?? ''),
        ];

        return $this->response->setJSON([
            'status'              => 'success',
            'work_orders'         => $this->qcLineService->getPendingWorkOrders(),
            'recheck_queue'       => $this->qcLineService->getRecheckQueue(),
            'history_list'        => $this->qcLineService->getHistoryList($filters),
            'next_qci_number'     => $this->qcLineService->previewNextQciNumber(),
            'pending_badge_count' => $this->qcLineService->countPendingBadge(),
            'csrf_hash'           => csrf_hash(),
        ]);
    }

    /**
     * Posting hasil inspeksi QC lini Work Order (L1/L2/L3).
     */
    public function store(): ResponseInterface
    {
        $actor = $this->resolveActor();
        if (! $this->canPerformInspection($actor['role_code'])) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'    => 'error',
                'message'   => lang('QualityLogistics.line_inspections.flash_no_access'),
                'csrf_hash' => csrf_hash(),
            ]);
        }

        $payload = $this->request->getJSON(true);
        if (! is_array($payload)) {
            $payload = $this->request->getPost();
        }

        try {
            $created = $this->qcLineService->postInspection(
                $payload,
                $actor,
                [
                    'ip_address' => $this->request->getIPAddress(),
                    'user_agent' => (string) $this->request->getUserAgent(),
                ]
            );

            $statusLabel = $created['result_status'] === 'LULUS'
                ? lang('QualityLogistics.line_inspections.status_pass')
                : lang('QualityLogistics.line_inspections.status_fail_rework');

            return $this->response->setStatusCode(201)->setJSON([
                'status'              => 'success',
                'message'             => lang('QualityLogistics.line_inspections.flash_posted', [
                    'qci'    => (string) $created['inspection_number'],
                    'status' => $statusLabel,
                ]),
                'data'                => $created,
                'work_orders'         => $this->qcLineService->getPendingWorkOrders(),
                'recheck_queue'       => $this->qcLineService->getRecheckQueue(),
                'history_list'        => $this->qcLineService->getHistoryList(),
                'next_qci_number'     => $this->qcLineService->previewNextQciNumber(),
                'pending_badge_count' => $this->qcLineService->countPendingBadge(),
                'csrf_hash'           => csrf_hash(),
            ]);
        } catch (QcValidationException $e) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'    => 'error',
                'message'   => $e->getMessage(),
                'errors'    => $e->getErrors(),
                'csrf_hash' => csrf_hash(),
            ]);
        } catch (DomainValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'errors'     => $e->getErrors(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (\App\Modules\D3\Exceptions\DomainValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'errors'     => $e->getErrors(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (InvalidArgumentException $e) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'    => 'error',
                'message'   => $e->getMessage(),
                'csrf_hash' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            log_message('error', '[QcLineInspectionController::store] ' . $e->getMessage());

            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'message'   => lang('QualityLogistics.line_inspections.flash_tx_failed'),
                'csrf_hash' => csrf_hash(),
            ]);
        }
    }

    /**
     * Ekspor Riwayat Inspeksi QC Lini WO ke format Excel (.xlsx).
     */
    public function exportExcel(): ResponseInterface
    {
        $filters = [
            'wo_type'       => (string) ($this->request->getGet('wo_type') ?? ''),
            'result_status' => (string) ($this->request->getGet('result_status') ?? ''),
            'search'        => (string) ($this->request->getGet('search') ?? ''),
        ];

        $historyList = $this->qcLineService->getHistoryList($filters);
        $actor       = $this->resolveActor();
        $this->qcLineService->recordExportLog('XLSX', $filters, count($historyList), $actor, [
            'ip_address' => $this->request->getIPAddress(),
            'user_agent' => (string) $this->request->getUserAgent(),
        ]);

        $headers = [
            'Nomor QCI',
            'Nomor WO',
            'Tahap Lini',
            'Nomor PRO',
            'Batch',
            'Produk Jadi',
            'Urutan Cek',
            'Status Hasil',
            'Sampel L3 Min (g)',
            'Sampel L3 Avg (g)',
            'Ringkasan Parameter',
            'Perlengkapan QC Terpakai',
            'Catatan Temuan',
            'Inspektur',
            'Waktu Inspeksi',
        ];

        $dataRows = [];
        foreach ($historyList as $row) {
            $qcUsedList = [];
            foreach ((array) ($row['qc_consumables'] ?? []) as $qc) {
                $qcUsedList[] = trim((string) ($qc['item_code'] ?? '') . ' ' . (string) ($qc['qty_used'] ?? '0') . ' ' . (string) ($qc['unit_code'] ?? ''));
            }
            $rawStatus = strtoupper((string) ($row['result_status'] ?? ''));
            $statusLabel = match ($rawStatus) {
                'LULUS'       => lang('QualityLogistics.line_inspections.status_pass'),
                'TIDAK_LULUS' => lang('QualityLogistics.line_inspections.status_fail'),
                default       => $rawStatus,
            };
            $dataRows[] = [
                (string) ($row['inspection_number'] ?? ''),
                (string) ($row['wo_number'] ?? ''),
                (string) ($row['wo_type'] ?? '') . ' - ' . (string) ($row['level_name'] ?? ''),
                (string) ($row['pro_number'] ?? ''),
                ($row['batch_number'] ?? '') !== '' ? (string) $row['batch_number'] : '-',
                (string) ($row['fg_code'] ?? '') . ' - ' . (string) ($row['fg_name'] ?? ''),
                'Cek ke-' . (string) ($row['check_sequence'] ?? ''),
                $statusLabel,
                ($row['sample_weight_min_g'] ?? null) !== null && $row['sample_weight_min_g'] !== '' ? (string) $row['sample_weight_min_g'] : '-',
                ($row['sample_weight_avg_g'] ?? null) !== null && $row['sample_weight_avg_g'] !== '' ? (string) $row['sample_weight_avg_g'] : '-',
                (string) ($row['param_summary'] ?? ''),
                $qcUsedList !== [] ? implode('; ', $qcUsedList) : '-',
                ($row['notes'] ?? '') !== '' ? (string) $row['notes'] : '-',
                (string) ($row['inspector_name'] ?? ''),
                (string) ($row['inspected_at_fmt'] ?? ''),
            ];
        }

        $excel    = new ExcelExportService();
        $content  = $excel->generate('Inspeksi QC Lini WO', $headers, $dataRows, []);
        $filename = 'riwayat_inspeksi_qc_lini_wo_' . \App\Libraries\AppClock::fileTimestampWib() . '.xlsx';

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', ExcelExportService::MIME_XLSX)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->setBody($content);
    }

    public function exportCsv(): ResponseInterface
    {
        return $this->exportExcel();
    }

    /**
     * Ekspor PDF Riwayat Inspeksi QC Lini WO menggunakan Dompdf.
     */
    public function exportPdf(): ResponseInterface
    {
        $filters = [
            'wo_type'       => (string) ($this->request->getGet('wo_type') ?? ''),
            'result_status' => (string) ($this->request->getGet('result_status') ?? ''),
            'search'        => (string) ($this->request->getGet('search') ?? ''),
        ];

        $historyList = $this->qcLineService->getHistoryList($filters);
        $actor       = $this->resolveActor();
        $this->qcLineService->recordExportLog('PDF', $filters, count($historyList), $actor, [
            'ip_address' => $this->request->getIPAddress(),
            'user_agent' => (string) $this->request->getUserAgent(),
        ]);

        $nowWib = \App\Libraries\AppClock::nowWib();
        $html   = view('qc/line_inspections/pdf', [
            'title'       => 'Laporan Inspeksi QC Lini Work Order — PT Jatim Food Nusantara',
            'historyList' => $historyList,
            'filters'     => $filters,
            'printedBy'   => $actor['full_name'],
            'printedAt'   => $nowWib->format('d/m/Y H:i') . ' WIB',
            'logoDataUri' => D4PdfService::logoDataUri(),
        ]);

        $filename = 'laporan_inspeksi_qc_lini_' . \App\Libraries\AppClock::fileTimestampWib() . '.pdf';

        return D4PdfService::responseInline($this->response, $html, $filename, 'A4', 'landscape');
    }

    /**
     * Cetak hasil Inspeksi Per Lini WO individual (GET /qc/line-inspections/{id}/print).
     */
    public function printReport(int $qciId): string|ResponseInterface
    {
        $history = $this->qcLineService->getHistoryList([]);
        $record  = null;
        foreach ($history as $row) {
            if ((int) ($row['id'] ?? 0) === $qciId) {
                $record = $row;
                break;
            }
        }

        if ($record === null) {
            return redirect()->to(site_url('qc/line-inspections'))
                ->with('error', lang('QualityLogistics.line_inspections.flash_doc_not_found'));
        }

        $actor  = $this->resolveActor();
        $nowWib = \App\Libraries\AppClock::formatDisplayWib(\App\Libraries\AppClock::nowWib(), 'd/m/Y H:i') . ' WIB';

        if ((string) ($this->request->getGet('format') ?? '') === 'pdf') {
            $html = view('qc/line_inspections/pdf_detail', [
                'title'       => lang('QualityLogistics.line_inspections.pdf_detail_title', ['qci' => (string) ($record['inspection_number'] ?? '')]),
                'record'      => $record,
                'printedBy'   => $actor['full_name'] !== '' ? $actor['full_name'] : 'QC Inspector',
                'printedAt'   => $nowWib,
                'logoDataUri' => D4PdfService::logoDataUri(),
            ]);

            $filename  = 'inspeksi_lini_' . ($record['inspection_number'] ?? ('qci_' . $qciId)) . '.pdf';
            $canonical = [
                'entity'            => 'wo_qc_inspections',
                'id'                => $qciId,
                'inspection_number' => (string) ($record['inspection_number'] ?? ''),
                'result_status'     => (string) ($record['result_status'] ?? ''),
                'inspected_at'      => (string) ($record['inspected_at'] ?? ''),
                'updated_at'        => (string) ($record['updated_at'] ?? ''),
            ];
            $issued = (new \App\Services\DocumentVerificationService())->issueOrGetPdf(
                'wo_qc_inspections',
                $qciId,
                (string) ($record['inspection_number'] ?? ('QCI-' . $qciId)),
                $canonical,
                static fn(): string => D4PdfService::renderHtml($html, 'A4', 'portrait'),
                (int) ($actor['id'] ?? 0) ?: null
            );

            return D4PdfService::responseInlineBytes($this->response, $issued['bytes'], $filename);
        }

        return view('qc/line_inspections/print', [
            'title'       => lang('QualityLogistics.line_inspections.print_page_title', ['qci' => (string) ($record['inspection_number'] ?? '')]),
            'domainCode'  => 'D4',
            'activeMenu'  => 'qc_inspections',
            'roleCode'    => $actor['role_code'],
            'userName'    => $actor['full_name'],
            'breadcrumbs' => [
                ['label' => lang('QualityLogistics.line_inspections.bc_print_group'), 'url' => null],
                ['label' => lang('QualityLogistics.line_inspections.bc_print_list'), 'url' => site_url('qc/line-inspections')],
                ['label' => lang('QualityLogistics.line_inspections.bc_print_leaf'), 'url' => null],
            ],
            'record'      => $record,
            'printedBy'   => $actor['full_name'] !== '' ? $actor['full_name'] : 'QC Inspector',
            'printedAt'   => $nowWib,
        ]);
    }

    /**
     * Perlengkapan QC WO ini untuk form inspeksi. Hanya qty operasional,
     * tanpa harga atau HPP.
     *
     * @return list<array<string, mixed>>
     */
    private function qcConsumablesForWorkOrder(int $workOrderId): array
    {
        try {
            $rows = \Config\Database::connect()->query(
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
                'item_id' => (int) $row['item_id'],
                'item_code' => (string) $row['item_code'],
                'item_name' => (string) $row['item_name'],
                'unit_code' => (string) $row['unit_code'],
                'usage_basis' => $basis,
                'usage_basis_label' => $basis === 'PER_BATCH'
                    ? lang('QualityLogistics.line_inspections.basis_per_batch')
                    : lang('QualityLogistics.line_inspections.basis_per_inspection'),
                'qty_standard' => $qtyStandard,
                'qty_reserve' => $qtyReserve,
                'qty_reserve_remaining' => $reserveRemaining,
                'qty_consumed' => $qtyConsumed,
                'qty_allocation_remaining' => $remaining,
                'qty_used_default' => $defaultUsed,
            ];
        }

        return $items;
    }

    /**
     * Identitas pengguna aktif dari session. Tanpa sesi tidak ada fallback
     * QC Inspector; route filter menolak lebih dulu.
     *
     * @return array{id: int, username: string, full_name: string, role_code: string}
     */
    private function resolveActor(): array
    {
        return [
            'id'        => (int) (session('user_id') ?? 0),
            'username'  => (string) (session('username') ?? ''),
            'full_name' => (string) (session('full_name') ?? ''),
            'role_code' => (string) (session('role_code') ?? ''),
        ];
    }

    private function canPerformInspection(string $roleCode): bool
    {
        return $roleCode === 'qc_inspector';
    }
}

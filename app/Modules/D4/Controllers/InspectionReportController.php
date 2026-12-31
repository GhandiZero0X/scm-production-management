<?php

declare(strict_types=1);

namespace App\Modules\D4\Controllers;

use App\Controllers\BaseController;
use App\Libraries\ExcelExportService;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D4\Exceptions\QcValidationException;
use App\Modules\D4\Services\D4PdfService;
use App\Modules\D4\Services\InspectionReportService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

class InspectionReportController extends BaseController
{
    private InspectionReportService $irService;

    public function __construct()
    {
        $this->irService = Services::inspectionReport();
    }

    /**
     * Halaman utama Laporan Inspeksi (IR) dengan 3 tab: Input IR Baru, Penyelesaian Hold, Daftar & Status IR.
     */
    public function index(): string
    {
        $activeTab = (string) ($this->request->getGet('tab') ?? 'list');
        if (! in_array($activeTab, ['create', 'hold', 'list'], true)) {
            $activeTab = 'list';
        }

        $selectedHoldIrId = (int) ($this->request->getGet('ir_id') ?? 0);
        $selectedProId    = (int) ($this->request->getGet('pro_result_id') ?? 0);

        return $this->renderWorkspace($activeTab, $selectedHoldIrId, $selectedProId);
    }

    public function create(): string
    {
        $selectedProId = (int) ($this->request->getGet('pro_result_id') ?? 0);

        return $this->renderWorkspace('create', 0, $selectedProId);
    }

    public function hold(?int $irId = null): string
    {
        return $this->renderWorkspace('hold', (int) ($irId ?? 0), 0);
    }

    /**
     * Endpoint JSON untuk memuat ulang KPI, daftar IR, antrean Hold, & PRO Result Pending QC.
     */
    public function data(): ResponseInterface
    {
        $filters = [
            'status'    => (string) ($this->request->getGet('status') ?? ''),
            'search'    => (string) ($this->request->getGet('search') ?? ''),
            'date_from' => (string) ($this->request->getGet('date_from') ?? ''),
            'date_to'   => (string) ($this->request->getGet('date_to') ?? ''),
            'limit'     => (int) ($this->request->getGet('limit') ?? 100),
        ];

        return $this->response->setJSON([
            'status'             => 'ok',
            'kpis'               => $this->irService->getDashboardKpis(),
            'irList'             => $this->irService->getIrList($filters),
            'holdPendingIrs'     => $this->irService->getHoldPendingIrs(),
            'pendingProResults'  => $this->irService->getPendingProResults(),
            'csrf_hash'          => csrf_hash(),
        ]);
    }

    /**
     * Posting Laporan Inspeksi (IR) baru (POST /qc/inspection-reports).
     */
    public function store(): ResponseInterface
    {
        $actor = $this->resolveActor();
        if (! $this->canManageIr($actor['role_code'])) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'     => 'error',
                'error_code' => 'AUTH-003',
                'message'    => lang('QualityLogistics.inspection_reports.flash_store_denied'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }

        $payload = $this->readRequestPayload();

        try {
            $created = $this->irService->createIr($payload, $actor, [
                'ip_address'      => (string) $this->request->getIPAddress(),
                'user_agent'      => (string) $this->request->getUserAgent()->getAgentString(),
                'idempotency_key' => $this->request->getHeaderLine('Idempotency-Key') ?: null,
            ]);

            return $this->response->setStatusCode(201)->setJSON([
                'status'            => 'ok',
                'message'           => lang('QualityLogistics.inspection_reports.flash_store_ok', ['ir' => (string) ($created['ir_number'] ?? '')]),
                'data'              => $created,
                'kpis'              => $this->irService->getDashboardKpis(),
                'irList'            => $this->irService->getIrList(),
                'holdPendingIrs'    => $this->irService->getHoldPendingIrs(),
                'pendingProResults' => $this->irService->getPendingProResults(),
                'csrf_hash'         => csrf_hash(),
            ]);
        } catch (QcValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'errors'     => $e->getErrors(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (DomainValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            log_message('error', '[InspectionReportController::store] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'SYS-500',
                'message'    => lang('QualityLogistics.validation.server_error'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }
    }

    /**
     * Penyelesaian stok Hold (POST /qc/inspection-reports/{id}/resolve-hold).
     */
    public function resolveHold(int $irId): ResponseInterface
    {
        $actor = $this->resolveActor();
        if (! $this->canManageIr($actor['role_code'])) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'     => 'error',
                'error_code' => 'AUTH-003',
                'message'    => lang('QualityLogistics.inspection_reports.flash_hold_denied'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }

        $payload = $this->readRequestPayload();

        try {
            $updated = $this->irService->resolveHold($irId, $payload, $actor, [
                'ip_address'      => (string) $this->request->getIPAddress(),
                'user_agent'      => (string) $this->request->getUserAgent()->getAgentString(),
                'idempotency_key' => $this->request->getHeaderLine('Idempotency-Key') ?: null,
            ]);

            return $this->response->setStatusCode(200)->setJSON([
                'status'         => 'ok',
                'message'        => lang('QualityLogistics.inspection_reports.flash_hold_ok', ['ir' => (string) ($updated['ir_number'] ?? '')]),
                'data'           => $updated,
                'kpis'           => $this->irService->getDashboardKpis(),
                'irList'         => $this->irService->getIrList(),
                'holdPendingIrs' => $this->irService->getHoldPendingIrs(),
                'csrf_hash'      => csrf_hash(),
            ]);
        } catch (QcValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'errors'     => $e->getErrors(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (DomainValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            log_message('error', '[InspectionReportController::resolveHold] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'SYS-500',
                'message'    => lang('QualityLogistics.validation.server_error'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }
    }

    /**
     * Ekspor Laporan Inspeksi (IR) ke format Excel (.xlsx).
     */
    public function exportExcel(): ResponseInterface
    {
        $actor   = $this->resolveActor();
        $filters = [
            'status'    => (string) ($this->request->getGet('status') ?? ''),
            'search'    => (string) ($this->request->getGet('search') ?? ''),
            'date_from' => (string) ($this->request->getGet('date_from') ?? ''),
            'date_to'   => (string) ($this->request->getGet('date_to') ?? ''),
            'limit'     => 200,
        ];

        $rows = $this->irService->getIrList($filters);

        $this->irService->recordExportLog('XLSX', $filters, count($rows), $actor, [
            'ip_address' => (string) $this->request->getIPAddress(),
            'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
        ]);

        // Kumpulkan seluruh parameter FINAL_IR unik agar masing-masing menjadi kolom terpisah
        $paramColumns = [];
        foreach ($rows as $r) {
            foreach ((array) ($r['parameters'] ?? []) as $p) {
                $pKey = (string) ($p['param_code'] ?? $p['param_name'] ?? '');
                if ($pKey !== '' && ! isset($paramColumns[$pKey])) {
                    $paramColumns[$pKey] = (string) ($p['param_name'] ?? $p['param_code'] ?? $pKey);
                }
            }
        }

        $headers = [
            lang('QualityLogistics.inspection_reports.excel_h_ir_no'),
            lang('QualityLogistics.inspection_reports.excel_h_pro_no'),
            lang('QualityLogistics.inspection_reports.excel_h_item_code'),
            lang('QualityLogistics.inspection_reports.excel_h_item_name'),
            lang('QualityLogistics.inspection_reports.excel_h_qty_insp'),
            lang('QualityLogistics.inspection_reports.excel_h_qty_acc'),
            lang('QualityLogistics.inspection_reports.excel_h_qty_hold_init'),
            lang('QualityLogistics.inspection_reports.excel_h_qty_hold_rem'),
            lang('QualityLogistics.inspection_reports.excel_h_qty_rej'),
        ];
        foreach ($paramColumns as $paramLabel) {
            $headers[] = $paramLabel;
        }
        $headers[] = lang('QualityLogistics.inspection_reports.excel_h_status');
        $headers[] = lang('QualityLogistics.inspection_reports.excel_h_inspector');
        $headers[] = lang('QualityLogistics.inspection_reports.excel_h_insp_time');
        $headers[] = lang('QualityLogistics.inspection_reports.excel_h_hold_notes');

        $dataRows = [];
        foreach ($rows as $r) {
            $rowParamMap = [];
            foreach ((array) ($r['parameters'] ?? []) as $p) {
                $pKey = (string) ($p['param_code'] ?? $p['param_name'] ?? '');
                if ($pKey !== '') {
                    $val = trim((string) ($p['recorded_value_text'] ?? ''));
                    $rowParamMap[$pKey] = $val !== '' ? $val : '-';
                }
            }

            $excelRow = [
                (string) ($r['ir_number'] ?? ''),
                (string) ($r['pro_number'] ?? ''),
                (string) ($r['item_code'] ?? ''),
                (string) ($r['item_name'] ?? ''),
                $r['qty_inspected'] ?? 0,
                $r['qty_accepted'] ?? 0,
                $r['qty_hold'] ?? 0,
                $r['qty_hold_remaining'] ?? 0,
                $r['qty_rejected'] ?? 0,
            ];
            foreach (array_keys($paramColumns) as $pKey) {
                $excelRow[] = $rowParamMap[$pKey] ?? '-';
            }
            $rawStatus = (string) ($r['status'] ?? '');
            $statusLabel = match ($rawStatus) {
                'Posted'       => lang('QualityLogistics.inspection_reports.status_posted'),
                'Hold Pending' => lang('QualityLogistics.inspection_reports.status_hold_pending'),
                'Closed'       => lang('QualityLogistics.inspection_reports.status_closed'),
                default        => $rawStatus,
            };
            $excelRow[] = $statusLabel;
            $excelRow[] = (string) ($r['inspector_name'] ?? '');
            $excelRow[] = (string) ($r['inspected_at'] ?? '');
            $excelRow[] = (string) ($r['hold_notes'] ?? '');

            $dataRows[] = $excelRow;
        }

        $excel    = new ExcelExportService();
        $content  = $excel->generate(lang('QualityLogistics.inspection_reports.excel_sheet_name'), $headers, $dataRows, [4, 5, 6, 7, 8]);
        $filename = 'laporan_inspeksi_ir_' . \App\Libraries\AppClock::fileTimestampWib() . '.xlsx';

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
     * Ekspor PDF Laporan Inspeksi (IR) menggunakan Dompdf.
     */
    public function exportPdf(): ResponseInterface
    {
        $actor   = $this->resolveActor();
        $filters = [
            'status'    => (string) ($this->request->getGet('status') ?? ''),
            'search'    => (string) ($this->request->getGet('search') ?? ''),
            'date_from' => (string) ($this->request->getGet('date_from') ?? ''),
            'date_to'   => (string) ($this->request->getGet('date_to') ?? ''),
            'limit'     => 200,
        ];

        $rows = $this->irService->getIrList($filters);
        $kpis = $this->irService->getDashboardKpis();

        $this->irService->recordExportLog('PDF', $filters, count($rows), $actor, [
            'ip_address' => (string) $this->request->getIPAddress(),
            'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
        ]);

        $nowWib = \App\Libraries\AppClock::formatDisplayWib(\App\Libraries\AppClock::nowWib(), 'd/m/Y H:i') . ' WIB';
        $html   = view('qc/inspection_reports/pdf', [
            'title'       => lang('QualityLogistics.inspection_reports.pdf_list_title'),
            'rows'        => $rows,
            'kpis'        => $kpis,
            'filters'     => $filters,
            'printedBy'   => $actor['full_name'],
            'printedAt'   => $nowWib,
            'logoDataUri' => D4PdfService::logoDataUri(),
        ]);

        $filename = 'laporan_inspeksi_ir_' . \App\Libraries\AppClock::fileTimestampWib() . '.pdf';

        return D4PdfService::responseInline($this->response, $html, $filename, 'A4', 'landscape');
    }

    /**
     * Cetak Laporan Inspeksi (IR) individual (GET /qc/inspection-reports/{id}/print).
     */
    public function printReport(int $irId): string|ResponseInterface
    {
        try {
            $ir = $this->irService->getIrDetail($irId);
        } catch (Throwable) {
            return redirect()->to(site_url('qc/inspection-reports'))
                ->with('error', lang('QualityLogistics.inspection_reports.flash_not_found'));
        }

        $actor  = $this->resolveActor();
        $nowWib = \App\Libraries\AppClock::formatDisplayWib(\App\Libraries\AppClock::nowWib(), 'd/m/Y H:i') . ' WIB';

        if ((string) ($this->request->getGet('format') ?? '') === 'pdf') {
            $html = view('qc/inspection_reports/pdf_detail', [
                'title'       => lang('QualityLogistics.inspection_reports.pdf_detail_title', ['ir' => (string) ($ir['ir_number'] ?? '')]),
                'ir'          => $ir,
                'printedBy'   => $actor['full_name'],
                'printedAt'   => $nowWib,
                'logoDataUri' => D4PdfService::logoDataUri(),
            ]);

            $filename  = 'laporan_inspeksi_' . ($ir['ir_number'] ?? ('ir_' . $irId)) . '.pdf';
            $canonical = [
                'entity'             => 'inspection_reports',
                'id'                 => $irId,
                'ir_number'          => (string) ($ir['ir_number'] ?? ''),
                'status'             => (string) ($ir['status'] ?? ''),
                'qty_accepted'       => (string) ($ir['qty_accepted'] ?? '0'),
                'qty_hold_remaining' => (string) ($ir['qty_hold_remaining'] ?? '0'),
                'qty_rejected'       => (string) ($ir['qty_rejected'] ?? '0'),
                'updated_at'         => (string) ($ir['updated_at'] ?? ''),
            ];
            $issued = (new \App\Services\DocumentVerificationService())->issueOrGetPdf(
                'inspection_reports',
                $irId,
                (string) ($ir['ir_number'] ?? ('IR-' . $irId)),
                $canonical,
                static fn(): string => D4PdfService::renderHtml($html, 'A4', 'portrait'),
                (int) ($actor['user_id'] ?? 0) ?: null
            );

            return D4PdfService::responseInlineBytes($this->response, $issued['bytes'], $filename);
        }

        return view('qc/inspection_reports/print', [
            'title'       => lang('QualityLogistics.inspection_reports.print_page_title', ['ir' => (string) ($ir['ir_number'] ?? '')]),
            'domainCode'  => 'D4',
            'activeMenu'  => 'qc_ir',
            'roleCode'    => $actor['role_code'],
            'userName'    => $actor['full_name'],
            'breadcrumbs' => [
                ['label' => lang('QualityLogistics.inspection_reports.breadcrumb_qc'), 'url' => null],
                ['label' => lang('QualityLogistics.inspection_reports.index_title'), 'url' => site_url('qc/inspection-reports')],
                ['label' => lang('QualityLogistics.inspection_reports.breadcrumb_print'), 'url' => null],
            ],
            'ir'          => $ir,
            'printedBy'   => $actor['full_name'],
            'printedAt'   => $nowWib,
        ]);
    }

    private function renderWorkspace(string $activeTab, int $selectedHoldIrId = 0, int $selectedProId = 0): string
    {
        $actor             = $this->resolveActor();
        $kpis              = $this->irService->getDashboardKpis();
        $irList            = $this->irService->getIrList();
        $holdPendingIrs    = $this->irService->getHoldPendingIrs();
        $pendingProResults = $this->irService->getPendingProResults();
        $finalIrParameters = $this->irService->getFinalIrParameters();
        $holdCheckParams   = $this->irService->getHoldCheckParameters();

        return view('qc/inspection_reports/index', [
            'title'             => lang('QualityLogistics.inspection_reports.page_title'),
            'domainCode'        => 'D4',
            'activeMenu'        => 'qc_ir',
            'roleCode'          => $actor['role_code'],
            'userName'          => $actor['full_name'],
            'canManageIr'       => $this->canManageIr($actor['role_code']),
            'notifCount'        => count($holdPendingIrs),
            'badges'            => [
                'pending_ir' => count($pendingProResults) + count($holdPendingIrs),
            ],
            'breadcrumbs'       => [
                ['label' => lang('QualityLogistics.inspection_reports.breadcrumb_domain'), 'url' => null],
                ['label' => lang('QualityLogistics.inspection_reports.index_title'), 'url' => null],
            ],
            'activeTab'         => $activeTab,
            'selectedHoldIrId'  => $selectedHoldIrId,
            'selectedProId'     => $selectedProId,
            'kpis'              => $kpis,
            'irList'            => $irList,
            'holdPendingIrs'    => $holdPendingIrs,
            'pendingProResults' => $pendingProResults,
            'finalIrParameters' => $finalIrParameters,
            'holdCheckParams'   => $holdCheckParams,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function readRequestPayload(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && $json !== []) {
            return $json;
        }

        $post = $this->request->getPost();
        return is_array($post) ? $post : [];
    }

    /**
     * @return array{user_id: int, full_name: string, role_code: string}
     */
    private function resolveActor(): array
    {
        $session = session();

        return [
            'user_id'   => (int) ($session->get('user_id') ?? 0),
            'full_name' => trim((string) ($session->get('full_name') ?? '')),
            'role_code' => trim((string) ($session->get('role_code') ?? '')),
        ];
    }

    private function canManageIr(string $roleCode): bool
    {
        return $roleCode === 'qc_inspector';
    }
}

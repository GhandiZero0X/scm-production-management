<?php

declare(strict_types=1);

namespace App\Modules\D4\Controllers;

use App\Controllers\BaseController;
use App\Libraries\ExcelExportService;
use App\Modules\D1\Exceptions\DomainValidationException as D1DomainValidationException;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D4\Exceptions\QcValidationException;
use App\Modules\D4\Services\D4PdfService;
use App\Modules\D4\Services\ReturnInspectionService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Modules\Core\Exceptions\DomainValidationException as CoreDomainValidationException;
use Throwable;

class ReturnInspectionController extends BaseController
{
    private ReturnInspectionService $irrService;

    public function __construct()
    {
        $this->irrService = Services::returnInspection();
    }

    /**
     * Halaman utama Daftar & Form Inspeksi Barang Retur (IRR).
     */
    public function index(): string
    {
        $activeTab = (string) ($this->request->getGet('tab') ?? 'list');
        if (! in_array($activeTab, ['list', 'stage1', 'stage2'], true)) {
            $activeTab = 'list';
        }

        $selectedReturnId = (int) ($this->request->getGet('sales_return_id') ?? 0);

        return $this->renderWorkspace($activeTab, $selectedReturnId);
    }

    /**
     * Endpoint JSON untuk memuat ulang data IRR.
     */
    public function data(): ResponseInterface
    {
        $dashboard = $this->irrService->getDashboardData();

        return $this->response->setJSON([
            'status'    => 'ok',
            'data'      => $dashboard,
            'csrf_hash' => csrf_hash(),
        ]);
    }

    /**
     * Tahap 1: Verifikasi IR Historis (POST /qc/return-inspections/stage-1/{salesReturnId}).
     */
    public function verifyStage1(int $salesReturnId): ResponseInterface
    {
        $actor = $this->resolveActor();
        if (! $this->canManageIrr($actor['role_code'])) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'     => 'error',
                'error_code' => 'VAL-003',
                'message'    => lang('QualityLogistics.return_inspections.flash_s1_denied'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }

        $payload = $this->readRequestPayload();

        try {
            $updated = $this->irrService->verifyStage1($salesReturnId, $payload, $actor, [
                'ip_address'      => (string) $this->request->getIPAddress(),
                'user_agent'      => (string) $this->request->getUserAgent()->getAgentString(),
                'idempotency_key' => $this->request->getHeaderLine('Idempotency-Key') ?: null,
            ]);

            $dashboard = $this->irrService->getDashboardData();

            return $this->response->setStatusCode(200)->setJSON([
                'status'    => 'ok',
                'message'   => lang('QualityLogistics.return_inspections.flash_s1_ok', [
                    'ret'    => (string) ($updated['return_number'] ?? ''),
                    'status' => (string) ($updated['new_status'] ?? ''),
                ]),
                'data'      => $updated,
                'dashboard' => $dashboard,
                'csrf_hash' => csrf_hash(),
            ]);
        } catch (QcValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'errors'     => $e->getErrors(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (DomainValidationException | D1DomainValidationException | CoreDomainValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            log_message('error', '[ReturnInspectionController::verifyStage1] ' . $e->getMessage());

            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'SYS-500',
                'message'    => lang('QualityLogistics.return_inspections.flash_s1_err'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }
    }

    /**
     * Tahap 2: Simpan Pemeriksaan Fisik Retur IRR (POST /qc/return-inspections).
     */
    public function store(): ResponseInterface
    {
        $actor = $this->resolveActor();
        if (! $this->canManageIrr($actor['role_code'])) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'     => 'error',
                'error_code' => 'VAL-003',
                'message'    => lang('QualityLogistics.return_inspections.flash_store_denied'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }

        $payload = $this->readRequestPayload();

        try {
            $created   = $this->irrService->createReturnInspection($payload, $actor, [
                'ip_address'      => (string) $this->request->getIPAddress(),
                'user_agent'      => (string) $this->request->getUserAgent()->getAgentString(),
                'idempotency_key' => $this->request->getHeaderLine('Idempotency-Key') ?: null,
            ]);
            $dashboard = $this->irrService->getDashboardData();

            return $this->response->setStatusCode(201)->setJSON([
                'status'    => 'ok',
                'message'   => lang('QualityLogistics.return_inspections.flash_store_ok', ['irr' => (string) ($created['ir_return_number'] ?? '')]),
                'data'      => $created,
                'dashboard' => $dashboard,
                'csrf_hash' => csrf_hash(),
            ]);
        } catch (QcValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'errors'     => $e->getErrors(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (DomainValidationException | D1DomainValidationException | CoreDomainValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            log_message('error', '[ReturnInspectionController::store] ' . $e->getMessage());

            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'SYS-500',
                'message'    => lang('QualityLogistics.return_inspections.flash_store_err'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }
    }

    /**
     * Ekspor Excel (.xlsx) Daftar & Status Inspeksi Barang Retur (IRR).
     */
    public function exportExcel(): ResponseInterface
    {
        $dashboard = $this->irrService->getDashboardData();
        $rows      = $dashboard['rows'] ?? [];
        $actor     = $this->resolveActor();

        $headers = [
            lang('QualityLogistics.return_inspections.excel_h_ret_no'),
            lang('QualityLogistics.return_inspections.excel_h_irr_no'),
            lang('QualityLogistics.return_inspections.excel_h_customer'),
            lang('QualityLogistics.return_inspections.excel_h_product'),
            lang('QualityLogistics.return_inspections.excel_h_qty'),
            lang('QualityLogistics.return_inspections.excel_h_rr'),
            lang('QualityLogistics.return_inspections.excel_h_status'),
            lang('QualityLogistics.return_inspections.excel_h_disp'),
            lang('QualityLogistics.return_inspections.excel_h_defect'),
            lang('QualityLogistics.return_inspections.excel_h_phys_notes'),
            lang('QualityLogistics.return_inspections.excel_h_inspector'),
            lang('QualityLogistics.return_inspections.excel_h_insp_time'),
        ];

        $dataRows = [];
        foreach ($rows as $r) {
                $rr  = $r['return_receipt'] ?? null;
            $irr = $r['return_inspection'] ?? null;
            $rawRetStatus = (string) ($r['status'] ?? '');
            $retStatusLabel = match ($rawRetStatus) {
                'Pending QC'              => lang('QualityLogistics.return_inspections.status_pending_qc_short'),
                'Verified Defect'         => lang('QualityLogistics.return_inspections.status_verified_defect'),
                'Approved'                => lang('QualityLogistics.return_inspections.status_approved'),
                'Replacement In Progress' => lang('QualityLogistics.return_inspections.status_replacement'),
                'Completed'               => lang('QualityLogistics.return_inspections.status_completed'),
                'Cancelled'               => lang('QualityLogistics.return_inspections.status_cancelled'),
                default                   => $rawRetStatus,
            };

            $dataRows[] = [
                (string) ($r['return_number'] ?? ''),
                (string) ($irr['ir_return_number'] ?? '-'),
                (string) ($r['customer_name'] ?? ''),
                (string) ($r['item_code'] ?? '') . ' - ' . (string) ($r['item_name'] ?? ''),
                number_format((float) ($r['qty_return_total'] ?? 0), 0, '.', ''),
                (string) ($rr['rr_number'] ?? lang('QualityLogistics.return_inspections.pdf_not_arrived')),
                $retStatusLabel,
                (string) ($r['disposition_label'] ?? lang('QualityLogistics.return_inspections.pdf_no_disposition')),
                (string) ($irr['defect_classification'] ?? '-'),
                (string) ($irr['physical_condition_notes'] ?? '-'),
                (string) ($irr['inspector_name'] ?? '-'),
                (string) ($irr['inspected_at'] ?? '-'),
            ];
        }

        $excel    = new ExcelExportService();
        $content  = $excel->generate(lang('QualityLogistics.return_inspections.excel_sheet_name'), $headers, $dataRows, [4]);
        $filename = 'inspeksi_retur_irr_' . \App\Libraries\AppClock::fileTimestampWib() . '.xlsx';

        $this->recordExportLog('XLSX', $actor, [
            'row_count' => count($rows),
            'filename'  => $filename,
        ]);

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
     * Ekspor PDF Daftar Inspeksi Barang Retur (IRR) menggunakan Dompdf.
     */
    public function exportPdf(): ResponseInterface
    {
        $dashboard = $this->irrService->getDashboardData();
        $actor     = $this->resolveActor();

        $this->recordExportLog('PDF', $actor, ['row_count' => count($dashboard['rows'] ?? [])]);

        $html = view('qc/return_inspections/pdf', [
            'rows'        => $dashboard['rows'] ?? [],
            'kpis'        => $dashboard['kpis'] ?? [],
            'generatedAt' => \App\Libraries\AppClock::formatDisplayWib(\App\Libraries\AppClock::nowWib(), 'd/m/Y H:i'),
            'actor'       => $actor,
            'logoDataUri' => D4PdfService::logoDataUri(),
        ]);

        $filename = 'laporan_inspeksi_retur_irr_' . \App\Libraries\AppClock::fileTimestampWib() . '.pdf';

        return D4PdfService::responseInline($this->response, $html, $filename, 'A4', 'landscape');
    }

    private function renderWorkspace(string $activeTab, int $selectedReturnId): string
    {
        $actor     = $this->resolveActor();
        $dashboard = $this->irrService->getDashboardData();

        $kpis = $dashboard['kpis'] ?? [];

        return view('qc/return_inspections/index', [
            'title'             => lang('QualityLogistics.return_inspections.page_title'),
            'pageTitle'         => lang('QualityLogistics.return_inspections.index_title'),
            'breadcrumbs'       => [
                ['label' => lang('QualityLogistics.return_inspections.breadcrumb_domain'), 'url' => null],
                ['label' => lang('QualityLogistics.return_inspections.breadcrumb_list'), 'url' => null],
            ],
            'domainCode'        => 'D4',
            'activeMenu'        => 'qc_irr',
            'roleCode'          => $actor['role_code'],
            'userName'          => $actor['full_name'],
            'canManageIrr'      => $this->canManageIrr($actor['role_code']),
            'notifCount'        => (int) ($kpis['pending_stage1'] ?? 0) + (int) ($kpis['ready_stage2'] ?? 0),
            'activeTab'         => $activeTab,
            'selectedReturnId'  => $selectedReturnId,
            'kpis'              => $kpis,
            'rows'              => $dashboard['rows'] ?? [],
            'finalIrParameters' => $dashboard['finalIrParameters'] ?? [],
            'actor'             => $actor,
        ]);
    }

    /**
     * Cetak Inspeksi Barang Retur (IRR) individual (GET /qc/return-inspections/{salesReturnId}/print).
     */
    public function printReport(int $salesReturnId): string|ResponseInterface
    {
        $dashboard = $this->irrService->getDashboardData();
        $row       = null;
        foreach (($dashboard['rows'] ?? []) as $item) {
            if ((int) ($item['sales_return_id'] ?? $item['id'] ?? 0) === $salesReturnId) {
                $row = $item;
                break;
            }
        }

        if ($row === null) {
            return redirect()->to(site_url('qc/return-inspections'))
                ->with('error', lang('QualityLogistics.return_inspections.flash_not_found'));
        }

        $actor  = $this->resolveActor();
        $nowWib = \App\Libraries\AppClock::formatDisplayWib(\App\Libraries\AppClock::nowWib(), 'd/m/Y H:i') . ' WIB';
        $docNum = (string) ($row['return_inspection']['ir_return_number'] ?? $row['return_number'] ?? ('ret_' . $salesReturnId));

        if ((string) ($this->request->getGet('format') ?? '') === 'pdf') {
            $html = view('qc/return_inspections/pdf_detail', [
                'title'       => lang('QualityLogistics.return_inspections.pdf_detail_title', ['doc' => $docNum]),
                'row'         => $row,
                'printedBy'   => $actor['full_name'],
                'printedAt'   => $nowWib,
                'logoDataUri' => D4PdfService::logoDataUri(),
            ]);

            $filename = 'inspeksi_retur_' . $docNum . '.pdf';
            $irrId    = (int) ($row['return_inspection']['id'] ?? 0);
            if ($irrId > 0) {
                $canonical = [
                    'entity'                => 'return_inspections',
                    'id'                    => $irrId,
                    'ir_return_number'      => $docNum,
                    'defect_classification' => (string) ($row['return_inspection']['defect_classification'] ?? ''),
                    'inspected_at'          => (string) ($row['return_inspection']['inspected_at'] ?? ''),
                ];
                $issued = (new \App\Services\DocumentVerificationService())->issueOrGetPdf(
                    'return_inspections',
                    $irrId,
                    $docNum,
                    $canonical,
                    static fn(): string => D4PdfService::renderHtml($html, 'A4', 'portrait'),
                    (int) ($actor['user_id'] ?? 0) ?: null
                );

                return D4PdfService::responseInlineBytes($this->response, $issued['bytes'], $filename);
            }

            return D4PdfService::responseInline($this->response, $html, $filename, 'A4', 'portrait');
        }

        return view('qc/return_inspections/print', [
            'title'       => lang('QualityLogistics.return_inspections.print_page_title', ['doc' => $docNum]),
            'domainCode'  => 'D4',
            'activeMenu'  => 'qc_return_inspections',
            'roleCode'    => $actor['role_code'],
            'userName'    => $actor['full_name'],
            'breadcrumbs' => [
                ['label' => lang('QualityLogistics.return_inspections.breadcrumb_qc'), 'url' => null],
                ['label' => lang('QualityLogistics.return_inspections.breadcrumb_list_short'), 'url' => site_url('qc/return-inspections')],
                ['label' => lang('QualityLogistics.return_inspections.breadcrumb_print'), 'url' => null],
            ],
            'row'         => $row,
            'printedBy'   => $actor['full_name'],
            'printedAt'   => $nowWib,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveActor(): array
    {
        return [
            'user_id'   => (int) (session('user_id') ?? 7),
            'full_name' => (string) (session('full_name') ?? 'Rina QC'),
            'role_code' => (string) (session('role_code') ?? 'qc_inspector'),
        ];
    }

    private function canManageIrr(string $roleCode): bool
    {
        return strtolower(trim($roleCode)) === 'qc_inspector';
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

        return (array) $this->request->getPost();
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $meta
     */
    private function recordExportLog(string $format, array $actor, array $meta): void
    {
        $fmt = strtoupper(trim($format));
        try {
            Services::auditLog()->record([
                'event_category' => 'EXPORT',
                'domain_code'    => 'D4',
                'action'         => 'EXPORT',
                'status'         => 'SUCCESS',
                'entity_type'    => 'return_inspections',
                'entity_label'   => 'Inspeksi Barang Retur (IRR) (' . $fmt . ')',
                'user_id'        => (int) ($actor['user_id'] ?? 1),
                'actor_username' => (string) ($actor['username'] ?? $actor['actor_username'] ?? ''),
                'role_code'      => (string) ($actor['role_code'] ?? 'qc_inspector'),
                'ip_address'     => (string) $this->request->getIPAddress(),
                'user_agent'     => substr((string) $this->request->getUserAgent()->getAgentString(), 0, 255),
                'source'         => 'app',
                'payload'        => array_merge(['format' => $fmt], $meta),
            ]);
        } catch (Throwable) {
        }
    }
}
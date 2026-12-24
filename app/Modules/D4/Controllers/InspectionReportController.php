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
                'message'    => 'Akses ditolak. Hanya QC Inspector yang dapat memposting Laporan Inspeksi.',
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
                'message'           => 'Laporan Inspeksi ' . ($created['ir_number'] ?? '') . ' berhasil diposting.',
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
            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'SYS-500',
                'message'    => 'Terjadi kesalahan saat memposting Laporan Inspeksi: ' . $e->getMessage(),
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
                'message'    => 'Akses ditolak. Hanya QC Inspector yang dapat menyelesaikan status Hold.',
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
                'message'        => 'Penyelesaian Hold untuk ' . ($updated['ir_number'] ?? '') . ' berhasil disimpan.',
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
            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'SYS-500',
                'message'    => 'Terjadi kesalahan saat menyimpan penyelesaian Hold: ' . $e->getMessage(),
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

        $headers = [
            'Nomor IR',
            'Nomor PRO',
            'Kode Produk',
            'Nama Produk',
            'Kuantitas Diinspeksi',
            'Kuantitas Accepted',
            'Kuantitas Hold Awal',
            'Sisa Hold',
            'Kuantitas Rejected',
            'Parameter QC (FINAL_IR)',
            'Status IR',
            'Inspektur',
            'Waktu Inspeksi',
            'Catatan Hold',
        ];

        $dataRows = [];
        foreach ($rows as $r) {
            $paramSummary = implode('; ', array_map(
                static fn (array $p): string => ($p['param_name'] ?? $p['param_code']) . ': ' . ($p['recorded_value_text'] ?: '-'),
                $r['parameters'] ?? []
            ));

            $dataRows[] = [
                (string) ($r['ir_number'] ?? ''),
                (string) ($r['pro_number'] ?? ''),
                (string) ($r['item_code'] ?? ''),
                (string) ($r['item_name'] ?? ''),
                $r['qty_inspected'] ?? 0,
                $r['qty_accepted'] ?? 0,
                $r['qty_hold'] ?? 0,
                $r['qty_hold_remaining'] ?? 0,
                $r['qty_rejected'] ?? 0,
                $paramSummary !== '' ? $paramSummary : '-',
                (string) ($r['status'] ?? ''),
                (string) ($r['inspector_name'] ?? ''),
                (string) ($r['inspected_at'] ?? ''),
                (string) ($r['hold_notes'] ?? ''),
            ];
        }

        $excel    = new ExcelExportService();
        $content  = $excel->generate('Laporan Inspeksi IR', $headers, $dataRows, [4, 5, 6, 7, 8]);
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
            'title'       => 'Cetak Laporan Inspeksi (IR) — Snack Kentang ERP',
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
                ->with('error', 'Dokumen Laporan Inspeksi (IR) tidak ditemukan.');
        }

        $actor  = $this->resolveActor();
        $nowWib = \App\Libraries\AppClock::formatDisplayWib(\App\Libraries\AppClock::nowWib(), 'd/m/Y H:i') . ' WIB';

        if ((string) ($this->request->getGet('format') ?? '') === 'pdf') {
            $html = view('qc/inspection_reports/pdf_detail', [
                'title'       => 'Inspeksi Barang Jadi · ' . ($ir['ir_number'] ?? ''),
                'ir'          => $ir,
                'printedBy'   => $actor['full_name'],
                'printedAt'   => $nowWib,
                'logoDataUri' => D4PdfService::logoDataUri(),
            ]);

            $filename = 'laporan_inspeksi_' . ($ir['ir_number'] ?? ('ir_' . $irId)) . '.pdf';

            return D4PdfService::responseInline($this->response, $html, $filename, 'A4', 'portrait');
        }

        return view('qc/inspection_reports/print', [
            'title'       => 'Cetak Inspeksi Barang Jadi · ' . ($ir['ir_number'] ?? '') . ' — Snack Kentang ERP',
            'domainCode'  => 'D4',
            'activeMenu'  => 'qc_ir',
            'roleCode'    => $actor['role_code'],
            'userName'    => $actor['full_name'],
            'breadcrumbs' => [
                ['label' => 'Quality Control', 'url' => null],
                ['label' => 'Inspeksi Barang Jadi', 'url' => site_url('qc/inspection-reports')],
                ['label' => 'Cetak Inspeksi Barang Jadi', 'url' => null],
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
            'title'             => 'Inspeksi Barang Jadi — Snack Kentang ERP',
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
                ['label' => 'D4 · Quality & Logistics', 'url' => null],
                ['label' => 'Inspeksi Barang Jadi', 'url' => null],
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

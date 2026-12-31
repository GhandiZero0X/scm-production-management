<?php

declare(strict_types=1);

namespace App\Modules\D4\Controllers;

use App\Controllers\BaseController;
use App\Libraries\ExcelExportService;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D4\Exceptions\QcValidationException;
use App\Modules\D4\Services\D4PdfService;
use App\Modules\D4\Services\DeliveryOrderService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

class DeliveryOrderController extends BaseController
{
    private DeliveryOrderService $doService;

    public function __construct()
    {
        $this->doService = Services::deliveryOrder();
    }

    /**
     * Halaman utama Manajemen Surat Jalan / Delivery Order (DO) dengan 3 tab:
     * Daftar & Status DO, Buat DO Baru, Konfirmasi Diterima.
     */
    public function index(): string
    {
        $activeTab = (string) ($this->request->getGet('tab') ?? 'list');
        if (! in_array($activeTab, ['list', 'history', 'create', 'confirm'], true)) {
            $activeTab = 'list';
        }

        return $this->renderWorkspace($activeTab);
    }

    public function create(): string
    {
        return $this->renderWorkspace('create');
    }

    public function confirm(): string
    {
        return $this->renderWorkspace('confirm');
    }

    /**
     * Halaman detail Surat Jalan (DO) — pola warehouse/do_dispatch/show.php.
     */
    public function show(int $doId): string|ResponseInterface
    {
        $actor = $this->resolveActor();

        try {
            $do = $this->doService->getDeliveryOrderDetail($doId);
        } catch (Throwable) {
            return redirect()->to(site_url('delivery-orders?tab=history'))
                ->with('error', lang('QualityLogistics.do.flash_not_found'));
        }

        $kpis = $this->doService->getDashboardKpis();

        return view('delivery_orders/show', [
            'title'             => lang('QualityLogistics.do.show_page_title', ['do' => (string) ($do['do_number'] ?? 'DO')]),
            'domainCode'        => 'D4',
            'activeMenu'        => 'do_surat_jalan',
            'roleCode'          => $actor['role_code'],
            'userName'          => $actor['full_name'],
            'canManageDo'       => $this->canManageDo($actor['role_code']),
            'canConfirmPayment' => $this->canConfirmPayment($actor['role_code']),
            'notifCount'        => (int) ($kpis['transit_count'] ?? 0),
            'breadcrumbs'       => [
                ['label' => lang('QualityLogistics.do.breadcrumb_domain'), 'url' => null],
                ['label' => lang('QualityLogistics.do.breadcrumb_do'), 'url' => site_url('delivery-orders')],
                ['label' => (string) ($do['do_number'] ?? lang('QualityLogistics.do.js_btn_detail')), 'url' => null],
            ],
            'do'                => $do,
        ]);
    }

    /**
     * Endpoint JSON untuk refresh data DO & KPI.
     */
    public function data(): ResponseInterface
    {
        $filters = [
            'status'      => (string) ($this->request->getGet('status') ?? ''),
            'do_type'     => (string) ($this->request->getGet('do_type') ?? ''),
            'q'           => (string) ($this->request->getGet('q') ?? ''),
            'limit'       => 200,
        ];

        return $this->response->setJSON([
            'status'          => 'ok',
            'kpis'            => $this->doService->getDashboardKpis(),
            'doList'          => $this->doService->getDeliveryOrderList($filters),
            'openSalesOrders' => $this->doService->getOpenSalesOrders(),
            'approvedReturns' => $this->doService->getApprovedSalesReturns(),
            'csrf_hash'       => csrf_hash(),
        ]);
    }

    /**
     * Simpan DO baru (POST /logistics/delivery-orders).
     */
    public function store(): ResponseInterface
    {
        $actor = $this->resolveActor();
        if (! $this->canManageDo($actor['role_code'])) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'     => 'error',
                'error_code' => 'AUTH-003',
                'message'    => lang('QualityLogistics.do.flash_store_denied'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }

        $payload = $this->readRequestPayload();

        try {
            $created = $this->doService->createDeliveryOrder($payload, $actor, [
                'ip_address' => (string) $this->request->getIPAddress(),
                'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
            ]);

            return $this->response->setStatusCode(201)->setJSON([
                'status'          => 'ok',
                'message'         => lang('QualityLogistics.do.flash_store_ok', ['do' => (string) ($created['do_number'] ?? '')]),
                'data'            => $created,
                'kpis'            => $this->doService->getDashboardKpis(),
                'doList'          => $this->doService->getDeliveryOrderList(['limit' => 200]),
                'openSalesOrders' => $this->doService->getOpenSalesOrders(),
                'csrf_hash'       => csrf_hash(),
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
            log_message('error', '[DeliveryOrderController::store] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'SYS-500',
                'message'    => lang('QualityLogistics.validation.server_error'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }
    }

    /**
     * Konfirmasi DO diterima pelanggan (POST /logistics/delivery-orders/{id}/confirm-received).
     */
    public function confirmReceived(int $doId): ResponseInterface
    {
        $actor = $this->resolveActor();
        if (! $this->canManageDo($actor['role_code'])) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'     => 'error',
                'error_code' => 'AUTH-003',
                'message'    => lang('QualityLogistics.do.flash_access_denied'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }

        $payload = $this->readRequestPayload();

        try {
            $updated = $this->doService->confirmReceived($doId, $payload, $actor, [
                'ip_address' => (string) $this->request->getIPAddress(),
                'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
            ]);

            return $this->response->setJSON([
                'status'    => 'ok',
                'message'   => lang('QualityLogistics.do.flash_confirm_ok', ['do' => (string) ($updated['do_number'] ?? '')]),
                'data'      => $updated,
                'kpis'      => $this->doService->getDashboardKpis(),
                'doList'    => $this->doService->getDeliveryOrderList(['limit' => 200]),
                'csrf_hash' => csrf_hash(),
            ]);
        } catch (DomainValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            log_message('error', '[DeliveryOrderController::confirmReceived] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'SYS-500',
                'message'    => lang('QualityLogistics.validation.server_error'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }
    }

    /**
     * Batalkan Surat Jalan (DO) berstatus 'Siap Kirim' (POST /logistics/delivery-orders/{id}/cancel).
     */
    public function cancel(int $doId): ResponseInterface
    {
        $actor = $this->resolveActor();
        if (! $this->canManageDo($actor['role_code'])) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'     => 'error',
                'error_code' => 'AUTH-003',
                'message'    => lang('QualityLogistics.do.flash_cancel_denied'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }

        $payload = $this->readRequestPayload();

        try {
            $cancelled = $this->doService->cancelDeliveryOrder($doId, $payload, $actor, [
                'ip_address' => (string) $this->request->getIPAddress(),
                'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
            ]);

            return $this->response->setJSON([
                'status'          => 'ok',
                'message'         => lang('QualityLogistics.do.flash_cancel_ok', ['do' => (string) ($cancelled['do_number'] ?? '')]),
                'data'            => $cancelled,
                'kpis'            => $this->doService->getDashboardKpis(),
                'doList'          => $this->doService->getDeliveryOrderList(['limit' => 200]),
                'openSalesOrders' => $this->doService->getOpenSalesOrders(),
                'csrf_hash'       => csrf_hash(),
            ]);
        } catch (DomainValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            log_message('error', '[DeliveryOrderController::cancel] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'SYS-500',
                'message'    => lang('QualityLogistics.validation.server_error'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }
    }

    /**
     * Konfirmasi pembayaran DO lunas (POST /logistics/delivery-orders/{id}/confirm-payment).
     * Khusus role dengan permission d1.payment.confirm (Sales).
     */
    public function confirmPayment(int $doId): ResponseInterface
    {
        $actor = $this->resolveActor();
        if (! $this->canConfirmPayment($actor['role_code'])) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'     => 'error',
                'error_code' => 'AUTH-003',
                'message'    => lang('QualityLogistics.do.flash_pay_denied'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }

        $payload = $this->readRequestPayload();

        try {
            $updated = $this->doService->confirmPayment($doId, $payload, $actor, [
                'ip_address' => (string) $this->request->getIPAddress(),
                'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
            ]);

            return $this->response->setJSON([
                'status'    => 'ok',
                'message'   => lang('QualityLogistics.do.flash_pay_ok', ['do' => (string) ($updated['do_number'] ?? '')]),
                'data'      => $updated,
                'kpis'      => $this->doService->getDashboardKpis(),
                'doList'    => $this->doService->getDeliveryOrderList(['limit' => 200]),
                'csrf_hash' => csrf_hash(),
            ]);
        } catch (DomainValidationException $e) {
            return $this->response->setStatusCode($e->getHttpStatus())->setJSON([
                'status'     => 'error',
                'error_code' => $e->getErrorCode(),
                'message'    => $e->getMessage(),
                'csrf_hash'  => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            log_message('error', '[DeliveryOrderController::confirmPayment] ' . $e->getMessage());
            return $this->response->setStatusCode(500)->setJSON([
                'status'     => 'error',
                'error_code' => 'SYS-500',
                'message'    => lang('QualityLogistics.validation.server_error'),
                'csrf_hash'  => csrf_hash(),
            ]);
        }
    }

    /**
     * Cetak Surat Jalan individual (GET /delivery-orders/{id}/print).
     */
    public function printSuratJalan(int $doId): string|ResponseInterface
    {
        try {
            $do = $this->doService->getDeliveryOrderDetail($doId);
        } catch (Throwable) {
            return redirect()->to(site_url('delivery-orders'))
                ->with('error', lang('QualityLogistics.do.flash_doc_not_found'));
        }

        $actor  = $this->resolveActor();
        $nowWib = \App\Libraries\AppClock::formatDisplayWib(\App\Libraries\AppClock::nowWib(), 'd/m/Y H:i') . ' WIB';

        if ((string) ($this->request->getGet('format') ?? '') === 'pdf') {
            $html = view('delivery_orders/pdf', [
                'title'       => lang('QualityLogistics.do.pdf_detail_title', ['do' => (string) ($do['do_number'] ?? '')]),
                'do'          => $do,
                'printedBy'   => $actor['full_name'],
                'printedAt'   => $nowWib,
                'logoDataUri' => D4PdfService::logoDataUri(),
            ]);

            $filename  = 'surat_jalan_' . ($do['do_number'] ?? ('do_' . $doId)) . '.pdf';
            $canonical = [
                'entity'        => 'delivery_orders',
                'id'            => $doId,
                'do_number'     => (string) ($do['do_number'] ?? ''),
                'status'        => (string) ($do['status'] ?? ''),
                'dispatched_at' => (string) ($do['dispatched_at'] ?? ''),
                'received_at'   => (string) ($do['received_at'] ?? ''),
                'updated_at'    => (string) ($do['updated_at'] ?? ''),
            ];
            $issued = (new \App\Services\DocumentVerificationService())->issueOrGetPdf(
                'delivery_orders',
                $doId,
                (string) ($do['do_number'] ?? ('DO-' . $doId)),
                $canonical,
                static fn(): string => D4PdfService::renderHtml($html, 'A4', 'portrait'),
                (int) ($actor['user_id'] ?? 0) ?: null
            );

            return D4PdfService::responseInlineBytes($this->response, $issued['bytes'], $filename);
        }

        return view('delivery_orders/print', [
            'title'       => lang('QualityLogistics.do.print_page_title', ['do' => (string) ($do['do_number'] ?? '')]),
            'domainCode'  => 'D4',
            'activeMenu'  => 'logistics_do',
            'roleCode'    => $actor['role_code'],
            'userName'    => $actor['full_name'],
            'breadcrumbs' => [
                ['label' => lang('QualityLogistics.do.breadcrumb_logistics'), 'url' => null],
                ['label' => lang('QualityLogistics.do.breadcrumb_manage'), 'url' => site_url('delivery-orders')],
                ['label' => lang('QualityLogistics.do.breadcrumb_print'), 'url' => null],
            ],
            'do'          => $do,
            'printedBy'   => $actor['full_name'],
            'printedAt'   => $nowWib,
        ]);
    }

    /**
     * Ekspor daftar DO ke format Excel (.xlsx).
     */
    public function exportExcel(): ResponseInterface
    {
        $actor   = $this->resolveActor();
        $filters = [
            'status'  => (string) ($this->request->getGet('status') ?? ''),
            'do_type' => (string) ($this->request->getGet('do_type') ?? ''),
            'q'       => (string) ($this->request->getGet('q') ?? ''),
            'limit'   => 500,
        ];

        $rows = $this->doService->getDeliveryOrderList($filters);

        $this->doService->recordExportLog('XLSX', $filters, count($rows), $actor, [
            'ip_address' => (string) $this->request->getIPAddress(),
            'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
        ]);

        $headers = [
            lang('QualityLogistics.do.excel_h_do_no'),
            lang('QualityLogistics.do.excel_h_do_type'),
            lang('QualityLogistics.do.excel_h_so_no'),
            lang('QualityLogistics.do.excel_h_ret_no'),
            lang('QualityLogistics.do.excel_h_customer'),
            lang('QualityLogistics.do.excel_h_billing'),
            lang('QualityLogistics.do.excel_h_status'),
            lang('QualityLogistics.do.excel_h_address'),
            lang('QualityLogistics.do.excel_h_dispatched'),
            lang('QualityLogistics.do.excel_h_received'),
        ];

        $dataRows = [];
        foreach ($rows as $r) {
            $billable = ($r['is_billable'] === true || $r['is_billable'] === 't' || $r['is_billable'] === 1 || $r['is_billable'] === '1')
                ? lang('QualityLogistics.do.bill_yes')
                : lang('QualityLogistics.do.bill_no');

            $dataRows[] = [
                (string) ($r['do_number'] ?? ''),
                (string) ($r['do_type'] ?? ''),
                (string) ($r['so_number'] ?? ''),
                (string) ($r['return_number'] ?? ''),
                (string) ($r['customer_name'] ?? ''),
                $billable,
                (string) ($r['status'] ?? ''),
                (string) ($r['shipping_address'] ?? ''),
                (string) ($r['dispatched_at'] ?? ''),
                (string) ($r['received_at'] ?? ''),
            ];
        }

        $excel    = new ExcelExportService();
        $content  = $excel->generate(lang('QualityLogistics.do.excel_sheet_name'), $headers, $dataRows, []);
        $filename = 'daftar_surat_jalan_do_' . \App\Libraries\AppClock::fileTimestampWib() . '.xlsx';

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
     * Ekspor PDF rekap daftar DO menggunakan Dompdf.
     */
    public function exportPdf(): ResponseInterface
    {
        $actor   = $this->resolveActor();
        $filters = [
            'status'  => (string) ($this->request->getGet('status') ?? ''),
            'do_type' => (string) ($this->request->getGet('do_type') ?? ''),
            'q'       => (string) ($this->request->getGet('q') ?? ''),
            'limit'   => 200,
        ];

        $rows = $this->doService->getDeliveryOrderList($filters);

        $this->doService->recordExportLog('PDF', $filters, count($rows), $actor, [
            'ip_address' => (string) $this->request->getIPAddress(),
            'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
        ]);

        $nowWib = \App\Libraries\AppClock::formatDisplayWib(\App\Libraries\AppClock::nowWib(), 'd/m/Y H:i') . ' WIB';
        $html   = view('delivery_orders/pdf_list', [
            'title'       => lang('QualityLogistics.do.pdf_list_title'),
            'rows'        => $rows,
            'kpis'        => $this->doService->getDashboardKpis(),
            'filters'     => $filters,
            'printedBy'   => $actor['full_name'],
            'printedAt'   => $nowWib,
            'logoDataUri' => D4PdfService::logoDataUri(),
        ]);

        $filename = 'rekap_surat_jalan_do_' . \App\Libraries\AppClock::fileTimestampWib() . '.pdf';

        return D4PdfService::responseInline($this->response, $html, $filename, 'A4', 'landscape');
    }

    private function renderWorkspace(string $activeTab): string
    {
        $actor           = $this->resolveActor();
        $kpis            = $this->doService->getDashboardKpis();
        $doList          = $this->doService->getDeliveryOrderList(['limit' => 200]);
        $openSalesOrders = $this->doService->getOpenSalesOrders();
        $approvedReturns = $this->doService->getApprovedSalesReturns();

        return view('delivery_orders/index', [
            'title'           => lang('QualityLogistics.do.page_title'),
            'domainCode'      => 'D4',
            'activeMenu'      => 'do_surat_jalan',
            'roleCode'        => $actor['role_code'],
            'userName'        => $actor['full_name'],
            'canManageDo'       => $this->canManageDo($actor['role_code']),
            'canConfirmPayment' => $this->canConfirmPayment($actor['role_code']),
            'notifCount'      => (int) ($kpis['transit_count'] ?? 0),
            'breadcrumbs'     => [
                ['label' => lang('QualityLogistics.do.breadcrumb_domain'), 'url' => null],
                ['label' => lang('QualityLogistics.do.breadcrumb_do'), 'url' => null],
            ],
            'activeTab'       => $activeTab,
            'kpis'            => $kpis,
            'doList'          => $doList,
            'openSalesOrders' => $openSalesOrders,
            'approvedReturns' => $approvedReturns,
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

        $userId   = (int) ($session->get('user_id') ?? 1);
        $fullName = trim((string) ($session->get('full_name') ?? ''));
        $roleCode = trim((string) ($session->get('role_code') ?? ''));

        return [
            'user_id'   => $userId > 0 ? $userId : 1,
            'full_name' => $fullName !== '' ? $fullName : 'Admin Logistik',
            'role_code' => $roleCode !== '' ? $roleCode : 'logistics',
        ];
    }

    private function canManageDo(string $roleCode): bool
    {
        return in_array($roleCode, ['logistics', 'qc_inspector', 'admin_master', 'admin', 'superadmin'], true);
    }

    private function canConfirmPayment(string $roleCode): bool
    {
        $role = strtolower(trim($roleCode));
        if ($role === 'sales') {
            return true;
        }
        $perms = (array) (session()->get('permissions') ?? []);

        return in_array('d1.payment.confirm', $perms, true);
    }
}

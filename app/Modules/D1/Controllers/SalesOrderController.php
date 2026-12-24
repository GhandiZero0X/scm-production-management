<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use App\Libraries\ExcelExportService;
use App\Modules\D1\Repositories\SalesOrderRepository;
use App\Modules\D1\Services\SalesOrderService;
use CodeIgniter\HTTP\ResponseInterface;

class SalesOrderController extends BaseController
{
    public function __construct(
        private readonly SalesOrderRepository $repo = new SalesOrderRepository(),
        private readonly SalesOrderService $service = new SalesOrderService()
    ) {}

    public function index()
    {
        $role = (string) (session()->get('role_code') ?? 'sales');
        $filters = [
            'q'           => trim((string) $this->request->getGet('q')),
            'so_type'     => trim((string) $this->request->getGet('so_type')),
            'status'      => trim((string) $this->request->getGet('status')),
            'customer_id' => trim((string) $this->request->getGet('customer_id')),
            'start_date'  => trim((string) $this->request->getGet('start_date')),
            'end_date'    => trim((string) $this->request->getGet('end_date')),
        ];

        $catalog = $this->repo->getFormCatalog();
        $orders  = $this->repo->searchOrders($filters);

        // Notifikasi draft SO yang terkena limit (Menunggu pelunasan / Menunggu DP / Siap dilanjutkan)
        $creditSvc        = new \App\Modules\D1\Services\CreditExposureService();
        $creditHeldDrafts = [];
        foreach ($orders as $ord) {
            if ((string) ($ord['status'] ?? '') !== 'Draft') {
                continue;
            }
            $r = $creditSvc->getDraftReadiness($ord);
            if ($r['state'] !== 'NORMAL') {
                $creditHeldDrafts[] = [
                    'id'              => (int) $ord['id'],
                    'so_number'       => (string) ($ord['so_number'] ?? ''),
                    'customer_name'   => (string) ($ord['customer_name'] ?? ''),
                    'state'           => $r['state'],
                    'label'           => $r['label'],
                    'shortage_amount' => $r['shortage_amount'],
                ];
            }
        }

        return view('D1/sales_orders/index', [
            'pageTitle'        => 'Daftar Sales Order',
            'roleCode'         => $role,
            'activeMenu'       => $role === 'manager_sales' ? 'mso_so_list' : 'sales_so',
            'breadcrumbs'      => [
                ['label' => $role === 'manager_sales' ? 'Manager SO' : 'Sales', 'url' => site_url($role === 'manager_sales' ? 'dashboard/manager-so' : 'dashboard/sales')],
                ['label' => 'Daftar SO'],
            ],
            'stats'            => $this->repo->getKpiStats(),
            'orders'           => $orders,
            'customers'        => $catalog['customers'],
            'filters'          => $filters,
            'creditHeldDrafts' => $creditHeldDrafts,
        ]);
    }

    public function create()
    {
        if ((string) session()->get('role_code') !== 'sales') {
            return redirect()->to(site_url('sales/orders'))->with('error', 'VAL-003: Hanya Sales Staff yang dapat membuat Sales Order.');
        }

        $catalog = $this->repo->getFormCatalog();
        $creditSvc = new \App\Modules\D1\Services\CreditExposureService();
        $customerCreditMap = [];
        foreach ($catalog['customers'] as $c) {
            $cid = (int) ($c['id'] ?? 0);
            if ($cid > 0) {
                $customerCreditMap[$cid] = $creditSvc->getCustomerSummary($cid);
            }
        }

        return view('D1/sales_orders/form', [
            'pageTitle'         => 'Buat Sales Order Reguler',
            'roleCode'          => 'sales',
            'activeMenu'        => 'sales_so',
            'mode'              => 'create',
            'order'             => null,
            'breadcrumbs'       => [
                ['label' => 'Sales', 'url' => site_url('dashboard/sales')],
                ['label' => 'Daftar SO', 'url' => site_url('sales/orders')],
                ['label' => 'Buat SO Reguler'],
            ],
            'catalog'           => $catalog,
            'customerCreditMap' => $customerCreditMap,
        ]);
    }

    public function store()
    {
        if ((string) session()->get('role_code') !== 'sales') {
            return redirect()->to(site_url('sales/orders'))->with('error', 'VAL-003: Anda tidak memiliki hak akses untuk aksi ini.');
        }

        try {
            $actorId = (int) (session()->get('user_id') ?? 0);
            $created = $this->service->createReguler($this->request->getPost(), $actorId);
            $msg     = ! empty($created['held_as_draft'])
                ? "SO {$created['so_number']} disimpan sebagai Draft karena melebihi limit kredit (kurang Rp " . number_format((float) $created['shortage_amount'], 0, ',', '.') . "). Selesaikan pelunasan atau konfirmasi DP lalu tekan Submit."
                : "Sales Order {$created['so_number']} berhasil disimpan ({$created['status']}).";

            return redirect()->to(site_url('sales/orders/' . $created['id']))
                ->with('success', $msg);
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show(int $id)
    {
        $role = (string) (session()->get('role_code') ?? 'sales');
        $order = $this->repo->findDetailById($id);
        if ($order === null) {
            return redirect()->to(site_url('sales/orders'))->with('error', 'Data Sales Order tidak ditemukan.');
        }

        $listUrl = $role === 'manager_sales' ? site_url('manager-so/sales-orders') : site_url('sales/orders');
        $perms   = (array) (session()->get('permissions') ?? []);
        $canConfirmPayment = strtolower(trim($role)) === 'sales' || in_array('d1.payment.confirm', $perms, true);

        $creditSvc      = new \App\Modules\D1\Services\CreditExposureService();
        $draftReadiness = $creditSvc->getDraftReadiness($order);
        $paySvc         = new \App\Modules\D1\Services\PaymentConfirmationService();
        $paymentHistory = $paySvc->getPaymentsForOrder($id, (int) ($order['customer_id'] ?? 0));

        return view('D1/sales_orders/show', [
            'pageTitle'         => $order['so_number'],
            'roleCode'          => $role,
            'activeMenu'        => $role === 'manager_sales' ? 'mso_so_list' : 'sales_so',
            'breadcrumbs'       => [
                ['label' => $role === 'manager_sales' ? 'Manager SO' : 'Sales', 'url' => site_url($role === 'manager_sales' ? 'dashboard/manager-so' : 'dashboard/sales')],
                ['label' => 'Daftar SO', 'url' => $listUrl],
                ['label' => $order['so_number']],
            ],
            'order'             => $order,
            'backUrl'           => $listUrl,
            'canConfirmPayment' => $canConfirmPayment,
            'draftReadiness'    => $draftReadiness,
            'paymentHistory'    => $paymentHistory,
        ]);
    }

    public function edit(int $id)
    {
        if ((string) session()->get('role_code') !== 'sales') {
            return redirect()->to(site_url('sales/orders/' . $id))->with('error', 'VAL-003: Hanya Sales Staff yang dapat mengubah Draft SO.');
        }

        $order = $this->repo->findDetailById($id);
        if ($order === null) {
            return redirect()->to(site_url('sales/orders'))->with('error', 'Data Sales Order tidak ditemukan.');
        }

        if (! in_array((string) $order['status'], ['Draft', 'Draft - Perlu Revisi'], true)) {
            return redirect()->to(site_url('sales/orders/' . $id))->with('error', 'Sales Order yang sudah diajukan/disetujui tidak dapat diedit.');
        }

        $catalog = $this->repo->getFormCatalog();
        $creditSvc = new \App\Modules\D1\Services\CreditExposureService();
        $customerCreditMap = [];
        foreach ($catalog['customers'] as $c) {
            $cid = (int) ($c['id'] ?? 0);
            if ($cid > 0) {
                $customerCreditMap[$cid] = $creditSvc->getCustomerSummary($cid, $id);
            }
        }

        return view('D1/sales_orders/form', [
            'pageTitle'         => 'Ubah Sales Order Draft — ' . $order['so_number'],
            'roleCode'          => 'sales',
            'activeMenu'        => 'sales_so',
            'mode'              => 'edit',
            'order'             => $order,
            'breadcrumbs'       => [
                ['label' => 'Sales', 'url' => site_url('dashboard/sales')],
                ['label' => 'Daftar SO', 'url' => site_url('sales/orders')],
                ['label' => 'Ubah ' . $order['so_number']],
            ],
            'catalog'           => $catalog,
            'customerCreditMap' => $customerCreditMap,
        ]);
    }

    public function update(int $id)
    {
        if ((string) session()->get('role_code') !== 'sales') {
            return redirect()->to(site_url('sales/orders/' . $id))->with('error', 'VAL-003: Anda tidak memiliki hak akses.');
        }

        try {
            $actorId = (int) (session()->get('user_id') ?? 0);
            $updated = $this->service->updateDraftReguler($id, $this->request->getPost(), $actorId);
            $msg     = ! empty($updated['held_as_draft'])
                ? "SO {$updated['so_number']} tetap berstatus Draft karena melebihi limit kredit (kurang Rp " . number_format((float) $updated['shortage_amount'], 0, ',', '.') . ")."
                : "Perubahan Sales Order {$updated['so_number']} berhasil disimpan ({$updated['status']}).";

            return redirect()->to(site_url('sales/orders/' . $updated['id']))
                ->with('success', $msg);
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function submit(int $id)
    {
        if ((string) session()->get('role_code') !== 'sales') {
            return redirect()->to(site_url('sales/orders/' . $id))->with('error', 'VAL-003: Hanya Sales Staff yang dapat mengajukan SO.');
        }

        try {
            $actorId = (int) (session()->get('user_id') ?? 0);
            $res     = $this->service->submitDraft($id, $actorId);

            return redirect()->to(site_url('sales/orders/' . $id))
                ->with('success', "Sales Order {$res['so_number']} berhasil diajukan ({$res['status']}) ke approval {$res['approval_level']}.");
        } catch (\Throwable $e) {
            return redirect()->to(site_url('sales/orders/' . $id))->with('error', $e->getMessage());
        }
    }

    public function exportExcel(): ResponseInterface
    {
        $rows = $this->repo->searchOrders([]);

        $headers   = ['No. SO', 'Tanggal', 'Kode Customer', 'Nama Customer', 'Tipe', 'Zona HPP', 'Total Netto', 'Status'];
        $excelRows = [];
        foreach ($rows as $r) {
            $excelRows[] = [
                (string) ($r['so_number'] ?? ''),
                (string) ($r['so_date'] ?? $r['order_date'] ?? ''),
                (string) ($r['customer_code'] ?? ''),
                (string) ($r['customer_name'] ?? ''),
                (string) ($r['so_type'] ?? ''),
                (string) ($r['hpp_zone'] ?? $r['hpp_zone_status'] ?? 'AMAN'),
                (string) ($r['net_amount'] ?? $r['total_amount'] ?? '0.00'),
                (string) ($r['status'] ?? ''),
            ];
        }

        $excel    = new ExcelExportService();
        $content  = $excel->generate('Daftar Sales Order', $headers, $excelRows, [6]);
        $filename = 'sales_orders_' . \App\Libraries\AppClock::fileTimestampWib() . '.xlsx';

        try {
            \Config\Services::auditLog()->record([
                'event_category' => 'EXPORT',
                'domain_code'    => 'D1',
                'action'         => 'EXPORT',
                'status'         => 'SUCCESS',
                'entity_type'    => 'sales_orders',
                'entity_label'   => 'Export Excel Daftar Sales Order',
                'user_id'        => (int) (session()->get('user_id') ?? 0) ?: null,
                'actor_username' => (string) (session()->get('username') ?? ''),
                'role_code'      => (string) (session()->get('role_code') ?? ''),
                'ip_address'     => (string) $this->request->getIPAddress(),
                'user_agent'     => substr((string) $this->request->getUserAgent()->getAgentString(), 0, 255),
                'source'         => 'app',
                'payload'        => ['format' => 'XLSX', 'row_count' => count($excelRows), 'filename' => $filename],
            ]);
        } catch (\Throwable) {
        }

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

    public function exportPdf()
    {
        $filters = [
            'q'           => trim((string) $this->request->getGet('q')),
            'so_type'     => trim((string) $this->request->getGet('so_type')),
            'status'      => trim((string) $this->request->getGet('status')),
            'customer_id' => trim((string) $this->request->getGet('customer_id')),
            'start_date'  => trim((string) $this->request->getGet('start_date')),
            'end_date'    => trim((string) $this->request->getGet('end_date')),
        ];

        $rows = $this->repo->searchOrders($filters);

        \Config\Services::auditLog()->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'D1',
            'action'         => 'EXPORT_SALES_ORDERS_PDF',
            'status'         => 'SUCCESS',
            'entity_type'    => 'sales_orders',
            'entity_label'   => 'Export PDF Daftar Sales Order',
            'user_id'        => (int) (session()->get('user_id') ?? 0),
            'role_code'      => (string) (session()->get('role_code') ?? ''),
            'payload'        => ['format' => 'PDF', 'row_count' => count($rows), 'filters' => array_filter($filters)],
        ]);

        $pdfRows   = [];
        $totalNet  = 0.0;
        foreach ($rows as $r) {
            $net = (float) ($r['net_amount'] ?? 0);
            $totalNet += $net;
            $pdfRows[] = [
                (string) ($r['so_number'] ?? '-'),
                ! empty($r['so_date']) ? \App\Libraries\AppClock::formatDisplayWib((string) $r['so_date'], 'd/m/Y') : '-',
                trim(((string) ($r['customer_code'] ?? '')) . ' - ' . ((string) ($r['customer_name'] ?? ''))),
                (string) ($r['so_type'] ?? '-'),
                (string) ($r['hpp_zone'] ?? '-'),
                (string) ($r['approval_level'] ?? '-'),
                'Rp ' . number_format($net, 0, ',', '.'),
                (string) ($r['status'] ?? '-'),
            ];
        }

        $filename = 'daftar_sales_order_' . \App\Libraries\AppClock::fileTimestampWib() . '.pdf';

        return \App\Modules\D1\Services\D1PdfExportService::responseInline($this->response, [
            'title'        => 'DAFTAR SALES ORDER',
            'subtitle'     => 'Rekapitulasi Pesanan Reguler & Reject',
            'filter_label' => \App\Modules\D1\Services\D1PdfExportService::formatFilterLabel($filters, [
                'q'           => 'Pencarian',
                'so_type'     => 'Tipe SO',
                'status'      => 'Status',
                'customer_id' => 'ID Customer',
                'start_date'  => 'Dari Tgl',
                'end_date'    => 'Sampai Tgl',
            ]),
            'headers'      => ['No. SO', 'Tanggal', 'Customer', 'Tipe', 'Zona HPP', 'Approval', 'Total Netto', 'Status'],
            'rows'         => $pdfRows,
            'numeric_cols' => [6],
            'mono_cols'    => [0],
            'summary_row'  => ['', '', '', '', '', 'TOTAL', 'Rp ' . number_format($totalNet, 0, ',', '.'), ''],
        ], $filename);
    }

    public function exportDetailPdf(int $id)
    {
        $order = $this->repo->findDetailById($id);
        if ($order === null) {
            return redirect()->to(site_url('sales/orders'))->with('error', 'Data Sales Order tidak ditemukan.');
        }

        \Config\Services::auditLog()->record([
            'event_category'  => 'EXPORT',
            'domain_code'     => 'D1',
            'action'          => 'EXPORT_SALES_ORDER_DETAIL_PDF',
            'status'          => 'SUCCESS',
            'entity_type'     => 'sales_orders',
            'entity_id'       => $id,
            'entity_label'    => (string) ($order['so_number'] ?? ''),
            'document_number' => (string) ($order['so_number'] ?? ''),
            'user_id'         => (int) (session()->get('user_id') ?? 0),
            'role_code'       => (string) (session()->get('role_code') ?? ''),
            'payload'         => ['format' => 'PDF'],
        ]);

        $filename = 'sales_order_' . ((string) ($order['so_number'] ?? $id)) . '.pdf';
        $canonicalData = [
            'entity'       => 'sales_orders',
            'id'           => $id,
            'so_number'    => (string) ($order['so_number'] ?? ''),
            'so_date'      => (string) ($order['so_date'] ?? ''),
            'status'       => (string) ($order['status'] ?? ''),
            'gross_amount' => (string) ($order['gross_amount'] ?? '0'),
            'discount'     => (string) ($order['total_discount_amount'] ?? '0'),
            'net_amount'   => (string) ($order['net_amount'] ?? '0'),
            'approved_by'  => (string) ($order['approved_by'] ?? ''),
            'approved_at'  => (string) ($order['approved_at'] ?? ''),
            'updated_at'   => (string) ($order['updated_at'] ?? ''),
            'items'        => array_map(static fn(array $it): array => [
                'id'            => (int) ($it['id'] ?? 0),
                'qty_ordered'   => (string) ($it['qty_ordered'] ?? '0'),
                'qty_delivered' => (string) ($it['qty_delivered'] ?? '0'),
                'subtotal_net'  => (string) ($it['subtotal_net'] ?? '0'),
            ], is_array($order['items'] ?? null) ? $order['items'] : []),
        ];

        $verifSvc = new \App\Services\DocumentVerificationService();
        $issued   = $verifSvc->issueOrGetPdf(
            'sales_orders',
            $id,
            (string) ($order['so_number'] ?? $id),
            $canonicalData,
            static fn(): string => \App\Modules\D1\Services\D1PdfExportService::renderSalesOrderDetailBytes($order),
            (int) (session()->get('user_id') ?? 0) ?: null
        );

        return \App\Modules\D1\Services\D1PdfExportService::streamInlinePdfBytes($this->response, $issued['bytes'], $filename);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\ProService;
use App\Modules\D3\Services\SimplePdfBuilder;
use CodeIgniter\Exceptions\PageNotFoundException;
use App\Modules\D3\Support\FinancialVisibility;
use Config\Services;

class ProductionOrders extends BaseController
{
    private ProService $service;
    private PpicMasterService $ppicService;

    public function __construct()
    {
        $this->service     = Services::proService();
        $this->ppicService = Services::ppicMaster();
    }

    public function index(): string
    {
        $filters = $this->filters();
        $result  = FinancialVisibility::sanitize($this->service->listPros($filters));
        $kpis    = array_filter($filters, static fn (string $value): bool => $value !== '') === [] ? $result['kpis'] : FinancialVisibility::sanitize($this->service->listPros([]))['kpis'];

        return view('d3/pro/index', $this->viewData('Daftar PRO') + [
            'filters'     => $filters,
            'rows'        => $result['rows'],
            'kpis'        => $kpis,
            'openOrders'  => FinancialVisibility::sanitize($this->service->getOpenSalesOrdersForForm()),
            'openReturns' => FinancialVisibility::sanitize($this->service->getEligibleReturnsForForm()),
        ]);
    }

    public function create(): string
    {
        $allBoms    = FinancialVisibility::sanitize($this->ppicService->listBom([], 1, 100, true))['rows'] ?? [];
        $boms       = array_values(array_filter($allBoms, static fn (array $bom): bool => ($bom['status'] ?? '') === 'ACTIVE'));
        // Opsi Versi BOM form PRO hanya versi ACTIVE atau INACTIVE yang
        // layak. WAITING_QC tidak pernah ditampilkan.
        $bomOptions = array_values(array_filter($allBoms, static fn (array $bom): bool => ! empty($bom['eligible_for_pro'])));
        $openOrders = FinancialVisibility::sanitize($this->service->getOpenSalesOrdersForForm());
        $returns    = FinancialVisibility::sanitize($this->service->getEligibleReturnsForForm());
        $old        = session()->getFlashdata('old') ?? [];
        $preselectedSoItemId = 0;
        $preselectedReturnId = 0;
        if ($old === []) {
            $requestedReturnId = (int) $this->request->getGet('sales_return_id');
            if ($requestedReturnId > 0 && $returns !== []) {
                foreach ($returns as $ret) {
                    if ((int) ($ret['sales_return_id'] ?? 0) === $requestedReturnId) {
                        $preselectedReturnId = $requestedReturnId;
                        break;
                    }
                }
            } elseif ($openOrders !== []) {
                $requestedSoItemId = (int) $this->request->getGet('sales_order_item_id');
                if ($requestedSoItemId > 0) {
                    foreach ($openOrders as $order) {
                        if ((int) $order['sales_order_item_id'] === $requestedSoItemId) {
                            $preselectedSoItemId = $requestedSoItemId;
                            break;
                        }
                    }
                } elseif ((string) $this->request->getGet('latest_so') === '1') {
                    $preselectedSoItemId = (int) $openOrders[0]['sales_order_item_id'];
                }
            }
        }

        return view('d3/pro/create', $this->viewData('Buat PRO') + [
            'activeBoms'          => $boms,
            'bomOptions'          => $bomOptions,
            'openOrders'          => $openOrders,
            'returns'             => $returns,
            'old'                 => FinancialVisibility::sanitize($old),
            'preselectedSoItemId' => $preselectedSoItemId,
            'preselectedReturnId' => $preselectedReturnId,
            'errors'              => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function store()
    {
        try {
            $input = $this->request->getPost();
            if (! FinancialVisibility::canViewCurrent() && FinancialVisibility::financialInputKeys($input) !== []) {
                throw new DomainValidationException('VAL-003', 'Production Staff tidak boleh mengirim harga atau HPP. Harga dihitung sistem dari snapshot PPIC.', 403, ['validation' => ['Production Staff tidak boleh mengirim harga atau HPP.']]);
            }
            $detail = $this->service->createPro($input, $this->actor(), 'web');
            $proId  = (int) ($detail['pro']['id'] ?? 0);

            return redirect()->to(site_url('production/orders/' . $proId))
                ->with('success', 'PRO ' . ($detail['pro']['pro_number'] ?? '') . ' dibuat dengan 4 WO.')
                ->with('success_link', ['url' => site_url('production/orders/' . $proId), 'label' => 'Lihat PRO']);
        } catch (DomainValidationException $e) {
            $errors = $e->getErrors()['validation'] ?? [$e->getMessage()];

            return redirect()->back()->withInput()
                ->with('errors', is_array($errors) ? $errors : [$e->getMessage()])
                ->with('old', $this->request->getPost());
        }
    }

    public function detail(int $id): string
    {
        $detail = FinancialVisibility::sanitize($this->service->getProDetail($id));
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $unpostedSpbbByWo = [];
        try {
            $spbbQuery = Services::spbbQuery();
            foreach (($detail['work_orders'] ?? []) as $woRow) {
                $woId = (int) ($woRow['id'] ?? 0);
                if ($woId <= 0 || ! in_array((string) ($woRow['status'] ?? ''), ['Released', 'In Progress'], true)) {
                    continue;
                }
                $docs = $spbbQuery->listByWorkOrder(['wo_id' => $woId]);
                foreach ($docs as $doc) {
                    if (is_array($doc)
                        && in_array(strtoupper((string) ($doc['spbb_type'] ?? '')), ['AWAL', 'WO_QC'], true)
                        && strtoupper((string) ($doc['status'] ?? '')) !== 'POSTED') {
                        $unpostedSpbbByWo[$woId][] = (string) ($doc['spbb_number'] ?? 'SPBB') . ' (Menunggu Gudang)';
                    }
                }
            }
        } catch (\Throwable) {
            $unpostedSpbbByWo = [];
        }

        return view('d3/pro/detail', $this->viewData('Detail ' . $detail['pro']['pro_number']) + [
            'detail'           => $detail,
            'unpostedSpbbByWo' => $unpostedSpbbByWo,
        ]);
    }

    public function releaseAll(int $id)
    {
        try {
            $res = Services::workOrderService()->releaseAllForPro($id, $this->actor());
            $msg = $res['released_count'] . ' WO dirilis dan SPBB terkirim ke Gudang.';
            if ($res['pending_count'] > 0) {
                $msg .= ' ' . $res['pending_count'] . ' WO menunggu bahan karena stok kurang.';
            }

            return redirect()->to(site_url('production/orders/' . $id))
                ->with($res['pending_count'] > 0 && $res['released_count'] === 0 ? 'error' : 'success', $msg)
                ->with('success_link', ['url' => site_url('production/orders/' . $id), 'label' => 'Lihat PRO dan SPBB']);
        } catch (DomainValidationException $e) {
            return redirect()->to(site_url('production/orders/' . $id))->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        $result = $this->service->listPros($this->filters());
        $canViewFinancials = FinancialVisibility::canViewCurrent();
        $lines  = [$canViewFinancials ? ['No. PRO', 'Dibuat', 'Tipe', 'Kode FG', 'Produk Jadi', 'Qty Target (PCS)', 'Progres WO', 'Status', 'Total HPP', 'HPP / Unit'] : ['No. PRO', 'Dibuat', 'Tipe', 'Kode FG', 'Produk Jadi', 'Qty Target (PCS)', 'Progres WO', 'Status']];
        foreach ($result['rows'] as $row) {
            $line = [
                (string) $row['pro_number'],
                \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null),
                (string) $row['pro_type'],
                (string) $row['item_code'],
                (string) $row['item_name'],
                PpicMasterService::decimal($row['qty_target'], 4),
                $row['wo_passed_count'] . '/' . $row['wo_total_count'] . ' WO',
                (string) $row['status'],
            ];
            if ($canViewFinancials) {
                $line[] = PpicMasterService::decimal($row['total_hpp'], 2);
                $line[] = PpicMasterService::decimal($row['hpp_per_unit'], 2);
            }
            $lines[] = $line;
        }

        $this->recordExportAudit('EXPORT_CSV', 'Daftar PRO CSV (' . count($result['rows']) . ' baris)');
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($handle, $line, ';');
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $this->response->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="daftar-pro.csv"')
            ->setBody((string) $content);
    }

    public function exportPdf()
    {
        $result = $this->service->listPros($this->filters());
        $canViewFinancials = FinancialVisibility::canViewCurrent();
        $rows   = [];
        foreach ($result['rows'] as $row) {
            $pdfRow = [
                (string) $row['pro_number'],
                \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null),
                (string) $row['pro_type'],
                $row['item_code'] . ' - ' . $row['item_name'],
                number_format((float) $row['qty_target'], 0, ',', '.') . ' pcs',
                $row['wo_passed_count'] . '/' . $row['wo_total_count'] . ' Lulus',
                (string) $row['status'],
            ];
            if ($canViewFinancials) { $pdfRow[] = 'Rp ' . number_format((float) $row['hpp_per_unit'], 2, ',', '.'); }
            $rows[] = $pdfRow;
        }

        $this->recordExportAudit('EXPORT_PDF', 'Daftar PRO PDF (' . count($rows) . ' baris)');
        $pdf = SimplePdfBuilder::buildTablePdf(
            'Daftar Production Order (PRO) - PT Jatim Food Nusantara',
            'Rekap Production Order dan status penyelesaian Work Order L1-L3 serta WO-QC.',
            $canViewFinancials ? ['No. PRO', 'Dibuat', 'Tipe', 'Produk Jadi (FG)', 'Target', 'Progres WO', 'Status', 'HPP / Unit'] : ['No. PRO', 'Dibuat', 'Tipe', 'Produk Jadi (FG)', 'Target', 'Progres WO', 'Status'],
            $rows,
            $canViewFinancials ? [13, 15, 11, 22, 10, 11, 9, 9] : [15, 16, 13, 26, 11, 11, 8],
            ['Total PRO: ' . count($rows)]
        );

        return $this->response->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="daftar-pro.pdf"')
            ->setBody($pdf);
    }

    private function recordExportAudit(string $action, string $label): void
    {
        $actor = $this->actor();
        if (($actor['id'] ?? 0) <= 0) {
            return;
        }
        Services::auditLog()->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'D3',
            'action'         => $action,
            'status'         => 'SUCCESS',
            'entity_type'    => 'production_orders',
            'entity_label'   => $label,
            'user_id'        => $actor['id'],
            'username'       => $actor['username'],
            'role_code'      => $actor['role_code'],
            'ip_address'     => $actor['ip'],
            'user_agent'     => $actor['user_agent'],
        ]);
    }

    /** @return array<string, string> */
    private function filters(): array
    {
        $proType = (string) $this->request->getGet('pro_type');
        $status = (string) $this->request->getGet('status');
        return [
            'q'        => trim((string) $this->request->getGet('q')),
            'pro_type' => in_array($proType, ['TUNGGAL', 'KONSOLIDASI', 'TAMBAHAN_RETUR'], true) ? $proType : '',
            'status'   => in_array($status, ['Draft', 'In Progress', 'Completed'], true) ? $status : '',
            'date_from' => $this->validDate((string) $this->request->getGet('date_from')),
            'date_to'   => $this->validDate((string) $this->request->getGet('date_to')),
        ];
    }

    private function validDate(string $value): string
    {
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', trim($value));

        return $date !== false && $date->format('Y-m-d') === trim($value) ? trim($value) : '';
    }

    private function hasPermission(string ...$codes): bool
    {
        return array_intersect($codes, session()->get('permissions') ?? []) !== [];
    }

    /** @return array<string, mixed> */
    private function viewData(string $title): array
    {
        $roleCode = (string) session()->get('role_code');
        $dashUrl  = $roleCode === 'ppic_manager' ? site_url('dashboard/ppic') : site_url('dashboard/production');

        return [
            'title'       => $title . ' - PT Jatim Food Nusantara',
            'userName'    => session()->get('full_name'),
            'roleCode'    => $roleCode,
            'userRole'    => session()->get('role_name'),
            'domainCode'  => 'D3',
            'activeMenu'  => $roleCode === 'ppic_manager' ? 'ppic_pro_wo' : 'd3_pro',
            'canManage'   => $this->hasPermission('d3.production.manage'),
            'canQcInspect' => $this->hasPermission('d4.qc.inspect'),
            'canExport'   => $this->hasPermission('d3.production.manage', 'd3.ppic.manage'),
            'canView'     => $this->hasPermission('d3.production.manage', 'd3.ppic.manage', 'd4.qc.inspect'),
            'canViewBom'  => $this->hasPermission('d3.production.manage', 'd3.ppic.manage'),
            'canViewFinancials' => FinancialVisibility::canViewCurrent(),
            'success'     => session()->getFlashdata('success'),
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => $roleCode === 'ppic_manager' ? 'PPIC' : 'Production', 'url' => $dashUrl],
                ['label' => 'PRO', 'url' => site_url('production/orders')],
                ['label' => $title, 'url' => null],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function actor(): array
    {
        return [
            'id'         => (int) session()->get('user_id'),
            'username'   => (string) session()->get('username'),
            'role_code'  => (string) session()->get('role_code'),
            'ip'         => $this->request->getIPAddress(),
            'user_agent' => $this->request->getUserAgent()->getAgentString(),
        ];
    }
}

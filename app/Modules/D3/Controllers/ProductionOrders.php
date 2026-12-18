<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\ProService;
use App\Modules\D3\Services\SimplePdfBuilder;
use CodeIgniter\Exceptions\PageNotFoundException;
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
        $result  = $this->service->listPros($filters);
        $kpis    = array_filter($filters, static fn (string $value): bool => $value !== '') === [] ? $result['kpis'] : $this->service->listPros([])['kpis'];

        return view('d3/pro/index', $this->viewData('Daftar Production Order (PRO)') + [
            'filters'     => $filters,
            'rows'        => $result['rows'],
            'kpis'        => $kpis,
            'openOrders'  => $this->service->getOpenSalesOrdersForForm(),
            'openReturns' => $this->service->getEligibleReturnsForForm(),
        ]);
    }

    public function create(): string
    {
        $allBoms    = $this->ppicService->listBom([], 1, 100, true)['rows'] ?? [];
        $boms       = array_values(array_filter($allBoms, static fn (array $bom): bool => ($bom['status'] ?? '') === 'ACTIVE'));
        // Opsi Versi BOM form PRO hanya versi ACTIVE atau INACTIVE yang
        // layak. WAITING_QC tidak pernah ditampilkan.
        $bomOptions = array_values(array_filter($allBoms, static fn (array $bom): bool => ! empty($bom['eligible_for_pro'])));
        $openOrders = $this->service->getOpenSalesOrdersForForm();
        $returns    = $this->service->getEligibleReturnsForForm();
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

        return view('d3/pro/create', $this->viewData('Buat Production Order (PRO) Baru') + [
            'activeBoms'          => $boms,
            'bomOptions'          => $bomOptions,
            'openOrders'          => $openOrders,
            'returns'             => $returns,
            'old'                 => $old,
            'preselectedSoItemId' => $preselectedSoItemId,
            'preselectedReturnId' => $preselectedReturnId,
            'errors'              => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function store()
    {
        try {
            $detail = $this->service->createPro($this->request->getPost(), $this->actor(), 'web');
            $proId  = (int) ($detail['pro']['id'] ?? 0);

            return redirect()->to(site_url('production/orders/' . $proId))
                ->with('success', 'Production Order ' . ($detail['pro']['pro_number'] ?? '') . ' berhasil dibuat beserta 4 Work Order dan snapshot BOM.')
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
        $detail = $this->service->getProDetail($id);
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
                        $unpostedSpbbByWo[$woId][] = (string) ($doc['spbb_number'] ?? 'SPBB') . ' (' . (string) ($doc['status'] ?? 'Requested') . ')';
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
            $msg = $res['released_count'] . ' WO berhasil dirilis & diterbitkan SPBB ke Gudang.';
            if ($res['pending_count'] > 0) {
                $msg .= ' ' . $res['pending_count'] . ' WO berstatus Pending Material karena stok kurang.';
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
        $lines  = [['No. PRO', 'Tipe', 'Kode FG', 'Produk Jadi', 'Qty Target (PCS)', 'Progres WO', 'Status', 'Total HPP', 'HPP / Unit']];
        foreach ($result['rows'] as $row) {
            $lines[] = [
                (string) $row['pro_number'],
                (string) $row['pro_type'],
                (string) $row['item_code'],
                (string) $row['item_name'],
                PpicMasterService::decimal($row['qty_target'], 4),
                $row['wo_passed_count'] . '/' . $row['wo_total_count'] . ' WO',
                (string) $row['status'],
                PpicMasterService::decimal($row['total_hpp'], 2),
                PpicMasterService::decimal($row['hpp_per_unit'], 2),
            ];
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
        $rows   = [];
        foreach ($result['rows'] as $row) {
            $rows[] = [
                (string) $row['pro_number'],
                (string) $row['pro_type'],
                $row['item_code'] . ' - ' . $row['item_name'],
                number_format((float) $row['qty_target'], 0, ',', '.') . ' pcs',
                $row['wo_passed_count'] . '/' . $row['wo_total_count'] . ' Lulus',
                (string) $row['status'],
                'Rp ' . number_format((float) $row['hpp_per_unit'], 2, ',', '.'),
            ];
        }

        $this->recordExportAudit('EXPORT_PDF', 'Daftar PRO PDF (' . count($rows) . ' baris)');
        $pdf = SimplePdfBuilder::buildTablePdf(
            'Daftar Production Order (PRO) - PT Jatim Food Nusantara',
            'Rekap Production Order dan status penyelesaian Work Order L1-L3 serta WO-QC.',
            ['No. PRO', 'Tipe', 'Produk Jadi (FG)', 'Target', 'Progres WO', 'Status', 'HPP / Unit'],
            $rows,
            [16, 13, 27, 11, 12, 10, 11],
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
            'success'     => session()->getFlashdata('success'),
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => $roleCode === 'ppic_manager' ? 'PPIC' : 'Production', 'url' => $dashUrl],
                ['label' => 'Production Order (PRO)', 'url' => site_url('production/orders')],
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

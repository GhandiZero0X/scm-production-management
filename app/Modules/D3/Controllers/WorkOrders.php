<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\SimplePdfBuilder;
use App\Modules\D3\Services\WorkOrderService;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Services;

class WorkOrders extends BaseController
{
    private WorkOrderService $service;

    public function __construct()
    {
        $this->service = Services::workOrderService();
    }

    public function index(): string
    {
        $filters = $this->filters();
        $result  = $this->service->listWorkOrders($filters);

        return view('d3/wo/index', $this->viewData('Daftar Work Order (L1-L3 & WO-QC)') + [
            'filters' => $filters,
            'rows'    => $result['rows'],
            'kpis'    => $result['kpis'],
        ]);
    }

    public function detail(int $id): string
    {
        $detail = $this->service->getWorkOrderDetail($id);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return view('d3/wo/detail', $this->viewData('Work Order ' . $detail['wo']['wo_number']) + [
            'detail' => $detail,
            'errors' => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function release(int $id)
    {
        try {
            $res = $this->service->releaseWorkOrder($id, $this->actor());

            return redirect()->to(site_url('production/work-orders/' . $id))
                ->with($res['released'] ? 'success' : 'error', $res['message']);
        } catch (DomainValidationException $e) {
            return redirect()->to(site_url('production/work-orders/' . $id))->with('error', $e->getMessage());
        }
    }

    public function execute(int $id)
    {
        try {
            $this->service->executeWorkOrder($id, $this->request->getPost(), $this->actor());

            return redirect()->to(site_url('production/work-orders/' . $id))
                ->with('success', 'Data eksekusi Work Order berhasil disimpan.');
        } catch (DomainValidationException $e) {
            $errors = $e->getErrors()['validation'] ?? [$e->getMessage()];

            return redirect()->back()->withInput()
                ->with('errors', is_array($errors) ? $errors : [$e->getMessage()]);
        }
    }

    public function exportCsv()
    {
        $result = $this->service->listWorkOrders($this->filters());
        $lines  = [['No. WO', 'No. PRO', 'Tahap', 'Produk Jadi', 'Target', 'Output', 'Status WO', 'Status QC', 'HPP Level']];
        foreach ($result['rows'] as $row) {
            $lines[] = [
                (string) $row['wo_number'],
                (string) $row['pro_number'],
                $row['wo_type'] . ' - ' . $row['level_name'],
                $row['item_code'] . ' - ' . $row['item_name'],
                PpicMasterService::decimal($row['qty_target'], 4),
                PpicMasterService::decimal($row['qty_output'], 4),
                (string) $row['status'],
                (string) $row['qc_status'],
                PpicMasterService::decimal($row['hpp_level_total'], 2),
            ];
        }

        $this->recordExportAudit('EXPORT_CSV', 'Daftar WO CSV (' . count($result['rows']) . ' baris)');
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($handle, $line, ';');
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $this->response->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="daftar-work-order.csv"')
            ->setBody((string) $content);
    }

    public function exportPdf()
    {
        $result = $this->service->listWorkOrders($this->filters());
        $rows   = [];
        foreach ($result['rows'] as $row) {
            $rows[] = [
                (string) $row['wo_number'],
                (string) $row['pro_number'],
                $row['wo_type'] . ' - ' . $row['level_name'],
                $row['item_code'] . ' - ' . $row['item_name'],
                number_format((float) $row['qty_output'], 0, ',', '.') . '/' . number_format((float) $row['qty_target'], 0, ',', '.'),
                (string) $row['status'],
                (string) $row['qc_status'],
                'Rp ' . number_format((float) $row['hpp_level_total'], 2, ',', '.'),
            ];
        }

        $this->recordExportAudit('EXPORT_PDF', 'Daftar WO PDF (' . count($rows) . ' baris)');
        $pdf = SimplePdfBuilder::buildTablePdf(
            'Daftar Work Order (WO) - PT Jatim Food Nusantara',
            'Monitoring status rilis, eksekusi, Rework, dan QC In-Process Work Order L1-L3 & WO-QC.',
            ['No. WO', 'No. PRO', 'Tahap', 'Produk FG', 'Out/Target', 'Status', 'QC', 'HPP Level'],
            $rows,
            [15, 13, 14, 22, 10, 10, 8, 8],
            ['Total WO: ' . count($rows)]
        );

        return $this->response->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="daftar-work-order.pdf"')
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
            'entity_type'    => 'work_orders',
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
        return [
            'q'         => trim((string) $this->request->getGet('q')),
            'wo_type'   => (string) $this->request->getGet('wo_type'),
            'status'    => (string) $this->request->getGet('status'),
            'qc_status' => (string) $this->request->getGet('qc_status'),
        ];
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
            'activeMenu'  => 'd3_wo',
            'canManage'   => in_array('d3.production.manage', session()->get('permissions') ?? [], true),
            'success'     => session()->getFlashdata('success'),
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => $roleCode === 'ppic_manager' ? 'PPIC' : 'Production', 'url' => $dashUrl],
                ['label' => 'Work Order (WO)', 'url' => site_url('production/work-orders')],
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

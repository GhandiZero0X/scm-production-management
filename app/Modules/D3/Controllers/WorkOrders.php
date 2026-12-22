<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\SimplePdfBuilder;
use App\Modules\D3\Services\WorkOrderService;
use CodeIgniter\Exceptions\PageNotFoundException;
use App\Modules\D3\Support\FinancialVisibility;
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
        $result  = FinancialVisibility::sanitize($this->service->listWorkOrders($filters));
        $kpis    = array_filter($filters, static fn (string $value): bool => $value !== '') === [] ? $result['kpis'] : FinancialVisibility::sanitize($this->service->listWorkOrders([]))['kpis'];

        return view('d3/wo/index', $this->viewData('Daftar WO') + [
            'filters' => $filters,
            'rows'    => $result['rows'],
            'kpis'    => $kpis,
        ]);
    }

    public function detail(int $id): string
    {
        $detail = FinancialVisibility::sanitize($this->service->getWorkOrderDetail($id));
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return view('d3/wo/detail', $this->viewData('WO ' . $detail['wo']['wo_number']) + [
            'detail' => $detail,
            'old'    => FinancialVisibility::sanitize(session()->getFlashdata('old') ?? []),
            'errors' => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function release(int $id)
    {
        try {
            $res = $this->service->releaseWorkOrder($id, $this->actor());

            return redirect()->to(site_url('production/work-orders/' . $id))
                ->with($res['released'] ? 'success' : 'error', $res['message'])
                ->with('success_link', ['url' => site_url('production/work-orders/' . $id), 'label' => 'Lihat WO']);
        } catch (DomainValidationException $e) {
            return redirect()->to(site_url('production/work-orders/' . $id))->with('error', $e->getMessage());
        }
    }

    public function execute(int $id)
    {
        try {
            $input = $this->request->getPost();
            if (! FinancialVisibility::canViewCurrent() && FinancialVisibility::financialInputKeys($input) !== []) {
                throw new DomainValidationException('VAL-003', 'Production Staff tidak boleh mengirim harga atau HPP. Harga dihitung sistem dari snapshot PPIC.', 403, ['validation' => ['Production Staff tidak boleh mengirim harga atau HPP.']]);
            }
            $this->service->executeWorkOrder($id, $input, $this->actor());

            return redirect()->to(site_url('production/work-orders/' . $id))
                ->with('success', 'Hasil kerja WO tersimpan.')
                ->with('success_link', ['url' => site_url('production/work-orders/' . $id), 'label' => 'Lihat WO']);
        } catch (DomainValidationException $e) {
            $errors = $e->getErrors()['validation'] ?? [$e->getMessage()];

            return redirect()->back()->withInput()
                ->with('errors', is_array($errors) ? $errors : [$e->getMessage()])
                ->with('old', $this->request->getPost());
        }
    }

    public function exportCsv()
    {
        $result = $this->service->listWorkOrders($this->filters());
        $canViewFinancials = FinancialVisibility::canViewCurrent();
        $lines  = [$canViewFinancials ? ['No. WO', 'No. PRO', 'Dibuat', 'Selesai', 'Tahap', 'Produk Jadi', 'Target', 'Output', 'Status WO', 'Status QC', 'HPP Level'] : ['No. WO', 'No. PRO', 'Dibuat', 'Selesai', 'Tahap', 'Produk Jadi', 'Target', 'Output', 'Status WO', 'Status QC']];
        foreach ($result['rows'] as $row) {
            $line = [
                (string) $row['wo_number'],
                (string) $row['pro_number'],
                \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null),
                \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['completed_at'] ?? null),
                $row['wo_type'] . ' - ' . $row['level_name'],
                $row['item_code'] . ' - ' . $row['item_name'],
                PpicMasterService::decimal($row['qty_target'], 4),
                PpicMasterService::decimal($row['qty_output'], 4),
                (string) $row['status'],
                (string) $row['qc_status'],
            ];
            if ($canViewFinancials) { $line[] = PpicMasterService::decimal($row['hpp_level_total'], 2); }
            $lines[] = $line;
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
        $canViewFinancials = FinancialVisibility::canViewCurrent();
        $rows   = [];
        foreach ($result['rows'] as $row) {
            $pdfRow = [
                (string) $row['wo_number'],
                (string) $row['pro_number'],
                \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null),
                \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['completed_at'] ?? null),
                $row['wo_type'] . ' - ' . $row['level_name'],
                $row['item_code'] . ' - ' . $row['item_name'],
                number_format((float) $row['qty_output'], 0, ',', '.') . '/' . number_format((float) $row['qty_target'], 0, ',', '.'),
                (string) $row['status'],
                (string) $row['qc_status'],
            ];
            if ($canViewFinancials) { $pdfRow[] = 'Rp ' . number_format((float) $row['hpp_level_total'], 2, ',', '.'); }
            $rows[] = $pdfRow;
        }

        $this->recordExportAudit('EXPORT_PDF', 'Daftar WO PDF (' . count($rows) . ' baris)');
        $pdf = SimplePdfBuilder::buildTablePdf(
            'Daftar Work Order (WO) - PT Jatim Food Nusantara',
            'Monitoring status rilis, eksekusi, Rework, dan QC In-Process Work Order L1-L3 & WO-QC.',
            $canViewFinancials ? ['No. WO', 'No. PRO', 'Dibuat', 'Selesai', 'Tahap', 'Produk FG', 'Out/Target', 'Status', 'QC', 'HPP Level'] : ['No. WO', 'No. PRO', 'Dibuat', 'Selesai', 'Tahap', 'Produk FG', 'Out/Target', 'Status', 'QC'],
            $rows,
            $canViewFinancials ? [12, 11, 14, 14, 11, 16, 8, 7, 6, 7] : [13, 12, 15, 15, 12, 18, 8, 7, 6],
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
        $woType = (string) $this->request->getGet('wo_type');
        $status = (string) $this->request->getGet('status');
        $qcStatus = (string) $this->request->getGet('qc_status');
        return [
            'q'         => trim((string) $this->request->getGet('q')),
            'wo_type'   => in_array($woType, ['L1', 'L2', 'L3', 'QC'], true) ? $woType : '',
            'status'    => in_array($status, ['Draft', 'Pending Material', 'Released', 'In Progress', 'Rework', 'Completed'], true) ? $status : '',
            'qc_status' => in_array($qcStatus, ['PENDING', 'LULUS', 'TIDAK_LULUS'], true) ? $qcStatus : '',
        ];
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
            'activeMenu'  => 'd3_wo',
            'canManage'   => $this->hasPermission('d3.production.manage'),
            'canQcInspect' => $this->hasPermission('d4.qc.inspect'),
            'canExport'   => $this->hasPermission('d3.production.manage', 'd3.ppic.manage'),
            'canView'     => $this->hasPermission('d3.production.manage', 'd3.ppic.manage', 'd4.qc.inspect'),
            'canViewFinancials' => FinancialVisibility::canViewCurrent(),
            'success'     => session()->getFlashdata('success'),
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => $roleCode === 'ppic_manager' ? 'PPIC' : 'Production', 'url' => $dashUrl],
                ['label' => 'WO', 'url' => site_url('production/work-orders')],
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

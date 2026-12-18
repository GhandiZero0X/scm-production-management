<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\ProResultService;
use App\Modules\D3\Services\SimplePdfBuilder;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Services;

class ProResults extends BaseController
{
    private ProResultService $service;

    public function __construct()
    {
        $this->service = Services::proResult();
    }

    public function index(): string
    {
        $filters = $this->filters();
        $data    = $this->service->indexData($filters);

        return view('d3/pro_results/index', $this->viewData('PRO Result & Rekap HPP') + [
            'filters'   => $filters,
            'rows'      => $data['rows'],
            'readyPros' => $data['ready_pros'],
        ]);
    }

    public function create(): string
    {
        $data      = $this->service->indexData();
        $selProId  = (int) ($this->request->getGet('pro_id') ?: 0);

        return view('d3/pro_results/create', $this->viewData('Input PRO Result & Kunci HPP') + [
            'readyPros'     => $data['ready_pros'],
            'selectedProId' => $selProId,
            'old'           => session()->getFlashdata('old') ?? [],
            'errors'        => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function store()
    {
        try {
            $detail = $this->service->recordResult($this->request->getPost(), $this->actor(), 'web');
            $resId  = (int) ($detail['result']['id'] ?? 0);

            return redirect()->to(site_url('production/results/' . $resId))
                ->with('success', 'PRO Result berhasil disimpan. Snapshot HPP bersih terkunci permanen & dikirim ke QC (IR).')
                ->with('success_link', ['url' => site_url('production/results/' . $resId), 'label' => 'Lihat PRO Result']);
        } catch (DomainValidationException $e) {
            $errors = $e->getErrors()['validation'] ?? [$e->getMessage()];

            return redirect()->back()->withInput()
                ->with('errors', is_array($errors) ? $errors : [$e->getMessage()])
                ->with('old', $this->request->getPost());
        }
    }

    public function detail(int $id): string
    {
        $detail = $this->service->getDetail($id);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return view('d3/pro_results/detail', $this->viewData('Detail PRO Result ' . $detail['result']['pro_number']) + [
            'detail' => $detail,
        ]);
    }

    public function exportCsv()
    {
        $data  = $this->service->indexData($this->filters());
        $lines = [['No. PRO', 'Produk Jadi', 'Qty Target', 'Qty Hasil (PCS)', 'Total HPP Snapshot', 'HPP / Unit', 'Status']];
        foreach ($data['rows'] as $row) {
            $lines[] = [
                (string) $row['pro_number'],
                $row['item_code'] . ' - ' . $row['item_name'],
                PpicMasterService::decimal($row['qty_target'], 4),
                PpicMasterService::decimal($row['qty_produced'], 4),
                PpicMasterService::decimal($row['total_hpp_snapshot'], 2),
                PpicMasterService::decimal($row['hpp_per_unit_snapshot'], 2),
                (string) $row['status'],
            ];
        }

        $this->recordExportAudit('EXPORT_CSV', 'PRO Result CSV (' . count($data['rows']) . ' baris)');
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($handle, $line, ';');
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $this->response->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="pro-results.csv"')
            ->setBody((string) $content);
    }

    public function exportPdf()
    {
        $data = $this->service->indexData($this->filters());
        $rows = [];
        foreach ($data['rows'] as $row) {
            $rows[] = [
                (string) $row['pro_number'],
                $row['item_code'] . ' - ' . $row['item_name'],
                number_format((float) $row['qty_produced'], 0, ',', '.') . ' pcs',
                'Rp ' . number_format((float) $row['total_hpp_snapshot'], 2, ',', '.'),
                'Rp ' . number_format((float) $row['hpp_per_unit_snapshot'], 2, ',', '.'),
                (string) $row['status'],
            ];
        }

        $this->recordExportAudit('EXPORT_PDF', 'PRO Result PDF (' . count($rows) . ' baris)');
        $pdf = SimplePdfBuilder::buildTablePdf(
            'PRO Result & Snapshot HPP - PT Jatim Food Nusantara',
            'Hasil produksi final dan snapshot HPP bersih terkunci setelah seluruh WO lulus QC.',
            ['No. PRO', 'Produk Jadi (FG)', 'Qty Hasil', 'Total HPP Snapshot', 'HPP / Unit', 'Status'],
            $rows,
            [16, 30, 12, 16, 14, 12],
            ['Total PRO Result: ' . count($rows)]
        );

        return $this->response->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="pro-results.pdf"')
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
            'entity_type'    => 'pro_results',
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
        $status = (string) $this->request->getGet('status');
        return [
            'q'         => trim((string) $this->request->getGet('q')),
            'status'    => in_array($status, ['Pending QC', 'Inspected'], true) ? $status : '',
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
            'activeMenu'  => 'd3_pro_result',
            'canManage'   => $this->hasPermission('d3.production.manage'),
            'canQcInspect' => $this->hasPermission('d4.qc.inspect'),
            'canExport'   => $this->hasPermission('d3.production.manage', 'd3.ppic.manage'),
            'canView'     => $this->hasPermission('d3.production.manage', 'd3.ppic.manage', 'd4.qc.inspect'),
            'success'     => session()->getFlashdata('success'),
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => $roleCode === 'ppic_manager' ? 'PPIC' : 'Production', 'url' => $dashUrl],
                ['label' => 'PRO Result & HPP', 'url' => site_url('production/results')],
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

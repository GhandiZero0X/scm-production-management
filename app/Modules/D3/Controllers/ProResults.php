<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\ProResultService;
use App\Modules\D3\Services\SimplePdfBuilder;
use CodeIgniter\Exceptions\PageNotFoundException;
use App\Modules\D3\Support\FinancialVisibility;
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
        $data    = FinancialVisibility::sanitize($this->service->indexData($filters));

        return view('d3/pro_results/index', $this->viewData('PRO Result') + [
            'filters'   => $filters,
            'rows'      => $data['rows'],
            'readyPros' => $data['ready_pros'],
        ]);
    }

    public function create(): string
    {
        $data      = FinancialVisibility::sanitize($this->service->indexData());
        $selProId  = (int) ($this->request->getGet('pro_id') ?: 0);

        return view('d3/pro_results/create', $this->viewData('Isi PRO Result') + [
            'readyPros'     => $data['ready_pros'],
            'selectedProId' => $selProId,
            'old'           => FinancialVisibility::sanitize(session()->getFlashdata('old') ?? []),
            'errors'        => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function store()
    {
        try {
            $input = $this->request->getPost();
            if (! FinancialVisibility::canViewCurrent() && FinancialVisibility::financialInputKeys($input) !== []) {
                throw new DomainValidationException('VAL-003', 'Production Staff tidak boleh mengirim harga atau HPP. Harga dihitung sistem dari snapshot PPIC.', 403, ['validation' => ['Production Staff tidak boleh mengirim harga atau HPP.']]);
            }
            $detail = $this->service->recordResult($input, $this->actor(), 'web');
            $resId  = (int) ($detail['result']['id'] ?? 0);

            return redirect()->to(site_url('production/results/' . $resId))
                ->with('success', FinancialVisibility::canViewCurrent() ? 'PRO Result tersimpan dan terkirim ke QC. HPP sudah terkunci.' : 'PRO Result tersimpan dan terkirim ke QC.')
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
        $detail = FinancialVisibility::sanitize($this->service->getDetail($id));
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
        $canViewFinancials = FinancialVisibility::canViewCurrent();
        $lines = [$canViewFinancials ? ['No. PRO', 'Dicatat', 'Produk Jadi', 'Qty Target', 'Qty Hasil (PCS)', 'Total HPP Snapshot', 'HPP / Unit', 'Status'] : ['No. PRO', 'Dicatat', 'Produk Jadi', 'Qty Target', 'Qty Hasil (PCS)', 'Status']];
        foreach ($data['rows'] as $row) {
            $line = [
                (string) $row['pro_number'],
                \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null),
                $row['item_code'] . ' - ' . $row['item_name'],
                PpicMasterService::decimal($row['qty_target'], 4),
                PpicMasterService::decimal($row['qty_produced'], 4),
            ];
            if ($canViewFinancials) {
                $line[] = PpicMasterService::decimal($row['total_hpp_snapshot'], 2);
                $line[] = PpicMasterService::decimal($row['hpp_per_unit_snapshot'], 2);
            }
            $line[] = (string) $row['status'];
            $lines[] = $line;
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
        $canViewFinancials = FinancialVisibility::canViewCurrent();
        $rows = [];
        foreach ($data['rows'] as $row) {
            $pdfRow = [
                (string) $row['pro_number'],
                \App\Modules\D3\Support\D3Presenter::dateTimeSeconds($row['created_at'] ?? null),
                $row['item_code'] . ' - ' . $row['item_name'],
                number_format((float) $row['qty_produced'], 0, ',', '.') . ' pcs',
            ];
            if ($canViewFinancials) {
                $pdfRow[] = 'Rp ' . number_format((float) $row['total_hpp_snapshot'], 2, ',', '.');
                $pdfRow[] = 'Rp ' . number_format((float) $row['hpp_per_unit_snapshot'], 2, ',', '.');
            }
            $pdfRow[] = (string) $row['status'];
            $rows[] = $pdfRow;
        }

        $this->recordExportAudit('EXPORT_PDF', 'PRO Result PDF (' . count($rows) . ' baris)');
        $pdf = SimplePdfBuilder::buildTablePdf(
            $canViewFinancials ? 'PRO Result & Snapshot HPP - PT Jatim Food Nusantara' : 'PRO Result - PT Jatim Food Nusantara',
            $canViewFinancials ? 'Hasil produksi final dan snapshot HPP bersih terkunci setelah seluruh WO lulus QC.' : 'Hasil produksi final setelah seluruh WO lulus QC.',
            $canViewFinancials ? ['No. PRO', 'Dicatat', 'Produk Jadi (FG)', 'Qty Hasil', 'Total HPP Snapshot', 'HPP / Unit', 'Status'] : ['No. PRO', 'Dicatat', 'Produk Jadi (FG)', 'Qty Hasil', 'Status'],
            $rows,
            $canViewFinancials ? [14, 16, 24, 10, 15, 11, 10] : [17, 18, 32, 13, 20],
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
            'canViewFinancials' => FinancialVisibility::canViewCurrent(),
            'success'     => session()->getFlashdata('success'),
            'error'       => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => $roleCode === 'ppic_manager' ? 'PPIC' : 'Production', 'url' => $dashUrl],
                ['label' => 'PRO Result', 'url' => site_url('production/results')],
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

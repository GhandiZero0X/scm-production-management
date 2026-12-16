<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\SimplePdfBuilder;
use Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;

class StandardCosts extends BaseController
{
    private PpicMasterService $service;

    public function __construct()
    {
        $this->service = Services::ppicMaster();
    }

    public function index()
    {
        $filters = $this->filters();
        $result = $this->service->listStandardCosts($filters, 1, 10, true);
        return view('ppic/standard_costs/index', $this->viewData('Master Harga Standar Item') + [
            'filters' => $filters, 'result' => $result,
        ]);
    }

    public function detail(int $id)
    {
        $detail = $this->service->standardCostDetail($id);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }
        return view('ppic/standard_costs/detail', $this->viewData('Detail Harga Standar Item') + ['detail' => $detail]);
    }

    public function create()
    {
        return view('ppic/standard_costs/form', $this->viewData('Tambah Harga Standar Item') + [
            'items' => $this->service->standardCostItems(), 'detail' => null,
            'activeCosts' => $this->activeCostMap(),
            'old' => session()->getFlashdata('old') ?? [], 'errors' => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function store()
    {
        try {
            $detail = $this->service->createStandardCost($this->request->getPost(), $this->actor(), 'web');
            return redirect()->to(site_url('master/standard-costs/' . $detail['id']))
                ->with('success', 'Harga standar berhasil ditambah. Harga aktif lama menjadi riwayat.');
        } catch (DomainValidationException $e) {
            return redirect()->back()->withInput()->with('errors', $this->errors($e))->with('old', $this->request->getPost());
        }
    }

    public function edit(int $id)
    {
        $detail = $this->service->standardCostDetail($id);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }
        return view('ppic/standard_costs/form', $this->viewData('Ubah Harga Standar Item') + [
            'items' => $this->service->standardCostItems(false), 'detail' => $detail,
            'activeCosts' => $this->activeCostMap(),
            'old' => session()->getFlashdata('old') ?? [], 'errors' => session()->getFlashdata('errors') ?? [],
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function activeCostMap(): array
    {
        $rows = $this->service->listStandardCosts(['status' => 'active'], 1, 10, true)['rows'] ?? [];
        $map  = [];
        foreach ($rows as $row) {
            $map[(int) $row['item_id']] = $row;
        }
        return $map;
    }

    public function update(int $id)
    {
        try {
            $detail = $this->service->updateStandardCost($id, $this->request->getPost(), $this->actor(), 'web');
            return redirect()->to(site_url('master/standard-costs/' . $detail['id']))
                ->with('success', 'Harga standar berhasil diubah. Riwayat lama tetap tersimpan.');
        } catch (DomainValidationException $e) {
            return redirect()->back()->withInput()->with('errors', $this->errors($e))->with('old', $this->request->getPost());
        }
    }

    public function exportCsv()
    {
        $result = $this->service->listStandardCosts($this->filters(), 1, 10, true);
        $lines = [['Kode Item', 'Nama Item', 'Jenis', 'Satuan', 'Harga Standar', 'Tanggal Berlaku', 'Status']];
        foreach ($result['rows'] as $row) {
            $lines[] = [$row['item_code'], $row['item_name'], $row['item_type'], $row['unit_code'], PpicMasterService::decimal($row['standard_cost'], 2), $row['effective_date'], $row['status_label']];
        }
        $this->recordExportAudit('EXPORT_CSV', 'Master Harga Standar CSV (' . count($result['rows']) . ' baris)');
        return $this->csv('harga-standar-item.csv', $lines);
    }

    public function exportPdf()
    {
        $result = $this->service->listStandardCosts($this->filters(), 1, 10, true);
        $rows = [];
        foreach ($result['rows'] as $row) {
            $rows[] = [
                (string) $row['item_code'],
                (string) $row['item_name'],
                (string) $row['item_type'],
                (string) $row['unit_code'],
                'Rp ' . number_format((float) $row['standard_cost'], 2, ',', '.'),
                date('d-m-Y', strtotime((string) $row['effective_date'])),
                (string) $row['status_label'],
            ];
        }
        $this->recordExportAudit('EXPORT_PDF', 'Master Harga Standar PDF (' . count($rows) . ' baris)');
        $pdf = SimplePdfBuilder::buildTablePdf(
            'Master Harga Standar Item - PT Jatim Food Nusantara',
            'Daftar harga standar bahan baku (RM), jasa utilitas (JASA), dan bahan QC.',
            ['Kode Item', 'Nama Item', 'Jenis', 'Satuan', 'Harga Standar', 'Berlaku', 'Status'],
            $rows,
            [14, 30, 12, 8, 16, 10, 10],
            ['Total data: ' . count($rows)]
        );
        return $this->response->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="harga-standar-item.pdf"')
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
            'domain_code' => 'D3',
            'action' => $action,
            'status' => 'SUCCESS',
            'entity_type' => 'item_standard_costs',
            'entity_label' => $label,
            'user_id' => $actor['id'],
            'username' => $actor['username'],
            'role_code' => $actor['role_code'],
            'ip_address' => $actor['ip'],
            'user_agent' => $actor['user_agent'],
        ]);
    }

    private function filters(): array
    {
        $itemType = (string) $this->request->getGet('item_type');
        $status = (string) $this->request->getGet('status');
        $validDate = static function (mixed $value): string {
            $date = trim((string) $value);
            $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
            return $parsed !== false && $parsed->format('Y-m-d') === $date ? $date : '';
        };
        return [
            'q' => trim((string) $this->request->getGet('q')),
            'item_type' => in_array($itemType, ['RM', 'JASA', 'QC_CONSUMABLE'], true) ? $itemType : '',
            'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
            'date_from' => $validDate($this->request->getGet('date_from')),
            'date_to' => $validDate($this->request->getGet('date_to')),
        ];
    }

    private function hasPermission(string ...$codes): bool
    {
        return array_intersect($codes, session()->get('permissions') ?? []) !== [];
    }

    private function viewData(string $title): array
    {
        $roleCode = (string) session()->get('role_code');
        $rootCrumb = $roleCode === 'admin_master'
            ? ['label' => 'Master Operasional', 'url' => site_url('dashboard/admin')]
            : ['label' => 'PPIC', 'url' => site_url('dashboard/ppic')];

        return [
            'title' => $title . ' - PT Jatim Food Nusantara',
            'userName' => session()->get('full_name'), 'roleCode' => $roleCode,
            'userRole' => session()->get('role_name'), 'domainCode' => 'D3',
            'activeMenu' => $roleCode === 'admin_master' ? 'admin_standard_cost' : 'ppic_costs',
            'canManage' => $this->hasPermission('d3.ppic.manage', 'sys.master.manage'),
            'canExportCsv' => $this->hasPermission('d3.ppic.manage', 'sys.master.manage'),
            'canExportPdf' => $this->hasPermission('d3.ppic.manage'),
            'canExport' => $this->hasPermission('d3.ppic.manage'),
            'canView' => $this->hasPermission('d3.ppic.manage', 'd3.production.manage', 'sys.master.manage'),
            'success' => session()->getFlashdata('success'), 'error' => session()->getFlashdata('error'),
            'breadcrumbs' => [
                $rootCrumb,
                ['label' => 'Master Harga Standar Item', 'url' => site_url('master/standard-costs')],
                ['label' => $title, 'url' => null],
            ],
        ];
    }

    private function actor(): array
    {
        return ['id' => (int) session()->get('user_id'), 'username' => session()->get('username'), 'role_code' => session()->get('role_code'), 'ip' => $this->request->getIPAddress(), 'user_agent' => $this->request->getUserAgent()->getAgentString()];
    }

    private function errors(DomainValidationException $e): array
    {
        $errors = $e->getErrors()['validation'] ?? [];
        return is_array($errors) && $errors !== [] ? $errors : [$e->getMessage()];
    }

    private function csv(string $filename, array $lines)
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($handle, $line, ';');
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);
        return $this->response->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($content);
    }
}

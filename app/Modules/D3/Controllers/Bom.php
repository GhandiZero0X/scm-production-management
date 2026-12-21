<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\SimplePdfBuilder;
use App\Modules\D3\Support\FinancialVisibility;
use Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;

class Bom extends BaseController
{
    private PpicMasterService $service;

    public function __construct()
    {
        $this->service = Services::ppicMaster();
    }

    public function index()
    {
        $filters = $this->filters();
        $result = FinancialVisibility::sanitize($this->service->listBom($filters, 1, 10, true));
        $allRows = array_filter($filters, static fn (string $value): bool => $value !== '') === [] ? ($result['rows'] ?? []) : (FinancialVisibility::sanitize($this->service->listBom([], 1, 10, true))['rows'] ?? []);
        $activeCount = count(array_filter($allRows, static fn (array $r): bool => ! empty($r['is_active'])));
        return view('ppic/bom/index', $this->viewData('Master BOM') + [
            'filters' => $filters,
            'versions' => $this->service->bomVersions(),
            'result' => $result,
            'kpis' => [
                'active' => $activeCount,
                'inactive' => count($allRows) - $activeCount,
                'products' => count(array_unique(array_map(static fn (array $r): int => (int) ($r['item_fg_id'] ?? 0), $allRows))),
            ],
        ]);
    }

    public function detail(int $id)
    {
        $qty = (string) ($this->request->getGet('qty') ?: '1.0000');
        $detail = FinancialVisibility::sanitize($this->service->bomDetail($id, $qty));
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }
        $qcConsumables = array_values(array_filter(
            $this->service->bomComponentItems(),
            static fn (array $item): bool => ($item['item_type'] ?? '') === 'QC_CONSUMABLE'
        ));
        return view('ppic/bom/detail', $this->viewData('Detail Master BOM') + [
            'detail'        => $detail,
            'previousDetail' => FinancialVisibility::sanitize($this->service->previousBomDetail($detail, $qty)),
            'canQcBom'      => $this->hasPermission('d4.qc.inspect'),
            'qcConsumables' => FinancialVisibility::sanitize($qcConsumables),
            'errors'        => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function saveQcItems(int $id)
    {
        try {
            $detail = $this->service->saveBomQcItems(
                $id,
                (array) ($this->request->getPost('items') ?? []),
                true,
                $this->actor(),
                'web'
            );
            $message = ($detail['status'] ?? '') === 'ACTIVE'
                ? 'Kebutuhan QC Level 4 berhasil disimpan dan Master BOM versi ' . $detail['version'] . ' kini menjadi Default Aktif.'
                : 'Kebutuhan QC Level 4 berhasil disimpan. Status Master BOM versi ' . $detail['version'] . ' tetap ' . ($detail['status_label'] ?? 'Nonaktif') . ' dan Default Aktif tidak berubah.';
            return redirect()->to(site_url('production/bom/' . $detail['id']))->with('success', $message)
                ->with('success_link', ['url' => site_url('production/bom/' . $detail['id']), 'label' => 'Lihat Master BOM']);
        } catch (DomainValidationException $e) {
            return redirect()->back()->withInput()->with('errors', $this->errors($e));
        }
    }

    public function create()
    {
        return view('ppic/bom/form', $this->viewData('Tambah Master BOM') + $this->formData(null));
    }

    public function store()
    {
        try {
            $detail = $this->service->createBom($this->request->getPost(), $this->actor(), 'web');
            return redirect()->to(site_url('production/bom/' . $detail['id']))
                ->with('success', 'Master BOM versi ' . $detail['version'] . ' berhasil dibuat.')
                ->with('success_link', ['url' => site_url('production/bom/' . $detail['id']), 'label' => 'Lihat Master BOM']);
        } catch (DomainValidationException $e) {
            return redirect()->back()->withInput()->with('errors', $this->errors($e))->with('old', $this->request->getPost());
        }
    }

    public function edit(int $id)
    {
        $detail = $this->service->bomDetail($id);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }
        return view('ppic/bom/form', $this->viewData('Ubah Master BOM') + $this->formData($detail));
    }

    public function update(int $id)
    {
        try {
            $detail = $this->service->updateBom($id, $this->request->getPost(), $this->actor(), 'web');
            $message = ! empty($detail['created_new_version'])
                ? 'Perubahan disimpan sebagai Master BOM versi ' . $detail['version'] . '. Versi lama dan snapshot transaksi tidak berubah.'
                : 'Master BOM berhasil diubah.';
            return redirect()->to(site_url('production/bom/' . $detail['id']))->with('success', $message)
                ->with('success_link', ['url' => site_url('production/bom/' . $detail['id']), 'label' => 'Lihat Master BOM']);
        } catch (DomainValidationException $e) {
            return redirect()->back()->withInput()->with('errors', $this->errors($e))->with('old', $this->request->getPost());
        }
    }

    public function toggle(int $id)
    {
        try {
            $active = PpicMasterService::boolValue($this->request->getPost('is_active'));
            $detail = $this->service->toggleBom($id, $active, $this->actor(), 'web');
            return redirect()->to(site_url('production/bom/' . $detail['id']))
                ->with('success', 'Master BOM versi ' . $detail['version'] . ' kini menjadi Default Aktif. Versi Default Aktif sebelumnya menjadi Nonaktif, PRO lama tidak berubah, dan PRO baru memakai versi ini.')
                ->with('success_link', ['url' => site_url('production/bom/' . $detail['id']), 'label' => 'Lihat Master BOM']);
        } catch (DomainValidationException $e) {
            return redirect()->back()->with('error', implode(' ', $this->errors($e)));
        }
    }

    public function exportCsv()
    {
        $result = FinancialVisibility::sanitize($this->service->listBom($this->filters(), 1, 10, true));
        $canViewFinancials = FinancialVisibility::canViewCurrent();
        $lines = [$canViewFinancials ? ['Kode Produk', 'Nama Produk', 'Versi', 'Status', 'Jumlah Level', 'Jumlah Item', 'Estimasi HPP per PCS', 'Keterangan'] : ['Kode Produk', 'Nama Produk', 'Versi', 'Status', 'Jumlah Level', 'Jumlah Item', 'Keterangan']];
        foreach ($result['rows'] as $row) {
            $line = [$row['item_code'], $row['item_name'], 'v' . $row['version'], $row['status_label'] ?? ($row['is_active'] ? 'Default Aktif' : 'Nonaktif'), (string) $row['level_count'], (string) $row['item_count']];
            if ($canViewFinancials) { $line[] = PpicMasterService::decimal($row['estimated_hpp_per_unit'], 2); }
            $line[] = (string) ($row['notes'] ?? '');
            $lines[] = $line;
        }
        $this->recordExportAudit('EXPORT_CSV', 'Master BOM CSV (' . count($result['rows']) . ' baris)');
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($handle, $line, ';');
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);
        return $this->response->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="master-bom.csv"')
            ->setBody($content);
    }

    public function exportPdf()
    {
        $result = FinancialVisibility::sanitize($this->service->listBom($this->filters(), 1, 10, true));
        $canViewFinancials = FinancialVisibility::canViewCurrent();
        $rows = [];
        foreach ($result['rows'] as $row) {
            $pdfRow = [
                (string) $row['item_code'],
                (string) $row['item_name'],
                'v' . $row['version'],
                $row['status_label'] ?? ($row['is_active'] ? 'Default Aktif' : 'Nonaktif'),
                $row['level_count'] . ' lvl / ' . $row['item_count'] . ' item',
            ];
            if ($canViewFinancials) { $pdfRow[] = 'Rp ' . number_format((float) $row['estimated_hpp_per_unit'], 2, ',', '.'); }
            $rows[] = $pdfRow;
        }
        $this->recordExportAudit('EXPORT_PDF', 'Master BOM PDF (' . count($rows) . ' baris)');
        $pdf = SimplePdfBuilder::buildTablePdf(
            'Daftar Master BOM - PT Jatim Food Nusantara',
            'Takaran masak dan cadangan Rework dipisah per komponen.',
            $canViewFinancials ? ['Kode FG', 'Nama Produk', 'Versi', 'Status', 'Komposisi', 'Estimasi HPP/PCS'] : ['Kode FG', 'Nama Produk', 'Versi', 'Status', 'Komposisi'],
            $rows,
            $canViewFinancials ? [14, 32, 8, 12, 16, 18] : [16, 38, 10, 16, 20],
            ['Total data: ' . count($rows)]
        );
        return $this->response->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="master-bom.pdf"')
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
            'entity_type' => 'bom_headers',
            'entity_label' => $label,
            'user_id' => $actor['id'],
            'username' => $actor['username'],
            'role_code' => $actor['role_code'],
            'ip_address' => $actor['ip'],
            'user_agent' => $actor['user_agent'],
        ]);
    }

    private function formData(?array $detail): array
    {
        return [
            'detail' => $detail,
            'products' => $this->service->bomProducts($detail === null),
            'components' => FinancialVisibility::sanitize($this->service->bomComponentItems()),
            'levelNames' => PpicMasterService::LEVEL_NAMES,
            'old' => session()->getFlashdata('old') ?? [],
            'errors' => session()->getFlashdata('errors') ?? [],
        ];
    }

    private function filters(): array
    {
        $status = (string) $this->request->getGet('status');
        $version = (int) $this->request->getGet('version');
        return [
            'q' => trim((string) $this->request->getGet('q')),
            'status' => in_array($status, ['active', 'inactive', 'waiting_qc'], true) ? $status : '',
            'version' => $version > 0 ? (string) $version : '',
        ];
    }

    private function hasPermission(string ...$codes): bool
    {
        return array_intersect($codes, session()->get('permissions') ?? []) !== [];
    }

    private function viewData(string $title): array
    {
        return [
            'title' => $title . ' - PT Jatim Food Nusantara',
            'userName' => session()->get('full_name'), 'roleCode' => session()->get('role_code'),
            'userRole' => session()->get('role_name'), 'domainCode' => 'D3',
            'activeMenu' => 'ppic_bom',
            'canManage' => $this->hasPermission('d3.ppic.manage'),
            'canExport' => $this->hasPermission('d3.ppic.manage', 'd3.production.manage'),
            'canView' => $this->hasPermission('d3.ppic.manage', 'd3.production.manage'),
            'canViewFinancials' => FinancialVisibility::canViewCurrent(),
            'success' => session()->getFlashdata('success'), 'error' => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => 'PPIC', 'url' => site_url('dashboard/ppic')],
                ['label' => 'Master BOM', 'url' => site_url('production/bom')],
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
}

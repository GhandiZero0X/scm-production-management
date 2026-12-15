<?php

namespace App\Controllers\Ppic;

use App\Controllers\BaseController;
use App\Libraries\PpicMasterService;
use CodeIgniter\Exceptions\PageNotFoundException;
use InvalidArgumentException;

class Bom extends BaseController
{
    private PpicMasterService $service;

    public function __construct()
    {
        $this->service = new PpicMasterService();
    }

    public function index()
    {
        $filters = $this->filters();
        $page = max(1, (int) $this->request->getGet('page'));
        $perPage = min(50, max(5, (int) ($this->request->getGet('per_page') ?: 10)));
        return view('ppic/bom/index', $this->viewData('Master BOM') + [
            'filters' => $filters,
            'result' => $this->service->listBom($filters, $page, $perPage),
        ]);
    }

    public function detail(int $id)
    {
        $qty = max(0.0001, (float) ($this->request->getGet('qty') ?: 1));
        $detail = $this->service->bomDetail($id, $qty);
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound();
        }
        return view('ppic/bom/detail', $this->viewData('Detail Master BOM') + ['detail' => $detail]);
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
                ->with('success', 'Master BOM versi ' . $detail['version'] . ' berhasil dibuat.');
        } catch (InvalidArgumentException $e) {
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
            return redirect()->to(site_url('production/bom/' . $detail['id']))->with('success', $message);
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->withInput()->with('errors', $this->errors($e))->with('old', $this->request->getPost());
        }
    }

    public function toggle(int $id)
    {
        try {
            $active = PpicMasterService::boolValue($this->request->getPost('is_active'));
            $detail = $this->service->toggleBom($id, $active, $this->actor(), 'web');
            return redirect()->to(site_url('production/bom/' . $detail['id']))
                ->with('success', $active ? 'Master BOM diaktifkan. Versi aktif lain untuk produk ini dinonaktifkan.' : 'Master BOM dinonaktifkan.');
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', implode(' ', $this->errors($e)));
        }
    }

    public function exportCsv()
    {
        $result = $this->service->listBom($this->filters(), 1, 10, true);
        $lines = [['Kode Produk', 'Nama Produk', 'Versi', 'Status', 'Jumlah Level', 'Jumlah Item', 'Estimasi HPP per PCS', 'Keterangan']];
        foreach ($result['rows'] as $row) {
            $lines[] = [$row['item_code'], $row['item_name'], $row['version'], $row['is_active'] ? 'Aktif' : 'Nonaktif', $row['level_count'], $row['item_count'], number_format($row['estimated_hpp_per_unit'], 2, '.', ''), $row['notes']];
        }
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

    private function formData(?array $detail): array
    {
        return [
            'detail' => $detail,
            'products' => $this->service->bomProducts($detail === null),
            'components' => $this->service->bomComponentItems(),
            'levelNames' => PpicMasterService::LEVEL_NAMES,
            'old' => session()->getFlashdata('old') ?? [],
            'errors' => session()->getFlashdata('errors') ?? [],
        ];
    }

    private function filters(): array
    {
        return [
            'q' => trim((string) $this->request->getGet('q')),
            'status' => (string) $this->request->getGet('status'),
            'version' => (string) $this->request->getGet('version'),
        ];
    }

    private function viewData(string $title): array
    {
        return [
            'title' => $title . ' - PT Jatim Food Nusantara',
            'userName' => session()->get('full_name'), 'roleCode' => session()->get('role_code'),
            'userRole' => session()->get('role_name'), 'domainCode' => 'D3',
            'activeMenu' => 'd3_bom',
            'canManage' => in_array('d3.ppic.manage', session()->get('permissions') ?? [], true),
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

    private function errors(InvalidArgumentException $e): array
    {
        $decoded = json_decode($e->getMessage(), true);
        return is_array($decoded) ? $decoded : [$e->getMessage()];
    }
}

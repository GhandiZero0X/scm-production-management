<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\PpicMasterService;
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
        $page = max(1, (int) $this->request->getGet('page'));
        $perPage = min(50, max(5, (int) ($this->request->getGet('per_page') ?: 10)));
        $result = $this->service->listStandardCosts($filters, $page, $perPage);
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
            'old' => session()->getFlashdata('old') ?? [], 'errors' => session()->getFlashdata('errors') ?? [],
        ]);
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
        return $this->csv('harga-standar-item.csv', $lines);
    }

    private function filters(): array
    {
        return [
            'q' => trim((string) $this->request->getGet('q')),
            'item_type' => (string) $this->request->getGet('item_type'),
            'status' => (string) $this->request->getGet('status'),
            'date_from' => (string) $this->request->getGet('date_from'),
            'date_to' => (string) $this->request->getGet('date_to'),
        ];
    }

    private function viewData(string $title): array
    {
        return [
            'title' => $title . ' - PT Jatim Food Nusantara',
            'userName' => session()->get('full_name'), 'roleCode' => session()->get('role_code'),
            'userRole' => session()->get('role_name'), 'domainCode' => 'D3',
            'activeMenu' => 'd3_standard_costs',
            'canManage' => in_array('d3.ppic.manage', session()->get('permissions') ?? [], true),
            'success' => session()->getFlashdata('success'), 'error' => session()->getFlashdata('error'),
            'breadcrumbs' => [
                ['label' => 'PPIC', 'url' => site_url('dashboard/ppic')],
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

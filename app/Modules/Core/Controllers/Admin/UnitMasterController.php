<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Repositories\CoreMasterDataRepository;
use Modules\Core\Services\CoreCsvExportService;
use Modules\Core\Services\CoreMasterDataService;

class UnitMasterController extends BaseController
{
    private CoreMasterDataRepository $repo;
    private CoreMasterDataService $service;
    private CoreCsvExportService $csvExport;

    public function __construct(
        ?CoreMasterDataRepository $repo = null,
        ?CoreMasterDataService $service = null,
        ?CoreCsvExportService $csvExport = null
    ) {
        $this->repo      = $repo ?? new CoreMasterDataRepository();
        $this->service   = $service ?? Services::coreMasterData();
        $this->csvExport = $csvExport ?? Services::coreCsvExport();
    }

    public function index()
    {
        $filters = [
            'q'      => trim((string) $this->request->getGet('q')),
            'status' => trim((string) $this->request->getGet('status')),
        ];

        return view('admin/units/index', [
            'title'       => 'Master Satuan Ukur — PT Jatim Food Nusantara',
            'pageTitle'   => 'Master Satuan Ukur',
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_units',
            'breadcrumbs' => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Master Satuan'],
            ],
            'units'   => $this->repo->searchUnits($filters),
            'filters' => $filters,
        ]);
    }

    public function create()
    {
        return view('admin/units/form', [
            'title'       => 'Tambah Satuan Baru — PT Jatim Food Nusantara',
            'pageTitle'   => 'Tambah Satuan Baru',
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_units',
            'breadcrumbs' => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Master Satuan', 'url' => site_url('admin/units')],
                ['label' => 'Tambah Satuan'],
            ],
            'mode' => 'create',
            'unit' => null,
        ]);
    }

    public function store()
    {
        $rules = [
            'code'        => 'required|max_length[20]',
            'name'        => 'required|max_length[60]',
            'description' => 'permit_empty|max_length[255]',
        ];

        $messages = [
            'code' => ['required' => 'Kode satuan wajib diisi.'],
            'name' => ['required' => 'Nama wajib diisi.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->createUnit($this->request->getPost());

            return redirect()->to(site_url('admin/units'))->with('success', 'Satuan ukur baru berhasil ditambahkan.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(int $id)
    {
        $unit = $this->repo->findUnit($id);
        if ($unit === null) {
            return redirect()->to(site_url('admin/units'))->with('error', 'Data satuan tidak ditemukan.');
        }

        return view('admin/units/form', [
            'title'       => 'Ubah Satuan — ' . $unit['code'] . ' — PT Jatim Food Nusantara',
            'pageTitle'   => 'Ubah Satuan — ' . $unit['code'],
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_units',
            'breadcrumbs' => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Master Satuan', 'url' => site_url('admin/units')],
                ['label' => 'Ubah Satuan'],
            ],
            'mode' => 'edit',
            'unit' => $unit,
        ]);
    }

    public function update(int $id)
    {
        $rules = [
            'code'        => 'required|max_length[20]',
            'name'        => 'required|max_length[60]',
            'description' => 'permit_empty|max_length[255]',
        ];

        $messages = [
            'code' => ['required' => 'Kode satuan wajib diisi.'],
            'name' => ['required' => 'Nama wajib diisi.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateUnit($id, $this->request->getPost());

            return redirect()->to(site_url('admin/units'))->with('success', 'Data satuan berhasil diperbarui.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function toggleStatus(int $id)
    {
        try {
            $active = $this->service->toggleUnit($id);

            return redirect()->to(site_url('admin/units'))
                ->with('success', $active ? 'Satuan berhasil diaktifkan.' : 'Satuan berhasil dinonaktifkan.');
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/units'))->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        $filters = [
            'q'      => trim((string) $this->request->getGet('q')),
            'status' => trim((string) $this->request->getGet('status')),
        ];

        $rows    = $this->repo->searchUnits($filters);
        $csvRows = array_map(static fn(array $r): array => [
            (int) $r['id'],
            (string) $r['code'],
            (string) $r['name'],
            (string) ($r['description'] ?? '-'),
            (int) $r['item_count'],
            $r['is_active'] ? 'Aktif' : 'Nonaktif',
        ], $rows);

        try {
            $csv = $this->csvExport->buildCsv(
                'units',
                'Export CSV Master Satuan',
                'master_units',
                ['ID', 'Kode Satuan', 'Nama Satuan', 'Keterangan', 'Jumlah Item Terkait', 'Status'],
                $csvRows
            );

            return $this->response
                ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $csv['filename'] . '"')
                ->setBody($csv['content']);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}

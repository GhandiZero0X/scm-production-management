<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Repositories\CoreMasterDataRepository;
use Modules\Core\Services\CoreCsvExportService;
use Modules\Core\Services\CoreMasterDataService;

class UnitConversionController extends BaseController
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
            'q'       => trim((string) $this->request->getGet('q')),
            'item_id' => trim((string) $this->request->getGet('item_id')),
            'unit_id' => trim((string) $this->request->getGet('unit_id')),
            'status'  => trim((string) $this->request->getGet('status')),
        ];

        return view('admin/unit_conversions/index', [
            'title'       => 'Konversi Satuan Jual — PT Jatim Food Nusantara',
            'pageTitle'   => 'Konversi Satuan Jual',
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_conversions',
            'breadcrumbs' => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Konversi Satuan Jual'],
            ],
            'conversions' => $this->repo->searchConversions($filters),
            'fgItems'     => $this->repo->getActiveFgItems(),
            'units'       => $this->repo->getActiveUnits(),
            'filters'     => $filters,
        ]);
    }

    public function create()
    {
        return view('admin/unit_conversions/form', [
            'title'       => 'Tambah Konversi Satuan Jual — PT Jatim Food Nusantara',
            'pageTitle'   => 'Tambah Konversi Satuan Jual',
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_conversions',
            'breadcrumbs' => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Konversi Satuan Jual', 'url' => site_url('admin/unit-conversions')],
                ['label' => 'Tambah Konversi'],
            ],
            'mode'       => 'create',
            'conversion' => null,
            'fgItems'    => $this->repo->getActiveFgItems(),
            'units'      => $this->repo->getActiveUnits(),
        ]);
    }

    public function store()
    {
        $rules = [
            'item_id'           => 'required|is_not_unique[items.id]',
            'unit_id'           => 'required|is_not_unique[units.id]',
            'conversion_factor' => 'required|numeric',
        ];

        $messages = [
            'item_id'           => ['required' => 'Barang Jadi (FG) wajib dipilih.', 'is_not_unique' => 'Item FG tidak ditemukan.'],
            'unit_id'           => ['required' => 'Satuan wajib dipilih dari daftar Master Satuan yang aktif.', 'is_not_unique' => 'Satuan wajib dipilih dari daftar Master Satuan yang aktif.'],
            'conversion_factor' => ['required' => 'Faktor konversi wajib diisi.', 'numeric' => 'Faktor konversi harus berupa angka lebih dari 0.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->createConversion($this->request->getPost());

            return redirect()->to(site_url('admin/unit-conversions'))->with('success', 'Konversi satuan jual berhasil ditambahkan.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(int $id)
    {
        $conversion = $this->repo->findConversion($id);
        if ($conversion === null) {
            return redirect()->to(site_url('admin/unit-conversions'))->with('error', 'Data konversi satuan jual tidak ditemukan.');
        }

        return view('admin/unit_conversions/form', [
            'title'       => 'Ubah Konversi — ' . $conversion['item_code'] . ' — PT Jatim Food Nusantara',
            'pageTitle'   => 'Ubah Konversi — ' . $conversion['item_code'],
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_conversions',
            'breadcrumbs' => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Konversi Satuan Jual', 'url' => site_url('admin/unit-conversions')],
                ['label' => 'Ubah Konversi'],
            ],
            'mode'       => 'edit',
            'conversion' => $conversion,
            'fgItems'    => $this->repo->getActiveFgItems(),
            'units'      => $this->repo->getActiveUnits(),
        ]);
    }

    public function update(int $id)
    {
        $rules = [
            'unit_id'           => 'required|is_not_unique[units.id]',
            'conversion_factor' => 'required|numeric',
        ];

        $messages = [
            'unit_id'           => ['required' => 'Satuan wajib dipilih dari daftar Master Satuan yang aktif.', 'is_not_unique' => 'Satuan wajib dipilih dari daftar Master Satuan yang aktif.'],
            'conversion_factor' => ['required' => 'Faktor konversi wajib diisi.', 'numeric' => 'Faktor konversi harus berupa angka lebih dari 0.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateConversion($id, $this->request->getPost());

            return redirect()->to(site_url('admin/unit-conversions'))->with('success', 'Data konversi satuan jual berhasil diperbarui.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function toggleStatus(int $id)
    {
        try {
            $active = $this->service->toggleConversion($id);

            return redirect()->to(site_url('admin/unit-conversions'))
                ->with('success', $active ? 'Konversi satuan jual diaktifkan.' : 'Konversi satuan jual dinonaktifkan.');
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/unit-conversions'))->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        $filters = [
            'q'       => trim((string) $this->request->getGet('q')),
            'item_id' => trim((string) $this->request->getGet('item_id')),
            'unit_id' => trim((string) $this->request->getGet('unit_id')),
            'status'  => trim((string) $this->request->getGet('status')),
        ];

        $rows    = $this->repo->searchConversions($filters);
        $csvRows = array_map(static fn(array $r): array => [
            (int) $r['id'],
            (string) $r['item_code'],
            (string) $r['item_name'],
            (string) $r['sales_unit_code'],
            (string) $r['conversion_factor'],
            (string) $r['base_unit_code'],
            $r['is_default_sales'] ? 'Default SO' : '-',
            $r['is_active'] ? 'Aktif' : 'Nonaktif',
        ], $rows);

        try {
            $csv = $this->csvExport->buildCsv(
                'item_unit_conversions',
                'Export CSV Konversi Satuan Jual',
                'master_unit_conversions',
                ['ID', 'Kode FG', 'Nama Barang Jadi', 'Satuan Jual', 'Faktor Konversi', 'Satuan Dasar', 'Default Jual', 'Status'],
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

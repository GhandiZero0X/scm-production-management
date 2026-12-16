<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Repositories\CoreMasterDataRepository;
use Modules\Core\Services\CoreCsvExportService;
use Modules\Core\Services\CoreMasterDataService;

class ItemMasterController extends BaseController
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
            'q'         => trim((string) $this->request->getGet('q')),
            'item_type' => trim((string) $this->request->getGet('item_type')),
            'unit_id'   => trim((string) $this->request->getGet('unit_id')),
            'status'    => trim((string) $this->request->getGet('status')),
        ];

        return view('admin/items/index', [
            'title'       => 'Master Item — PT Jatim Food Nusantara',
            'pageTitle'   => 'Master Item',
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_items',
            'breadcrumbs' => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Master Item'],
            ],
            'items'   => $this->repo->searchItems($filters),
            'stats'   => $this->repo->getItemTypeStats(),
            'units'   => $this->repo->getActiveUnits(),
            'filters' => $filters,
        ]);
    }

    public function create()
    {
        $nextCodes = [
            'FG'            => $this->repo->nextItemCode('FG'),
            'RM'            => $this->repo->nextItemCode('RM'),
            'JASA'          => $this->repo->nextItemCode('JASA'),
            'QC_CONSUMABLE' => $this->repo->nextItemCode('QC_CONSUMABLE'),
        ];

        return view('admin/items/form', [
            'title'       => 'Tambah Item Baru — PT Jatim Food Nusantara',
            'pageTitle'   => 'Tambah Item Baru',
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_items',
            'breadcrumbs' => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Master Item', 'url' => site_url('admin/items')],
                ['label' => 'Tambah Item'],
            ],
            'mode'      => 'create',
            'item'      => null,
            'units'     => $this->repo->getActiveUnits(),
            'nextCodes' => $nextCodes,
        ]);
    }

    public function store()
    {
        $rules = [
            'item_type' => 'required|in_list[FG,RM,JASA,QC_CONSUMABLE]',
            'name'      => 'required|max_length[150]',
            'unit_id'   => 'required|is_not_unique[units.id]',
        ];

        $messages = [
            'item_type' => ['required' => 'Tipe item wajib dipilih.', 'in_list' => 'Tipe item tidak valid.'],
            'name'      => ['required' => 'Nama wajib diisi.'],
            'unit_id'   => ['required' => 'Satuan wajib dipilih dari daftar Master Satuan yang aktif.', 'is_not_unique' => 'Satuan wajib dipilih dari daftar Master Satuan yang aktif.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->createItem($this->request->getPost());

            return redirect()->to(site_url('admin/items'))->with('success', 'Item baru berhasil ditambahkan.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(int $id)
    {
        $item = $this->repo->findItem($id);
        if ($item === null) {
            return redirect()->to(site_url('admin/items'))->with('error', 'Data item tidak ditemukan.');
        }

        return view('admin/items/form', [
            'title'       => 'Ubah Item — ' . $item['code'] . ' — PT Jatim Food Nusantara',
            'pageTitle'   => 'Ubah Item — ' . $item['code'],
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_items',
            'breadcrumbs' => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Master Item', 'url' => site_url('admin/items')],
                ['label' => 'Ubah Item'],
            ],
            'mode'      => 'edit',
            'item'      => $item,
            'units'     => $this->repo->getActiveUnits(),
            'nextCodes' => [],
        ]);
    }

    public function update(int $id)
    {
        $rules = [
            'item_type' => 'required|in_list[FG,RM,JASA,QC_CONSUMABLE]',
            'name'      => 'required|max_length[150]',
            'unit_id'   => 'required|is_not_unique[units.id]',
        ];

        $messages = [
            'item_type' => ['required' => 'Tipe item wajib dipilih.', 'in_list' => 'Tipe item tidak valid.'],
            'name'      => ['required' => 'Nama wajib diisi.'],
            'unit_id'   => ['required' => 'Satuan wajib dipilih dari daftar Master Satuan yang aktif.', 'is_not_unique' => 'Satuan wajib dipilih dari daftar Master Satuan yang aktif.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateItem($id, $this->request->getPost());

            return redirect()->to(site_url('admin/items'))->with('success', 'Data item berhasil diperbarui.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function toggleStatus(int $id)
    {
        try {
            $active = $this->service->toggleItem($id);

            return redirect()->to(site_url('admin/items'))
                ->with('success', $active ? 'Item berhasil diaktifkan.' : 'Item berhasil dinonaktifkan.');
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/items'))->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        $filters = [
            'q'         => trim((string) $this->request->getGet('q')),
            'item_type' => trim((string) $this->request->getGet('item_type')),
            'unit_id'   => trim((string) $this->request->getGet('unit_id')),
            'status'    => trim((string) $this->request->getGet('status')),
        ];

        $rows    = $this->repo->searchItems($filters);
        $csvRows = array_map(static fn(array $r): array => [
            (int) $r['id'],
            (string) $r['code'],
            (string) $r['name'],
            (string) $r['item_type'],
            (string) $r['unit_code'],
            $r['is_active'] ? 'Aktif' : 'Nonaktif',
        ], $rows);

        try {
            $csv = $this->csvExport->buildCsv(
                'items',
                'Export CSV Master Item',
                'master_items',
                ['ID', 'Kode Item', 'Nama Item', 'Tipe Item', 'Satuan Dasar', 'Status'],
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

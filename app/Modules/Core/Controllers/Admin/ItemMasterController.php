<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Repositories\CoreMasterDataRepository;
use Modules\Core\Services\CoreMasterDataService;
use Modules\Core\Traits\CsvSanitizerTrait;

class ItemMasterController extends BaseController
{
    use CsvSanitizerTrait;

    public function __construct(
        private readonly CoreMasterDataRepository $repo = new CoreMasterDataRepository(),
        private readonly CoreMasterDataService $service = new CoreMasterDataService()
    ) {}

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

        if (! $this->validate($rules)) {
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

        if (! $this->validate($rules)) {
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
        $rows = $this->repo->searchItems([]);
        if ($rows === []) {
            return redirect()->back()->with('error', 'Data item kosong sehingga berkas ekspor tidak dapat dibuat.');
        }

        $session = session();
        Services::auditLog()->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'SYS',
            'action'         => 'EXPORT',
            'status'         => 'SUCCESS',
            'entity_type'    => 'items',
            'entity_label'   => 'Export CSV Master Item',
            'user_id'        => $session->get('user_id'),
            'actor_username' => $session->get('username'),
            'role_code'      => $session->get('role_code'),
            'payload'        => ['format' => 'CSV', 'row_count' => count($rows)],
        ]);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="master_items_' . date('Ymd_His') . '.csv"');

        $out = fopen('php://output', 'w');
        if ($out !== false) {
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Kode Item', 'Nama Item', 'Tipe Item', 'Satuan Dasar', 'Status']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['id'],
                    $this->sanitizeCsvValue((string) $r['code']),
                    $this->sanitizeCsvValue((string) $r['name']),
                    $this->sanitizeCsvValue((string) $r['item_type']),
                    $this->sanitizeCsvValue((string) $r['unit_code']),
                    $r['is_active'] ? 'Aktif' : 'Nonaktif',
                ]);
            }
            fclose($out);
        }
        exit;
    }
}

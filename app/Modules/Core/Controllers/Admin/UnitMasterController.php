<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Repositories\CoreMasterDataRepository;
use Modules\Core\Services\CoreMasterDataService;
use Modules\Core\Traits\CsvSanitizerTrait;

class UnitMasterController extends BaseController
{
    use CsvSanitizerTrait;

    public function __construct(
        private readonly CoreMasterDataRepository $repo = new CoreMasterDataRepository(),
        private readonly CoreMasterDataService $service = new CoreMasterDataService()
    ) {}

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

        if (! $this->validate($rules)) {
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

        if (! $this->validate($rules)) {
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
        $rows = $this->repo->searchUnits([]);
        if ($rows === []) {
            return redirect()->back()->with('error', 'Data satuan kosong sehingga berkas ekspor tidak dapat dibuat.');
        }

        $session = session();
        Services::auditLog()->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'SYS',
            'action'         => 'EXPORT',
            'status'         => 'SUCCESS',
            'entity_type'    => 'units',
            'entity_label'   => 'Export CSV Master Satuan',
            'user_id'        => $session->get('user_id'),
            'actor_username' => $session->get('username'),
            'role_code'      => $session->get('role_code'),
            'payload'        => ['format' => 'CSV', 'row_count' => count($rows)],
        ]);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="master_units_' . date('Ymd_His') . '.csv"');

        $out = fopen('php://output', 'w');
        if ($out !== false) {
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Kode Satuan', 'Nama Satuan', 'Keterangan', 'Jumlah Item Terkait', 'Status']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['id'],
                    $this->sanitizeCsvValue((string) $r['code']),
                    $this->sanitizeCsvValue((string) $r['name']),
                    $this->sanitizeCsvValue((string) ($r['description'] ?? '-')),
                    $r['item_count'],
                    $r['is_active'] ? 'Aktif' : 'Nonaktif',
                ]);
            }
            fclose($out);
        }
        exit;
    }
}

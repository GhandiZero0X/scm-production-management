<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Repositories\CoreMasterDataRepository;
use Modules\Core\Services\CoreMasterDataService;
use Modules\Core\Traits\CsvSanitizerTrait;

class UnitConversionController extends BaseController
{
    use CsvSanitizerTrait;

    public function __construct(
        private readonly CoreMasterDataRepository $repo = new CoreMasterDataRepository(),
        private readonly CoreMasterDataService $service = new CoreMasterDataService()
    ) {}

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
            'conversion_factor' => 'required|decimal|greater_than[0]',
        ];

        if (! $this->validate($rules)) {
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
            'conversion_factor' => 'required|decimal|greater_than[0]',
        ];

        if (! $this->validate($rules)) {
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
        $rows = $this->repo->searchConversions([]);
        if ($rows === []) {
            return redirect()->back()->with('error', 'Data konversi kosong sehingga berkas ekspor tidak dapat dibuat.');
        }

        $session = session();
        Services::auditLog()->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'SYS',
            'action'         => 'EXPORT',
            'status'         => 'SUCCESS',
            'entity_type'    => 'item_unit_conversions',
            'entity_label'   => 'Export CSV Konversi Satuan Jual',
            'user_id'        => $session->get('user_id'),
            'actor_username' => $session->get('username'),
            'role_code'      => $session->get('role_code'),
            'payload'        => ['format' => 'CSV', 'row_count' => count($rows)],
        ]);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="master_unit_conversions_' . date('Ymd_His') . '.csv"');

        $out = fopen('php://output', 'w');
        if ($out !== false) {
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Kode FG', 'Nama Barang Jadi', 'Satuan Jual', 'Faktor Konversi', 'Satuan Dasar', 'Default Jual', 'Status']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['id'],
                    $this->sanitizeCsvValue((string) $r['item_code']),
                    $this->sanitizeCsvValue((string) $r['item_name']),
                    $this->sanitizeCsvValue((string) $r['sales_unit_code']),
                    $r['conversion_factor'],
                    $this->sanitizeCsvValue((string) $r['base_unit_code']),
                    $r['is_default_sales'] ? 'Default SO' : '-',
                    $r['is_active'] ? 'Aktif' : 'Nonaktif',
                ]);
            }
            fclose($out);
        }
        exit;
    }
}

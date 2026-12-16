<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Repositories\CoreMasterDataRepository;
use Modules\Core\Services\CoreMasterDataService;
use Modules\Core\Traits\CsvSanitizerTrait;

class CustomerMasterController extends BaseController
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

        return view('admin/customers/index', [
            'title'       => 'Master Data Customer — PT Jatim Food Nusantara',
            'pageTitle'   => 'Master Data Customer',
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_customers',
            'breadcrumbs' => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Master Customer'],
            ],
            'customers' => $this->repo->searchCustomers($filters),
            'filters'   => $filters,
        ]);
    }

    public function create()
    {
        return view('admin/customers/form', [
            'title'       => 'Tambah Customer Baru — PT Jatim Food Nusantara',
            'pageTitle'   => 'Tambah Customer Baru',
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_customers',
            'breadcrumbs' => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Master Customer', 'url' => site_url('admin/customers')],
                ['label' => 'Tambah Customer'],
            ],
            'mode'     => 'create',
            'customer' => null,
            'nextCode' => $this->repo->nextCustomerCode(),
        ]);
    }

    public function store()
    {
        $rules = [
            'name'             => 'required|max_length[150]',
            'contact_info'     => 'required|max_length[100]',
            'shipping_address' => 'required',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->createCustomer($this->request->getPost());

            return redirect()->to(site_url('admin/customers'))->with('success', 'Data customer baru berhasil ditambahkan.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(int $id)
    {
        $customer = $this->repo->findCustomer($id);
        if ($customer === null) {
            return redirect()->to(site_url('admin/customers'))->with('error', 'Data customer tidak ditemukan.');
        }

        return view('admin/customers/form', [
            'title'       => 'Ubah Customer — ' . $customer['name'] . ' — PT Jatim Food Nusantara',
            'pageTitle'   => 'Ubah Customer — ' . $customer['name'],
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_customers',
            'breadcrumbs' => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Master Customer', 'url' => site_url('admin/customers')],
                ['label' => 'Ubah Customer'],
            ],
            'mode'     => 'edit',
            'customer' => $customer,
            'nextCode' => $customer['code'],
        ]);
    }

    public function update(int $id)
    {
        $rules = [
            'name'             => 'required|max_length[150]',
            'contact_info'     => 'required|max_length[100]',
            'shipping_address' => 'required',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateCustomer($id, $this->request->getPost());

            return redirect()->to(site_url('admin/customers'))->with('success', 'Data customer berhasil diperbarui.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function toggleStatus(int $id)
    {
        try {
            $active = $this->service->toggleCustomer($id);

            return redirect()->to(site_url('admin/customers'))
                ->with('success', $active ? 'Customer berhasil diaktifkan.' : 'Customer berhasil dinonaktifkan.');
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/customers'))->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        $rows = $this->repo->searchCustomers([]);
        if ($rows === []) {
            return redirect()->back()->with('error', 'Data customer kosong sehingga berkas ekspor tidak dapat dibuat.');
        }

        $session = session();
        Services::auditLog()->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'SYS',
            'action'         => 'EXPORT',
            'status'         => 'SUCCESS',
            'entity_type'    => 'customers',
            'entity_label'   => 'Export CSV Master Customer',
            'user_id'        => $session->get('user_id'),
            'actor_username' => $session->get('username'),
            'role_code'      => $session->get('role_code'),
            'payload'        => ['format' => 'CSV', 'row_count' => count($rows)],
        ]);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="master_customers_' . date('Ymd_His') . '.csv"');

        $out = fopen('php://output', 'w');
        if ($out !== false) {
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Kode Customer', 'Nama Customer', 'Kontak / Telepon', 'Alamat Pengiriman', 'Status']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r['id'],
                    $this->sanitizeCsvValue((string) $r['code']),
                    $this->sanitizeCsvValue((string) $r['name']),
                    $this->sanitizeCsvValue((string) $r['contact_info']),
                    $this->sanitizeCsvValue((string) $r['shipping_address']),
                    $r['is_active'] ? 'Aktif' : 'Nonaktif',
                ]);
            }
            fclose($out);
        }
        exit;
    }
}

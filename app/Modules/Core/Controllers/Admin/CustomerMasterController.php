<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use Config\Services;
use Modules\Core\Repositories\CoreMasterDataRepository;
use Modules\Core\Services\CoreCsvExportService;
use Modules\Core\Services\CoreMasterDataService;

class CustomerMasterController extends BaseController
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
            'code'             => 'permit_empty|max_length[30]',
            'name'             => 'required|max_length[150]',
            'contact_info'     => 'required|max_length[100]',
            'shipping_address' => 'required',
        ];

        $messages = [
            'name'             => ['required' => 'Nama wajib diisi.'],
            'contact_info'     => ['required' => 'Alamat pengiriman dan kontak wajib diisi.'],
            'shipping_address' => ['required' => 'Alamat pengiriman dan kontak wajib diisi.'],
        ];

        if (! $this->validate($rules, $messages)) {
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

        $messages = [
            'name'             => ['required' => 'Nama wajib diisi.'],
            'contact_info'     => ['required' => 'Alamat pengiriman dan kontak wajib diisi.'],
            'shipping_address' => ['required' => 'Alamat pengiriman dan kontak wajib diisi.'],
        ];

        if (! $this->validate($rules, $messages)) {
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
        $filters = [
            'q'      => trim((string) $this->request->getGet('q')),
            'status' => trim((string) $this->request->getGet('status')),
        ];

        $rows    = $this->repo->searchCustomers($filters);
        $csvRows = array_map(static fn(array $r): array => [
            (int) $r['id'],
            (string) $r['code'],
            (string) $r['name'],
            (string) $r['contact_info'],
            (string) $r['shipping_address'],
            $r['is_active'] ? 'Aktif' : 'Nonaktif',
        ], $rows);

        try {
            $csv = $this->csvExport->buildCsv(
                'customers',
                'Export CSV Master Customer',
                'master_customers',
                ['ID', 'Kode Customer', 'Nama Customer', 'Kontak / Telepon', 'Alamat Pengiriman', 'Status'],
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

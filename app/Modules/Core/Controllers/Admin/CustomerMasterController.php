<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Admin;

use App\Controllers\BaseController;
use App\Modules\D1\Services\CreditExposureService;
use Config\Services;
use Modules\Core\Exceptions\UnauthorizedActionException;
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

        $roleCode          = strtolower(trim((string) session()->get('role_code')));
        $creditSummary     = (new CreditExposureService())->getCustomerSummary($id);
        $canEditCredit     = in_array($roleCode, CreditExposureService::CREDIT_LIMIT_ROLES, true);
        $canEditTempCredit = in_array($roleCode, CreditExposureService::TEMP_CREDIT_LIMIT_ROLES, true);
        $canEditMaster     = $roleCode === 'admin_master';

        return view('admin/customers/form', [
            'title'             => 'Detail / Ubah Customer — ' . $customer['name'] . ' — PT Jatim Food Nusantara',
            'pageTitle'         => 'Detail / Ubah Customer — ' . $customer['name'],
            'domainCode'        => 'SYS',
            'activeMenu'        => $canEditMaster ? 'admin_customers' : 'sales_customers',
            'breadcrumbs'       => [
                ['label' => 'Master Data Inti'],
                ['label' => 'Master Customer', 'url' => $canEditMaster ? site_url('admin/customers') : site_url('sales/master/customers')],
                ['label' => 'Detail Customer'],
            ],
            'mode'              => 'edit',
            'customer'          => $customer,
            'nextCode'          => $customer['code'],
            'creditSummary'     => $creditSummary,
            'canEditCredit'     => $canEditCredit,
            'canEditTempCredit' => $canEditTempCredit,
            'canEditMaster'     => $canEditMaster,
        ]);
    }

    public function updateCreditLimit(int $id)
    {
        $roleCode = strtolower(trim((string) session()->get('role_code')));
        if (! in_array($roleCode, CreditExposureService::CREDIT_LIMIT_ROLES, true)) {
            return $this->response->setStatusCode(403)
                ->setBody('403 Forbidden: Hanya Direksi/Manajemen Pimpinan yang berhak mengubah batas kredit customer.');
        }

        $rules = [
            'credit_limit' => 'required',
            'reason'       => 'required',
        ];
        $messages = [
            'credit_limit' => ['required' => 'Batas kredit baru wajib diisi.'],
            'reason'       => ['required' => 'Alasan perubahan batas kredit wajib diisi.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateCustomerCreditLimit($id, $this->request->getPost());

            return redirect()->to(site_url('master/customers/' . $id . '/credit'))
                ->with('success', 'Batas kredit customer berhasil diperbarui.');
        } catch (UnauthorizedActionException $e) {
            return $this->response->setStatusCode(403)->setBody($e->getMessage());
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function updateTempCreditLimit(int $id)
    {
        $roleCode = strtolower(trim((string) session()->get('role_code')));
        if (! in_array($roleCode, CreditExposureService::TEMP_CREDIT_LIMIT_ROLES, true)) {
            return $this->response->setStatusCode(403)
                ->setBody('403 Forbidden: Hanya Manager Sales/SO atau Direksi/Manajemen Pimpinan yang berhak mengatur batas kredit sementara.');
        }

        $rules = [
            'temp_credit_limit' => 'required',
            'temp_limit_start'  => 'required',
            'temp_limit_end'    => 'required',
            'temp_limit_reason' => 'required',
        ];
        $messages = [
            'temp_credit_limit' => ['required' => 'Nominal batas kredit sementara wajib diisi.'],
            'temp_limit_start'  => ['required' => 'Tanggal mulai wajib diisi.'],
            'temp_limit_end'    => ['required' => 'Tanggal selesai wajib diisi.'],
            'temp_limit_reason' => ['required' => 'Alasan limit kredit sementara wajib diisi.'],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateTempCreditLimit($id, $this->request->getPost());

            return redirect()->to(site_url('master/customers/' . $id . '/credit'))
                ->with('success', 'Batas kredit sementara customer berhasil disimpan.');
        } catch (UnauthorizedActionException $e) {
            return $this->response->setStatusCode(403)->setBody($e->getMessage());
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function endTempCreditLimit(int $id)
    {
        $roleCode = strtolower(trim((string) session()->get('role_code')));
        if (! in_array($roleCode, CreditExposureService::TEMP_CREDIT_LIMIT_ROLES, true)) {
            return $this->response->setStatusCode(403)
                ->setBody('403 Forbidden: Hanya Manager Sales/SO atau Direksi/Manajemen Pimpinan yang berhak mengakhiri batas kredit sementara.');
        }

        try {
            $reason = trim((string) $this->request->getPost('reason'));
            $this->service->endTempCreditLimit($id, $reason);

            return redirect()->to(site_url('master/customers/' . $id . '/credit'))
                ->with('success', 'Batas kredit sementara berhasil diakhiri. Limit kembali ke batas normal.');
        } catch (UnauthorizedActionException $e) {
            return $this->response->setStatusCode(403)->setBody($e->getMessage());
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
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
        return (new MasterDataExportController())->export('customers');
    }
}

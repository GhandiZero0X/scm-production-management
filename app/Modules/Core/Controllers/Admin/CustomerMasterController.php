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
            'title'       => lang('Admin.customers.page_title'),
            'pageTitle'   => lang('Admin.customers.title'),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_customers',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.core_master')],
                ['label' => lang('Nav.items.admin_customers')],
            ],
            'customers' => $this->repo->searchCustomers($filters),
            'filters'   => $filters,
        ]);
    }

    public function create()
    {
        return view('admin/customers/form', [
            'title'             => lang('Admin.customers.create_page_title'),
            'pageTitle'         => lang('Admin.customers.create_title'),
            'domainCode'        => 'SYS',
            'activeMenu'        => 'admin_customers',
            'breadcrumbs'       => [
                ['label' => lang('Nav.groups.core_master')],
                ['label' => lang('Nav.items.admin_customers'), 'url' => site_url('admin/customers')],
                ['label' => lang('Admin.customers.add_btn')],
            ],
            'mode'              => 'create',
            'customer'          => null,
            'nextCode'          => $this->repo->nextCustomerCode(),
            'creditSummary'     => null,
            'showCreditSummary' => false,
            'canEditCredit'     => false,
            'canEditTempCredit' => false,
            'canEditMaster'     => true,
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
            'name'             => ['required' => lang('Admin.customers.val_name_req')],
            'contact_info'     => ['required' => lang('Admin.customers.val_contact_address_req')],
            'shipping_address' => ['required' => lang('Admin.customers.val_contact_address_req')],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->createCustomer($this->request->getPost());

            return redirect()->to(site_url('admin/customers'))->with('success', lang('Admin.customers.flash_created'));
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(int $id)
    {
        $customer = $this->repo->findCustomer($id);
        if ($customer === null) {
            return redirect()->to(site_url('admin/customers'))->with('error', lang('Admin.customers.flash_not_found'));
        }

        $roleCode          = strtolower(trim((string) session()->get('role_code')));
        $canEditMaster     = ($roleCode === 'admin_master');
        $showCreditSummary = ! $canEditMaster;
        $creditSummary     = $showCreditSummary ? (new CreditExposureService())->getCustomerSummary($id) : null;
        $canEditCredit     = $showCreditSummary && in_array($roleCode, CreditExposureService::CREDIT_LIMIT_ROLES, true);
        $canEditTempCredit = $showCreditSummary && in_array($roleCode, CreditExposureService::TEMP_CREDIT_LIMIT_ROLES, true);

        return view('admin/customers/form', [
            'title'             => $canEditMaster
                ? lang('Admin.customers.edit_meta_title', ['name' => (string) $customer['name']])
                : lang('Admin.customers.credit_meta_title', ['name' => (string) $customer['name']]),
            'pageTitle'         => $canEditMaster
                ? lang('Admin.customers.edit_page_title', ['name' => (string) $customer['name']])
                : lang('Admin.customers.credit_page_title', ['name' => (string) $customer['name']]),
            'domainCode'        => 'SYS',
            'activeMenu'        => match ($roleCode) {
                'admin_master'              => 'admin_customers',
                'manager_sales', 'manajemen' => 'mso_customer',
                default                     => 'sales_customer',
            },
            'breadcrumbs'       => [
                ['label' => lang('Nav.groups.core_master')],
                ['label' => lang('Nav.items.admin_customers'), 'url' => $canEditMaster ? site_url('admin/customers') : site_url('sales/master/customers')],
                ['label' => $canEditMaster ? lang('Admin.customers.edit_title') : lang('Admin.customers.credit_detail')],
            ],
            'mode'              => 'edit',
            'customer'          => $customer,
            'nextCode'          => $customer['code'],
            'creditSummary'     => $creditSummary,
            'showCreditSummary' => $showCreditSummary,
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
                ->setBody(lang('Admin.customers.err_403_credit'));
        }

        $rules = [
            'credit_limit' => 'required',
            'reason'       => 'required',
        ];
        $messages = [
            'credit_limit' => ['required' => lang('Admin.customers.val_credit_limit_req')],
            'reason'       => ['required' => lang('Admin.customers.val_credit_reason_req')],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateCustomerCreditLimit($id, $this->request->getPost());

            return redirect()->to(site_url('master/customers/' . $id . '/credit'))
                ->with('success', lang('Admin.customers.flash_credit_updated'));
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
                ->setBody(lang('Admin.customers.err_403_temp_credit'));
        }

        $rules = [
            'temp_credit_limit' => 'required',
            'temp_limit_start'  => 'required',
            'temp_limit_end'    => 'required',
            'temp_limit_reason' => 'required',
        ];
        $messages = [
            'temp_credit_limit' => ['required' => lang('Admin.customers.val_temp_limit_req')],
            'temp_limit_start'  => ['required' => lang('Admin.customers.val_temp_start_req')],
            'temp_limit_end'    => ['required' => lang('Admin.customers.val_temp_end_req')],
            'temp_limit_reason' => ['required' => lang('Admin.customers.val_temp_reason_req')],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateTempCreditLimit($id, $this->request->getPost());

            return redirect()->to(site_url('master/customers/' . $id . '/credit'))
                ->with('success', lang('Admin.customers.flash_temp_credit_saved'));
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
                ->setBody(lang('Admin.customers.err_403_end_temp'));
        }

        try {
            $reason = trim((string) $this->request->getPost('reason'));
            $this->service->endTempCreditLimit($id, $reason);

            return redirect()->to(site_url('master/customers/' . $id . '/credit'))
                ->with('success', lang('Admin.customers.flash_temp_credit_ended'));
        } catch (UnauthorizedActionException $e) {
            return $this->response->setStatusCode(403)->setBody($e->getMessage());
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function update(int $id)
    {
        $post = (array) $this->request->getPost();
        if (
            array_key_exists('credit_limit', $post)
            || array_key_exists('temp_credit_limit', $post)
            || array_key_exists('temp_limit_start', $post)
            || array_key_exists('temp_limit_end', $post)
        ) {
            return $this->response->setStatusCode(403)
                ->setBody(lang('Admin.customers.err_403_admin_credit'));
        }

        $rules = [
            'name'             => 'required|max_length[150]',
            'contact_info'     => 'required|max_length[100]',
            'shipping_address' => 'required',
        ];

        $messages = [
            'name'             => ['required' => lang('Admin.customers.val_name_req')],
            'contact_info'     => ['required' => lang('Admin.customers.val_contact_address_req')],
            'shipping_address' => ['required' => lang('Admin.customers.val_contact_address_req')],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $masterPayload = [
                'name'             => $post['name'] ?? '',
                'contact_info'     => $post['contact_info'] ?? '',
                'shipping_address' => $post['shipping_address'] ?? '',
                'is_active'        => $post['is_active'] ?? '0',
            ];
            $this->service->updateCustomer($id, $masterPayload);

            return redirect()->to(site_url('admin/customers'))->with('success', lang('Admin.customers.flash_updated'));
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function toggleStatus(int $id)
    {
        try {
            $active = $this->service->toggleCustomer($id);

            return redirect()->to(site_url('admin/customers'))
                ->with('success', $active ? lang('Admin.customers.flash_activated') : lang('Admin.customers.flash_deactivated'));
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/customers'))->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        return (new MasterDataExportController())->export('customers');
    }
}

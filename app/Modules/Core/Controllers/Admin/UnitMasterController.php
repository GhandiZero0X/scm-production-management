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
            'title'       => lang('Admin.units.page_title'),
            'pageTitle'   => lang('Admin.units.title'),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_units',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.core_master')],
                ['label' => lang('Nav.items.admin_units')],
            ],
            'units'   => $this->repo->searchUnits($filters),
            'filters' => $filters,
        ]);
    }

    public function create()
    {
        return view('admin/units/form', [
            'title'       => lang('Admin.units.create_page_title'),
            'pageTitle'   => lang('Admin.units.create_title'),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_units',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.core_master')],
                ['label' => lang('Nav.items.admin_units'), 'url' => site_url('admin/units')],
                ['label' => lang('Admin.units.add_btn')],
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
            'code' => ['required' => lang('Admin.units.val_code_req')],
            'name' => ['required' => lang('Admin.units.val_name_req')],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->createUnit($this->request->getPost());

            return redirect()->to(site_url('admin/units'))->with('success', lang('Admin.units.flash_created'));
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(int $id)
    {
        $unit = $this->repo->findUnit($id);
        if ($unit === null) {
            return redirect()->to(site_url('admin/units'))->with('error', lang('Admin.units.flash_not_found'));
        }

        return view('admin/units/form', [
            'title'       => lang('Admin.units.edit_meta_title', ['code' => (string) $unit['code']]),
            'pageTitle'   => lang('Admin.units.edit_page_title', ['code' => (string) $unit['code']]),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_units',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.core_master')],
                ['label' => lang('Nav.items.admin_units'), 'url' => site_url('admin/units')],
                ['label' => lang('Admin.units.edit_title')],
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
            'code' => ['required' => lang('Admin.units.val_code_req')],
            'name' => ['required' => lang('Admin.units.val_name_req')],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateUnit($id, $this->request->getPost());

            return redirect()->to(site_url('admin/units'))->with('success', lang('Admin.units.flash_updated'));
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function toggleStatus(int $id)
    {
        try {
            $active = $this->service->toggleUnit($id);

            return redirect()->to(site_url('admin/units'))
                ->with('success', $active ? lang('Admin.units.flash_activated') : lang('Admin.units.flash_deactivated'));
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/units'))->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        return (new MasterDataExportController())->export('units');
    }
}

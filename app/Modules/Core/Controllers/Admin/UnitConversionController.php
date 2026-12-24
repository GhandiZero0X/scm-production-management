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
            'title'       => lang('Admin.unit_conversions.page_title'),
            'pageTitle'   => lang('Admin.unit_conversions.title'),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_conversions',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.core_master')],
                ['label' => lang('Nav.items.admin_conversions')],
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
            'title'       => lang('Admin.unit_conversions.create_page_title'),
            'pageTitle'   => lang('Admin.unit_conversions.create_title'),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_conversions',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.core_master')],
                ['label' => lang('Nav.items.admin_conversions'), 'url' => site_url('admin/unit-conversions')],
                ['label' => lang('Admin.unit_conversions.add_btn')],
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
            'item_id'           => ['required' => lang('Admin.unit_conversions.val_item_req'), 'is_not_unique' => lang('Admin.unit_conversions.val_item_not_found')],
            'unit_id'           => ['required' => lang('Admin.unit_conversions.val_unit_req'), 'is_not_unique' => lang('Admin.unit_conversions.val_unit_req')],
            'conversion_factor' => ['required' => lang('Admin.unit_conversions.val_factor_req'), 'numeric' => lang('Admin.unit_conversions.val_factor_numeric')],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->createConversion($this->request->getPost());

            return redirect()->to(site_url('admin/unit-conversions'))->with('success', lang('Admin.unit_conversions.flash_created'));
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(int $id)
    {
        $conversion = $this->repo->findConversion($id);
        if ($conversion === null) {
            return redirect()->to(site_url('admin/unit-conversions'))->with('error', lang('Admin.unit_conversions.flash_not_found'));
        }

        return view('admin/unit_conversions/form', [
            'title'       => lang('Admin.unit_conversions.edit_meta_title', ['code' => (string) $conversion['item_code']]),
            'pageTitle'   => lang('Admin.unit_conversions.edit_page_title', ['code' => (string) $conversion['item_code']]),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_conversions',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.core_master')],
                ['label' => lang('Nav.items.admin_conversions'), 'url' => site_url('admin/unit-conversions')],
                ['label' => lang('Admin.unit_conversions.edit_title')],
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
            'unit_id'           => ['required' => lang('Admin.unit_conversions.val_unit_req'), 'is_not_unique' => lang('Admin.unit_conversions.val_unit_req')],
            'conversion_factor' => ['required' => lang('Admin.unit_conversions.val_factor_req'), 'numeric' => lang('Admin.unit_conversions.val_factor_numeric')],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateConversion($id, $this->request->getPost());

            return redirect()->to(site_url('admin/unit-conversions'))->with('success', lang('Admin.unit_conversions.flash_updated'));
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function toggleStatus(int $id)
    {
        try {
            $active = $this->service->toggleConversion($id);

            return redirect()->to(site_url('admin/unit-conversions'))
                ->with('success', $active ? lang('Admin.unit_conversions.flash_activated') : lang('Admin.unit_conversions.flash_deactivated'));
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/unit-conversions'))->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        return (new MasterDataExportController())->export('unit_conversions');
    }
}

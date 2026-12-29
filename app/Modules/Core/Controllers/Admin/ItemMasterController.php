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
            'title'       => lang('Admin.items.page_title'),
            'pageTitle'   => lang('Admin.items.title'),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_items',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.core_master')],
                ['label' => lang('Nav.items.admin_items')],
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
            'title'       => lang('Admin.items.create_page_title'),
            'pageTitle'   => lang('Admin.items.create_title'),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_items',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.core_master')],
                ['label' => lang('Nav.items.admin_items'), 'url' => site_url('admin/items')],
                ['label' => lang('Admin.items.add_btn')],
            ],
            'mode'      => 'create',
            'item'      => null,
            'units'     => $this->repo->getActiveUnits(),
            'nextCodes' => $nextCodes,
        ]);
    }

    public function store()
    {
        $itemType = strtoupper(trim((string) $this->request->getPost('item_type')));
        $rules = [
            'item_type' => 'required|in_list[FG,RM,JASA,QC_CONSUMABLE]',
            'name'      => 'required|max_length[150]',
            'unit_id'   => 'required|is_not_unique[units.id]',
        ];

        $messages = [
            'item_type' => ['required' => lang('Admin.items.val_type_req'), 'in_list' => lang('Admin.items.val_type_invalid')],
            'name'      => ['required' => lang('Admin.items.val_name_req')],
            'unit_id'   => ['required' => lang('Admin.items.val_unit_req'), 'is_not_unique' => lang('Admin.items.val_unit_req')],
        ];

        if ($itemType === 'FG') {
            $rules['shelf_life_months']    = 'required|is_natural_no_zero';
            $messages['shelf_life_months'] = [
                'required'           => lang('Admin.items.val_shelf_life_req'),
                'is_natural_no_zero' => lang('Admin.items.val_shelf_life_invalid'),
            ];
        }

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->createItem($this->request->getPost());

            return redirect()->to(site_url('admin/items'))->with('success', lang('Admin.items.flash_created'));
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(int $id)
    {
        $item = $this->repo->findItem($id);
        if ($item === null) {
            return redirect()->to(site_url('admin/items'))->with('error', lang('Admin.items.flash_not_found'));
        }

        return view('admin/items/form', [
            'title'       => lang('Admin.items.edit_meta_title', ['code' => (string) $item['code']]),
            'pageTitle'   => lang('Admin.items.edit_page_title', ['code' => (string) $item['code']]),
            'domainCode'  => 'SYS',
            'activeMenu'  => 'admin_items',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.core_master')],
                ['label' => lang('Nav.items.admin_items'), 'url' => site_url('admin/items')],
                ['label' => lang('Admin.items.edit_title')],
            ],
            'mode'      => 'edit',
            'item'      => $item,
            'units'     => $this->repo->getActiveUnits(),
            'nextCodes' => [],
        ]);
    }

    public function update(int $id)
    {
        $itemType = strtoupper(trim((string) $this->request->getPost('item_type')));
        $rules = [
            'item_type' => 'required|in_list[FG,RM,JASA,QC_CONSUMABLE]',
            'name'      => 'required|max_length[150]',
            'unit_id'   => 'required|is_not_unique[units.id]',
        ];

        $messages = [
            'item_type' => ['required' => lang('Admin.items.val_type_req'), 'in_list' => lang('Admin.items.val_type_invalid')],
            'name'      => ['required' => lang('Admin.items.val_name_req')],
            'unit_id'   => ['required' => lang('Admin.items.val_unit_req'), 'is_not_unique' => lang('Admin.items.val_unit_req')],
        ];

        if ($itemType === 'FG') {
            $rules['shelf_life_months']    = 'required|is_natural_no_zero';
            $messages['shelf_life_months'] = [
                'required'           => lang('Admin.items.val_shelf_life_req'),
                'is_natural_no_zero' => lang('Admin.items.val_shelf_life_invalid'),
            ];
        }

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $this->service->updateItem($id, $this->request->getPost());

            return redirect()->to(site_url('admin/items'))->with('success', lang('Admin.items.flash_updated'));
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function toggleStatus(int $id)
    {
        try {
            $active = $this->service->toggleItem($id);

            return redirect()->to(site_url('admin/items'))
                ->with('success', $active ? lang('Admin.items.flash_activated') : lang('Admin.items.flash_deactivated'));
        } catch (\Throwable $e) {
            return redirect()->to(site_url('admin/items'))->with('error', $e->getMessage());
        }
    }

    public function exportCsv()
    {
        return (new MasterDataExportController())->export('items');
    }
}

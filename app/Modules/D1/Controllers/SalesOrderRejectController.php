<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use App\Models\D1\RejectPriceModel;
use App\Modules\D1\Repositories\SalesOrderRepository;
use App\Modules\D1\Services\SalesOrderRejectService;
use Config\Database;

class SalesOrderRejectController extends BaseController
{
    public function __construct(
        private readonly SalesOrderRepository $repo = new SalesOrderRepository(),
        private readonly RejectPriceModel $rejectPrices = new RejectPriceModel(),
        private readonly SalesOrderRejectService $service = new SalesOrderRejectService()
    ) {}

    public function create()
    {
        if ((string) session()->get('role_code') !== 'sales') {
            return redirect()->to(site_url('sales/orders'))->with('error', lang('Sales.so.err_sales_only_reject'));
        }

        $baseCatalog = $this->repo->getFormCatalog();
        $db = Database::connect();

        // Gabungkan harga khusus reject aktif & saldo WH-DEFECT Siap Jual per item FG
        $rejectCatalog = [];
        foreach ($this->rejectPrices->getActiveCatalog() as $rp) {
            $itemId = (int) $rp['item_id'];
            $stockRow = $db->table('stock_balances sb')
                ->selectSum('sb.qty_on_hand', 'qty')
                ->join('warehouses w', 'w.id = sb.warehouse_id', 'inner')
                ->join('batches b', 'b.id = sb.batch_id', 'inner')
                ->where('sb.item_id', $itemId)
                ->where('w.code', 'WH-DEFECT')
                ->where('b.reject_disposition', 'SIAP_JUAL_REJECT')
                ->get()
                ->getRowArray();

            $rejectCatalog[] = [
                'item_id'            => $itemId,
                'item_code'          => $rp['item_code'],
                'item_name'          => $rp['item_name'],
                'reject_price_base'  => (string) $rp['reject_price'],
                'available_pcs'      => (string) ($stockRow['qty'] ?? '0'),
            ];
        }

        return view('D1/sales_orders/reject_form', [
            'pageTitle'     => lang('Sales.so.reject_title'),
            'roleCode'      => 'sales',
            'activeMenu'    => 'sales_so',
            'breadcrumbs'   => [
                ['label' => lang('Nav.groups.sales'), 'url' => site_url('dashboard/sales')],
                ['label' => lang('Nav.items.sales_so'), 'url' => site_url('sales/orders')],
                ['label' => lang('Sales.so.add_reject_btn')],
            ],
            'customers'     => $baseCatalog['customers'],
            'conversions'   => $baseCatalog['conversions'],
            'rejectItems'   => $rejectCatalog,
        ]);
    }

    public function store()
    {
        if ((string) session()->get('role_code') !== 'sales') {
            return redirect()->to(site_url('sales/orders'))->with('error', lang('Sales.so.err_forbidden'));
        }

        try {
            $actorId = (int) (session()->get('user_id') ?? 0);
            $created = $this->service->createRejectOrder($this->request->getPost(), $actorId);

            return redirect()->to(site_url('sales/orders/' . $created['id']))
                ->with('success', lang('Sales.so.flash_reject_saved', [
                    'number' => (string) $created['so_number'],
                    'status' => (string) $created['status'],
                ]));
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }
}

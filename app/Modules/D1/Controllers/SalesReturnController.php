<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use App\Modules\D1\Services\SalesReturnService;
use Config\Database;

class SalesReturnController extends BaseController
{
    public function __construct(
        private readonly SalesReturnService $service = new SalesReturnService()
    ) {}

    public function index()
    {
        $role = (string) (session()->get('role_code') ?? 'sales');
        $db = Database::connect();

        $returns = $db->table('sales_returns sr')
            ->select('sr.*, d.do_number, so.so_number, c.code AS customer_code, c.name AS customer_name')
            ->join('delivery_orders d', 'd.id = sr.delivery_order_id', 'left')
            ->join('sales_orders so', 'so.id = sr.sales_order_id', 'left')
            ->join('customers c', 'c.id = so.customer_id', 'left')
            ->orderBy('sr.id', 'DESC')
            ->get()
            ->getResultArray();

        return view('D1/sales_returns/index', [
            'pageTitle'   => lang('Sales.returns.index_title'),
            'roleCode'    => $role,
            'activeMenu'  => $role === 'manager_sales' ? 'mso_ret_list' : 'sales_returns',
            'breadcrumbs' => [
                ['label' => $role === 'manager_sales' ? lang('Nav.roles.manager_sales') : lang('Nav.groups.sales'), 'url' => site_url($role === 'manager_sales' ? 'dashboard/manager-so' : 'dashboard/sales')],
                ['label' => lang('Sales.returns.bc_returns')],
            ],
            'returns'     => $returns,
        ]);
    }

    public function show(int $id)
    {
        $role = (string) (session()->get('role_code') ?? 'sales');
        $db   = Database::connect();

        $return = $db->table('sales_returns sr')
            ->select('sr.*, d.do_number, d.received_at, so.so_number, c.code AS customer_code, c.name AS customer_name, uc.full_name AS created_by_name, uq.full_name AS qc_verified_by_name, ua.full_name AS approved_by_name')
            ->join('delivery_orders d', 'd.id = sr.delivery_order_id', 'left')
            ->join('sales_orders so', 'so.id = sr.sales_order_id', 'left')
            ->join('customers c', 'c.id = so.customer_id', 'left')
            ->join('users uc', 'uc.id = sr.created_by', 'left')
            ->join('users uq', 'uq.id = sr.qc_verified_by', 'left')
            ->join('users ua', 'ua.id = sr.approved_by', 'left')
            ->where('sr.id', $id)
            ->get()
            ->getRowArray();

        if ($return === null) {
            return redirect()->to(site_url('sales/returns'))->with('error', lang('Sales.returns.flash_not_found'));
        }

        $items = $db->table('sales_return_items sri')
            ->select('sri.*, i.code AS item_code, i.name AS item_name, u.code AS unit_code')
            ->join('items i', 'i.id = sri.item_id', 'inner')
            ->join('units u', 'u.id = sri.unit_id', 'inner')
            ->where('sri.sales_return_id', $id)
            ->get()
            ->getResultArray();

        return view('D1/sales_returns/show', [
            'pageTitle'   => $return['return_number'],
            'roleCode'    => $role,
            'activeMenu'  => $role === 'manager_sales' ? 'mso_ret_list' : 'sales_returns',
            'breadcrumbs' => [
                ['label' => $role === 'manager_sales' ? lang('Nav.roles.manager_sales') : lang('Nav.groups.sales'), 'url' => site_url($role === 'manager_sales' ? 'dashboard/manager-so' : 'dashboard/sales')],
                ['label' => lang('Sales.returns.bc_returns'), 'url' => site_url('sales/returns')],
                ['label' => $return['return_number']],
            ],
            'ret'         => $return,
            'items'       => $items,
        ]);
    }

    public function exportDetailPdf(int $id)
    {
        $db = Database::connect();

        $return = $db->table('sales_returns sr')
            ->select('sr.*, d.do_number, d.received_at, so.so_number, c.code AS customer_code, c.name AS customer_name, uc.full_name AS created_by_name, uq.full_name AS qc_verified_by_name, ua.full_name AS approved_by_name')
            ->join('delivery_orders d', 'd.id = sr.delivery_order_id', 'left')
            ->join('sales_orders so', 'so.id = sr.sales_order_id', 'left')
            ->join('customers c', 'c.id = so.customer_id', 'left')
            ->join('users uc', 'uc.id = sr.created_by', 'left')
            ->join('users uq', 'uq.id = sr.qc_verified_by', 'left')
            ->join('users ua', 'ua.id = sr.approved_by', 'left')
            ->where('sr.id', $id)
            ->get()
            ->getRowArray();

        if ($return === null) {
            return redirect()->to(site_url('sales/returns'))->with('error', lang('Sales.returns.flash_not_found'));
        }

        $items = $db->table('sales_return_items sri')
            ->select('sri.*, i.code AS item_code, i.name AS item_name, u.code AS unit_code')
            ->join('items i', 'i.id = sri.item_id', 'inner')
            ->join('units u', 'u.id = sri.unit_id', 'inner')
            ->where('sri.sales_return_id', $id)
            ->get()
            ->getResultArray();

        \Config\Services::auditLog()->record([
            'event_category'  => 'EXPORT',
            'domain_code'     => 'D1',
            'action'          => 'EXPORT_SALES_RETURN_DETAIL_PDF',
            'status'          => 'SUCCESS',
            'entity_type'     => 'sales_returns',
            'entity_id'       => $id,
            'entity_label'    => (string) ($return['return_number'] ?? ''),
            'document_number' => (string) ($return['return_number'] ?? ''),
            'user_id'         => (int) (session()->get('user_id') ?? 0),
            'role_code'       => (string) (session()->get('role_code') ?? ''),
            'payload'         => ['format' => 'PDF'],
        ]);

        $filename = 'retur_penjualan_' . ((string) ($return['return_number'] ?? $id)) . '.pdf';
        $canonicalData = [
            'entity'        => 'sales_returns',
            'id'            => $id,
            'return_number' => (string) ($return['return_number'] ?? ''),
            'status'        => (string) ($return['status'] ?? ''),
            'claim_notes'   => (string) ($return['claim_notes'] ?? ''),
            'qc_by'         => (string) ($return['qc_verified_by'] ?? ''),
            'qc_at'         => (string) ($return['qc_verified_at'] ?? ''),
            'approved_by'   => (string) ($return['approved_by'] ?? ''),
            'approved_at'   => (string) ($return['approved_at'] ?? ''),
            'updated_at'    => (string) ($return['updated_at'] ?? ''),
            'items'         => array_map(static fn(array $it): array => [
                'id'                  => (int) ($it['id'] ?? 0),
                'qty_return'          => (string) ($it['qty_return'] ?? '0'),
                'qty_received_defect' => (string) ($it['qty_received_defect'] ?? '0'),
                'qty_replaced'        => (string) ($it['qty_replaced'] ?? '0'),
            ], $items),
        ];

        $verifSvc = new \App\Services\DocumentVerificationService();
        $issued   = $verifSvc->issueOrGetPdf(
            'sales_returns',
            $id,
            (string) ($return['return_number'] ?? $id),
            $canonicalData,
            static fn(): string => \App\Modules\D1\Services\D1PdfExportService::renderSalesReturnDetailBytes($return, $items),
            (int) (session()->get('user_id') ?? 0) ?: null
        );

        return \App\Modules\D1\Services\D1PdfExportService::streamInlinePdfBytes($this->response, $issued['bytes'], $filename);
    }

    public function create()
    {
        if ((string) session()->get('role_code') !== 'sales') {
            return redirect()->to(site_url('sales/returns'))->with('error', 'Pengajuan retur hanya oleh Sales Staff.');
        }

        $db = Database::connect();
        // ERD v3: Tampilkan seluruh DO berstatus Diterima tanpa blokir 24 jam
        $eligibleDos = $db->table('delivery_orders d')
            ->select('d.id, d.do_number, d.sales_order_id, d.received_at, so.so_number, c.code AS customer_code, c.name AS customer_name')
            ->join('sales_orders so', 'so.id = d.sales_order_id', 'inner')
            ->join('customers c', 'c.id = so.customer_id', 'inner')
            ->where('d.status', 'Diterima')
            ->where('d.received_at IS NOT NULL', null, false)
            ->orderBy('d.received_at', 'DESC')
            ->get()
            ->getResultArray();

        $doItemsMap = [];
        foreach ($eligibleDos as $do) {
            $doId = (int) $do['id'];
            $items = $db->table('delivery_order_items doi')
                ->select('doi.*, soi.qty_ordered_base AS so_qty_ordered_base, i.code AS item_code, i.name AS item_name, i.unit_id AS base_unit_id, u.code AS unit_code')
                ->join('sales_order_items soi', 'soi.id = doi.sales_order_item_id', 'left')
                ->join('items i', 'i.id = doi.item_id', 'inner')
                ->join('units u', 'u.id = doi.unit_id', 'inner')
                ->where('doi.delivery_order_id', $doId)
                ->get()
                ->getResultArray();

            $returnedRows = $db->table('sales_return_items sri')
                ->select('sri.delivery_order_item_id, SUM(sri.qty_return_base) AS total_returned_base')
                ->join('sales_returns sr', 'sr.id = sri.sales_return_id', 'inner')
                ->where('sr.delivery_order_id', $doId)
                ->groupBy('sri.delivery_order_item_id')
                ->get()
                ->getResultArray();

            $returnedMap = [];
            foreach ($returnedRows as $rr) {
                $returnedMap[(int) $rr['delivery_order_item_id']] = (float) $rr['total_returned_base'];
            }

            $filtered = [];
            foreach ($items as $it) {
                $doiId        = (int) $it['id'];
                $delBase      = (float) ($it['qty_delivered_base'] ?? 0);
                $returnedBase = $returnedMap[$doiId] ?? 0.0;
                $remBase      = max(0.0, $delBase - $returnedBase);
                if ($remBase <= 0.0) {
                    continue;
                }
                $conv = max(1.0, (float) ($it['conversion_factor_snapshot'] ?? 1));
                $soiId        = (int) ($it['sales_order_item_id'] ?? 0);
                $prevSoiRow   = $soiId > 0 ? $db->table('sales_return_items sri')
                    ->selectSum('sri.qty_return_base', 'prev_soi_base')
                    ->join('sales_returns sr', 'sr.id = sri.sales_return_id', 'inner')
                    ->where('sri.sales_order_item_id', $soiId)
                    ->where('sr.status !=', 'Cancelled')
                    ->get()->getRowArray() : null;
                $it['so_qty_returned_base'] = (float) ($prevSoiRow['prev_soi_base'] ?? 0);
                $it['so_qty_ordered_base']  = (float) ($it['so_qty_ordered_base'] ?? 0);
                $it['qty_delivered_base'] = $remBase;
                $it['qty_delivered']      = $remBase / $conv;
                $filtered[]               = $it;
            }
            $doItemsMap[$doId] = $filtered;
        }

        return view('D1/sales_returns/form', [
            'pageTitle'   => lang('Sales.returns.create_title'),
            'roleCode'    => 'sales',
            'activeMenu'  => 'sales_returns',
            'breadcrumbs' => [
                ['label' => lang('Nav.groups.sales'), 'url' => site_url('dashboard/sales')],
                ['label' => lang('Sales.returns.bc_returns'), 'url' => site_url('sales/returns')],
                ['label' => lang('Sales.returns.bc_create')],
            ],
            'eligibleDos' => $eligibleDos,
            'doItemsMap'  => $doItemsMap,
        ]);
    }

    public function store()
    {
        if ((string) session()->get('role_code') !== 'sales') {
            return redirect()->to(site_url('sales/returns'))->with('error', lang('Sales.returns.err_forbidden'));
        }

        try {
            $actorId = (int) (session()->get('user_id') ?? 0);
            $created = $this->service->submitReturn($this->request->getPost(), $actorId);

            return redirect()->to(site_url('sales/returns'))
                ->with('success', lang('Sales.returns.flash_saved', [
                    'number' => (string) $created['return_number'],
                    'status' => (string) $created['status'],
                ]));
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function approvalQueue()
    {
        if ((string) session()->get('role_code') !== 'manager_sales') {
            return redirect()->to(site_url('sales/returns'))->with('error', lang('Sales.returns.flash_only_manager'));
        }

        $db = Database::connect();
        $queue = $db->table('sales_returns sr')
            ->select('sr.*, d.do_number, so.so_number, c.code AS customer_code, c.name AS customer_name')
            ->join('delivery_orders d', 'd.id = sr.delivery_order_id', 'left')
            ->join('sales_orders so', 'so.id = sr.sales_order_id', 'left')
            ->join('customers c', 'c.id = so.customer_id', 'left')
            ->where('sr.status', 'Verified Defect')
            ->orderBy('sr.id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($queue as &$qRow) {
            $flags = $db->table('sales_return_items')
                ->select('BOOL_OR(exceeds_qty_limit) AS has_exceeds, BOOL_OR(below_min_order_qty) AS has_below_min')
                ->where('sales_return_id', (int) $qRow['id'])
                ->get()
                ->getRowArray();
            $qRow['has_exceeds_qty_limit']   = ! empty($flags['has_exceeds']) && $flags['has_exceeds'] !== 'f';
            $qRow['has_below_min_order_qty'] = ! empty($flags['has_below_min']) && $flags['has_below_min'] !== 'f';
        }
        unset($qRow);

        return view('D1/sales_returns/approval', [
            'pageTitle'   => lang('Sales.returns.approval_title'),
            'roleCode'    => 'manager_sales',
            'activeMenu'  => 'mso_return_approval',
            'breadcrumbs' => [
                ['label' => lang('Sales.so.bc_manager_so'), 'url' => site_url('dashboard/manager-so')],
                ['label' => lang('Sales.returns.bc_approval_ret')],
            ],
            'returns'     => $queue,
        ]);
    }

    public function approve(int $id)
    {
        if ((string) session()->get('role_code') !== 'manager_sales') {
            return redirect()->to(site_url('sales/returns'))->with('error', lang('Sales.returns.flash_approve_denied'));
        }

        try {
            $managerId = (int) (session()->get('user_id') ?? 0);
            $this->service->approveVerifiedDefect($id, $managerId);

            return redirect()->to(site_url('manager-so/return-approval'))
                ->with('success', lang('Sales.returns.flash_approve_ok'));
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}

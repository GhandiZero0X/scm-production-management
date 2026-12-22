<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use Config\Database;

class SalesReportController extends BaseController
{
    public function sales()
    {
        $role = (string) (session()->get('role_code') ?? 'sales');
        $db   = Database::connect();

        $nowWib     = \App\Libraries\AppClock::nowWib();
        $startDate  = trim((string) ($this->request->getGet('start_date') ?? $nowWib->format('Y-m-01')));
        $endDate    = trim((string) ($this->request->getGet('end_date') ?? $nowWib->format('Y-m-t')));
        $customerId = (int) ($this->request->getGet('customer_id') ?? 0);
        $itemId     = (int) ($this->request->getGet('item_id') ?? 0);
        $soType     = strtoupper(trim((string) ($this->request->getGet('so_type') ?? '')));

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            return redirect()->to(site_url('reports/sales'))
                ->with('error', 'VAL-116: Tanggal awal periode tidak boleh lebih besar dari tanggal akhir.');
        }

        $builder = $db->table('sales_order_items soi')
            ->select('so.id AS sales_order_id, so.so_number, so.so_date, so.so_type, so.status, c.name AS customer_name, i.name AS item_name, u.code AS unit_code, soi.qty_ordered, soi.qty_ordered_base, soi.base_unit_price, soi.net_unit_price, soi.tiered_discount_amount, soi.subtotal_net')
            ->join('sales_orders so', 'so.id = soi.sales_order_id', 'inner')
            ->join('customers c', 'c.id = so.customer_id', 'inner')
            ->join('items i', 'i.id = soi.item_id', 'inner')
            ->join('units u', 'u.id = soi.unit_id', 'inner')
            ->whereIn('so.status', ['Approved', 'Partially Delivered', 'Fully Delivered']);

        if ($startDate !== '') {
            $builder->where('so.so_date >=', $startDate);
        }
        if ($endDate !== '') {
            $builder->where('so.so_date <=', $endDate);
        }
        if ($customerId > 0) {
            $builder->where('so.customer_id', $customerId);
        }
        if ($itemId > 0) {
            $builder->where('soi.item_id', $itemId);
        }
        if (in_array($soType, ['REGULER', 'REJECT'], true)) {
            $builder->where('so.so_type', $soType);
        }

        $rows = $builder->orderBy('so.so_date', 'DESC')->orderBy('so.id', 'DESC')->get()->getResultArray();

        $grossFg    = 0.0;
        $discountFg = 0.0;
        $rejectNet  = 0.0;
        $totalQtyBase = 0.0;

        foreach ($rows as &$r) {
            $qtyOrdered = (float) ($r['qty_ordered'] ?? 0);
            $basePrice  = (float) ($r['base_unit_price'] ?? 0);
            $grossLine  = $qtyOrdered * $basePrice;
            $discLine   = (float) ($r['tiered_discount_amount'] ?? 0);
            $netLine    = (float) ($r['subtotal_net'] ?? 0);

            $r['gross_line'] = $grossLine;
            $r['disc_line']  = $discLine;
            $r['net_line']   = $netLine;

            $totalQtyBase += (float) ($r['qty_ordered_base'] ?? 0);

            if ((string) $r['so_type'] === 'REJECT') {
                $rejectNet += $netLine;
            } else {
                $grossFg    += $grossLine;
                $discountFg += $discLine;
            }
        }
        unset($r);

        $returRefund = 0.0;
        $netSales    = $grossFg - $discountFg - $returRefund + $rejectNet;

        $customers = $db->table('customers')->select('id, code, name')->where('is_active', true)->orderBy('name', 'ASC')->get()->getResultArray();
        $items     = $db->table('items')->select('id, code, name')->where('item_type', 'FG')->where('is_active', true)->orderBy('name', 'ASC')->get()->getResultArray();

        return view('D1/reports/sales', [
            'pageTitle'    => 'Laporan Penjualan',
            'roleCode'     => $role,
            'activeMenu'   => 'report_sales',
            'breadcrumbs'  => [
                ['label' => 'Laporan'],
                ['label' => 'Laporan Penjualan'],
            ],
            'filters'      => [
                'start_date'  => $startDate,
                'end_date'    => $endDate,
                'customer_id' => $customerId,
                'item_id'     => $itemId,
                'so_type'     => $soType,
            ],
            'kpi'          => [
                'gross_fg'       => $grossFg,
                'discount_fg'    => $discountFg,
                'retur_refund'   => $returRefund,
                'reject_net'     => $rejectNet,
                'net_sales'      => $netSales,
                'total_qty_base' => $totalQtyBase,
            ],
            'rows'         => $rows,
            'customers'    => $customers,
            'items'        => $items,
        ]);
    }

    public function soStatus()
    {
        $role = (string) (session()->get('role_code') ?? 'sales');
        $db   = Database::connect();

        $nowWib     = \App\Libraries\AppClock::nowWib();
        $startDate  = trim((string) ($this->request->getGet('start_date') ?? $nowWib->format('Y-m-01')));
        $endDate    = trim((string) ($this->request->getGet('end_date') ?? $nowWib->format('Y-m-t')));
        $customerId = (int) ($this->request->getGet('customer_id') ?? 0);
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $soType     = strtoupper(trim((string) ($this->request->getGet('so_type') ?? '')));

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            return redirect()->to(site_url('reports/so-status'))
                ->with('error', 'VAL-116: Tanggal awal periode tidak boleh lebih besar dari tanggal akhir.');
        }

        $builder = $db->table('sales_order_items soi')
            ->select('so.id AS sales_order_id, so.so_number, so.so_date, so.so_type, so.status, c.name AS customer_name, i.name AS item_name, u.code AS unit_code, soi.qty_ordered, soi.qty_ordered_base, soi.qty_delivered, soi.qty_delivered_base')
            ->join('sales_orders so', 'so.id = soi.sales_order_id', 'inner')
            ->join('customers c', 'c.id = so.customer_id', 'inner')
            ->join('items i', 'i.id = soi.item_id', 'inner')
            ->join('units u', 'u.id = soi.unit_id', 'inner');

        if ($startDate !== '') {
            $builder->where('so.so_date >=', $startDate);
        }
        if ($endDate !== '') {
            $builder->where('so.so_date <=', $endDate);
        }
        if ($customerId > 0) {
            $builder->where('so.customer_id', $customerId);
        }
        if ($status !== '') {
            $builder->where('so.status', $status);
        }
        if (in_array($soType, ['REGULER', 'REJECT'], true)) {
            $builder->where('so.so_type', $soType);
        }

        $rows = $builder->orderBy('so.so_date', 'DESC')->orderBy('so.id', 'DESC')->get()->getResultArray();

        $totalOrderedBase   = 0.0;
        $totalDeliveredBase = 0.0;

        foreach ($rows as &$r) {
            $ordUnit = (float) ($r['qty_ordered'] ?? 0);
            $delUnit = (float) ($r['qty_delivered'] ?? 0);
            $ordBase = (float) ($r['qty_ordered_base'] ?? 0);
            $delBase = $delUnit <= 0 ? 0.0 : (float) ($r['qty_delivered_base'] ?? 0);

            $remUnit = max(0.0, $ordUnit - $delUnit);
            $remBase = max(0.0, $ordBase - $delBase);
            $pct     = $ordBase > 0 ? min(100.0, round(($delBase / $ordBase) * 100, 1)) : 0.0;

            $r['qty_delivered_base_eff'] = $delBase;
            $r['qty_remaining_unit']     = $remUnit;
            $r['qty_remaining_base']     = $remBase;
            $r['progress_pct']           = $pct;

            $totalOrderedBase   += $ordBase;
            $totalDeliveredBase += $delBase;
        }
        unset($r);

        $totalRemainingBase = max(0.0, $totalOrderedBase - $totalDeliveredBase);
        $fulfillmentPct     = $totalOrderedBase > 0 ? round(($totalDeliveredBase / $totalOrderedBase) * 100, 1) : 0.0;

        $customers = $db->table('customers')->select('id, code, name')->where('is_active', true)->orderBy('name', 'ASC')->get()->getResultArray();

        return view('D1/reports/so_status', [
            'pageTitle'   => 'Laporan Status & Pemenuhan Sales Order',
            'roleCode'    => $role,
            'activeMenu'  => 'report_so_status',
            'breadcrumbs' => [
                ['label' => 'Laporan'],
                ['label' => 'Status & Pemenuhan SO'],
            ],
            'filters'     => [
                'start_date'  => $startDate,
                'end_date'    => $endDate,
                'customer_id' => $customerId,
                'status'      => $status,
                'so_type'     => $soType,
            ],
            'kpi'         => [
                'ordered_base'    => $totalOrderedBase,
                'delivered_base'  => $totalDeliveredBase,
                'remaining_base'  => $totalRemainingBase,
                'fulfillment_pct' => $fulfillmentPct,
            ],
            'rows'        => $rows,
            'customers'   => $customers,
        ]);
    }

    public function profitLoss()
    {
        $role = (string) (session()->get('role_code') ?? 'manajemen');
        $db   = Database::connect();

        $nowWib     = \App\Libraries\AppClock::nowWib();
        $startDate  = trim((string) ($this->request->getGet('start_date') ?? $nowWib->format('Y-m-01')));
        $endDate    = trim((string) ($this->request->getGet('end_date') ?? $nowWib->format('Y-m-t')));
        $customerId = (int) ($this->request->getGet('customer_id') ?? 0);
        $itemId     = (int) ($this->request->getGet('item_id') ?? 0);
        $soType     = strtoupper(trim((string) ($this->request->getGet('so_type') ?? '')));

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            return redirect()->to(site_url('reports/profit-loss'))
                ->with('error', 'VAL-116: Tanggal awal periode tidak boleh lebih besar dari tanggal akhir.');
        }

        $builder = $db->table('sales_order_items soi')
            ->select(
                'so.id AS sales_order_id, so.so_number, so.so_date, so.so_type, so.status, ' .
                'c.name AS customer_name, i.name AS item_name, u.code AS unit_code, ' .
                'soi.qty_ordered, soi.qty_ordered_base, soi.base_unit_price, soi.net_unit_price, ' .
                'soi.tiered_discount_amount, soi.subtotal_net, soi.estimated_hpp_unit_snapshot, soi.hpp_zone'
            )
            ->join('sales_orders so', 'so.id = soi.sales_order_id', 'inner')
            ->join('customers c', 'c.id = so.customer_id', 'inner')
            ->join('items i', 'i.id = soi.item_id', 'inner')
            ->join('units u', 'u.id = soi.unit_id', 'inner')
            ->whereIn('so.status', ['Approved', 'Partially Delivered', 'Fully Delivered']);

        if ($startDate !== '') {
            $builder->where('so.so_date >=', $startDate);
        }
        if ($endDate !== '') {
            $builder->where('so.so_date <=', $endDate);
        }
        if ($customerId > 0) {
            $builder->where('so.customer_id', $customerId);
        }
        if ($itemId > 0) {
            $builder->where('soi.item_id', $itemId);
        }
        if (in_array($soType, ['REGULER', 'REJECT'], true)) {
            $builder->where('so.so_type', $soType);
        }

        $rows = $builder->orderBy('so.so_date', 'DESC')->orderBy('so.id', 'DESC')->get()->getResultArray();

        $totalGross    = 0.0;
        $totalDiscount = 0.0;
        $totalNetSales = 0.0;
        $totalHpp      = 0.0;
        $totalProfit   = 0.0;
        $totalQtyBase  = 0.0;
        $lossCount     = 0;

        foreach ($rows as &$r) {
            $qtyOrdered = (float) ($r['qty_ordered'] ?? 0);
            $basePrice  = (float) ($r['base_unit_price'] ?? 0);
            $grossLine  = $qtyOrdered * $basePrice;
            $discLine   = (float) ($r['tiered_discount_amount'] ?? 0);
            $netLine    = (float) ($r['subtotal_net'] ?? 0);
            // estimated_hpp_unit_snapshot disimpan per satuan pesanan (bukan per PCS dasar).
            $hppUnit    = (float) ($r['estimated_hpp_unit_snapshot'] ?? 0);
            $hppLine    = $hppUnit * $qtyOrdered;
            $profitLine = $netLine - $hppLine;
            $marginPct  = $netLine > 0 ? round(($profitLine / $netLine) * 100, 1) : 0.0;

            $r['gross_line']  = $grossLine;
            $r['disc_line']   = $discLine;
            $r['net_line']    = $netLine;
            $r['hpp_unit']    = $hppUnit;
            $r['hpp_line']    = $hppLine;
            $r['profit_line'] = $profitLine;
            $r['margin_pct']  = $marginPct;

            $totalGross    += $grossLine;
            $totalDiscount += $discLine;
            $totalNetSales += $netLine;
            $totalHpp      += $hppLine;
            $totalProfit   += $profitLine;
            $totalQtyBase  += (float) ($r['qty_ordered_base'] ?? 0);

            if ($profitLine < 0) {
                $lossCount++;
            }
        }
        unset($r);

        $grossMarginPct = $totalNetSales > 0 ? round(($totalProfit / $totalNetSales) * 100, 1) : 0.0;

        $customers = $db->table('customers')->select('id, code, name')->where('is_active', true)->orderBy('name', 'ASC')->get()->getResultArray();
        $items     = $db->table('items')->select('id, code, name')->where('item_type', 'FG')->where('is_active', true)->orderBy('name', 'ASC')->get()->getResultArray();

        return view('D1/reports/profit_loss', [
            'pageTitle'   => 'Laporan Laba Rugi',
            'roleCode'    => $role,
            'activeMenu'  => 'mso_rep_pnl',
            'breadcrumbs' => [
                ['label' => 'Laporan & Audit'],
                ['label' => 'Laporan Laba Rugi'],
            ],
            'filters'     => [
                'start_date'  => $startDate,
                'end_date'    => $endDate,
                'customer_id' => $customerId,
                'item_id'     => $itemId,
                'so_type'     => $soType,
            ],
            'kpi'         => [
                'total_gross'      => $totalGross,
                'total_discount'   => $totalDiscount,
                'net_sales'        => $totalNetSales,
                'total_hpp'        => $totalHpp,
                'gross_profit'     => $totalProfit,
                'gross_margin_pct' => $grossMarginPct,
                'total_qty_base'   => $totalQtyBase,
                'loss_count'       => $lossCount,
            ],
            'rows'        => $rows,
            'customers'   => $customers,
            'items'       => $items,
        ]);
    }
}

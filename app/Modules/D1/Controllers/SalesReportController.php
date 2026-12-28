<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use App\Libraries\ExcelExportService;
use CodeIgniter\HTTP\ResponseInterface;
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
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $allowedSt  = ['Approved', 'Partially Delivered', 'Fully Delivered'];

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            return redirect()->to(site_url('reports/sales'))
                ->with('error', lang('Sales.reports.err_date_range'));
        }

        $builder = $db->table('sales_order_items soi')
            ->select('so.id AS sales_order_id, so.so_number, so.so_date, so.so_type, so.status, c.name AS customer_name, i.name AS item_name, u.code AS unit_code, soi.qty_ordered, soi.qty_ordered_base, soi.base_unit_price, soi.net_unit_price, soi.tiered_discount_amount, soi.subtotal_net')
            ->join('sales_orders so', 'so.id = soi.sales_order_id', 'inner')
            ->join('customers c', 'c.id = so.customer_id', 'inner')
            ->join('items i', 'i.id = soi.item_id', 'inner')
            ->join('units u', 'u.id = soi.unit_id', 'inner')
            ->whereIn('so.status', in_array($status, $allowedSt, true) ? [$status] : $allowedSt);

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
            'pageTitle'    => lang('Sales.reports.sales_title'),
            'roleCode'     => $role,
            'activeMenu'   => 'report_sales',
            'breadcrumbs'  => [
                ['label' => lang('Sales.reports.bc_reports')],
                ['label' => lang('Sales.reports.sales_title')],
            ],
            'filters'      => [
                'start_date'  => $startDate,
                'end_date'    => $endDate,
                'customer_id' => $customerId,
                'item_id'     => $itemId,
                'so_type'     => $soType,
                'status'      => $status,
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
                ->with('error', lang('Sales.reports.err_date_range'));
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
            'pageTitle'   => lang('Sales.reports.so_status_title'),
            'roleCode'    => $role,
            'activeMenu'  => 'report_so_status',
            'breadcrumbs' => [
                ['label' => lang('Sales.reports.bc_reports')],
                ['label' => lang('Sales.reports.bc_so_status')],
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
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $allowedSt  = ['Approved', 'Partially Delivered', 'Fully Delivered'];

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            return redirect()->to(site_url('reports/profit-loss'))
                ->with('error', lang('Sales.reports.flash_invalid_period'));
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
            ->whereIn('so.status', in_array($status, $allowedSt, true) ? [$status] : $allowedSt);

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
            'pageTitle'   => lang('Sales.reports.pnl_title'),
            'roleCode'    => $role,
            'activeMenu'  => 'mso_rep_pnl',
            'breadcrumbs' => [
                ['label' => lang('Sales.reports.bc_reports_audit')],
                ['label' => lang('Sales.reports.pnl_title')],
            ],
            'filters'     => [
                'start_date'  => $startDate,
                'end_date'    => $endDate,
                'customer_id' => $customerId,
                'item_id'     => $itemId,
                'so_type'     => $soType,
                'status'      => $status,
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

    public function exportSalesPdf()
    {
        $db         = Database::connect();
        $nowWib     = \App\Libraries\AppClock::nowWib();
        $startDate  = trim((string) ($this->request->getGet('start_date') ?? $nowWib->format('Y-m-01')));
        $endDate    = trim((string) ($this->request->getGet('end_date') ?? $nowWib->format('Y-m-t')));
        $customerId = (int) ($this->request->getGet('customer_id') ?? 0);
        $itemId     = (int) ($this->request->getGet('item_id') ?? 0);
        $soType     = strtoupper(trim((string) ($this->request->getGet('so_type') ?? '')));
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $allowedSt  = ['Approved', 'Partially Delivered', 'Fully Delivered'];

        $builder = $db->table('sales_order_items soi')
            ->select('so.so_number, so.so_date, so.so_type, c.name AS customer_name, i.name AS item_name, u.code AS unit_code, soi.qty_ordered, soi.qty_ordered_base, soi.base_unit_price, soi.tiered_discount_amount, soi.subtotal_net')
            ->join('sales_orders so', 'so.id = soi.sales_order_id', 'inner')
            ->join('customers c', 'c.id = so.customer_id', 'inner')
            ->join('items i', 'i.id = soi.item_id', 'inner')
            ->join('units u', 'u.id = soi.unit_id', 'inner')
            ->whereIn('so.status', in_array($status, $allowedSt, true) ? [$status] : $allowedSt);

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

        $pdfRows    = [];
        $totalGross = 0.0;
        $totalDisc  = 0.0;
        $totalNet   = 0.0;

        foreach ($rows as $r) {
            $qty   = (float) ($r['qty_ordered'] ?? 0);
            $gross = $qty * (float) ($r['base_unit_price'] ?? 0);
            $disc  = (float) ($r['tiered_discount_amount'] ?? 0);
            $net   = (float) ($r['subtotal_net'] ?? 0);

            $totalGross += $gross;
            $totalDisc  += $disc;
            $totalNet   += $net;

            $pdfRows[] = [
                (string) ($r['so_number'] ?? '-'),
                ! empty($r['so_date']) ? \App\Libraries\AppClock::formatDisplayWib((string) $r['so_date'], 'd/m/Y') : '-',
                (string) ($r['so_type'] ?? '-'),
                (string) ($r['customer_name'] ?? '-'),
                (string) ($r['item_name'] ?? '-'),
                number_format($qty, 0, ',', '.') . ' ' . (string) ($r['unit_code'] ?? ''),
                'Rp ' . number_format($gross, 0, ',', '.'),
                'Rp ' . number_format($disc, 0, ',', '.'),
                'Rp ' . number_format($net, 0, ',', '.'),
            ];
        }

        \Config\Services::auditLog()->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'D1',
            'action'         => 'EXPORT_SALES_REPORT_PDF',
            'status'         => 'SUCCESS',
            'entity_type'    => 'sales_orders',
            'entity_label'   => 'Export PDF Laporan Penjualan',
            'user_id'        => (int) (session()->get('user_id') ?? 0),
            'role_code'      => (string) (session()->get('role_code') ?? ''),
            'payload'        => ['format' => 'PDF', 'row_count' => count($pdfRows)],
        ]);

        return \App\Modules\D1\Services\D1PdfExportService::responseInline($this->response, [
            'title'        => 'LAPORAN PENJUALAN',
            'subtitle'     => 'Rekapitulasi Penjualan Bruto, Diskon & Net Sales',
            'filter_label' => \App\Modules\D1\Services\D1PdfExportService::formatFilterLabel([
                'start_date' => $startDate,
                'end_date'   => $endDate,
                'so_type'    => $soType,
                'status'     => $status,
            ], [
                'start_date' => 'Periode Dari',
                'end_date'   => 'Sampai',
                'so_type'    => 'Tipe SO',
                'status'     => 'Status SO',
            ]),
            'headers'      => ['No. SO', 'Tanggal', 'Tipe', 'Customer', 'Item FG', 'Qty', 'Bruto', 'Diskon', 'Netto'],
            'rows'         => $pdfRows,
            'numeric_cols' => [5, 6, 7, 8],
            'mono_cols'    => [0],
            'summary_row'  => ['', '', '', '', '', 'TOTAL', 'Rp ' . number_format($totalGross, 0, ',', '.'), 'Rp ' . number_format($totalDisc, 0, ',', '.'), 'Rp ' . number_format($totalNet, 0, ',', '.')],
        ], 'laporan_penjualan_' . \App\Libraries\AppClock::fileTimestampWib() . '.pdf');
    }

    public function exportSoStatusPdf()
    {
        $db         = Database::connect();
        $nowWib     = \App\Libraries\AppClock::nowWib();
        $startDate  = trim((string) ($this->request->getGet('start_date') ?? $nowWib->format('Y-m-01')));
        $endDate    = trim((string) ($this->request->getGet('end_date') ?? $nowWib->format('Y-m-t')));
        $customerId = (int) ($this->request->getGet('customer_id') ?? 0);
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $soType     = strtoupper(trim((string) ($this->request->getGet('so_type') ?? '')));

        $builder = $db->table('sales_order_items soi')
            ->select('so.so_number, so.so_date, so.so_type, so.status, c.name AS customer_name, i.name AS item_name, u.code AS unit_code, soi.qty_ordered_base, soi.qty_delivered, soi.qty_delivered_base')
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

        $pdfRows    = [];
        $totOrd     = 0.0;
        $totDel     = 0.0;

        foreach ($rows as $r) {
            $ordBase = (float) ($r['qty_ordered_base'] ?? 0);
            $delBase = ((float) ($r['qty_delivered'] ?? 0)) <= 0 ? 0.0 : (float) ($r['qty_delivered_base'] ?? 0);
            $remBase = max(0.0, $ordBase - $delBase);
            $pct     = $ordBase > 0 ? min(100.0, round(($delBase / $ordBase) * 100, 1)) : 0.0;

            $totOrd += $ordBase;
            $totDel += $delBase;

            $pdfRows[] = [
                (string) ($r['so_number'] ?? '-'),
                ! empty($r['so_date']) ? \App\Libraries\AppClock::formatDisplayWib((string) $r['so_date'], 'd/m/Y') : '-',
                (string) ($r['customer_name'] ?? '-'),
                (string) ($r['item_name'] ?? '-'),
                (string) ($r['status'] ?? '-'),
                number_format($ordBase, 0, ',', '.') . ' PCS',
                number_format($delBase, 0, ',', '.') . ' PCS',
                number_format($remBase, 0, ',', '.') . ' PCS',
                number_format($pct, 1, ',', '.') . '%',
            ];
        }

        $totRem = max(0.0, $totOrd - $totDel);
        $totPct = $totOrd > 0 ? round(($totDel / $totOrd) * 100, 1) : 0.0;

        \Config\Services::auditLog()->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'D1',
            'action'         => 'EXPORT_SO_STATUS_PDF',
            'status'         => 'SUCCESS',
            'entity_type'    => 'sales_orders',
            'entity_label'   => 'Export PDF Status & Pemenuhan SO',
            'user_id'        => (int) (session()->get('user_id') ?? 0),
            'role_code'      => (string) (session()->get('role_code') ?? ''),
            'payload'        => ['format' => 'PDF', 'row_count' => count($pdfRows)],
        ]);

        return \App\Modules\D1\Services\D1PdfExportService::responseInline($this->response, [
            'title'        => 'LAPORAN STATUS & PEMENUHAN SO',
            'subtitle'     => 'Monitoring Kuantitas Pesanan vs Pengiriman',
            'filter_label' => \App\Modules\D1\Services\D1PdfExportService::formatFilterLabel([
                'start_date' => $startDate,
                'end_date'   => $endDate,
                'status'     => $status,
                'so_type'    => $soType,
            ], [
                'start_date' => 'Periode Dari',
                'end_date'   => 'Sampai',
                'status'     => 'Status',
                'so_type'    => 'Tipe SO',
            ]),
            'headers'      => ['No. SO', 'Tanggal', 'Customer', 'Item FG', 'Status', 'Dipesan', 'Terkirim', 'Sisa', 'Progres'],
            'rows'         => $pdfRows,
            'numeric_cols' => [5, 6, 7, 8],
            'mono_cols'    => [0],
            'summary_row'  => ['', '', '', '', 'TOTAL', number_format($totOrd, 0, ',', '.') . ' PCS', number_format($totDel, 0, ',', '.') . ' PCS', number_format($totRem, 0, ',', '.') . ' PCS', number_format($totPct, 1, ',', '.') . '%'],
        ], 'laporan_status_so_' . \App\Libraries\AppClock::fileTimestampWib() . '.pdf');
    }

    public function exportProfitLossPdf()
    {
        $db         = Database::connect();
        $nowWib     = \App\Libraries\AppClock::nowWib();
        $startDate  = trim((string) ($this->request->getGet('start_date') ?? $nowWib->format('Y-m-01')));
        $endDate    = trim((string) ($this->request->getGet('end_date') ?? $nowWib->format('Y-m-t')));
        $customerId = (int) ($this->request->getGet('customer_id') ?? 0);
        $itemId     = (int) ($this->request->getGet('item_id') ?? 0);
        $soType     = strtoupper(trim((string) ($this->request->getGet('so_type') ?? '')));
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $allowedSt  = ['Approved', 'Partially Delivered', 'Fully Delivered'];

        $builder = $db->table('sales_order_items soi')
            ->select('so.so_number, so.so_date, so.so_type, c.name AS customer_name, i.name AS item_name, u.code AS unit_code, soi.qty_ordered, soi.subtotal_net, soi.estimated_hpp_unit_snapshot')
            ->join('sales_orders so', 'so.id = soi.sales_order_id', 'inner')
            ->join('customers c', 'c.id = so.customer_id', 'inner')
            ->join('items i', 'i.id = soi.item_id', 'inner')
            ->join('units u', 'u.id = soi.unit_id', 'inner')
            ->whereIn('so.status', in_array($status, $allowedSt, true) ? [$status] : $allowedSt);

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

        $pdfRows  = [];
        $totNet   = 0.0;
        $totHpp   = 0.0;
        $totProf  = 0.0;

        foreach ($rows as $r) {
            $qty    = (float) ($r['qty_ordered'] ?? 0);
            $net    = (float) ($r['subtotal_net'] ?? 0);
            $hpp    = ((float) ($r['estimated_hpp_unit_snapshot'] ?? 0)) * $qty;
            $profit = $net - $hpp;
            $margin = $net > 0 ? round(($profit / $net) * 100, 1) : 0.0;

            $totNet  += $net;
            $totHpp  += $hpp;
            $totProf += $profit;

            $pdfRows[] = [
                (string) ($r['so_number'] ?? '-'),
                ! empty($r['so_date']) ? \App\Libraries\AppClock::formatDisplayWib((string) $r['so_date'], 'd/m/Y') : '-',
                (string) ($r['customer_name'] ?? '-'),
                (string) ($r['item_name'] ?? '-'),
                number_format($qty, 0, ',', '.') . ' ' . (string) ($r['unit_code'] ?? ''),
                'Rp ' . number_format($net, 0, ',', '.'),
                'Rp ' . number_format($hpp, 0, ',', '.'),
                'Rp ' . number_format($profit, 0, ',', '.'),
                number_format($margin, 1, ',', '.') . '%',
            ];
        }

        $totMargin = $totNet > 0 ? round(($totProf / $totNet) * 100, 1) : 0.0;

        \Config\Services::auditLog()->record([
            'event_category' => 'EXPORT',
            'domain_code'    => 'D1',
            'action'         => 'EXPORT_PROFIT_LOSS_PDF',
            'status'         => 'SUCCESS',
            'entity_type'    => 'sales_orders',
            'entity_label'   => 'Export PDF Laporan Laba Rugi',
            'user_id'        => (int) (session()->get('user_id') ?? 0),
            'role_code'      => (string) (session()->get('role_code') ?? ''),
            'payload'        => ['format' => 'PDF', 'row_count' => count($pdfRows)],
        ]);

        return \App\Modules\D1\Services\D1PdfExportService::responseInline($this->response, [
            'title'        => lang('Sales.reports.pdf_pnl_title'),
            'subtitle'     => lang('Sales.reports.pdf_pnl_subtitle'),
            'filter_label' => \App\Modules\D1\Services\D1PdfExportService::formatFilterLabel([
                'start_date' => $startDate,
                'end_date'   => $endDate,
                'so_type'    => $soType,
                'status'     => $status,
            ], [
                'start_date' => lang('Sales.reports.pdf_f_period_from'),
                'end_date'   => lang('Sales.reports.pdf_f_period_to'),
                'so_type'    => lang('Sales.reports.filter_so_type'),
                'status'     => lang('Sales.reports.filter_so_status'),
            ]),
            'headers'      => [
                lang('Sales.so.col_so_number'),
                lang('Sales.reports.col_so_date'),
                lang('Sales.reports.filter_customer'),
                lang('Sales.reports.filter_item_fg'),
                lang('Sales.reports.col_qty'),
                lang('Sales.reports.kpi_net_sales'),
                lang('Sales.reports.pdf_h_est_hpp'),
                lang('Sales.reports.gross_profit'),
                lang('Sales.reports.col_margin'),
            ],
            'rows'         => $pdfRows,
            'numeric_cols' => [4, 5, 6, 7, 8],
            'mono_cols'    => [0],
            'summary_row'  => ['', '', '', '', 'TOTAL', 'Rp ' . number_format($totNet, 0, ',', '.'), 'Rp ' . number_format($totHpp, 0, ',', '.'), 'Rp ' . number_format($totProf, 0, ',', '.'), number_format($totMargin, 1, ',', '.') . '%'],
        ], 'laporan_laba_rugi_' . \App\Libraries\AppClock::fileTimestampWib() . '.pdf');
    }

    public function exportSalesExcel(): ResponseInterface
    {
        $db         = Database::connect();
        $nowWib     = \App\Libraries\AppClock::nowWib();
        $startDate  = trim((string) ($this->request->getGet('start_date') ?? $nowWib->format('Y-m-01')));
        $endDate    = trim((string) ($this->request->getGet('end_date') ?? $nowWib->format('Y-m-t')));
        $customerId = (int) ($this->request->getGet('customer_id') ?? 0);
        $itemId     = (int) ($this->request->getGet('item_id') ?? 0);
        $soType     = strtoupper(trim((string) ($this->request->getGet('so_type') ?? '')));
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $allowedSt  = ['Approved', 'Partially Delivered', 'Fully Delivered'];

        $builder = $db->table('sales_order_items soi')
            ->select('so.so_number, so.so_date, so.so_type, so.status, c.name AS customer_name, i.name AS item_name, u.code AS unit_code, soi.qty_ordered, soi.qty_ordered_base, soi.base_unit_price, soi.tiered_discount_amount, soi.subtotal_net')
            ->join('sales_orders so', 'so.id = soi.sales_order_id', 'inner')
            ->join('customers c', 'c.id = so.customer_id', 'inner')
            ->join('items i', 'i.id = soi.item_id', 'inner')
            ->join('units u', 'u.id = soi.unit_id', 'inner')
            ->whereIn('so.status', in_array($status, $allowedSt, true) ? [$status] : $allowedSt);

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

        $rows      = $builder->orderBy('so.so_date', 'DESC')->orderBy('so.id', 'DESC')->get()->getResultArray();
        $excelRows = [];
        foreach ($rows as $r) {
            $qty   = (float) ($r['qty_ordered'] ?? 0);
            $gross = $qty * (float) ($r['base_unit_price'] ?? 0);
            $disc  = (float) ($r['tiered_discount_amount'] ?? 0);
            $net   = (float) ($r['subtotal_net'] ?? 0);
            $excelRows[] = [
                (string) ($r['so_number'] ?? ''),
                (string) ($r['so_date'] ?? ''),
                (string) ($r['so_type'] ?? ''),
                (string) ($r['status'] ?? ''),
                (string) ($r['customer_name'] ?? ''),
                (string) ($r['item_name'] ?? ''),
                (string) $qty,
                (string) ($r['unit_code'] ?? ''),
                (string) ($r['qty_ordered_base'] ?? '0'),
                number_format($gross, 2, '.', ''),
                number_format($disc, 2, '.', ''),
                number_format($net, 2, '.', ''),
            ];
        }

        $filename = 'laporan_penjualan_' . \App\Libraries\AppClock::fileTimestampWib() . '.xlsx';

        $this->recordExportAudit('Export Excel Laporan Penjualan', 'sales_report', count($excelRows), $filename);

        return $this->streamExcel(
            $filename,
            'Laporan Penjualan',
            ['No. SO', 'Tanggal', 'Tipe', 'Status', 'Customer', 'Item FG', 'Qty', 'Satuan', 'Qty Dasar (PCS)', 'Bruto', 'Diskon', 'Netto'],
            $excelRows,
            [6, 8, 9, 10, 11]
        );
    }

    public function exportSalesCsv(): ResponseInterface
    {
        return $this->exportSalesExcel();
    }

    public function exportSoStatusExcel(): ResponseInterface
    {
        $db         = Database::connect();
        $nowWib     = \App\Libraries\AppClock::nowWib();
        $startDate  = trim((string) ($this->request->getGet('start_date') ?? $nowWib->format('Y-m-01')));
        $endDate    = trim((string) ($this->request->getGet('end_date') ?? $nowWib->format('Y-m-t')));
        $customerId = (int) ($this->request->getGet('customer_id') ?? 0);
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $soType     = strtoupper(trim((string) ($this->request->getGet('so_type') ?? '')));

        $builder = $db->table('sales_order_items soi')
            ->select('so.so_number, so.so_date, so.so_type, so.status, c.name AS customer_name, i.name AS item_name, u.code AS unit_code, soi.qty_ordered, soi.qty_ordered_base, soi.qty_delivered, soi.qty_delivered_base')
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

        $rows      = $builder->orderBy('so.so_date', 'DESC')->orderBy('so.id', 'DESC')->get()->getResultArray();
        $excelRows = [];
        foreach ($rows as $r) {
            $ordBase = (float) ($r['qty_ordered_base'] ?? 0);
            $delBase = ((float) ($r['qty_delivered'] ?? 0)) <= 0 ? 0.0 : (float) ($r['qty_delivered_base'] ?? 0);
            $remBase = max(0.0, $ordBase - $delBase);
            $pct     = $ordBase > 0 ? min(100.0, round(($delBase / $ordBase) * 100, 1)) : 0.0;
            $excelRows[] = [
                (string) ($r['so_number'] ?? ''),
                (string) ($r['so_date'] ?? ''),
                (string) ($r['so_type'] ?? ''),
                (string) ($r['customer_name'] ?? ''),
                (string) ($r['item_name'] ?? ''),
                (string) ($r['status'] ?? ''),
                (string) $ordBase,
                (string) $delBase,
                (string) $remBase,
                number_format($pct, 1, '.', '') . '%',
            ];
        }

        $filename = 'laporan_status_so_' . \App\Libraries\AppClock::fileTimestampWib() . '.xlsx';

        $this->recordExportAudit('Export Excel Status & Pemenuhan SO', 'so_status_report', count($excelRows), $filename);

        return $this->streamExcel(
            $filename,
            'Status Pemenuhan SO',
            ['No. SO', 'Tanggal', 'Tipe', 'Customer', 'Item FG', 'Status', 'Dipesan (PCS)', 'Terkirim (PCS)', 'Sisa (PCS)', 'Progres'],
            $excelRows,
            [6, 7, 8]
        );
    }

    public function exportSoStatusCsv(): ResponseInterface
    {
        return $this->exportSoStatusExcel();
    }

    public function exportProfitLossExcel(): ResponseInterface
    {
        $db         = Database::connect();
        $nowWib     = \App\Libraries\AppClock::nowWib();
        $startDate  = trim((string) ($this->request->getGet('start_date') ?? $nowWib->format('Y-m-01')));
        $endDate    = trim((string) ($this->request->getGet('end_date') ?? $nowWib->format('Y-m-t')));
        $customerId = (int) ($this->request->getGet('customer_id') ?? 0);
        $itemId     = (int) ($this->request->getGet('item_id') ?? 0);
        $soType     = strtoupper(trim((string) ($this->request->getGet('so_type') ?? '')));
        $status     = trim((string) ($this->request->getGet('status') ?? ''));
        $allowedSt  = ['Approved', 'Partially Delivered', 'Fully Delivered'];

        $builder = $db->table('sales_order_items soi')
            ->select('so.so_number, so.so_date, so.so_type, so.status, c.name AS customer_name, i.name AS item_name, u.code AS unit_code, soi.qty_ordered, soi.subtotal_net, soi.estimated_hpp_unit_snapshot')
            ->join('sales_orders so', 'so.id = soi.sales_order_id', 'inner')
            ->join('customers c', 'c.id = so.customer_id', 'inner')
            ->join('items i', 'i.id = soi.item_id', 'inner')
            ->join('units u', 'u.id = soi.unit_id', 'inner')
            ->whereIn('so.status', in_array($status, $allowedSt, true) ? [$status] : $allowedSt);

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

        $rows      = $builder->orderBy('so.so_date', 'DESC')->orderBy('so.id', 'DESC')->get()->getResultArray();
        $excelRows = [];
        foreach ($rows as $r) {
            $qty    = (float) ($r['qty_ordered'] ?? 0);
            $net    = (float) ($r['subtotal_net'] ?? 0);
            $hpp    = ((float) ($r['estimated_hpp_unit_snapshot'] ?? 0)) * $qty;
            $profit = $net - $hpp;
            $margin = $net > 0 ? round(($profit / $net) * 100, 1) : 0.0;
            $excelRows[] = [
                (string) ($r['so_number'] ?? ''),
                (string) ($r['so_date'] ?? ''),
                (string) ($r['so_type'] ?? ''),
                (string) ($r['status'] ?? ''),
                (string) ($r['customer_name'] ?? ''),
                (string) ($r['item_name'] ?? ''),
                (string) $qty,
                (string) ($r['unit_code'] ?? ''),
                number_format($net, 2, '.', ''),
                number_format($hpp, 2, '.', ''),
                number_format($profit, 2, '.', ''),
                number_format($margin, 1, '.', '') . '%',
            ];
        }

        $filename = 'laporan_laba_rugi_' . \App\Libraries\AppClock::fileTimestampWib() . '.xlsx';

        $this->recordExportAudit('Export Excel Laporan Laba Rugi', 'profit_loss_report', count($excelRows), $filename);

        return $this->streamExcel(
            $filename,
            lang('Sales.reports.pnl_title'),
            [
                lang('Sales.so.col_so_number'),
                lang('Sales.reports.col_so_date'),
                lang('Sales.reports.col_type'),
                lang('Sales.so.col_status'),
                lang('Sales.reports.filter_customer'),
                lang('Sales.reports.filter_item_fg'),
                lang('Sales.reports.col_qty'),
                lang('QualityLogistics.do.col_unit'),
                lang('Sales.reports.kpi_net_sales'),
                lang('Sales.reports.pdf_h_est_hpp'),
                lang('Sales.reports.gross_profit'),
                lang('Sales.reports.col_margin'),
            ],
            $excelRows,
            [6, 8, 9, 10]
        );
    }

    public function exportProfitLossCsv(): ResponseInterface
    {
        return $this->exportProfitLossExcel();
    }

    private function recordExportAudit(string $entityLabel, string $reportType, int $rowCount, string $filename): void
    {
        try {
            \Config\Services::auditLog()->record([
                'event_category' => 'EXPORT',
                'domain_code'    => 'D1',
                'action'         => 'EXPORT',
                'status'         => 'SUCCESS',
                'entity_type'    => 'sales_orders',
                'entity_label'   => $entityLabel,
                'user_id'        => (int) (session()->get('user_id') ?? 0) ?: null,
                'actor_username' => (string) (session()->get('username') ?? ''),
                'role_code'      => (string) (session()->get('role_code') ?? ''),
                'ip_address'     => (string) $this->request->getIPAddress(),
                'user_agent'     => substr((string) $this->request->getUserAgent()->getAgentString(), 0, 255),
                'source'         => 'app',
                'payload'        => [
                    'format'      => 'XLSX',
                    'report_type' => $reportType,
                    'row_count'   => $rowCount,
                    'filename'    => $filename,
                ],
            ]);
        } catch (\Throwable) {
        }
    }

    /**
     * @param list<string>       $headers
     * @param list<list<mixed>>  $rows
     * @param list<int>          $numericCols
     */
    private function streamExcel(string $filename, string $sheetTitle, array $headers, array $rows, array $numericCols = []): ResponseInterface
    {
        $excel   = new ExcelExportService();
        $content = $excel->generate($sheetTitle, $headers, $rows, $numericCols);

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', ExcelExportService::MIME_XLSX)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->setBody($content);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers;

use App\Controllers\BaseController;
use App\Libraries\AppClock;
use App\Modules\D1\Services\CreditExposureService;
use Config\Database;

class ManajemenDashboardController extends BaseController
{
    public function index()
    {
        $role = strtolower(trim((string) session()->get('role_code')));
        if (! in_array($role, ['manajemen', 'admin_master'], true)) {
            return $this->response->setStatusCode(403)
                ->setBody('403 Forbidden: Halaman khusus Manajemen / Pimpinan (Direksi).');
        }

        $db    = Database::connect();
        $today = AppClock::todayWib();
        $monthStart = AppClock::nowWib()->format('Y-m-01');

        $hasV3SoCols   = $db->fieldExists('approval_level', 'sales_orders');
        $hasV3CustCols = $db->fieldExists('credit_limit', 'customers');
        $hasV3DoCols   = $db->fieldExists('payment_status', 'delivery_orders');

        // KPI 1: Antrean Approval SO Direksi
        $direksiQueue = [];
        $direksiQueueCount = 0;
        if ($hasV3SoCols) {
            $direksiQueue = $db->table('sales_orders so')
                ->select('so.*, c.code AS customer_code, c.name AS customer_name')
                ->join('customers c', 'c.id = so.customer_id', 'left')
                ->where('so.status', 'Pending Approval')
                ->where('so.approval_level', 'DIREKSI')
                ->orderBy('so.id', 'DESC')
                ->limit(15)
                ->get()
                ->getResultArray();
            $direksiQueueCount = count($direksiQueue);
        } else {
            $direksiQueue = $db->table('sales_orders so')
                ->select('so.*, c.code AS customer_code, c.name AS customer_name')
                ->join('customers c', 'c.id = so.customer_id', 'left')
                ->whereIn('so.status', ['Pending Approval', 'Submitted'])
                ->orderBy('so.id', 'DESC')
                ->limit(15)
                ->get()
                ->getResultArray();
            $direksiQueueCount = count($direksiQueue);
        }

        // KPI 2: Penjualan Netto Bulan Ini
        $salesRow = $db->query(
            "SELECT
                COUNT(*) AS so_count,
                COALESCE(SUM(net_amount), 0) AS net_sales
             FROM sales_orders
             WHERE so_date >= ?::date
               AND status IN ('Approved', 'Partially Delivered', 'Fully Delivered')",
            [$monthStart]
        )->getRowArray();

        $netSalesMonth = bcadd((string) ($salesRow['net_sales'] ?? '0'), '0', 2);
        $soCountMonth  = (int) ($salesRow['so_count'] ?? 0);

        // KPI 3: Total Tunggakan DO Lewat Jatuh Tempo
        $totalArrears    = '0.00';
        $overdueDoCount  = 0;
        if ($hasV3DoCols) {
            $arrRow = $db->query(
                "SELECT
                    COUNT(DISTINCT d.id) AS cnt,
                    COALESCE(SUM(doi.qty_delivered * soi.net_unit_price), 0) AS total_arrears
                 FROM delivery_orders d
                 JOIN delivery_order_items doi ON doi.delivery_order_id = d.id
                 JOIN sales_order_items soi ON soi.id = doi.sales_order_item_id
                 WHERE d.is_billable = TRUE
                   AND d.payment_status = 'BELUM'
                   AND d.payment_due_date IS NOT NULL
                   AND d.payment_due_date < ?::date",
                [$today]
            )->getRowArray();
            $totalArrears   = bcadd((string) ($arrRow['total_arrears'] ?? '0'), '0', 2);
            $overdueDoCount = (int) ($arrRow['cnt'] ?? 0);
        }

        // KPI 4: Jaminan Aktif
        $activeGuaranteeCount = 0;
        $activeGuaranteeTotal = '0.00';
        if ($hasV3SoCols) {
            $gRow = $db->query(
                "SELECT
                    COUNT(*) AS cnt,
                    COALESCE(SUM(COALESCE(guarantee_value, 0)), 0) AS total_val
                 FROM sales_orders
                 WHERE settlement_option = 'JAMINAN'
                   AND guarantee_status = 'AKTIF'"
            )->getRowArray();
            $activeGuaranteeCount = (int) ($gRow['cnt'] ?? 0);
            $activeGuaranteeTotal = bcadd((string) ($gRow['total_val'] ?? '0'), '0', 2);
        }

        // Ringkasan Kredit Customer
        $customerCreditRows = [];
        if ($hasV3CustCols) {
            $customers = $db->table('customers')
                ->where('is_active', true)
                ->orderBy('name', 'ASC')
                ->get()
                ->getResultArray();
            $creditSvc = new CreditExposureService($db);
            foreach ($customers as $c) {
                $summary = $creditSvc->getCustomerSummary((int) $c['id']);
                $customerCreditRows[] = array_merge($c, $summary);
            }
        }

        return view('dashboard/manajemen', [
            'title'       => 'Dashboard Manajemen / Pimpinan — PT Jatim Food Nusantara',
            'pageTitle'   => 'Dashboard Manajemen / Pimpinan',
            'domainCode'  => 'D1',
            'activeMenu'  => 'dash_manajemen',
            'roleCode'    => $role,
            'breadcrumbs' => [
                ['label' => 'Dashboard Manajemen / Pimpinan'],
            ],
            'kpi' => [
                'direksi_queue_count'    => $direksiQueueCount,
                'net_sales_month'        => $netSalesMonth,
                'so_count_month'         => $soCountMonth,
                'total_arrears'          => $totalArrears,
                'overdue_do_count'       => $overdueDoCount,
                'active_guarantee_count' => $activeGuaranteeCount,
                'active_guarantee_total' => $activeGuaranteeTotal,
            ],
            'schemaReady'        => $hasV3SoCols && $hasV3CustCols && $hasV3DoCols,
            'direksiQueue'       => $direksiQueue,
            'customerCreditRows' => $customerCreditRows,
        ]);
    }
}

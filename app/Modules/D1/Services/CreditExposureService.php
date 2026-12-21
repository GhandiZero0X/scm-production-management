<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Libraries\AppClock;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

class CreditExposureService
{
    public const ACTIVE_SO_STATUSES = [
        'Submitted',
        'Pending Approval',
        'Approved',
        'Partially Delivered',
    ];

    public const CREDIT_LIMIT_ROLES = [
        'manager_so',
        'manajemen',
    ];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Hitung ringkasan kredit, eksposur berjalan, dan tunggakan DO lewat jatuh tempo.
     *
     * Eksposur berjalan =
     *   (a) Nilai DO billable yang belum lunas (payment_status = 'BELUM')
     *   (b) Sisa nilai item belum terkirim pada SO aktif (Submitted / Pending Approval / Approved / Partially Delivered)
     *
     * @return array{
     *   customer_id: int,
     *   credit_limit: string,
     *   payment_term_days: int,
     *   unpaid_do_exposure: string,
     *   open_so_exposure: string,
     *   credit_exposure: string,
     *   arrears_amount: string,
     *   overdue_do_count: int,
     *   overdue_dos: list<array{id: int, do_number: string, so_number: string, payment_due_date: string, days_overdue: int, amount: string}>
     * }
     */
    public function getCustomerSummary(int $customerId, ?int $excludeSalesOrderId = null): array
    {
        $cust = $this->db->query(
            'SELECT id, credit_limit, payment_term_days FROM customers WHERE id = ? LIMIT 1',
            [$customerId]
        )->getRowArray();

        if (! is_array($cust)) {
            return [
                'customer_id'        => $customerId,
                'credit_limit'       => '0.00',
                'payment_term_days'  => 14,
                'unpaid_do_exposure' => '0.00',
                'open_so_exposure'   => '0.00',
                'credit_exposure'    => '0.00',
                'arrears_amount'     => '0.00',
                'overdue_do_count'   => 0,
                'overdue_dos'        => [],
            ];
        }

        $today = AppClock::todayWib();

        // (a) Unpaid billable DOs
        $unpaidDoRow = $this->db->query(
            "SELECT COALESCE(SUM(doi.qty_delivered * soi.net_unit_price), 0) AS total_unpaid
             FROM delivery_orders d
             JOIN sales_orders so ON so.id = d.sales_order_id
             JOIN delivery_order_items doi ON doi.delivery_order_id = d.id
             JOIN sales_order_items soi ON soi.id = doi.sales_order_item_id
             WHERE so.customer_id = ?
               AND d.is_billable = TRUE
               AND d.payment_status = 'BELUM'",
            [$customerId]
        )->getRowArray();
        $unpaidDoExposure = bcadd((string) ($unpaidDoRow['total_unpaid'] ?? '0'), '0', 2);

        // (b) Undelivered portion of active SOs (exclude self when re-evaluating an SO)
        $openSoSql = "SELECT COALESCE(SUM(GREATEST(0, soi.qty_ordered - soi.qty_delivered) * soi.net_unit_price), 0) AS total_open
                      FROM sales_orders so
                      JOIN sales_order_items soi ON soi.sales_order_id = so.id
                      WHERE so.customer_id = ?
                        AND so.status IN ('Submitted', 'Pending Approval', 'Approved', 'Partially Delivered')";
        $openBinds = [$customerId];
        if ($excludeSalesOrderId !== null && $excludeSalesOrderId > 0) {
            $openSoSql  .= ' AND so.id <> ?';
            $openBinds[] = $excludeSalesOrderId;
        }
        $openSoRow = $this->db->query($openSoSql, $openBinds)->getRowArray();
        $openSoExposure = bcadd((string) ($openSoRow['total_open'] ?? '0'), '0', 2);

        $creditExposure = bcadd($unpaidDoExposure, $openSoExposure, 2);

        // Overdue billable DOs
        $overdueRows = $this->db->query(
            "SELECT
                d.id,
                d.do_number,
                so.so_number,
                d.payment_due_date,
                (?::date - d.payment_due_date) AS days_overdue,
                COALESCE(SUM(doi.qty_delivered * soi.net_unit_price), 0) AS amount
             FROM delivery_orders d
             JOIN sales_orders so ON so.id = d.sales_order_id
             JOIN delivery_order_items doi ON doi.delivery_order_id = d.id
             JOIN sales_order_items soi ON soi.id = doi.sales_order_item_id
             WHERE so.customer_id = ?
               AND d.is_billable = TRUE
               AND d.payment_status = 'BELUM'
               AND d.payment_due_date IS NOT NULL
               AND d.payment_due_date < ?::date
             GROUP BY d.id, d.do_number, so.so_number, d.payment_due_date
             ORDER BY d.payment_due_date ASC, d.id ASC",
            [$today, $customerId, $today]
        )->getResultArray();

        $arrearsAmount = '0.00';
        $overdueDos    = [];
        foreach ($overdueRows as $row) {
            $amt = bcadd((string) ($row['amount'] ?? '0'), '0', 2);
            $arrearsAmount = bcadd($arrearsAmount, $amt, 2);
            $overdueDos[] = [
                'id'               => (int) $row['id'],
                'do_number'        => (string) $row['do_number'],
                'so_number'        => (string) $row['so_number'],
                'payment_due_date' => (string) $row['payment_due_date'],
                'days_overdue'     => max(0, (int) ($row['days_overdue'] ?? 0)),
                'amount'           => $amt,
            ];
        }

        return [
            'customer_id'        => $customerId,
            'credit_limit'       => bcadd((string) ($cust['credit_limit'] ?? '0'), '0', 2),
            'payment_term_days'  => (int) ($cust['payment_term_days'] ?? 14),
            'unpaid_do_exposure' => $unpaidDoExposure,
            'open_so_exposure'   => $openSoExposure,
            'credit_exposure'    => $creditExposure,
            'arrears_amount'     => $arrearsAmount,
            'overdue_do_count'   => count($overdueDos),
            'overdue_dos'        => $overdueDos,
        ];
    }

    /**
     * Evaluasi kondisi kredit untuk satu Sales Order.
     *
     * @return array<string, mixed>
     */
    public function evaluateForOrder(int $customerId, string $orderNetAmount, ?int $excludeSalesOrderId = null): array
    {
        $summary   = $this->getCustomerSummary($customerId, $excludeSalesOrderId);
        $net       = bcadd($orderNetAmount, '0', 2);
        $limit     = $summary['credit_limit'];
        $exposure  = $summary['credit_exposure'];
        $arrears   = $summary['arrears_amount'];
        $projected = bcadd($exposure, $net, 2);

        $exceedsLimit    = bccomp($projected, $limit, 2) > 0;
        $hasArrears      = bccomp($arrears, '0.00', 2) > 0;
        $overLimitAmount = $exceedsLimit ? bcsub($projected, $limit, 2) : '0.00';

        // Karena tunggakan sudah termasuk di dalam credit_exposure,
        // nilai jaminan minimum adalah yang terbesar antara kelebihan limit atau nilai tunggakan.
        $requiredGuarantee = '0.00';
        if ($exceedsLimit || $hasArrears) {
            $requiredGuarantee = bccomp($overLimitAmount, $arrears, 2) >= 0 ? $overLimitAmount : $arrears;
        }

        return array_merge($summary, [
            'order_net_amount'          => $net,
            'projected_exposure'        => $projected,
            'exceeds_limit'             => $exceedsLimit,
            'has_arrears'               => $hasArrears,
            'requires_credit_option'    => $exceedsLimit || $hasArrears,
            'over_limit_amount'         => $overLimitAmount,
            'required_guarantee_amount' => $requiredGuarantee,
        ]);
    }
}

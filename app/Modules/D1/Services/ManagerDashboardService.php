<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

class ManagerDashboardService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Mengambil data Dashboard Manager Sales sesuai skema ERD (53 tabel).
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(): array
    {
        $monthStart = date('Y-m-01');
        $monthEnd   = date('Y-m-t');

        $soCounts       = $this->getSoQueueCounts();
        $urgentSos      = $this->getUrgentSalesOrders(6);
        $pendingReturns = $this->getPendingDefectReturns(5);
        $approvedMonth  = $this->getApprovedSoMonthStats($monthStart, $monthEnd);
        $financeSummary = $this->getFinanceSummary($monthStart, $monthEnd);

        $approvalSo    = $soCounts['total'];
        $approvalRetur = $this->getPendingDefectReturnCount();

        $netSales    = $financeSummary['net_sales'];
        $totalHpp    = $financeSummary['total_hpp'];
        $grossProfit = $netSales - $totalHpp;
        $marginPct   = $netSales > 0 ? round(($grossProfit / $netSales) * 100, 1) : 0.0;

        return [
            'badges' => [
                'approval_so'    => $approvalSo,
                'approval_retur' => $approvalRetur,
            ],
            'kpi' => [
                'approval_so'       => $approvalSo,
                'submitted_so'      => $soCounts['submitted'],
                'warning_so'        => $soCounts['warning'],
                'approval_retur'    => $approvalRetur,
                'gross_profit'      => $grossProfit,
                'gross_margin_pct'  => $marginPct,
                'approved_so_month' => $approvedMonth['total'],
                'approved_reguler'  => $approvedMonth['reguler'],
                'approved_reject'   => $approvedMonth['reject'],
            ],
            'summary' => [
                'net_sales' => $netSales,
                'total_hpp' => $totalHpp,
            ],
            'urgentSos'      => $urgentSos,
            'pendingReturns' => $pendingReturns,
        ];
    }

    /**
     * @return array{total: int, submitted: int, warning: int}
     */
    private function getSoQueueCounts(): array
    {
        if (! $this->db->tableExists('sales_orders')) {
            return ['total' => 0, 'submitted' => 0, 'warning' => 0];
        }

        try {
            $row = $this->db->table('sales_orders')
                ->select("
                    COUNT(*) FILTER (WHERE status IN ('Submitted', 'Pending Approval')) AS total_queue,
                    COUNT(*) FILTER (WHERE status = 'Submitted') AS submitted_cnt,
                    COUNT(*) FILTER (WHERE status = 'Pending Approval' OR hpp_zone = 'PERINGATAN') AS warning_cnt
                ")
                ->get()
                ->getRowArray();

            return [
                'total'     => (int) ($row['total_queue'] ?? 0),
                'submitted' => (int) ($row['submitted_cnt'] ?? 0),
                'warning'   => (int) ($row['warning_cnt'] ?? 0),
            ];
        } catch (Throwable) {
            return ['total' => 0, 'submitted' => 0, 'warning' => 0];
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getUrgentSalesOrders(int $limit = 6): array
    {
        if (! $this->db->tableExists('sales_orders')) {
            return [];
        }

        try {
            $rows = $this->db->table('sales_orders so')
                ->select('so.id, so.so_number, so.so_type, so.net_amount, so.hpp_zone, so.status, c.name AS customer_name')
                ->join('customers c', 'c.id = so.customer_id', 'left')
                ->whereIn('so.status', ['Submitted', 'Pending Approval'])
                ->orderBy("CASE WHEN so.hpp_zone = 'PERINGATAN' THEN 0 ELSE 1 END", 'ASC', false)
                ->orderBy('so.created_at', 'DESC')
                ->limit($limit)
                ->get()
                ->getResultArray();

            return array_map(static function (array $row): array {
                $zone   = (string) ($row['hpp_zone'] ?? 'AMAN');
                $status = (string) ($row['status'] ?? 'Submitted');

                return [
                    'id'            => $row['id'],
                    'so_number'     => (string) ($row['so_number'] ?? ''),
                    'so_type'       => strtoupper((string) ($row['so_type'] ?? 'REGULER')),
                    'customer_name' => (string) ($row['customer_name'] ?? '-'),
                    'net_amount'    => (float) ($row['net_amount'] ?? 0),
                    'zone_label'    => $zone === 'PERINGATAN' ? 'Zona Peringatan' : 'Zona Aman',
                    'status_label'  => $status,
                ];
            }, $rows);
        } catch (Throwable) {
            return [];
        }
    }

    private function getPendingDefectReturnCount(): int
    {
        if (! $this->db->tableExists('sales_returns')) {
            return 0;
        }

        try {
            return (int) $this->db->table('sales_returns')
                ->where('status', 'Verified Defect')
                ->countAllResults();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getPendingDefectReturns(int $limit = 5): array
    {
        if (! $this->db->tableExists('sales_returns')) {
            return [];
        }

        try {
            $builder = $this->db->table('sales_returns sr')
                ->select('
                    sr.id,
                    sr.return_number,
                    sr.qc_verification_notes,
                    do_hdr.do_number,
                    c.name AS customer_name,
                    COALESCE(SUM(sri.qty_return_base), 0) AS defect_qty
                ')
                ->join('sales_return_items sri', 'sri.sales_return_id = sr.id', 'left')
                ->join('delivery_orders do_hdr', 'do_hdr.id = sr.delivery_order_id', 'left')
                ->join('sales_orders so', 'so.id = sr.sales_order_id', 'left')
                ->join('customers c', 'c.id = so.customer_id', 'left')
                ->where('sr.status', 'Verified Defect')
                ->groupBy('sr.id, sr.return_number, sr.qc_verification_notes, do_hdr.do_number, c.name, sr.created_at')
                ->orderBy('sr.created_at', 'DESC')
                ->limit($limit);

            $rows = $builder->get()->getResultArray();

            return array_map(static function (array $row): array {
                $note = trim((string) ($row['qc_verification_notes'] ?? ''));

                return [
                    'id'            => $row['id'],
                    'ret_number'    => (string) ($row['return_number'] ?? ''),
                    'do_number'     => (string) ($row['do_number'] ?? '-'),
                    'customer_name' => (string) ($row['customer_name'] ?? '-'),
                    'defect_qty'    => (int) round((float) ($row['defect_qty'] ?? 0)),
                    'qc_note'       => $note !== '' ? $note : 'Terverifikasi QC',
                ];
            }, $rows);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array{total: int, reguler: int, reject: int}
     */
    private function getApprovedSoMonthStats(string $monthStart, string $monthEnd): array
    {
        if (! $this->db->tableExists('sales_orders')) {
            return ['total' => 0, 'reguler' => 0, 'reject' => 0];
        }

        try {
            $row = $this->db->table('sales_orders')
                ->select("
                    COUNT(*) AS total_approved,
                    COUNT(*) FILTER (WHERE so_type = 'REGULER') AS reguler_cnt,
                    COUNT(*) FILTER (WHERE so_type = 'REJECT') AS reject_cnt
                ")
                ->whereIn('status', ['Approved', 'Partially Delivered', 'Fully Delivered'])
                ->where('so_date >=', $monthStart)
                ->where('so_date <=', $monthEnd)
                ->get()
                ->getRowArray();

            return [
                'total'   => (int) ($row['total_approved'] ?? 0),
                'reguler' => (int) ($row['reguler_cnt'] ?? 0),
                'reject'  => (int) ($row['reject_cnt'] ?? 0),
            ];
        } catch (Throwable) {
            return ['total' => 0, 'reguler' => 0, 'reject' => 0];
        }
    }

    /**
     * @return array{net_sales: float, total_hpp: float}
     */
    private function getFinanceSummary(string $monthStart, string $monthEnd): array
    {
        $netSales = 0.0;
        $totalHpp = 0.0;

        try {
            if ($this->db->tableExists('sales_orders')) {
                $salesRow = $this->db->table('sales_orders')
                    ->select('COALESCE(SUM(net_amount), 0) AS net_sales')
                    ->whereIn('status', ['Approved', 'Partially Delivered', 'Fully Delivered'])
                    ->where('so_date >=', $monthStart)
                    ->where('so_date <=', $monthEnd)
                    ->get()
                    ->getRowArray();
                $netSales = (float) ($salesRow['net_sales'] ?? 0);
            }
        } catch (Throwable) {
            $netSales = 0.0;
        }

        try {
            if ($this->db->tableExists('pro_results')) {
                $hppRow = $this->db->table('pro_results')
                    ->select('COALESCE(SUM(total_hpp_snapshot), 0) AS total_hpp')
                    ->where('created_at >=', $monthStart . ' 00:00:00')
                    ->where('created_at <=', $monthEnd . ' 23:59:59')
                    ->get()
                    ->getRowArray();
                $totalHpp = (float) ($hppRow['total_hpp'] ?? 0);
            }
        } catch (Throwable) {
            $totalHpp = 0.0;
        }

        return [
            'net_sales' => $netSales,
            'total_hpp' => $totalHpp,
        ];
    }
}

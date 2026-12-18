<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

class SalesDashboardService
{
    private BaseConnection $db;
    private DateTimeZone $tz;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
        $this->tz = new DateTimeZone('Asia/Jakarta');
    }

    /**
     * @return array<string, mixed>
     */
    public function getDashboardData(): array
    {
        $now        = new DateTimeImmutable('now', $this->tz);
        $monthStart = $now->format('Y-m-01');
        $monthEnd   = $now->format('Y-m-t');

        return [
            'kpi'           => $this->getKpiStats($monthStart, $monthEnd),
            'recentOrders'  => $this->getRecentOrders(5),
            'returnWindows' => $this->getEligibleReturnDos($now, 5),
            'activeReturns' => $this->getActiveReturns(5),
            'alertSummary'  => $this->getAlertSummary($now),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function getKpiStats(string $monthStart, string $monthEnd): array
    {
        $soMonth = $this->db->table('sales_orders')
            ->select('so_type, COUNT(*) AS total')
            ->where('so_date >=', $monthStart)
            ->where('so_date <=', $monthEnd)
            ->groupBy('so_type')
            ->get()
            ->getResultArray();

        $totalReguler = 0;
        $totalReject  = 0;
        foreach ($soMonth as $row) {
            if (strtoupper((string) ($row['so_type'] ?? '')) === 'REJECT') {
                $totalReject += (int) $row['total'];
            } else {
                $totalReguler += (int) $row['total'];
            }
        }

        $pendingRows = $this->db->table('sales_orders')
            ->select('status, hpp_zone, COUNT(*) AS total')
            ->whereIn('status', ['Submitted', 'Pending Approval'])
            ->groupBy('status, hpp_zone')
            ->get()
            ->getResultArray();

        $pendingTotal   = 0;
        $submittedCount = 0;
        $warningCount   = 0;
        foreach ($pendingRows as $row) {
            $cnt = (int) $row['total'];
            $pendingTotal += $cnt;
            if ((string) $row['status'] === 'Submitted') {
                $submittedCount += $cnt;
            }
            if (strtoupper((string) ($row['hpp_zone'] ?? '')) === 'PERINGATAN') {
                $warningCount += $cnt;
            }
        }

        $deliveryCount = (int) $this->db->table('sales_orders')
            ->whereIn('status', ['Approved', 'Partially Delivered'])
            ->countAllResults();

        $returPendingQc = 0;
        $returReplace   = 0;
        $returTotal     = 0;
        if ($this->db->tableExists('sales_returns')) {
            $retRows = $this->db->table('sales_returns')
                ->select('status, COUNT(*) AS total')
                ->whereNotIn('status', ['Completed', 'Cancelled', 'Closed'])
                ->groupBy('status')
                ->get()
                ->getResultArray();

            foreach ($retRows as $row) {
                $cnt = (int) $row['total'];
                $returTotal += $cnt;
                $st = (string) ($row['status'] ?? '');
                if (stripos($st, 'QC') !== false) {
                    $returPendingQc += $cnt;
                } elseif (stripos($st, 'Replace') !== false) {
                    $returReplace += $cnt;
                }
            }
        }

        return [
            'so_month_total'   => $totalReguler + $totalReject,
            'so_month_reguler' => $totalReguler,
            'so_month_reject'  => $totalReject,
            'pending_total'    => $pendingTotal,
            'pending_submit'   => $submittedCount,
            'pending_warning'  => $warningCount,
            'in_delivery'      => $deliveryCount,
            'retur_total'      => $returTotal,
            'retur_pending_qc' => $returPendingQc,
            'retur_replace'    => $returReplace,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getRecentOrders(int $limit): array
    {
        return $this->db->table('sales_orders so')
            ->select('so.id, so.so_number, so.so_type, so.so_date, so.net_amount, so.status, so.revision_notes, c.name AS customer_name')
            ->join('customers c', 'c.id = so.customer_id', 'left')
            ->orderBy('so.id', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getEligibleReturnDos(DateTimeImmutable $now, int $limit): array
    {
        if (! $this->db->tableExists('delivery_orders')) {
            return [];
        }

        $cutoff = $now->modify('-24 hours')->format('Y-m-d H:i:sP');

        $rows = $this->db->table('delivery_orders d')
            ->select('d.id, d.do_number, d.received_at, so.so_number, c.name AS customer_name')
            ->join('sales_orders so', 'so.id = d.sales_order_id', 'left')
            ->join('customers c', 'c.id = so.customer_id', 'left')
            ->where('d.received_at IS NOT NULL', null, false)
            ->where('d.received_at >=', $cutoff)
            ->orderBy('d.received_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        $result = [];
        foreach ($rows as $row) {
            $received = (new DateTimeImmutable((string) $row['received_at']))->setTimezone($this->tz);
            $deadline = $received->modify('+24 hours');
            $diffSec  = max(0, $deadline->getTimestamp() - $now->getTimestamp());

            $hours   = intdiv($diffSec, 3600);
            $minutes = intdiv($diffSec % 3600, 60);

            $row['received_label'] = $received->format('d/m/Y H:i');
            $row['remaining_text'] = sprintf('Sisa %02d jam %02d menit', $hours, $minutes);
            $row['is_urgent']      = $hours < 6;
            $result[]              = $row;
        }

        return $result;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getActiveReturns(int $limit): array
    {
        if (! $this->db->tableExists('sales_returns')) {
            return [];
        }

        return $this->db->table('sales_returns sr')
            ->select('sr.id, sr.return_number, sr.status, sr.created_at, d.do_number, so.so_number')
            ->join('delivery_orders d', 'd.id = sr.delivery_order_id', 'left')
            ->join('sales_orders so', 'so.id = sr.sales_order_id', 'left')
            ->orderBy('sr.id', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    /**
     * @return array{revisi_count: int, revisi_so_number: string, window_do_count: int}
     */
    private function getAlertSummary(DateTimeImmutable $now): array
    {
        $revisiRows = $this->db->table('sales_orders')
            ->select('so_number')
            ->where('status', 'Draft')
            ->where('revision_notes IS NOT NULL', null, false)
            ->where('revision_notes !=', '')
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();

        $windowDoCount = 0;
        if ($this->db->tableExists('delivery_orders')) {
            $cutoff        = $now->modify('-24 hours')->format('Y-m-d H:i:sP');
            $windowDoCount = (int) $this->db->table('delivery_orders')
                ->where('received_at IS NOT NULL', null, false)
                ->where('received_at >=', $cutoff)
                ->countAllResults();
        }

        return [
            'revisi_count'     => count($revisiRows),
            'revisi_so_number' => (string) ($revisiRows[0]['so_number'] ?? ''),
            'window_do_count'  => $windowDoCount,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D1\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class SalesOrderRepository
{
    public function __construct(
        private readonly ?BaseConnection $db = null
    ) {}

    private function conn(): BaseConnection
    {
        return $this->db ?? Database::connect();
    }

    /**
     * @param array<string, string> $filters
     * @return array<int, array<string, mixed>>
     */
    public function searchOrders(array $filters): array
    {
        $db = $this->conn();
        $builder = $db->table('sales_orders so')
            ->select('so.*, c.code AS customer_code, c.name AS customer_name, c.contact_info AS customer_contact, c.shipping_address')
            ->join('customers c', 'c.id = so.customer_id', 'left');

        if (($filters['q'] ?? '') !== '') {
            $q = trim($filters['q']);
            $builder->groupStart()
                ->like('so.so_number', $q)
                ->orLike('c.name', $q)
                ->orLike('c.code', $q)
                ->groupEnd();
        }

        if (($filters['so_type'] ?? '') !== '') {
            $builder->where('so.so_type', strtoupper($filters['so_type']));
        }

        if (! empty($filters['status'])) {
            if (is_array($filters['status'])) {
                $builder->whereIn('so.status', $filters['status']);
            } elseif ($filters['status'] === 'DRAFT_REVISI') {
                $builder->where('so.status', 'Draft');
            } else {
                $builder->where('so.status', $filters['status']);
            }
        }

        if (($filters['customer_id'] ?? '') !== '') {
            $builder->where('so.customer_id', (int) $filters['customer_id']);
        }

        if (($filters['start_date'] ?? '') !== '') {
            $builder->where('so.so_date >=', $filters['start_date']);
        }

        if (($filters['end_date'] ?? '') !== '') {
            $builder->where('so.so_date <=', $filters['end_date']);
        }

        $orders = $builder->orderBy('so.id', 'DESC')->get()->getResultArray();
        if ($orders === []) {
            return [];
        }

        $soIds = array_column($orders, 'id');
        $summaries = $db->table('sales_order_items soi')
            ->select('soi.sales_order_id, soi.qty_ordered, soi.qty_ordered_base, soi.qty_delivered, soi.qty_delivered_base, u.code AS unit_code')
            ->join('units u', 'u.id = soi.unit_id', 'left')
            ->whereIn('soi.sales_order_id', $soIds)
            ->orderBy('soi.id', 'ASC')
            ->get()
            ->getResultArray();

        $grouped = [];
        foreach ($summaries as $row) {
            $sid = (int) $row['sales_order_id'];
            if (! isset($grouped[$sid])) {
                $grouped[$sid] = [
                    'ordered_base'   => '0.0000',
                    'delivered_base' => '0.0000',
                    'ordered_unit'   => '0.0000',
                    'delivered_unit' => '0.0000',
                    'unit_code'      => (string) ($row['unit_code'] ?? 'PCS'),
                ];
            }

            $grouped[$sid]['ordered_base']   = bcadd($grouped[$sid]['ordered_base'], (string) ($row['qty_ordered_base'] ?? '0'), 4);
            $grouped[$sid]['delivered_base'] = bcadd($grouped[$sid]['delivered_base'], (string) ($row['qty_delivered_base'] ?? '0'), 4);
            $grouped[$sid]['ordered_unit']   = bcadd($grouped[$sid]['ordered_unit'], (string) ($row['qty_ordered'] ?? '0'), 4);
            $grouped[$sid]['delivered_unit'] = bcadd($grouped[$sid]['delivered_unit'], (string) ($row['qty_delivered'] ?? '0'), 4);
        }

        foreach ($orders as &$ord) {
            $sid = (int) $ord['id'];
            $ord['qty_summary'] = $grouped[$sid] ?? [
                'ordered_base'   => '0.0000',
                'delivered_base' => '0.0000',
                'ordered_unit'   => '0.0000',
                'delivered_unit' => '0.0000',
                'unit_code'      => 'PCS',
            ];
        }
        unset($ord);

        return $orders;
    }

    /**
     * @return array{draft_revisi: int, pending_approval: int, in_progress: int, total_active_amount: string}
     */
    public function getKpiStats(): array
    {
        $db = $this->conn();
        $rows = $db->table('sales_orders')
            ->select('status, net_amount')
            ->get()
            ->getResultArray();

        $draft = 0;
        $pending = 0;
        $inProgress = 0;
        $totalActive = '0.00';

        foreach ($rows as $r) {
            $st = (string) ($r['status'] ?? '');
            if ($st === 'Draft') {
                $draft++;
            } elseif (in_array($st, ['Submitted', 'Pending Approval'], true)) {
                $pending++;
            } elseif (in_array($st, ['Approved', 'Partially Delivered'], true)) {
                $inProgress++;
            }

            $totalActive = bcadd($totalActive, (string) ($r['net_amount'] ?? '0.00'), 2);
        }

        return [
            'draft_revisi'        => $draft,
            'pending_approval'    => $pending,
            'in_progress'         => $inProgress,
            'total_active_amount' => $totalActive,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findDetailById(int $soId): ?array
    {
        $db = $this->conn();
        $so = $db->table('sales_orders so')
            ->select('so.*, c.code AS customer_code, c.name AS customer_name, c.contact_info AS customer_contact, c.shipping_address, uc.full_name AS created_by_name, ua.full_name AS approved_by_name')
            ->join('customers c', 'c.id = so.customer_id', 'left')
            ->join('users uc', 'uc.id = so.created_by', 'left')
            ->join('users ua', 'ua.id = so.approved_by', 'left')
            ->where('so.id', $soId)
            ->get()
            ->getRowArray();

        if ($so === null) {
            return null;
        }

        $items = $db->table('sales_order_items soi')
            ->select('soi.*, i.code AS item_code, i.name AS item_name, u.code AS unit_code, u.name AS unit_name')
            ->join('items i', 'i.id = soi.item_id', 'left')
            ->join('units u', 'u.id = soi.unit_id', 'left')
            ->where('soi.sales_order_id', $soId)
            ->orderBy('soi.id', 'ASC')
            ->get()
            ->getResultArray();

        $so['items'] = $items;
        $so['related_docs'] = $this->findRelatedDocuments($soId);
        $so['audit_logs'] = $db->table('master_log_activities')
            ->where('entity_type', 'sales_orders')
            ->where('entity_id', $soId)
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();

        return $so;
    }

    /**
     * @return array{pros: array<int, array<string, mixed>>, dos: array<int, array<string, mixed>>, rets: array<int, array<string, mixed>>}
     */
    public function findRelatedDocuments(int $soId): array
    {
        $db = $this->conn();
        $pros = [];
        $dos = [];
        $rets = [];

        if ($db->tableExists('pro_so_allocations') && $db->tableExists('production_orders')) {
            $pros = $db->table('pro_so_allocations psa')
                ->select('po.id, po.pro_number, po.status')
                ->join('production_orders po', 'po.id = psa.pro_id', 'inner')
                ->where('psa.sales_order_id', $soId)
                ->groupBy('po.id, po.pro_number, po.status')
                ->get()
                ->getResultArray();
        }

        if ($db->tableExists('delivery_orders')) {
            $dos = $db->table('delivery_orders d')
                ->select(
                    'd.id, d.do_number, d.do_type, d.status, d.is_billable, ' .
                    'd.payment_status, d.payment_due_date, d.payment_reference, d.paid_at, d.received_at, ' .
                    'COALESCE(SUM(doi.qty_delivered * soi.net_unit_price), 0) AS total_amount',
                    false
                )
                ->join('delivery_order_items doi', 'doi.delivery_order_id = d.id', 'left')
                ->join('sales_order_items soi', 'soi.id = doi.sales_order_item_id', 'left')
                ->where('d.sales_order_id', $soId)
                ->groupBy(
                    'd.id, d.do_number, d.do_type, d.status, d.is_billable, ' .
                    'd.payment_status, d.payment_due_date, d.payment_reference, d.paid_at, d.received_at'
                )
                ->orderBy('d.id', 'ASC')
                ->get()
                ->getResultArray();
        }

        if ($db->tableExists('sales_returns')) {
            $rets = $db->table('sales_returns')
                ->select('id, return_number, status')
                ->where('sales_order_id', $soId)
                ->get()
                ->getResultArray();
        }

        return ['pros' => $pros, 'dos' => $dos, 'rets' => $rets];
    }

    /**
     * @return array<string, mixed>
     */
    public function getFormCatalog(): array
    {
        $db = $this->conn();
        $customers = $db->table('customers')
            ->where('is_active', true)
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();

        $items = $db->table('items')
            ->where('item_type', 'FG')
            ->where('is_active', true)
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();

        $units = $db->table('units')
            ->where('is_active', true)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $conversions = [];
        if ($db->tableExists('item_unit_conversions')) {
            $conversions = $db->table('item_unit_conversions iuc')
                ->select('iuc.*, u.code AS unit_code, u.name AS unit_name')
                ->join('units u', 'u.id = iuc.unit_id', 'inner')
                ->where('iuc.is_active', true)
                ->orderBy('iuc.conversion_factor', 'ASC')
                ->get()
                ->getResultArray();
        }

        $margins = [];
        if ($db->tableExists('item_selling_prices')) {
            $margins = $db->table('item_selling_prices')
                ->where('is_active', true)
                ->get()
                ->getResultArray();
        }

        $schemes = [];
        if ($db->tableExists('discount_schemes')) {
            $schemes = $db->table('discount_schemes')
                ->where('is_active', true)
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();
        }

        $hppMap     = [];
        $pricingSvc = new \App\Modules\D1\Services\SalesOrderPricingService();
        foreach ($items as $it) {
            $itemId = (int) ($it['id'] ?? 0);
            if ($itemId <= 0) {
                continue;
            }
            try {
                $hppMap[(string) $itemId] = (float) $pricingSvc->fetchLatestUnitHppFromD3($itemId);
            } catch (\Throwable) {
                // Jika BOM belum tersedia untuk item ini, biarkan tidak terisi
            }
        }

        return [
            'customers'   => $customers,
            'items'       => $items,
            'units'       => $units,
            'conversions' => $conversions,
            'margins'     => $margins,
            'schemes'     => $schemes,
            'hppMap'      => $hppMap,
        ];
    }
}

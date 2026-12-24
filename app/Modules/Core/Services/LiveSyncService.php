<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Modules\Core\Repositories\LiveSyncRepositoryInterface;
use Modules\Core\Repositories\PgLiveSyncRepository;

/**
 * Layanan sinkronisasi langsung lintas domain (D1–D4):
 * - sidebar_badges: jumlah antrean aksi aktif per role_code
 * - domain_signatures: hash ringan per domain untuk deteksi perubahan data transaksi
 */
class LiveSyncService
{
    private LiveSyncRepositoryInterface $repository;

    public function __construct(?LiveSyncRepositoryInterface $repository = null)
    {
        $this->repository = $repository ?? new PgLiveSyncRepository();
    }

    /**
     * Menghitung angka badge sidebar sesuai role_code pengguna yang login.
     *
     * @return array<string, int>
     */
    public function getSidebarBadges(string $roleCode): array
    {
        $role    = strtolower(trim($roleCode));
        $queries = $this->badgeQueriesForRole($role);
        $badges  = [];

        foreach ($queries as $key => $sqlParts) {
            $total = 0;
            foreach ($sqlParts as $sql) {
                $total += $this->repository->fetchCount($sql);
            }
            $badges[$key] = max(0, $total);
        }

        return $badges;
    }

    /**
     * Menghitung signature ringan (md5) per domain yang relevan dengan role_code.
     *
     * @return array<string, string>
     */
    public function getDomainSignatures(string $roleCode): array
    {
        $role       = strtolower(trim($roleCode));
        $domains    = $this->domainsForRole($role);
        $signatures = [];

        foreach ($domains as $domain) {
            $tableQueries = $this->signatureQueriesForDomain($domain);
            $parts        = [];

            foreach ($tableQueries as $table => $sql) {
                $parts[] = $table . '=' . $this->repository->fetchSignaturePart($sql);
            }

            $signatures[$domain] = md5(implode('|', $parts));
        }

        return $signatures;
    }

    /**
     * Mengembalikan daftar domain relevan untuk role_code.
     *
     * @return list<string>
     */
    public function domainsForRole(string $roleCode): array
    {
        return match (strtolower(trim($roleCode))) {
            'sales', 'manager_sales' => ['D1'],
            'warehouse'           => ['D2'],
            'production', 'ppic_manager' => ['D3', 'D2'],
            'qc_inspector', 'logistics'  => ['D4'],
            'manajemen', 'admin_master'  => ['D1', 'D2', 'D3', 'D4'],
            default                      => [],
        };
    }

    /**
     * Definisi query hitung badge sidebar per role_code.
     *
     * @return array<string, list<string>>
     */
    private function badgeQueriesForRole(string $role): array
    {
        return match ($role) {
            'sales' => [
                'd1.so_revision' => [
                    "SELECT COUNT(*) AS cnt FROM sales_orders WHERE status = 'Draft' AND revision_notes IS NOT NULL AND btrim(revision_notes) <> ''",
                ],
                'd1.return_active' => [
                    "SELECT COUNT(*) AS cnt FROM sales_returns WHERE status IN ('Pending QC', 'Verified Defect', 'Approved', 'Replacement In Progress')",
                ],
            ],

            'manager_sales' => [
                'd1.so_approval' => [
                    "SELECT COUNT(*) AS cnt FROM sales_orders WHERE status IN ('Submitted', 'Pending Approval')",
                ],
                'd1.return_approval' => [
                    "SELECT COUNT(*) AS cnt FROM sales_returns WHERE status = 'Verified Defect'",
                ],
            ],

            'warehouse' => [
                'd2.spbb' => [
                    "SELECT COUNT(*) AS cnt FROM spbb_documents WHERE status = 'Requested'",
                ],
                'd2.ir_receipt' => [
                    'SELECT COUNT(*) AS cnt FROM inspection_reports ir WHERE (ir.qty_accepted > 0 OR ir.qty_rejected > 0) AND NOT EXISTS (SELECT 1 FROM ir_receipts irr WHERE irr.inspection_report_id = ir.id AND irr.hold_resolution_id IS NULL)',
                    'SELECT COUNT(*) AS cnt FROM ir_hold_resolutions ihr WHERE NOT EXISTS (SELECT 1 FROM ir_receipts irr WHERE irr.hold_resolution_id = ihr.id)',
                ],
                'd2.do_dispatch' => [
                    "SELECT COUNT(*) AS cnt FROM delivery_orders WHERE status = 'Siap Kirim'",
                ],
                'd2.return_receipt' => [
                    "SELECT COUNT(*) AS cnt FROM sales_returns sr WHERE sr.status = 'Approved' AND NOT EXISTS (SELECT 1 FROM return_receipts rr WHERE rr.sales_return_id = sr.id)",
                ],
            ],

            'production' => [
                'd3.pro_queue' => [
                    "SELECT COUNT(*) AS cnt FROM sales_orders so WHERE so.so_type = 'REGULER' AND so.status IN ('Approved', 'Partially Delivered') AND EXISTS (SELECT 1 FROM sales_order_items soi WHERE soi.sales_order_id = so.id AND soi.qty_ordered_base > GREATEST(COALESCE(soi.qty_delivered_base, 0), COALESCE((SELECT SUM(psa.qty_allocated) FROM pro_so_allocations psa WHERE psa.sales_order_item_id = soi.id AND psa.sales_return_id IS NULL), 0)))",
                    "SELECT COUNT(*) AS cnt FROM sales_returns sr WHERE sr.status = 'Replacement In Progress' AND NOT EXISTS (SELECT 1 FROM pro_so_allocations psa INNER JOIN production_orders po ON po.id = psa.pro_id WHERE psa.sales_return_id = sr.id AND po.pro_type = 'TAMBAHAN_RETUR')",
                ],
                'd3.wo_action' => [
                    "SELECT COUNT(*) AS cnt FROM work_orders WHERE status IN ('Released', 'In Progress', 'Rework')",
                ],
            ],

            'ppic_manager' => [
                'd3.wo_rework' => [
                    "SELECT COUNT(*) AS cnt FROM work_orders WHERE status = 'Rework'",
                ],
                'd3.spbb_lanjutan' => [
                    "SELECT COUNT(*) AS cnt FROM spbb_documents WHERE spbb_type = 'LANJUTAN' AND status = 'Requested'",
                ],
            ],

            'qc_inspector' => [
                'd4.wo_qc_line' => [
                    "SELECT COUNT(*) AS cnt FROM work_orders WHERE status = 'Completed' AND qc_status = 'PENDING'",
                ],
                'd4.ir_pending' => [
                    "SELECT COUNT(*) AS cnt FROM pro_results WHERE status = 'Pending QC'",
                    'SELECT COUNT(*) AS cnt FROM inspection_reports WHERE qty_hold_remaining > 0',
                ],
                'd4.return_qc' => [
                    "SELECT COUNT(*) AS cnt FROM sales_returns WHERE status = 'Pending QC'",
                    'SELECT COUNT(*) AS cnt FROM return_receipts rr WHERE NOT EXISTS (SELECT 1 FROM return_inspections ri WHERE ri.return_receipt_id = rr.id)',
                ],
            ],

            'logistics' => [
                'd4.do_ready' => [
                    "SELECT COUNT(DISTINCT so.id) AS cnt FROM sales_orders so WHERE so.status IN ('Approved', 'Partially Delivered') AND EXISTS (SELECT 1 FROM stock_balances sb INNER JOIN warehouses w ON w.id = sb.warehouse_id WHERE sb.qty_on_hand > 0 AND ((w.code = 'WH-FG' AND sb.sales_order_id = so.id) OR (w.code = 'WH-DEFECT' AND EXISTS (SELECT 1 FROM batches bt WHERE bt.id = sb.batch_id AND bt.reject_disposition = 'SIAP_JUAL_REJECT'))))",
                    "SELECT COUNT(DISTINCT sr.id) AS cnt FROM sales_returns sr WHERE sr.status = 'Replacement In Progress' AND EXISTS (SELECT 1 FROM stock_balances sb INNER JOIN warehouses w ON w.id = sb.warehouse_id WHERE w.code = 'WH-FG' AND sb.qty_on_hand > 0)",
                ],
                'd4.do_in_transit' => [
                    "SELECT COUNT(*) AS cnt FROM delivery_orders WHERE status = 'Kirim'",
                ],
            ],

            'manajemen' => [
                'd1.so_approval' => [
                    "SELECT COUNT(*) AS cnt FROM sales_orders WHERE status IN ('Submitted', 'Pending Approval')",
                ],
            ],

            default => [],
        };
    }

    /**
     * Query agregat ringan per tabel untuk mendeteksi perubahan data transaksi di domain terkait.
     *
     * @return array<string, string>
     */
    private function signatureQueriesForDomain(string $domain): array
    {
        return match ($domain) {
            'D1' => [
                'sales_orders'  => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM sales_orders",
                'sales_returns' => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM sales_returns",
            ],
            'D2' => [
                'rm_receivings'   => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(created_at)::text, '0') AS max_ts FROM rm_receivings",
                'spbb_documents'  => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM spbb_documents",
                'ir_receipts'     => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(created_at)::text, '0') AS max_ts FROM ir_receipts",
                'return_receipts' => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(created_at)::text, '0') AS max_ts FROM return_receipts",
                'delivery_orders' => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM delivery_orders",
                'stock_balances'  => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM stock_balances",
                'stock_ledger'    => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(created_at)::text, '0') AS max_ts FROM stock_ledger",
            ],
            'D3' => [
                'production_orders' => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM production_orders",
                'work_orders'       => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM work_orders",
                'pro_results'       => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(created_at)::text, '0') AS max_ts FROM pro_results",
                'spbb_documents'    => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM spbb_documents",
                'wo_qc_inspections' => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM wo_qc_inspections",
            ],
            'D4' => [
                'work_orders'         => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM work_orders",
                'pro_results'         => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(created_at)::text, '0') AS max_ts FROM pro_results",
                'wo_qc_inspections'   => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM wo_qc_inspections",
                'inspection_reports'  => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM inspection_reports",
                'ir_hold_resolutions' => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(resolved_at)::text, '0') AS max_ts FROM ir_hold_resolutions",
                'return_receipts'     => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(created_at)::text, '0') AS max_ts FROM return_receipts",
                'return_inspections'  => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(created_at)::text, '0') AS max_ts FROM return_inspections",
                'delivery_orders'     => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM delivery_orders",
                'sales_returns'       => "SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at)::text, '0') AS max_ts FROM sales_returns",
            ],
            default => [],
        };
    }
}

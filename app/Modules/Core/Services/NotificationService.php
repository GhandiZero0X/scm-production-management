<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class NotificationService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @return list<array{title: string, message: string, type: string, url: string}>
     */
    public function getForRole(string $roleCode): array
    {
        $items = [];

        $add = static function (string $title, string $message, string $type, string $url, int $count = 0) use (&$items): void {
            $items[] = [
                'title'   => $title,
                'message' => $message,
                'type'    => $type,
                'url'     => site_url($url),
                'count'   => $count,
            ];
        };

        $countQuery = function (string $sql): int {
            try {
                $row = $this->db->query($sql)->getRowArray();

                return (int) ($row['cnt'] ?? 0);
            } catch (\Throwable) {
                return 0;
            }
        };

        if ($roleCode === 'admin_master') {
            $locked = $countQuery('SELECT COUNT(*) AS cnt FROM users WHERE locked_until IS NOT NULL AND locked_until > NOW()');
            if ($locked > 0) {
                $add('Akun Terkunci', "{$locked} akun pengguna terkunci sementara.", 'danger', 'admin/users?status=locked');
            }
            $pendingPin = $countQuery('SELECT COUNT(*) AS cnt FROM users WHERE mfa_enabled = FALSE AND is_active = TRUE');
            if ($pendingPin > 0) {
                $add('Belum Atur PIN MFA', "{$pendingPin} pengguna baru belum mengatur PIN 6 digit.", 'amber', 'admin/users?status=pending_pin');
            }
            $failedLogs = $countQuery("SELECT COUNT(*) AS cnt FROM master_log_activities WHERE status = 'FAILED' AND (created_at AT TIME ZONE 'Asia/Jakarta')::date = (NOW() AT TIME ZONE 'Asia/Jakarta')::date");
            if ($failedLogs > 0) {
                $add('Aktivitas Gagal / Ditolak', "{$failedLogs} kejadian gagal/ditolak tercatat hari ini.", 'danger', 'admin/logs?status=FAILED');
            }
        } elseif ($roleCode === 'manager_sales') {
            $soWait = $countQuery("SELECT COUNT(*) AS cnt FROM sales_orders WHERE status IN ('Submitted', 'Pending Approval')");
            if ($soWait > 0) {
                $add('Persetujuan Sales Order', "{$soWait} Sales Order menunggu persetujuan Anda.", 'amber', 'sales/orders/approval');
            }
            $retWait = $countQuery("SELECT COUNT(*) AS cnt FROM sales_returns WHERE status = 'Verified Defect'");
            if ($retWait > 0) {
                $add('Persetujuan Retur', "{$retWait} pengajuan retur menunggu persetujuan.", 'amber', 'sales/returns/approval');
            }
        } elseif ($roleCode === 'sales') {
            $soRet = $countQuery("SELECT COUNT(*) AS cnt FROM sales_orders WHERE status = 'Draft' AND revision_notes IS NOT NULL AND btrim(revision_notes) <> ''");
            if ($soRet > 0) {
                $add('SO Dikembalikan', "{$soRet} Sales Order perlu revisi.", 'danger', 'sales/orders');
            }
            $retVer = $countQuery("SELECT COUNT(*) AS cnt FROM sales_returns WHERE status = 'Verified Defect'");
            if ($retVer > 0) {
                $add('Retur Terverifikasi QC', "{$retVer} retur telah diverifikasi oleh QC.", 'info', 'sales/returns');
            }
        } elseif ($roleCode === 'ppic_manager') {
            $bomBelumDefault = $countQuery("SELECT COUNT(*) AS cnt FROM bom_headers bh INNER JOIN items i ON i.id = bh.item_fg_id WHERE bh.status = 'BELUM_DEFAULT' AND i.is_active = TRUE");
            if ($bomBelumDefault > 0) {
                $add('Master BOM Belum Jadi Default', "{$bomBelumDefault} versi Master BOM belum jadi Default dan belum dapat dipakai PRO.", 'amber', 'production/bom?status=belum_default', $bomBelumDefault);
            }
            $spbbLanj = $countQuery("SELECT COUNT(*) AS cnt FROM spbb_documents WHERE spbb_type = 'LANJUTAN' AND status = 'Requested'");
            if ($spbbLanj > 0) {
                $add('Permintaan SPBB Lanjutan', "{$spbbLanj} permintaan SPBB Lanjutan perlu dipantau.", 'amber', 'production/notifications');
            }
            $rework = $countQuery("SELECT COUNT(*) AS cnt FROM work_orders WHERE status = 'Rework'");
            if ($rework > 0) {
                $add('Work Order Rework', "{$rework} Work Order berstatus Rework.", 'danger', 'production/work-orders');
            }
        } elseif ($roleCode === 'production') {
            $woRework = $countQuery("SELECT COUNT(*) AS cnt FROM work_orders WHERE status = 'Rework'");
            if ($woRework > 0) {
                $add('WO Rework', "{$woRework} Work Order memerlukan perbaikan ulang.", 'danger', 'production/work-orders');
            }
            $woDraft = $countQuery("SELECT COUNT(*) AS cnt FROM work_orders WHERE status IN ('Draft', 'Released')");
            if ($woDraft > 0) {
                $add('Antrean Work Order', "{$woDraft} Work Order siap diproses.", 'info', 'production/work-orders');
            }
        } elseif ($roleCode === 'warehouse') {
            $wh = $this->getWarehouseCounts();
            if ($wh['pending_spbb'] > 0) {
                $add('Antrean SPBB (FEFO)', "{$wh['pending_spbb']} dokumen SPBB menunggu pengeluaran gudang.", 'amber', 'warehouse/spbb');
            }
            if ($wh['pending_ir_rcv'] > 0) {
                $add('Antrean IR Receipt', "{$wh['pending_ir_rcv']} hasil QC menunggu penerimaan gudang.", 'info', 'warehouse/receipts?tab=ir_queue');
            }
            if ($wh['ready_dispatch'] > 0) {
                $add('Barang Keluar DO', "{$wh['ready_dispatch']} Delivery Order siap dikeluarkan.", 'info', 'warehouse/do-dispatch');
            }
            if ($wh['pending_rr'] > 0) {
                $add('Antrean Return Receipt', "{$wh['pending_rr']} retur disetujui menunggu penerimaan fisik.", 'amber', 'warehouse/receipts?tab=return_queue');
            }
            if ($wh['near_expiry'] > 0) {
                $add('Batch Near-Expiry', "{$wh['near_expiry']} batch WH-RM mendekati tanggal kedaluwarsa.", 'danger', 'warehouse/batch-balances');
            }
        } elseif ($roleCode === 'qc_inspector') {
            $qcLine = $countQuery("SELECT COUNT(*) AS cnt FROM work_orders WHERE status = 'Completed' AND qc_status = 'PENDING'");
            if ($qcLine > 0) {
                $add('Inspeksi QC Lini WO', "{$qcLine} Work Order menunggu inspeksi QC.", 'amber', 'qc/line-inspections', $qcLine);
            }
            $proQc = $countQuery("SELECT COUNT(*) AS cnt FROM pro_results WHERE status = 'Pending QC'");
            if ($proQc > 0) {
                $add('Inspection Report (IR)', "{$proQc} PRO Result menunggu pembuatan IR akhir.", 'info', 'qc/inspection-reports', $proQc);
            }
            $retQc = $countQuery("SELECT COUNT(*) AS cnt FROM sales_returns WHERE status = 'Pending QC'");
            if ($retQc > 0) {
                $add('Verifikasi Retur', "{$retQc} retur menunggu verifikasi QC.", 'amber', 'qc/return-inspections', $retQc);
            }
        } elseif ($roleCode === 'logistics') {
            $soOpen = $countQuery(
                "SELECT COUNT(DISTINCT so.id) AS cnt
                 FROM sales_orders so
                 WHERE so.status IN ('Approved', 'Partially Delivered')
                   AND EXISTS (
                       SELECT 1 FROM stock_balances sb
                       INNER JOIN warehouses w ON w.id = sb.warehouse_id
                       WHERE sb.qty_on_hand > 0
                         AND (
                             (COALESCE(UPPER(so.so_type), 'REGULER') <> 'REJECT' AND w.code = 'WH-FG' AND sb.sales_order_id = so.id)
                             OR (UPPER(so.so_type) = 'REJECT' AND w.code = 'WH-DEFECT' AND EXISTS (
                                 SELECT 1 FROM sales_order_items soi
                                 WHERE soi.sales_order_id = so.id AND soi.item_id = sb.item_id
                             ) AND EXISTS (
                                 SELECT 1 FROM batches bt
                                 WHERE bt.id = sb.batch_id AND bt.reject_disposition = 'SIAP_JUAL_REJECT'
                             ))
                         )
                   )"
            );
            if ($soOpen > 0) {
                $add('Sales Order Siap DO', "{$soOpen} Sales Order memiliki stok siap kirim untuk pembuatan Surat Jalan (DO).", 'amber', 'delivery-orders', $soOpen);
            }
            $doActive = $countQuery("SELECT COUNT(*) AS cnt FROM delivery_orders WHERE status IN ('Siap Kirim', 'Kirim')");
            if ($doActive > 0) {
                $add('Pengiriman DO', "{$doActive} Delivery Order dalam proses kirim / siap kirim.", 'info', 'delivery-orders?tab=history', $doActive);
            }
        } elseif ($roleCode === 'manajemen') {
            $failedLogs = $countQuery("SELECT COUNT(*) AS cnt FROM master_log_activities WHERE status = 'FAILED' AND (created_at AT TIME ZONE 'Asia/Jakarta')::date = (NOW() AT TIME ZONE 'Asia/Jakarta')::date");
            if ($failedLogs > 0) {
                $add('Log Gagal / Ditolak', "{$failedLogs} kejadian gagal/ditolak tercatat hari ini.", 'danger', 'audit/logs?status=FAILED');
            }
            $soWait = $countQuery("SELECT COUNT(*) AS cnt FROM sales_orders WHERE status IN ('Submitted', 'Pending Approval')");
            if ($soWait > 0) {
                $add('SO Menunggu Persetujuan', "{$soWait} Sales Order menunggu persetujuan Manager Sales.", 'amber', 'reports/so-status');
            }
        }

        return $items;
    }

    /**
     * Live sidebar badge counts by role.
     *
     * @return array<string, int>
     */
    public function getBadgesForRole(string $roleCode): array
    {
        if ($roleCode === 'warehouse') {
            return $this->getWarehouseCounts();
        }

        return [];
    }

    /**
     * @return array<string, int>
     */
    private function getWarehouseCounts(): array
    {
        $countQuery = function (string $sql): int {
            try {
                $row = $this->db->query($sql)->getRowArray();

                return (int) ($row['cnt'] ?? 0);
            } catch (\Throwable) {
                return 0;
            }
        };

        $pendingSpbb = $countQuery("SELECT COUNT(*) AS cnt FROM spbb_documents WHERE status = 'Requested'");
        $pendingIr   = $countQuery(
            <<<'SQL'
            SELECT
                (
                    SELECT COUNT(*)
                    FROM inspection_reports ir
                    WHERE (ir.qty_accepted > 0 OR ir.qty_rejected > 0)
                      AND NOT EXISTS (
                          SELECT 1
                          FROM ir_receipts irr
                          WHERE irr.inspection_report_id = ir.id
                            AND irr.hold_resolution_id IS NULL
                      )
                ) + (
                    SELECT COUNT(*)
                    FROM ir_hold_resolutions ihr
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM ir_receipts irr
                        WHERE irr.hold_resolution_id = ihr.id
                    )
                ) AS cnt
            SQL
        );
        $readyDispatch = $countQuery("SELECT COUNT(*) AS cnt FROM delivery_orders WHERE status = 'Siap Kirim'");
        $pendingRr     = $countQuery(
            <<<'SQL'
            SELECT COUNT(*) AS cnt
            FROM sales_returns sr
            WHERE sr.status = 'Approved'
              AND NOT EXISTS (
                  SELECT 1
                  FROM return_receipts rr
                  WHERE rr.sales_return_id = sr.id
              )
            SQL
        );
        $nearExpiry = $countQuery(
            <<<'SQL'
            SELECT COUNT(DISTINCT sb.batch_id) AS cnt
            FROM stock_balances sb
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN batches b ON b.id = sb.batch_id
            INNER JOIN items i ON i.id = sb.item_id
            WHERE w.code = 'WH-RM'
              AND sb.qty_on_hand > 0
              AND i.item_type NOT IN ('FG', 'JASA')
              AND b.expired_date > (NOW() AT TIME ZONE 'Asia/Jakarta')::date
              AND b.expired_date <= ((NOW() AT TIME ZONE 'Asia/Jakarta')::date + INTERVAL '14 days')::date
            SQL
        );

        return [
            'pending_spbb'   => $pendingSpbb,
            'pending_ir_rcv' => $pendingIr,
            'ready_dispatch' => $readyDispatch,
            'pending_rr'     => $pendingRr,
            'near_expiry'    => $nearExpiry,
        ];
    }
}

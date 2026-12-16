<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Api\V1;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Modules\Core\Traits\ApiResponseTrait;

class NotificationApiController extends BaseController
{
    use ApiResponseTrait;

    public function index(): ResponseInterface
    {
        $roleCode = (string) session()->get('role_code');
        $db       = Database::connect();
        $items    = [];

        $add = static function (string $title, string $message, string $type, string $url) use (&$items): void {
            $items[] = [
                'title'   => $title,
                'message' => $message,
                'type'    => $type,
                'url'     => site_url($url),
            ];
        };

        $countQuery = static function (string $sql) use ($db): int {
            try {
                $row = $db->query($sql)->getRowArray();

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
                $add('Belum Set PIN MFA', "{$pendingPin} pengguna baru belum mengatur PIN 6 digit.", 'amber', 'admin/users?status=pending_pin');
            }
            $failedLogs = $countQuery("SELECT COUNT(*) AS cnt FROM master_log_activities WHERE status = 'FAILED' AND (created_at AT TIME ZONE 'Asia/Jakarta')::date = (NOW() AT TIME ZONE 'Asia/Jakarta')::date");
            if ($failedLogs > 0) {
                $add('Aktivitas Gagal / Ditolak', "{$failedLogs} kejadian gagal/ditolak tercatat hari ini.", 'danger', 'admin/logs?status=FAILED');
            }
        } elseif ($roleCode === 'manager_so') {
            $soWait = $countQuery("SELECT COUNT(*) AS cnt FROM sales_orders WHERE status = 'Submitted'");
            if ($soWait > 0) {
                $add('Approval Sales Order', "{$soWait} Sales Order menunggu persetujuan Anda.", 'amber', 'sales/orders/approval');
            }
            $retWait = $countQuery("SELECT COUNT(*) AS cnt FROM sales_returns WHERE status = 'Pending Approval'");
            if ($retWait > 0) {
                $add('Approval Retur', "{$retWait} pengajuan retur menunggu persetujuan.", 'amber', 'sales/returns/approval');
            }
        } elseif ($roleCode === 'sales') {
            $soRet = $countQuery("SELECT COUNT(*) AS cnt FROM sales_orders WHERE status = 'Returned'");
            if ($soRet > 0) {
                $add('SO Dikembalikan', "{$soRet} Sales Order perlu revisi.", 'danger', 'sales/orders');
            }
            $retVer = $countQuery("SELECT COUNT(*) AS cnt FROM sales_returns WHERE status = 'Verified Defect'");
            if ($retVer > 0) {
                $add('Retur Terverifikasi QC', "{$retVer} retur telah diverifikasi oleh QC.", 'info', 'sales/returns');
            }
        } elseif ($roleCode === 'ppic_manager') {
            $spbbLanj = $countQuery("SELECT COUNT(*) AS cnt FROM spbb_documents WHERE spbb_type = 'LANJUTAN' AND status = 'Requested'");
            if ($spbbLanj > 0) {
                $add('Request SPBB Lanjutan', "{$spbbLanj} permintaan SPBB Lanjutan perlu dipantau.", 'amber', 'production/notifications');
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
            $spbbReq = $countQuery("SELECT COUNT(*) AS cnt FROM spbb_documents WHERE status = 'Requested'");
            if ($spbbReq > 0) {
                $add('Antrean SPBB (FEFO)', "{$spbbReq} dokumen SPBB menunggu pengeluaran gudang.", 'amber', 'warehouse/spbb');
            }
            $doReady = $countQuery("SELECT COUNT(*) AS cnt FROM delivery_orders WHERE status = 'Siap Kirim'");
            if ($doReady > 0) {
                $add('Barang Keluar DO', "{$doReady} Delivery Order siap dikeluarkan.", 'info', 'warehouse/do-dispatch');
            }
            $nearExp = $countQuery("SELECT COUNT(*) AS cnt FROM batches WHERE expired_date IS NOT NULL AND expired_date <= CURRENT_DATE + INTERVAL '14 days'");
            if ($nearExp > 0) {
                $add('Batch Mendekati Expired', "{$nearExp} batch mendekati tanggal kedaluwarsa.", 'danger', 'warehouse/stock-card');
            }
        } elseif ($roleCode === 'qc_inspector') {
            $qcLine = $countQuery("SELECT COUNT(*) AS cnt FROM work_orders WHERE status = 'Completed' AND qc_status = 'PENDING'");
            if ($qcLine > 0) {
                $add('Inspeksi QC Lini WO', "{$qcLine} Work Order menunggu inspeksi QC.", 'amber', 'qc/line-inspections');
            }
            $proQc = $countQuery("SELECT COUNT(*) AS cnt FROM pro_results WHERE status = 'Pending QC'");
            if ($proQc > 0) {
                $add('Inspection Report (IR)', "{$proQc} PRO Result menunggu pembuatan IR akhir.", 'info', 'qc/inspection-reports');
            }
            $retQc = $countQuery("SELECT COUNT(*) AS cnt FROM sales_returns WHERE status = 'Pending QC'");
            if ($retQc > 0) {
                $add('Verifikasi Retur', "{$retQc} retur menunggu verifikasi QC.", 'amber', 'qc/return-inspections');
            }
        } elseif ($roleCode === 'logistics') {
            $doActive = $countQuery("SELECT COUNT(*) AS cnt FROM delivery_orders WHERE status IN ('Siap Kirim', 'Kirim')");
            if ($doActive > 0) {
                $add('Pengiriman DO', "{$doActive} Delivery Order dalam proses kirim / siap kirim.", 'info', 'logistics/delivery-orders');
            }
        } elseif ($roleCode === 'manajemen') {
            $failedLogs = $countQuery("SELECT COUNT(*) AS cnt FROM master_log_activities WHERE status = 'FAILED' AND (created_at AT TIME ZONE 'Asia/Jakarta')::date = (NOW() AT TIME ZONE 'Asia/Jakarta')::date");
            if ($failedLogs > 0) {
                $add('Log Gagal / Ditolak', "{$failedLogs} kejadian gagal/ditolak tercatat hari ini.", 'danger', 'audit/logs?status=FAILED');
            }
            $soWait = $countQuery("SELECT COUNT(*) AS cnt FROM sales_orders WHERE status = 'Submitted'");
            if ($soWait > 0) {
                $add('SO Menunggu Approval', "{$soWait} Sales Order menunggu persetujuan Manager SO.", 'amber', 'reports/so-status');
            }
        }

        return $this->jsonSuccess([
            'count' => count($items),
            'items' => $items,
        ], 'Notifikasi berhasil dimuat.', 200, 'SYS');
    }
}

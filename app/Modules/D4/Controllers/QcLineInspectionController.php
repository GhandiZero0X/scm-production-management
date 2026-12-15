<?php

declare(strict_types=1);

namespace App\Modules\D4\Controllers;

use App\Controllers\BaseController;
use App\Models\D4\QcParameterModel;
use App\Models\D4\WorkOrderModel;
use App\Models\D4\WoQcInspectionModel;
use App\Modules\D4\Exceptions\QcValidationException;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

class QcLineInspectionController extends BaseController
{
    private QcParameterModel $qcParameterModel;
    private WorkOrderModel $workOrderModel;
    private WoQcInspectionModel $inspectionModel;

    public function __construct()
    {
        $this->qcParameterModel = new QcParameterModel();
        $this->workOrderModel   = new WorkOrderModel();
        $this->inspectionModel  = new WoQcInspectionModel();
    }

    /**
     * Halaman utama Inspeksi QC Lini Work Order (D4).
     */
    public function index(): string
    {
        $actor             = $this->resolveActor();
        $stageParams       = $this->qcParameterModel->getActiveGroupedByLineStage();
        $workOrders        = $this->workOrderModel->getLineWorkOrdersForSelection();
        $recheckQueue      = $this->workOrderModel->getRecheckQueue();
        $historyList       = $this->inspectionModel->getHistoryList();
        $nextQciNumber     = $this->inspectionModel->previewNextQciNumber();
        $pendingBadgeCount = $this->workOrderModel->countPendingLineQc();
        $nowWib            = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));

        $activeTab = (string) ($this->request->getGet('tab') ?? 'list-wo');
        if (! in_array($activeTab, ['list-wo', 'recheck-qci', 'history-qci'], true)) {
            $activeTab = 'list-wo';
        }

        return view('qc/line_inspections/index', [
            'title'             => 'Inspeksi QC Lini Work Order — Snack Kentang ERP',
            'domainCode'        => 'D4',
            'activeMenu'        => 'd4_qc_line',
            'roleCode'          => $actor['role_code'],
            'userName'          => $actor['full_name'],
            'canInspect'        => $this->canPerformInspection($actor['role_code']),
            'notifCount'        => count($recheckQueue),
            'badges'            => [
                'pending_qc_line' => $pendingBadgeCount,
            ],
            'breadcrumbs'       => [
                ['label' => 'D4 · Quality & Logistics', 'url' => null],
                ['label' => 'Inspeksi QC Lini Work Order', 'url' => null],
            ],
            'activeTab'         => $activeTab,
            'workOrders'        => $workOrders,
            'recheckQueue'      => $recheckQueue,
            'historyList'       => $historyList,
            'pendingBadgeCount' => $pendingBadgeCount,
        ]);
    }

    /**
     * Halaman Form Input Inspeksi QC untuk Work Order tertentu yang dipilih dari List.
     */
    public function inspect(int $workOrderId): string|ResponseInterface
    {
        $actor      = $this->resolveActor();
        $selectedWo = $this->workOrderModel->findLineWorkOrderWithPro($workOrderId);

        if ($selectedWo === null) {
            return redirect()->to(site_url('qc/line-inspections'))
                ->with('error', 'Work Order lini (L1/L2/L3) tidak ditemukan.');
        }

        if ($selectedWo['qc_status'] === 'LULUS') {
            return redirect()->to(site_url('qc/line-inspections?tab=history-qci'))
                ->with('error', "Work Order {$selectedWo['wo_number']} sudah berstatus LULUS (Completed) dan tidak dapat diubah lagi.");
        }

        $stageParams       = $this->qcParameterModel->getActiveGroupedByLineStage();
        $recheckQueue      = $this->workOrderModel->getRecheckQueue();
        $nextQciNumber     = $this->inspectionModel->previewNextQciNumber();
        $pendingBadgeCount = $this->workOrderModel->countPendingLineQc();
        $nowWib            = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));

        return view('qc/line_inspections/inspect', [
            'title'             => 'Input Inspeksi ' . $selectedWo['wo_number'] . ' — Snack Kentang ERP',
            'domainCode'        => 'D4',
            'activeMenu'        => 'd4_qc_line',
            'roleCode'          => $actor['role_code'],
            'userName'          => $actor['full_name'],
            'canInspect'        => $this->canPerformInspection($actor['role_code']),
            'notifCount'        => count($recheckQueue),
            'badges'            => [
                'pending_qc_line' => $pendingBadgeCount,
            ],
            'breadcrumbs'       => [
                ['label' => 'D4 · Quality & Logistics', 'url' => null],
                ['label' => 'Inspeksi QC Lini Work Order', 'url' => site_url('qc/line-inspections')],
                ['label' => $selectedWo['wo_number'], 'url' => null],
            ],
            'selectedWo'        => $selectedWo,
            'stageParams'       => $stageParams[$selectedWo['wo_type']] ?? [],
            'nextQciNumber'     => $nextQciNumber,
            'currentTimeFmt'    => $nowWib->format('d/m/Y H:i'),
        ]);
    }

    /**
     * Endpoint JSON untuk menyegarkan daftar WO, antrean inspeksi ulang, dan riwayat QCI.
     */
    public function data(): ResponseInterface
    {
        $filters = [
            'wo_type'       => (string) ($this->request->getGet('wo_type') ?? ''),
            'result_status' => (string) ($this->request->getGet('result_status') ?? ''),
            'search'        => (string) ($this->request->getGet('search') ?? ''),
        ];

        $workOrders        = $this->workOrderModel->getLineWorkOrdersForSelection();
        $recheckQueue      = $this->workOrderModel->getRecheckQueue();
        $historyList       = $this->inspectionModel->getHistoryList($filters);
        $nextQciNumber     = $this->inspectionModel->previewNextQciNumber();
        $pendingBadgeCount = $this->workOrderModel->countPendingLineQc();

        return $this->response->setJSON([
            'status'              => 'success',
            'work_orders'         => $workOrders,
            'recheck_queue'       => $recheckQueue,
            'history_list'        => $historyList,
            'next_qci_number'     => $nextQciNumber,
            'pending_badge_count' => $pendingBadgeCount,
            'csrf_hash'           => csrf_hash(),
        ]);
    }

    /**
     * Posting hasil inspeksi QC lini Work Order (L1/L2/L3).
     */
    public function store(): ResponseInterface
    {
        $actor = $this->resolveActor();
        if (! $this->canPerformInspection($actor['role_code'])) {
            return $this->response->setStatusCode(403)->setJSON([
                'status'    => 'error',
                'message'   => 'Anda tidak memiliki hak akses untuk memposting Inspeksi QC Lini WO.',
                'csrf_hash' => csrf_hash(),
            ]);
        }

        $payload = $this->request->getJSON(true);
        if (! is_array($payload)) {
            $payload = $this->request->getPost();
        }

        try {
            $created = $this->inspectionModel->createInspectionTransaction(
                $payload,
                $actor,
                [
                    'ip_address' => $this->request->getIPAddress(),
                    'user_agent' => (string) $this->request->getUserAgent(),
                ]
            );

            $workOrders        = $this->workOrderModel->getLineWorkOrdersForSelection();
            $recheckQueue      = $this->workOrderModel->getRecheckQueue();
            $historyList       = $this->inspectionModel->getHistoryList();
            $nextQciNumber     = $this->inspectionModel->previewNextQciNumber();
            $pendingBadgeCount = $this->workOrderModel->countPendingLineQc();

            $statusLabel = $created['result_status'] === 'LULUS' ? 'LULUS' : 'TIDAK LULUS (Rework)';

            return $this->response->setStatusCode(201)->setJSON([
                'status'              => 'success',
                'message'             => "Inspeksi {$created['inspection_number']} berhasil diposting dengan status {$statusLabel}.",
                'data'                => $created,
                'work_orders'         => $workOrders,
                'recheck_queue'       => $recheckQueue,
                'history_list'        => $historyList,
                'next_qci_number'     => $nextQciNumber,
                'pending_badge_count' => $pendingBadgeCount,
                'csrf_hash'           => csrf_hash(),
            ]);
        } catch (QcValidationException $e) {
            return $this->response->setStatusCode(422)->setJSON([
                'status'    => 'error',
                'message'   => $e->getMessage(),
                'errors'    => $e->getErrors(),
                'csrf_hash' => csrf_hash(),
            ]);
        } catch (InvalidArgumentException $e) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'    => 'error',
                'message'   => $e->getMessage(),
                'csrf_hash' => csrf_hash(),
            ]);
        } catch (Throwable $e) {
            log_message('error', '[QcLineInspectionController::store] ' . $e->getMessage());

            return $this->response->setStatusCode(500)->setJSON([
                'status'    => 'error',
                'message'   => 'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.',
                'csrf_hash' => csrf_hash(),
            ]);
        }
    }

    /**
     * Ekspor Riwayat Inspeksi QC Lini WO ke format CSV.
     */
    public function exportCsv(): ResponseInterface
    {
        $filters = [
            'wo_type'       => (string) ($this->request->getGet('wo_type') ?? ''),
            'result_status' => (string) ($this->request->getGet('result_status') ?? ''),
            'search'        => (string) ($this->request->getGet('search') ?? ''),
        ];

        $historyList = $this->inspectionModel->getHistoryList($filters);
        $actor       = $this->resolveActor();
        $this->recordExportLog('CSV', $filters, count($historyList), $actor);

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");

        fputcsv($handle, [
            'Nomor QCI',
            'Nomor WO',
            'Tahap Lini',
            'Nomor PRO',
            'Produk Jadi',
            'Urutan Cek',
            'Status Hasil',
            'Ringkasan Parameter',
            'Catatan Temuan',
            'Inspektur',
            'Waktu Inspeksi',
        ]);

        foreach ($historyList as $row) {
            fputcsv($handle, [
                $row['inspection_number'],
                $row['wo_number'],
                $row['wo_type'] . ' - ' . $row['level_name'],
                $row['pro_number'],
                $row['fg_code'] . ' - ' . $row['fg_name'],
                'Cek ke-' . $row['check_sequence'],
                $row['result_status'],
                $row['param_summary'],
                $row['notes'] !== '' ? $row['notes'] : '-',
                $row['inspector_name'],
                $row['inspected_at_fmt'],
            ]);
        }

        rewind($handle);
        $csvContent = (string) stream_get_contents($handle);
        fclose($handle);

        $filename = 'riwayat_inspeksi_qc_lini_wo_' . date('Ymd_His') . '.csv';

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->setBody($csvContent);
    }

    /**
     * Halaman cetak / simpan PDF ramah-cetak untuk Riwayat Inspeksi QC Lini WO.
     */
    public function exportPdf(): string
    {
        $filters = [
            'wo_type'       => (string) ($this->request->getGet('wo_type') ?? ''),
            'result_status' => (string) ($this->request->getGet('result_status') ?? ''),
            'search'        => (string) ($this->request->getGet('search') ?? ''),
        ];

        $historyList = $this->inspectionModel->getHistoryList($filters);
        $actor       = $this->resolveActor();
        $this->recordExportLog('PDF', $filters, count($historyList), $actor);

        $nowWib = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));

        return view('qc/line_inspections/print', [
            'title'       => 'Laporan Inspeksi QC Lini Work Order — PT Jatim Food Nusantara',
            'historyList' => $historyList,
            'filters'     => $filters,
            'printedBy'   => $actor['full_name'],
            'printedAt'   => $nowWib->format('d/m/Y H:i') . ' WIB',
        ]);
    }

    /**
     * Ambil identitas pengguna aktif dari session, dengan fallback ke QC Inspector (Rina QC, id=7)
     * apabila modul autentikasi/login belum terpasang.
     *
     * @return array{id: int, username: string, full_name: string, role_code: string}
     */
    private function resolveActor(): array
    {
        $sessionUserId = (int) (session('user_id') ?? 0);
        $targetUserId  = $sessionUserId > 0 ? $sessionUserId : 7;

        try {
            $db  = db_connect();
            $row = $db->table('users u')
                ->select('u.id, u.username, u.full_name, r.code AS role_code')
                ->join('roles r', 'r.id = u.role_id')
                ->where('u.id', $targetUserId)
                ->where('u.is_active', true)
                ->get()
                ->getRowArray();

            if ($row) {
                return [
                    'id'        => (int) $row['id'],
                    'username'  => (string) $row['username'],
                    'full_name' => (string) $row['full_name'],
                    'role_code' => (string) $row['role_code'],
                ];
            }
        } catch (Throwable $e) {
            log_message('warning', '[QcLineInspectionController::resolveActor] ' . $e->getMessage());
        }

        return [
            'id'        => 7,
            'username'  => 'qc_jfn',
            'full_name' => (string) (session('full_name') ?? 'Rina QC'),
            'role_code' => (string) (session('role_code') ?? 'qc_inspector'),
        ];
    }

    private function canPerformInspection(string $roleCode): bool
    {
        return in_array($roleCode, ['qc_inspector', 'admin_master'], true);
    }

    /**
     * @param array<string, string>                                                  $filters
     * @param array{id: int, username: string, full_name: string, role_code: string} $actor
     */
    private function recordExportLog(string $format, array $filters, int $rowCount, array $actor): void
    {
        try {
            $nowWib = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
            db_connect()->table('master_log_activities')->insert([
                'event_category'  => 'EXPORT',
                'domain_code'     => 'D4',
                'action'          => 'EXPORT',
                'status'          => 'SUCCESS',
                'entity_type'     => 'wo_qc_inspections',
                'entity_id'       => null,
                'entity_label'    => 'Riwayat Inspeksi QC Lini WO (' . $format . ')',
                'document_number' => null,
                'parent_spbb_id'  => null,
                'old_values'      => null,
                'new_values'      => null,
                'payload'         => json_encode([
                    'format'    => $format,
                    'filters'   => $filters,
                    'row_count' => $rowCount,
                ]),
                'source'          => 'app',
                'user_id'         => $actor['id'],
                'actor_username'  => $actor['username'],
                'role_code'       => $actor['role_code'],
                'ip_address'      => $this->request->getIPAddress(),
                'user_agent'      => substr((string) $this->request->getUserAgent(), 0, 255),
                'created_at'      => $nowWib->format('Y-m-d H:i:sP'),
            ]);
        } catch (Throwable $e) {
            log_message('warning', '[QcLineInspectionController::recordExportLog] ' . $e->getMessage());
        }
    }
}

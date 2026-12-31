<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Modules\D2\Services\WarehouseNotificationService;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Modules\Core\Repositories\PgRoleNotificationRepository;
use Modules\Core\Repositories\RoleNotificationRepositoryInterface;
use Throwable;

/**
 * Layanan notifikasi pop-up real-time terpusat berbasis cursor untuk 8 peran:
 * warehouse, logistics, qc_inspector, sales, manager_sales, manajemen, production, dan ppic_manager.
 */
class RoleNotificationService
{
    private const MAX_EVENTS_PER_POLL = 10;
    private const MAX_RECENT_ITEMS    = 8;

    /** @var list<string> */
    public const SUPPORTED_ROLES = [
        'warehouse',
        'logistics',
        'qc_inspector',
        'sales',
        'manager_sales',
        'manajemen',
        'production',
        'ppic_manager',
    ];

    private RoleNotificationRepositoryInterface $repository;
    private ?WarehouseNotificationService $warehouseService;
    private LiveSyncService $liveSyncService;
    private DateTimeZone $timezone;

    public function __construct(
        ?RoleNotificationRepositoryInterface $repository = null,
        ?WarehouseNotificationService $warehouseService = null,
        ?LiveSyncService $liveSyncService = null
    ) {
        $this->repository       = $repository ?? new PgRoleNotificationRepository();
        $this->warehouseService = $warehouseService;
        $this->liveSyncService  = $liveSyncService ?? new LiveSyncService();
        $this->timezone         = new DateTimeZone('Asia/Jakarta');
    }

    /**
     * @param array<string, mixed> $sinceCursors
     *
     * @return array<string, mixed>
     */
    public function pollForRole(
        string $roleCode,
        int $userId = 0,
        string $mode = 'poll',
        array $sinceCursors = [],
        int $limit = self::MAX_EVENTS_PER_POLL
    ): array {
        $role           = strtolower(trim($roleCode));
        $normalizedMode = strtolower(trim($mode)) === 'init' ? 'init' : 'poll';
        $effectiveLimit = max(1, min(self::MAX_EVENTS_PER_POLL, $limit));
        $serverTime     = (new DateTimeImmutable('now', $this->timezone))->format(DateTimeInterface::ATOM);

        $sidebarBadges    = $this->liveSyncService->getSidebarBadges($role);
        $domainSignatures = $this->liveSyncService->getDomainSignatures($role);

        if ($role === 'warehouse') {
            $svc     = $this->warehouseService ?? new WarehouseNotificationService();
            $payload = $svc->poll($normalizedMode, $sinceCursors, $effectiveLimit);

            $payload['sidebar_badges']    = $sidebarBadges;
            $payload['domain_signatures'] = $domainSignatures;

            return $payload;
        }

        $queues = $this->queueDefinitionsForRole($role);
        if ($queues === []) {
            return [
                'mode'              => $normalizedMode,
                'cursors'           => [],
                'counts'            => ['total' => 0],
                'new_events'        => [],
                'recent_items'      => [],
                'sidebar_badges'    => $sidebarBadges,
                'domain_signatures' => $domainSignatures,
                'server_time'       => $serverTime,
            ];
        }

        $cursors = [];
        foreach (array_keys($queues) as $key) {
            $cursors[$key] = $this->toNonNegativeInt($sinceCursors[$key] ?? 0);
        }

        $counts = ['total' => 0];
        $maxIds = [];

        foreach ($queues as $key => $def) {
            $summary      = $this->repository->fetchSummary($def['count_sql'], $def['max_sql']);
            $counts[$key] = $summary['count'];
            $counts['total'] += $summary['count'];
            $maxIds[$key] = $summary['max_id'];
        }

        $zeroCursors = array_fill_keys(array_keys($queues), 0);
        $recentItems = $this->collectEvents($queues, $zeroCursors, self::MAX_RECENT_ITEMS)['events'];

        if ($normalizedMode === 'init') {
            return [
                'mode'              => 'init',
                'cursors'           => $maxIds,
                'counts'            => $counts,
                'new_events'        => [],
                'recent_items'      => $recentItems,
                'sidebar_badges'    => $sidebarBadges,
                'domain_signatures' => $domainSignatures,
                'server_time'       => $serverTime,
            ];
        }

        $collected   = $this->collectEvents($queues, $cursors, $effectiveLimit);
        $nextCursors = [];
        foreach (array_keys($queues) as $key) {
            $nextCursors[$key] = max(
                $cursors[$key] ?? 0,
                $maxIds[$key] ?? 0,
                $collected['max_seen'][$key] ?? 0
            );
        }

        return [
            'mode'              => 'poll',
            'cursors'           => $nextCursors,
            'counts'            => $counts,
            'new_events'        => $collected['events'],
            'recent_items'      => $recentItems,
            'sidebar_badges'    => $sidebarBadges,
            'domain_signatures' => $domainSignatures,
            'server_time'       => $serverTime,
        ];
    }

    /**
     * @return list<string>
     */
    public function cursorKeysForRole(string $roleCode): array
    {
        $role = strtolower(trim($roleCode));
        if ($role === 'warehouse') {
            return ['spbb_last_id', 'ir_last_id', 'hold_last_id', 'do_last_id', 'ret_last_id'];
        }

        return array_keys($this->queueDefinitionsForRole($role));
    }

    /**
     * Pemetaan event per role_code. Seluruh URL menggunakan rute terverifikasi via php spark routes.
     *
     * @return array<string, array<string, mixed>>
     */
    private function queueDefinitionsForRole(string $role): array
    {
        return match ($role) {
            'logistics' => [
                'do_ready_so' => [
                    'category'    => 'delivery_order',
                    'badge_label' => 'SO Siap Kirim',
                    'variant'     => 'green',
                    'title'       => 'SO Siap Dibuatkan Surat Jalan',
                    'count_sql'   => "SELECT COUNT(DISTINCT so.id) AS cnt FROM sales_orders so WHERE so.status IN ('Approved', 'Partially Delivered') AND EXISTS (SELECT 1 FROM stock_balances sb INNER JOIN warehouses w ON w.id = sb.warehouse_id WHERE sb.qty_on_hand > 0 AND ((COALESCE(UPPER(so.so_type), 'REGULER') <> 'REJECT' AND w.code = 'WH-FG' AND sb.sales_order_id = so.id) OR (UPPER(so.so_type) = 'REJECT' AND w.code = 'WH-DEFECT' AND EXISTS (SELECT 1 FROM sales_order_items soi WHERE soi.sales_order_id = so.id AND soi.item_id = sb.item_id) AND EXISTS (SELECT 1 FROM batches bt WHERE bt.id = sb.batch_id AND bt.reject_disposition = 'SIAP_JUAL_REJECT'))))",
                    'max_sql'     => "SELECT COALESCE(MAX(so.id), 0) AS max_id FROM sales_orders so WHERE so.status IN ('Approved', 'Partially Delivered') AND EXISTS (SELECT 1 FROM stock_balances sb INNER JOIN warehouses w ON w.id = sb.warehouse_id WHERE sb.qty_on_hand > 0 AND ((COALESCE(UPPER(so.so_type), 'REGULER') <> 'REJECT' AND w.code = 'WH-FG' AND sb.sales_order_id = so.id) OR (UPPER(so.so_type) = 'REJECT' AND w.code = 'WH-DEFECT' AND EXISTS (SELECT 1 FROM sales_order_items soi WHERE soi.sales_order_id = so.id AND soi.item_id = sb.item_id) AND EXISTS (SELECT 1 FROM batches bt WHERE bt.id = sb.batch_id AND bt.reject_disposition = 'SIAP_JUAL_REJECT'))))",
                    'rows_sql'    => "SELECT so.id, so.so_number AS doc_number, so.status, COALESCE(so.updated_at, so.created_at) AS event_at FROM sales_orders so WHERE so.status IN ('Approved', 'Partially Delivered') AND so.id > ? AND EXISTS (SELECT 1 FROM stock_balances sb INNER JOIN warehouses w ON w.id = sb.warehouse_id WHERE sb.qty_on_hand > 0 AND ((COALESCE(UPPER(so.so_type), 'REGULER') <> 'REJECT' AND w.code = 'WH-FG' AND sb.sales_order_id = so.id) OR (UPPER(so.so_type) = 'REJECT' AND w.code = 'WH-DEFECT' AND EXISTS (SELECT 1 FROM sales_order_items soi WHERE soi.sales_order_id = so.id AND soi.item_id = sb.item_id) AND EXISTS (SELECT 1 FROM batches bt WHERE bt.id = sb.batch_id AND bt.reject_disposition = 'SIAP_JUAL_REJECT')))) ORDER BY so.id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "SO-{$r['id']}") . ' memiliki stok siap kirim untuk penerbitan Surat Jalan (DO).',
                    'url_fn'      => static fn (array $r): string => 'delivery-orders',
                ],
                'do_ready_replacement' => [
                    'category'    => 'return_replacement',
                    'badge_label' => 'DO Pengganti',
                    'variant'     => 'orange',
                    'title'       => 'Retur Pengganti Siap Dikirim',
                    'count_sql'   => "SELECT COUNT(DISTINCT sr.id) AS cnt FROM sales_returns sr WHERE sr.status = 'Replacement In Progress' AND EXISTS (SELECT 1 FROM stock_balances sb INNER JOIN warehouses w ON w.id = sb.warehouse_id WHERE w.code = 'WH-FG' AND sb.qty_on_hand > 0)",
                    'max_sql'     => "SELECT COALESCE(MAX(sr.id), 0) AS max_id FROM sales_returns sr WHERE sr.status = 'Replacement In Progress' AND EXISTS (SELECT 1 FROM stock_balances sb INNER JOIN warehouses w ON w.id = sb.warehouse_id WHERE w.code = 'WH-FG' AND sb.qty_on_hand > 0)",
                    'rows_sql'    => "SELECT sr.id, sr.return_number AS doc_number, COALESCE(sr.updated_at, sr.created_at) AS event_at FROM sales_returns sr WHERE sr.status = 'Replacement In Progress' AND sr.id > ? AND EXISTS (SELECT 1 FROM stock_balances sb INNER JOIN warehouses w ON w.id = sb.warehouse_id WHERE w.code = 'WH-FG' AND sb.qty_on_hand > 0) ORDER BY sr.id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "RET-{$r['id']}") . ' stok pengganti sudah tersedia di WH-FG untuk dikirim.',
                    'url_fn'      => static fn (array $r): string => 'delivery-orders',
                ],
                'do_dispatched' => [
                    'category'    => 'delivery_confirm',
                    'badge_label' => 'DO Kirim',
                    'variant'     => 'blue',
                    'title'       => 'DO Siap Dikonfirmasi Diterima',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM delivery_orders WHERE status = 'Kirim'",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM delivery_orders WHERE status = 'Kirim'",
                    'rows_sql'    => "SELECT id, do_number AS doc_number, COALESCE(dispatched_at, created_at) AS event_at FROM delivery_orders WHERE status = 'Kirim' AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "DO-{$r['id']}") . ' dalam perjalanan dan siap dikonfirmasi diterima.',
                    'url_fn'      => static fn (array $r): string => 'delivery-orders/confirm',
                ],
            ],

            'qc_inspector' => [
                'wo_qc_line' => [
                    'category'    => 'qc_line',
                    'badge_label' => 'QC Lini WO',
                    'variant'     => 'orange',
                    'title'       => 'Work Order Siap Inspeksi QC',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM work_orders WHERE wo_type IN ('L1','L2','L3') AND status = 'Completed' AND qc_status = 'PENDING'",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM work_orders WHERE wo_type IN ('L1','L2','L3') AND status = 'Completed' AND qc_status = 'PENDING'",
                    'rows_sql'    => "SELECT id, wo_number AS doc_number, COALESCE(updated_at, created_at) AS event_at FROM work_orders WHERE wo_type IN ('L1','L2','L3') AND status = 'Completed' AND qc_status = 'PENDING' AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "WO-{$r['id']}") . ' selesai diproduksi dan menunggu inspeksi QC lini.',
                    'url_fn'      => static fn (array $r): string => 'qc/line-inspections/inspect/' . (int) ($r['id'] ?? 0),
                ],
                'pro_result_pending' => [
                    'category'    => 'pro_result',
                    'badge_label' => 'PRO Result',
                    'variant'     => 'blue',
                    'title'       => 'PRO Result Menunggu IR Akhir',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM pro_results WHERE status = 'Pending QC'",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM pro_results WHERE status = 'Pending QC'",
                    'rows_sql'    => "SELECT pr.id, po.pro_number AS doc_number, pr.created_at AS event_at FROM pro_results pr INNER JOIN production_orders po ON po.id = pr.pro_id WHERE pr.status = 'Pending QC' AND pr.id > ? ORDER BY pr.id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "PRO-{$r['id']}") . ' siap dibuatkan Laporan Inspeksi (IR) akhir.',
                    'url_fn'      => static fn (array $r): string => 'qc/inspection-reports',
                ],
                'return_pending_qc' => [
                    'category'    => 'return_qc',
                    'badge_label' => 'Retur QC',
                    'variant'     => 'red',
                    'title'       => 'Retur Baru Menunggu Verifikasi QC',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM sales_returns WHERE status = 'Pending QC'",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM sales_returns WHERE status = 'Pending QC'",
                    'rows_sql'    => "SELECT id, return_number AS doc_number, created_at AS event_at FROM sales_returns WHERE status = 'Pending QC' AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "RET-{$r['id']}") . ' menunggu verifikasi awal dari QC.',
                    'url_fn'      => static fn (array $r): string => 'qc/return-inspections',
                ],
                'rr_pending_irr' => [
                    'category'    => 'return_irr',
                    'badge_label' => 'Menunggu IRR',
                    'variant'     => 'orange',
                    'title'       => 'Return Receipt Menunggu IRR',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM return_receipts rr WHERE NOT EXISTS (SELECT 1 FROM return_inspections ri WHERE ri.return_receipt_id = rr.id)",
                    'max_sql'     => "SELECT COALESCE(MAX(rr.id), 0) AS max_id FROM return_receipts rr WHERE NOT EXISTS (SELECT 1 FROM return_inspections ri WHERE ri.return_receipt_id = rr.id)",
                    'rows_sql'    => "SELECT rr.id, rr.rr_number AS doc_number, COALESCE(rr.created_at, rr.receipt_date::timestamp) AS event_at FROM return_receipts rr WHERE rr.id > ? AND NOT EXISTS (SELECT 1 FROM return_inspections ri WHERE ri.return_receipt_id = rr.id) ORDER BY rr.id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "RR-{$r['id']}") . ' sudah diterima gudang dan siap dibuatkan IRR.',
                    'url_fn'      => static fn (array $r): string => 'qc/return-inspections',
                ],
            ],

            'sales' => [
                'so_revision' => [
                    'category'    => 'so_revision',
                    'badge_label' => 'SO Revisi',
                    'variant'     => 'red',
                    'title'       => 'Sales Order Perlu Revisi',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM sales_orders WHERE status = 'Draft' AND revision_notes IS NOT NULL AND btrim(revision_notes) <> ''",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM sales_orders WHERE status = 'Draft' AND revision_notes IS NOT NULL AND btrim(revision_notes) <> ''",
                    'rows_sql'    => "SELECT id, so_number AS doc_number, COALESCE(updated_at, created_at) AS event_at FROM sales_orders WHERE status = 'Draft' AND revision_notes IS NOT NULL AND btrim(revision_notes) <> '' AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "SO-{$r['id']}") . ' dikembalikan untuk revisi oleh Manager Sales.',
                    'url_fn'      => static fn (array $r): string => 'sales/orders/' . (int) ($r['id'] ?? 0),
                ],
                'so_approved' => [
                    'category'    => 'so_approved',
                    'badge_label' => 'SO Disetujui',
                    'variant'     => 'green',
                    'title'       => 'Sales Order Disetujui',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM sales_orders WHERE status = 'Approved'",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM sales_orders WHERE status = 'Approved'",
                    'rows_sql'    => "SELECT id, so_number AS doc_number, COALESCE(approved_at, updated_at, created_at) AS event_at FROM sales_orders WHERE status = 'Approved' AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "SO-{$r['id']}") . ' telah disetujui dan siap diproses lanjut.',
                    'url_fn'      => static fn (array $r): string => 'sales/orders/' . (int) ($r['id'] ?? 0),
                ],
                'do_received' => [
                    'category'    => 'do_received',
                    'badge_label' => 'DO Diterima',
                    'variant'     => 'blue',
                    'title'       => 'Surat Jalan Telah Diterima',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM delivery_orders WHERE status = 'Diterima'",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM delivery_orders WHERE status = 'Diterima'",
                    'rows_sql'    => "SELECT id, do_number AS doc_number, COALESCE(received_at, created_at) AS event_at FROM delivery_orders WHERE status = 'Diterima' AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "DO-{$r['id']}") . ' telah dikonfirmasi diterima pelanggan.',
                    'url_fn'      => static fn (array $r): string => 'sales/orders',
                ],
                'return_updated' => [
                    'category'    => 'return_updated',
                    'badge_label' => 'Pembaruan Retur',
                    'variant'     => 'amber',
                    'title'       => 'Status Retur Diperbarui',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM sales_returns WHERE status IN ('Cancelled', 'Approved', 'Completed')",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM sales_returns WHERE status IN ('Cancelled', 'Approved', 'Completed')",
                    'rows_sql'    => "SELECT id, return_number AS doc_number, status, COALESCE(updated_at, created_at) AS event_at FROM sales_returns WHERE status IN ('Cancelled', 'Approved', 'Completed') AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "RET-{$r['id']}") . ' kini berstatus ' . ($r['status'] ?? '-') . '.',
                    'url_fn'      => static fn (array $r): string => 'sales/returns/' . (int) ($r['id'] ?? 0),
                ],
            ],

            'manager_sales' => [
                'so_pending_approval' => [
                    'category'    => 'so_approval',
                    'badge_label' => 'Persetujuan SO',
                    'variant'     => 'amber',
                    'title'       => 'Sales Order Menunggu Persetujuan',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM sales_orders WHERE status IN ('Submitted', 'Pending Approval')",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM sales_orders WHERE status IN ('Submitted', 'Pending Approval')",
                    'rows_sql'    => "SELECT id, so_number AS doc_number, COALESCE(hpp_zone, 'AMAN') AS hpp_zone, COALESCE(updated_at, created_at) AS event_at FROM sales_orders WHERE status IN ('Submitted', 'Pending Approval') AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static function (array $r): string {
                        $zone = strtoupper((string) ($r['hpp_zone'] ?? 'AMAN'));
                        $note = in_array($zone, ['PERINGATAN', 'BAHAYA'], true) ? " (Zona HPP: {$zone})" : '';

                        return ($r['doc_number'] ?? "SO-{$r['id']}") . $note . ' menunggu persetujuan Manager Sales.';
                    },
                    'variant_fn'  => static function (array $r): string {
                        $zone = strtoupper((string) ($r['hpp_zone'] ?? 'AMAN'));

                        return $zone === 'BAHAYA' ? 'red' : ($zone === 'PERINGATAN' ? 'orange' : 'amber');
                    },
                    'url_fn'      => static fn (array $r): string => 'sales/orders/' . (int) ($r['id'] ?? 0),
                ],
                'return_verified_defect' => [
                    'category'    => 'return_approval',
                    'badge_label' => 'Persetujuan Retur',
                    'variant'     => 'orange',
                    'title'       => 'Retur Menunggu Persetujuan',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM sales_returns WHERE status = 'Verified Defect'",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM sales_returns WHERE status = 'Verified Defect'",
                    'rows_sql'    => "SELECT id, return_number AS doc_number, COALESCE(updated_at, created_at) AS event_at FROM sales_returns WHERE status = 'Verified Defect' AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "RET-{$r['id']}") . ' telah terverifikasi cacat dan menunggu keputusan Anda.',
                    'url_fn'      => static fn (array $r): string => 'sales/returns/' . (int) ($r['id'] ?? 0),
                ],
            ],

            'manajemen' => [
                'so_executive' => [
                    'category'    => 'so_executive',
                    'badge_label' => 'SO Eksekutif',
                    'variant'     => 'green',
                    'title'       => 'Pembaruan Sales Order',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM sales_orders WHERE status IN ('Approved', 'Fully Delivered')",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM sales_orders WHERE status IN ('Approved', 'Fully Delivered')",
                    'rows_sql'    => "SELECT id, so_number AS doc_number, status, COALESCE(updated_at, created_at) AS event_at FROM sales_orders WHERE status IN ('Approved', 'Fully Delivered') AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "SO-{$r['id']}") . ' berstatus ' . ($r['status'] ?? '-') . '.',
                    'url_fn'      => static fn (array $r): string => 'reports/so-status',
                ],
                'pro_result_done' => [
                    'category'    => 'pro_done',
                    'badge_label' => 'Hasil Produksi',
                    'variant'     => 'blue',
                    'title'       => 'Hasil Produksi (PRO) Selesai',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM pro_results WHERE status IN ('Approved', 'Completed', 'Posted')",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM pro_results WHERE status IN ('Approved', 'Completed', 'Posted')",
                    'rows_sql'    => "SELECT pr.id, po.pro_number AS doc_number, pr.status, pr.created_at AS event_at FROM pro_results pr INNER JOIN production_orders po ON po.id = pr.pro_id WHERE pr.status IN ('Approved', 'Completed', 'Posted') AND pr.id > ? ORDER BY pr.id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "PRO-{$r['id']}") . ' telah selesai dan tercatat di laporan HPP.',
                    'url_fn'      => static fn (array $r): string => 'reports/production-hpp',
                ],
                'return_alert' => [
                    'category'    => 'return_alert',
                    'badge_label' => 'Peringatan Retur',
                    'variant'     => 'amber',
                    'title'       => 'Pemantauan Retur Pelanggan',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM sales_returns WHERE status IN ('Verified Defect', 'Approved')",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM sales_returns WHERE status IN ('Verified Defect', 'Approved')",
                    'rows_sql'    => "SELECT id, return_number AS doc_number, status, COALESCE(updated_at, created_at) AS event_at FROM sales_returns WHERE status IN ('Verified Defect', 'Approved') AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "RET-{$r['id']}") . ' berstatus ' . ($r['status'] ?? '-') . '.',
                    'url_fn'      => static fn (array $r): string => 'reports/so-status',
                ],
                'security_alert' => [
                    'category'    => 'security_alert',
                    'badge_label' => 'Keamanan',
                    'variant'     => 'red',
                    'title'       => 'Aktivitas Keamanan Gagal',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM master_log_activities WHERE event_category = 'SECURITY' AND status = 'FAILED' AND (created_at AT TIME ZONE 'Asia/Jakarta')::date = (NOW() AT TIME ZONE 'Asia/Jakarta')::date",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM master_log_activities WHERE event_category = 'SECURITY' AND status = 'FAILED'",
                    'rows_sql'    => "SELECT id, COALESCE(document_number, entity_label, action) AS doc_number, action, created_at AS event_at FROM master_log_activities WHERE event_category = 'SECURITY' AND status = 'FAILED' AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => 'Peristiwa ' . ($r['action'] ?? 'SECURITY') . ' gagal tercatat di log audit.',
                    'url_fn'      => static fn (array $r): string => 'audit/logs',
                ],
            ],

            'production' => [
                'so_open_pro' => [
                    'category'    => 'so_open_pro',
                    'badge_label' => 'SO Terbuka',
                    'variant'     => 'blue',
                    'title'       => 'SO Reguler Siap Dibuatkan PRO',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM sales_orders so WHERE so.so_type = 'REGULER' AND so.status IN ('Approved', 'Partially Delivered') AND EXISTS (SELECT 1 FROM sales_order_items soi WHERE soi.sales_order_id = so.id AND soi.qty_ordered_base > GREATEST(COALESCE(soi.qty_delivered_base, 0), COALESCE((SELECT SUM(psa.qty_allocated) FROM pro_so_allocations psa WHERE psa.sales_order_item_id = soi.id AND psa.sales_return_id IS NULL), 0)))",
                    'max_sql'     => "SELECT COALESCE(MAX(so.id), 0) AS max_id FROM sales_orders so WHERE so.so_type = 'REGULER' AND so.status IN ('Approved', 'Partially Delivered') AND EXISTS (SELECT 1 FROM sales_order_items soi WHERE soi.sales_order_id = so.id AND soi.qty_ordered_base > GREATEST(COALESCE(soi.qty_delivered_base, 0), COALESCE((SELECT SUM(psa.qty_allocated) FROM pro_so_allocations psa WHERE psa.sales_order_item_id = soi.id AND psa.sales_return_id IS NULL), 0)))",
                    'rows_sql'    => "SELECT so.id, so.so_number AS doc_number, COALESCE(so.approved_at, so.created_at) AS event_at FROM sales_orders so WHERE so.so_type = 'REGULER' AND so.status = 'Approved' AND so.id > ? AND EXISTS (SELECT 1 FROM sales_order_items soi WHERE soi.sales_order_id = so.id AND soi.qty_ordered_base > GREATEST(COALESCE(soi.qty_delivered_base, 0), COALESCE((SELECT SUM(psa.qty_allocated) FROM pro_so_allocations psa WHERE psa.sales_order_item_id = soi.id AND psa.sales_return_id IS NULL), 0))) ORDER BY so.id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "SO-{$r['id']}") . ' belum penuh teralokasi dan siap dibuatkan PRO.',
                    'url_fn'      => static fn (array $r): string => 'production/orders/create',
                ],
                'return_need_pro' => [
                    'category'    => 'return_need_pro',
                    'badge_label' => 'PRO Retur',
                    'variant'     => 'orange',
                    'title'       => 'Retur Perlu PRO Tambahan',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM sales_returns sr WHERE sr.status = 'Replacement In Progress' AND NOT EXISTS (SELECT 1 FROM pro_so_allocations psa INNER JOIN production_orders po ON po.id = psa.pro_id WHERE psa.sales_return_id = sr.id AND po.pro_type = 'TAMBAHAN_RETUR')",
                    'max_sql'     => "SELECT COALESCE(MAX(sr.id), 0) AS max_id FROM sales_returns sr WHERE sr.status = 'Replacement In Progress' AND NOT EXISTS (SELECT 1 FROM pro_so_allocations psa INNER JOIN production_orders po ON po.id = psa.pro_id WHERE psa.sales_return_id = sr.id AND po.pro_type = 'TAMBAHAN_RETUR')",
                    'rows_sql'    => "SELECT sr.id, sr.return_number AS doc_number, COALESCE(sr.updated_at, sr.created_at) AS event_at FROM sales_returns sr WHERE sr.status = 'Replacement In Progress' AND sr.id > ? AND NOT EXISTS (SELECT 1 FROM pro_so_allocations psa INNER JOIN production_orders po ON po.id = psa.pro_id WHERE psa.sales_return_id = sr.id AND po.pro_type = 'TAMBAHAN_RETUR') ORDER BY sr.id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "RET-{$r['id']}") . ' memerlukan pembuatan PRO Tambahan Retur.',
                    'url_fn'      => static fn (array $r): string => 'production/orders/create?sales_return_id=' . (int) ($r['id'] ?? 0),
                ],
                'spbb_posted' => [
                    'category'    => 'spbb_posted',
                    'badge_label' => 'SPBB Diposting',
                    'variant'     => 'green',
                    'title'       => 'Bahan SPBB Sudah Disiapkan Gudang',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM spbb_documents WHERE status = 'Posted'",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM spbb_documents WHERE status = 'Posted'",
                    'rows_sql'    => "SELECT id, spbb_number AS doc_number, spbb_type, COALESCE(posted_at, created_at) AS event_at FROM spbb_documents WHERE status = 'Posted' AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "SPBB-{$r['id']}") . ' (' . ($r['spbb_type'] ?? 'AWAL') . ') telah diposting Gudang. Bahan siap dipakai.',
                    'url_fn'      => static fn (array $r): string => 'production/work-orders',
                ],
                'wo_qc_result' => [
                    'category'    => 'wo_qc_result',
                    'badge_label' => 'Hasil QC WO',
                    'variant'     => 'amber',
                    'title'       => 'Hasil Inspeksi QC Lini WO',
                    'count_sql'   => 'SELECT COUNT(*) AS cnt FROM wo_qc_inspections',
                    'max_sql'     => 'SELECT COALESCE(MAX(id), 0) AS max_id FROM wo_qc_inspections',
                    'rows_sql'    => 'SELECT id, work_order_id, inspection_number AS doc_number, result_status, inspected_at AS event_at FROM wo_qc_inspections WHERE id > ? ORDER BY id DESC LIMIT ?',
                    'summary_fn'  => static function (array $r): string {
                        $status = strtoupper((string) ($r['result_status'] ?? 'LULUS'));
                        $suffix = $status === 'LULUS' ? 'LULUS — tahap berikutnya terbuka.' : 'TIDAK LULUS — memicu Rework.';

                        return ($r['doc_number'] ?? "QCI-{$r['id']}") . ': ' . $suffix;
                    },
                    'variant_fn'  => static fn (array $r): string => strtoupper((string) ($r['result_status'] ?? '')) === 'LULUS' ? 'green' : 'red',
                    'url_fn'      => static fn (array $r): string => 'production/work-orders/' . (int) ($r['work_order_id'] ?? 0),
                ],
                'pro_result_qc' => [
                    'category'    => 'pro_result_qc',
                    'badge_label' => 'QC Hasil PRO',
                    'variant'     => 'green',
                    'title'       => 'Hasil PRO Selesai Diinspeksi QC',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM inspection_reports WHERE status = 'Posted'",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM inspection_reports WHERE status = 'Posted'",
                    'rows_sql'    => "SELECT ir.id, ir.pro_result_id, ir.ir_number AS doc_number, po.pro_number, ir.qty_accepted, ir.qty_hold, ir.qty_rejected, COALESCE(ir.inspected_at, ir.created_at) AS event_at FROM inspection_reports ir INNER JOIN pro_results pr ON pr.id = ir.pro_result_id INNER JOIN production_orders po ON po.id = pr.pro_id WHERE ir.status = 'Posted' AND ir.id > ? ORDER BY ir.id DESC LIMIT ?",
                    'summary_fn'  => static function (array $r): string {
                        $acc  = (int) round((float) ($r['qty_accepted'] ?? 0));
                        $hold = (int) round((float) ($r['qty_hold'] ?? 0));
                        $rej  = (int) round((float) ($r['qty_rejected'] ?? 0));
                        $pro  = (string) ($r['pro_number'] ?? '');
                        $doc  = (string) ($r['doc_number'] ?? "IR-{$r['id']}");

                        return "{$doc}" . ($pro !== '' ? " ({$pro})" : '') . ": Terima {$acc} pcs, Hold {$hold} pcs, Reject {$rej} pcs.";
                    },
                    'variant_fn'  => static fn (array $r): string => (float) ($r['qty_rejected'] ?? 0) > 0 ? 'red' : ((float) ($r['qty_hold'] ?? 0) > 0 ? 'amber' : 'green'),
                    'url_fn'      => static fn (array $r): string => 'production/results/' . (int) ($r['pro_result_id'] ?? 0),
                ],
            ],

            'ppic_manager' => [
                'spbb_lanjutan' => [
                    'category'    => 'spbb_lanjutan',
                    'badge_label' => 'SPBB Lanjutan',
                    'variant'     => 'red',
                    'title'       => 'Prioritas: SPBB Lanjutan Baru',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM spbb_documents WHERE spbb_type = 'LANJUTAN' AND status IN ('Requested', 'Posted')",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM spbb_documents WHERE spbb_type = 'LANJUTAN' AND status IN ('Requested', 'Posted')",
                    'rows_sql'    => "SELECT id, spbb_number AS doc_number, status, COALESCE(posted_at, created_at) AS event_at FROM spbb_documents WHERE spbb_type = 'LANJUTAN' AND status IN ('Requested', 'Posted') AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "SPBB-{$r['id']}") . ' (' . ($r['status'] ?? 'Requested') . ') perlu pemantauan segera PPIC.',
                    'url_fn'      => static fn (array $r): string => 'production/notifications',
                ],
                'wo_rework' => [
                    'category'    => 'wo_rework',
                    'badge_label' => 'WO Rework',
                    'variant'     => 'red',
                    'title'       => 'Work Order Memerlukan Rework',
                    'count_sql'   => "SELECT COUNT(*) AS cnt FROM work_orders WHERE status = 'Rework'",
                    'max_sql'     => "SELECT COALESCE(MAX(id), 0) AS max_id FROM work_orders WHERE status = 'Rework'",
                    'rows_sql'    => "SELECT id, wo_number AS doc_number, COALESCE(updated_at, created_at) AS event_at FROM work_orders WHERE status = 'Rework' AND id > ? ORDER BY id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "WO-{$r['id']}") . ' berstatus Rework akibat gagal inspeksi QC.',
                    'url_fn'      => static fn (array $r): string => 'production/work-orders',
                ],
                'pro_new' => [
                    'category'    => 'pro_new',
                    'badge_label' => 'PRO Baru',
                    'variant'     => 'blue',
                    'title'       => 'Production Order Baru Dibuat',
                    'count_sql'   => 'SELECT COUNT(*) AS cnt FROM production_orders',
                    'max_sql'     => 'SELECT COALESCE(MAX(id), 0) AS max_id FROM production_orders',
                    'rows_sql'    => 'SELECT id, pro_number AS doc_number, pro_type, created_at AS event_at FROM production_orders WHERE id > ? ORDER BY id DESC LIMIT ?',
                    'summary_fn'  => static fn (array $r): string => ($r['doc_number'] ?? "PRO-{$r['id']}") . ' (Tipe ' . ($r['pro_type'] ?? 'REGULER') . ') telah terdaftar.',
                    'url_fn'      => static fn (array $r): string => 'production/orders/' . (int) ($r['id'] ?? 0),
                ],
                'rm_expiry_alert' => [
                    'category'    => 'rm_expiry',
                    'badge_label' => 'Near-Expiry',
                    'variant'     => 'orange',
                    'title'       => 'Batch Bahan Baku Near-Expiry',
                    'count_sql'   => "SELECT COUNT(DISTINCT sb.batch_id) AS cnt FROM stock_balances sb INNER JOIN warehouses w ON w.id = sb.warehouse_id INNER JOIN batches b ON b.id = sb.batch_id WHERE w.code IN ('WH-RM', 'WH-PROD') AND sb.qty_on_hand > 0 AND b.expired_date IS NOT NULL AND b.expired_date <= ((NOW() AT TIME ZONE 'Asia/Jakarta')::date + INTERVAL '14 days')::date",
                    'max_sql'     => "SELECT COALESCE(MAX(sb.batch_id), 0) AS max_id FROM stock_balances sb INNER JOIN warehouses w ON w.id = sb.warehouse_id INNER JOIN batches b ON b.id = sb.batch_id WHERE w.code IN ('WH-RM', 'WH-PROD') AND sb.qty_on_hand > 0 AND b.expired_date IS NOT NULL AND b.expired_date <= ((NOW() AT TIME ZONE 'Asia/Jakarta')::date + INTERVAL '14 days')::date",
                    'rows_sql'    => "SELECT DISTINCT sb.batch_id AS id, b.batch_number AS doc_number, b.expired_date, b.expired_date::timestamp AS event_at FROM stock_balances sb INNER JOIN warehouses w ON w.id = sb.warehouse_id INNER JOIN batches b ON b.id = sb.batch_id WHERE w.code IN ('WH-RM', 'WH-PROD') AND sb.qty_on_hand > 0 AND b.expired_date IS NOT NULL AND b.expired_date <= ((NOW() AT TIME ZONE 'Asia/Jakarta')::date + INTERVAL '14 days')::date AND sb.batch_id > ? ORDER BY sb.batch_id DESC LIMIT ?",
                    'summary_fn'  => static fn (array $r): string => 'Batch ' . ($r['doc_number'] ?? "#{$r['id']}") . ' kedaluwarsa pada ' . substr((string) ($r['expired_date'] ?? '-'), 0, 10) . '.',
                    'url_fn'      => static fn (array $r): string => 'warehouse/batch-balances',
                ],
            ],

            default => [],
        };
    }

    /**
     * @param array<string, array<string, mixed>> $queues
     * @param array<string, int>                  $afterCursors
     *
     * @return array{events: list<array<string, mixed>>, max_seen: array<string, int>}
     */
    private function collectEvents(array $queues, array $afterCursors, int $limit): array
    {
        $events  = [];
        $maxSeen = $afterCursors;

        foreach ($queues as $cursorKey => $def) {
            $sinceId = (int) ($afterCursors[$cursorKey] ?? 0);
            $rows    = $this->repository->fetchRows($def['rows_sql'], [$sinceId, $limit]);

            foreach ($rows as $row) {
                $id = (int) ($row['id'] ?? 0);
                if ($id <= $sinceId) {
                    continue;
                }
                $maxSeen[$cursorKey] = max($maxSeen[$cursorKey] ?? 0, $id);
                $docNumber           = (string) ($row['doc_number'] ?? strtoupper((string) $def['category']) . "-{$id}");
                $time                = $this->formatTimestamp($row['event_at'] ?? ($row['created_at'] ?? null));
                $summaryFn           = $def['summary_fn'];
                $urlFn               = $def['url_fn'];
                $variant             = isset($def['variant_fn']) && is_callable($def['variant_fn'])
                    ? (string) ($def['variant_fn'])($row)
                    : (string) $def['variant'];

                $events[] = [
                    'event_key'   => "{$def['category']}:{$id}",
                    'id'          => $id,
                    'category'    => $def['category'],
                    'badge_label' => $def['badge_label'],
                    'variant'     => $variant,
                    'title'       => $def['title'],
                    'doc_number'  => $docNumber,
                    'summary'     => $summaryFn($row),
                    'timestamp'   => $time['iso'],
                    'time_label'  => $time['label'],
                    'sort_ts'     => $time['unix'],
                    'url'         => $this->buildUrl($urlFn($row)),
                ];
            }
        }

        usort($events, static function (array $a, array $b): int {
            $tsCmp = ($b['sort_ts'] ?? 0) <=> ($a['sort_ts'] ?? 0);
            if ($tsCmp !== 0) {
                return $tsCmp;
            }

            return ($b['id'] ?? 0) <=> ($a['id'] ?? 0);
        });

        $events = array_slice($events, 0, $limit);
        foreach ($events as &$ev) {
            unset($ev['sort_ts']);
        }
        unset($ev);

        return [
            'events'   => $events,
            'max_seen' => $maxSeen,
        ];
    }

    /**
     * @return array{iso: string, label: string, unix: int}
     */
    private function formatTimestamp(mixed $raw): array
    {
        $dt = null;
        if (is_string($raw) && trim($raw) !== '') {
            try {
                $dt = (new DateTimeImmutable(trim($raw), $this->timezone))->setTimezone($this->timezone);
            } catch (Throwable) {
                $dt = null;
            }
        }

        if ($dt === null) {
            $dt = new DateTimeImmutable('now', $this->timezone);
        }

        return [
            'iso'   => $dt->format(DateTimeInterface::ATOM),
            'label' => $dt->format('H:i') . ' WIB',
            'unix'  => $dt->getTimestamp(),
        ];
    }

    private function toNonNegativeInt(mixed $value): int
    {
        return is_numeric($value) ? max(0, (int) $value) : 0;
    }

    private function buildUrl(string $path): string
    {
        if (function_exists('site_url')) {
            return site_url($path);
        }

        return '/' . ltrim($path, '/');
    }
}

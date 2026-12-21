<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Modules\D3\Support\D3Presenter;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

/**
 * Notifikasi D3 dari kejadian yang sudah tercatat.
 *
 * Sumbernya Master Log Activity dan status WO yang sedang menunggu bahan.
 * SPBB tidak punya status ditolak di skema, jadi kejadian itu tidak dibuat.
 * Field harga dan HPP tidak pernah dipilih.
 */
class D3NotificationService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /** @return array{events: list<array<string, mixed>>, unread_count: int, storage_available: bool} */
    public function listForUser(int $userId, string $roleCode, int $limit = 50): array
    {
        $roleCode = trim($roleCode);
        if ($userId <= 0 || ! in_array($roleCode, ['ppic_manager', 'production'], true)) {
            return ['events' => [], 'unread_count' => 0, 'storage_available' => $this->storageAvailable()];
        }

        $limit = max(1, min(200, $limit));
        $result = $this->allEventsForUser($userId, $roleCode);
        $result['events'] = array_slice($result['events'], 0, $limit);

        return $result;
    }

    /** @return array{events: list<array<string, mixed>>, unread_count: int, storage_available: bool} */
    private function allEventsForUser(int $userId, string $roleCode): array
    {
        // Semesta kejadian yang dihitung badge selalu sama, tidak tergantung
        // batas tampil daftar. Kalau fetch mengikuti limit tampil, badge bisa
        // berubah hanya karena halaman meminta jumlah daftar yang berbeda.
        // Duplikat dokumen yang sama digabung dan kejadian yang sudah
        // selesai tidak lagi dihitung.
        $fetchLimit = 1000;
        $events = [];
        foreach ($this->auditEvents($roleCode, $fetchLimit) as $event) {
            $key = (string) $event['key'];
            if (! isset($events[$key])
                || strcmp((string) $event['occurred_at'], (string) $events[$key]['occurred_at']) > 0) {
                $events[$key] = $event;
            }
        }
        if ($roleCode === 'ppic_manager') {
            foreach ($this->pendingMaterialEvents($fetchLimit) as $event) {
                $events[$event['key']] = $event;
            }
        }

        $events = array_values($events);
        $readKeys = $this->readKeys($userId);
        $unread = 0;
        foreach ($events as &$event) {
            $event['is_resolved'] = ! empty($event['is_resolved']);
            $event['is_read'] = $event['is_resolved']
                || isset($readKeys[$event['key']])
                || (! empty($event['legacy_key']) && isset($readKeys[$event['legacy_key']]));
            $event['status_label'] = $event['is_resolved']
                ? 'Selesai'
                : ($event['is_read'] ? 'Sudah dibaca' : 'Belum dibaca');
            $event['time_label'] = D3Presenter::dateTimeSeconds($event['occurred_at']);
            if (! $event['is_read']) {
                $unread++;
            }
        }
        unset($event);

        // Yang masih perlu tindakan selalu di atas. Di dalam kelompok yang
        // sama urutannya terbaru dulu. Badge dihitung sebelum daftar dipotong.
        usort($events, static function (array $a, array $b): int {
            $resolvedOrder = ((int) $a['is_resolved']) <=> ((int) $b['is_resolved']);
            if ($resolvedOrder !== 0) {
                return $resolvedOrder;
            }
            $readOrder = ((int) $a['is_read']) <=> ((int) $b['is_read']);
            if ($readOrder !== 0) {
                return $readOrder;
            }

            return strcmp((string) $b['occurred_at'], (string) $a['occurred_at']);
        });

        return [
            'events' => $events,
            'unread_count' => $unread,
            'storage_available' => $this->storageAvailable(),
        ];
    }

    public function markRead(int $userId, string $roleCode, string $eventKey): bool
    {
        if (! $this->storageAvailable() || $eventKey === '') {
            return false;
        }
        $canonicalKey = null;
        foreach ($this->allEventsForUser($userId, $roleCode)['events'] as $event) {
            if ($eventKey === $event['key'] || $eventKey === ($event['legacy_key'] ?? null)) {
                $canonicalKey = (string) $event['key'];
                break;
            }
        }
        if ($canonicalKey === null) {
            return false;
        }
        $eventKey = $canonicalKey;

        $this->db->query(
            'INSERT INTO d3_notification_reads (user_id, event_key, read_at)
             VALUES (?, ?, NOW())
             ON CONFLICT (user_id, event_key) DO NOTHING',
            [$userId, $eventKey]
        );

        return true;
    }

    public function markAllRead(int $userId, string $roleCode): int
    {
        if (! $this->storageAvailable()) {
            return 0;
        }
        $count = 0;
        foreach ($this->allEventsForUser($userId, $roleCode)['events'] as $event) {
            if ($event['is_read'] || ! empty($event['is_resolved'])) {
                continue;
            }
            $this->db->query(
                'INSERT INTO d3_notification_reads (user_id, event_key, read_at)
                 VALUES (?, ?, NOW())
                 ON CONFLICT (user_id, event_key) DO NOTHING',
                [$userId, $event['key']]
            );
            $count++;
        }

        return $count;
    }

    public function storageAvailable(): bool
    {
        try {
            return $this->db->tableExists('d3_notification_reads');
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array<string, true> */
    private function readKeys(int $userId): array
    {
        if (! $this->storageAvailable()) {
            return [];
        }
        try {
            $rows = $this->db->query(
                'SELECT event_key FROM d3_notification_reads WHERE user_id = ?',
                [$userId]
            )->getResultArray();
        } catch (Throwable) {
            return [];
        }

        $keys = [];
        foreach ($rows as $row) {
            $keys[(string) $row['event_key']] = true;
        }

        return $keys;
    }

    /** @return list<array<string, mixed>> */
    private function auditEvents(string $roleCode, int $limit): array
    {
        $actions = $roleCode === 'ppic_manager'
            ? ['APPROVE', 'POST_SPBB', 'QC_PASS', 'QC_FAIL', 'REQUEST_SPBB_LANJUTAN']
            : ['APPROVE', 'POST_SPBB', 'QC_PASS', 'QC_FAIL'];
        $placeholders = implode(',', array_fill(0, count($actions), '?'));

        try {
            $rows = $this->db->query(
                "/*d3-notification-audit*/ SELECT
                     log.id, log.action, log.entity_type, log.entity_id,
                     log.document_number, log.entity_label, log.created_at,
                     log.new_values->>'status' AS new_status,
                     log.new_values->>'result_status' AS result_status,
                     log.payload->>'wo_number' AS payload_wo_number,
                     so.so_number, so.status AS so_status,
                     COALESCE(so_remaining.qty_remaining, 0) AS so_qty_remaining,
                     spbb.spbb_number, spbb.spbb_type, spbb.status AS spbb_status,
                     spbb.wo_id AS spbb_wo_id, spbb.pro_id AS spbb_pro_id,
                     requested_spbb.status AS requested_spbb_status,
                     requested_spbb.posted_at AS requested_spbb_posted_at,
                     qc.work_order_id AS qc_wo_id,
                     EXISTS (
                         SELECT 1 FROM wo_qc_inspections later_qc
                         WHERE later_qc.work_order_id = qc.work_order_id
                           AND later_qc.id > qc.id
                     ) AS has_later_qc,
                     wo.wo_number, wo.pro_id AS wo_pro_id, wo.status AS wo_status,
                     wo.qc_status AS wo_qc_status, wo.started_at AS wo_started_at,
                     wo.completed_at AS wo_completed_at,
                     wo.wo_type, wo.level_name,
                     po.pro_number, po.status AS pro_status, fg.name AS product_name,
                     EXISTS (
                         SELECT 1 FROM pro_results pr WHERE pr.pro_id = po.id
                     ) AS has_pro_result,
                     next_wo.id AS next_wo_id, next_wo.wo_number AS next_wo_number,
                     next_wo.wo_type AS next_wo_type, next_wo.level_name AS next_level_name,
                     next_wo.status AS next_wo_status,
                     next_wo.started_at AS next_wo_started_at,
                     next_wo.completed_at AS next_wo_completed_at,
                     so_item.product_name AS so_product_name, so_item.qty_total AS so_qty
                 FROM master_log_activities log
                 LEFT JOIN sales_orders so
                        ON log.action = 'APPROVE' AND so.id = log.entity_id
                 LEFT JOIN spbb_documents spbb
                        ON log.action = 'POST_SPBB' AND spbb.id = log.entity_id
                 LEFT JOIN spbb_documents requested_spbb
                        ON log.action = 'REQUEST_SPBB_LANJUTAN'
                       AND requested_spbb.spbb_number = log.document_number
                 LEFT JOIN wo_qc_inspections qc
                        ON log.action IN ('QC_PASS', 'QC_FAIL') AND qc.id = log.entity_id
                 LEFT JOIN work_orders wo
                        ON wo.id = COALESCE(qc.work_order_id, spbb.wo_id, CASE WHEN log.action = 'REQUEST_SPBB_LANJUTAN' THEN log.entity_id END)
                 LEFT JOIN production_orders po ON po.id = wo.pro_id
                 LEFT JOIN items fg ON fg.id = po.item_fg_id
                 LEFT JOIN work_orders next_wo
                        ON next_wo.pro_id = wo.pro_id
                       AND ((wo.wo_type = 'L1' AND next_wo.wo_type = 'L2')
                         OR (wo.wo_type = 'L2' AND next_wo.wo_type = 'L3')
                         OR (wo.wo_type = 'L3' AND next_wo.wo_type = 'QC'))
                 LEFT JOIN LATERAL (
                        SELECT COALESCE(SUM(GREATEST(
                            soi.qty_ordered_base - soi.qty_delivered_base - COALESCE(alloc.qty_allocated, 0),
                            0
                        )), 0) AS qty_remaining
                        FROM sales_order_items soi
                        LEFT JOIN (
                            SELECT sales_order_item_id, COALESCE(SUM(qty_allocated), 0) AS qty_allocated
                            FROM pro_so_allocations
                            WHERE sales_return_id IS NULL
                            GROUP BY sales_order_item_id
                        ) alloc ON alloc.sales_order_item_id = soi.id
                        WHERE soi.sales_order_id = so.id
                 ) so_remaining ON log.action = 'APPROVE'
                 LEFT JOIN LATERAL (
                        SELECT i.name AS product_name,
                               SUM(soi.qty_ordered_base) AS qty_total
                        FROM sales_order_items soi
                        JOIN items i ON i.id = soi.item_id
                        WHERE soi.sales_order_id = so.id
                        GROUP BY i.name
                        ORDER BY MIN(soi.id) ASC
                        LIMIT 1
                 ) so_item ON log.action = 'APPROVE'
                 WHERE log.status = 'SUCCESS'
                   AND log.action IN ({$placeholders})
                   AND log.created_at >= NOW() - INTERVAL '30 days'
                 ORDER BY log.created_at DESC, log.id DESC
                 LIMIT ?",
                [...$actions, $limit]
            )->getResultArray();
        } catch (Throwable) {
            return [];
        }

        $events = [];
        foreach ($rows as $row) {
            $event = $this->eventFromAuditRow($row, $roleCode);
            if ($event !== null) {
                $events[] = $event;
            }
        }

        return $events;
    }

    /** @param array<string, mixed> $row @return array<string, mixed>|null */
    private function eventFromAuditRow(array $row, string $roleCode): ?array
    {
        $action = (string) ($row['action'] ?? '');
        $legacyKey = 'audit:' . (int) ($row['id'] ?? 0);
        $time = (string) ($row['created_at'] ?? '');
        $doc = (string) ($row['document_number'] ?? $row['entity_label'] ?? '');
        $woStarted = ! empty($row['wo_started_at'])
            || in_array((string) ($row['wo_status'] ?? ''), ['In Progress', 'Rework', 'Completed'], true);
        $nextWoStarted = ! empty($row['next_wo_started_at'])
            || ! empty($row['next_wo_completed_at'])
            || in_array((string) ($row['next_wo_status'] ?? ''), ['In Progress', 'Rework', 'Completed'], true);

        return match ($action) {
            'APPROVE' => ($row['new_status'] ?? '') === 'Approved' && ! empty($row['so_number'])
                ? [
                    'key' => 'so-approved:' . (int) $row['entity_id'],
                    'legacy_key' => $legacyKey,
                    'is_resolved' => (float) ($row['so_qty_remaining'] ?? 1) <= 0
                        || in_array((string) ($row['so_status'] ?? ''), ['Fully Delivered', 'Completed', 'Cancelled', 'Closed'], true),
                    'resolved_label' => 'SO sudah dibuat PRO',
                    'type' => 'so_approved',
                    'title' => 'SO baru, buat PRO',
                    'message' => $row['so_number'] . ' sudah disetujui' . (! empty($row['so_product_name']) ? ' untuk ' . $row['so_product_name'] : '') . (! empty($row['so_qty']) ? ' sebanyak ' . rtrim(rtrim(number_format((float) $row['so_qty'], 2, ',', '.'), '0'), ',') . ' pcs' : '') . '. Langkah berikutnya: buat PRO dari SO ini.',
                    'url' => $roleCode === 'production'
                        ? $this->soCreateUrl((int) $row['entity_id'])
                        : site_url('dashboard/ppic'),
                    'occurred_at' => $time,
                ]
                : null,
            'POST_SPBB' => ($row['spbb_status'] ?? '') === 'Posted'
                ? [
                    'key' => 'spbb-posted:' . (int) $row['entity_id'],
                    'legacy_key' => $legacyKey,
                    'is_resolved' => $woStarted,
                    'resolved_label' => 'WO sudah dikerjakan',
                    'type' => 'spbb_posted',
                    'title' => 'Bahan SPBB sudah diserahkan',
                    'message' => ($row['spbb_number'] ?? $doc) . ' untuk WO ' . trim(($row['wo_type'] ?? '') . ' ' . ($row['wo_number'] ?? '')) . (! empty($row['pro_number']) ? ' pada ' . $row['pro_number'] : '') . (! empty($row['product_name']) ? ' (' . $row['product_name'] . ')' : '') . ' sudah diposting gudang. Bahan bisa dipakai untuk mengerjakan WO ini.',
                    'url' => ! empty($row['spbb_wo_id'])
                        ? site_url('production/work-orders/' . (int) $row['spbb_wo_id'])
                        : site_url('production/notifications'),
                    'occurred_at' => $time,
                ]
                : null,
            'QC_PASS', 'QC_FAIL' => [
                'key' => 'qc:' . (int) ($row['qc_wo_id'] ?? $row['entity_id'] ?? 0),
                'legacy_key' => $legacyKey,
                'is_resolved' => $action === 'QC_PASS'
                    ? ($nextWoStarted
                        || ! empty($row['has_pro_result'])
                        || (string) ($row['pro_status'] ?? '') === 'Completed')
                    : (! empty($row['has_later_qc'])
                        || (string) ($row['wo_qc_status'] ?? '') === 'LULUS'),
                'resolved_label' => $action === 'QC_PASS' ? 'Tahap berikutnya sudah jalan' : 'Rework sudah diperiksa lagi',
                'type' => $action === 'QC_PASS' ? 'qc_pass' : 'qc_fail',
                'title' => $action === 'QC_PASS' ? 'WO lulus QC' : 'WO tidak lulus QC',
                'message' => 'WO ' . trim(($row['wo_type'] ?? '') . ' ' . ($row['wo_number'] ?? $row['payload_wo_number'] ?? $doc))
                    . (! empty($row['pro_number']) ? ' pada ' . $row['pro_number'] : '')
                    . (! empty($row['product_name']) ? ' (' . $row['product_name'] . ')' : '')
                    . ($action === 'QC_PASS'
                        ? ' lulus QC.' . (! empty($row['next_wo_number'])
                            ? ' Langkah berikutnya: lanjut WO ' . trim(($row['next_wo_type'] ?? '') . ' ' . $row['next_wo_number']) . '.'
                            : ' Langkah berikutnya: cek apakah semua WO sudah lulus untuk PRO Result.')
                        : ' tidak lulus QC. Langkah berikutnya: kerjakan Rework di WO ini dengan bahan cadangan.'),
                'url' => $action === 'QC_PASS' && ! empty($row['next_wo_id'])
                    ? site_url('production/work-orders/' . (int) $row['next_wo_id'])
                    : (! empty($row['qc_wo_id'])
                        ? site_url('production/work-orders/' . (int) $row['qc_wo_id'])
                        : site_url('production/notifications')),
                'occurred_at' => $time,
            ],
            'REQUEST_SPBB_LANJUTAN' => $roleCode === 'ppic_manager'
                ? [
                    'key' => 'spbb-lanjutan:' . ($doc !== '' ? $doc : (int) $row['entity_id']),
                    'legacy_key' => $legacyKey,
                    'is_resolved' => (string) ($row['requested_spbb_status'] ?? '') === 'Posted'
                        || ! empty($row['requested_spbb_posted_at'])
                        || (string) ($row['wo_status'] ?? '') === 'Completed',
                    'resolved_label' => 'SPBB Lanjutan sudah diserahkan',
                    'type' => 'spbb_lanjutan',
                    'title' => 'Ada SPBB Lanjutan',
                    'message' => $doc . ' untuk WO ' . trim(($row['wo_type'] ?? '') . ' ' . ($row['wo_number'] ?? '')) . (! empty($row['pro_number']) ? ' pada ' . $row['pro_number'] : '') . (! empty($row['product_name']) ? ' (' . $row['product_name'] . ')' : '') . ' diajukan karena bahan cadangan habis. Langkah berikutnya: PPIC memeriksa kebutuhan bahan tambahan.',
                    'url' => ! empty($row['entity_id'])
                        ? site_url('production/work-orders/' . (int) $row['entity_id'])
                        : site_url('production/notifications'),
                    'occurred_at' => $time,
                ]
                : null,
            default => null,
        };
    }

    private function soCreateUrl(int $soId): string
    {
        try {
            $row = $this->db->query(
                'SELECT soi.id
                 FROM sales_order_items soi
                 LEFT JOIN (
                     SELECT sales_order_item_id, COALESCE(SUM(qty_allocated), 0) AS qty_allocated
                     FROM pro_so_allocations
                     WHERE sales_return_id IS NULL
                     GROUP BY sales_order_item_id
                 ) alloc ON alloc.sales_order_item_id = soi.id
                 WHERE soi.sales_order_id = ?
                   AND soi.qty_ordered_base - soi.qty_delivered_base - COALESCE(alloc.qty_allocated, 0) > 0
                 ORDER BY soi.id ASC
                 LIMIT 1',
                [$soId]
            )->getRowArray();
        } catch (Throwable) {
            $row = null;
        }

        return ! empty($row['id'])
            ? site_url('production/orders/create?sales_order_item_id=' . (int) $row['id'])
            : site_url('dashboard/production');
    }

    /** @return list<array<string, mixed>> */
    private function pendingMaterialEvents(int $limit): array
    {
        try {
            $rows = $this->db->query(
                "/*d3-notification-pending*/ SELECT wo.id, wo.wo_number, wo.wo_type, wo.level_name, wo.updated_at, po.pro_number, fg.name AS product_name
                 FROM work_orders wo
                 JOIN production_orders po ON po.id = wo.pro_id
                 JOIN items fg ON fg.id = po.item_fg_id
                 WHERE wo.status = 'Pending Material'
                 ORDER BY wo.updated_at DESC, wo.id DESC
                 LIMIT ?",
                [$limit]
            )->getResultArray();
        } catch (Throwable) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'key' => 'pending-material:' . (int) $row['id'],
            'legacy_key' => 'pending-material:' . (int) $row['id'] . ':' . strtotime((string) $row['updated_at']),
            'is_resolved' => false,
            'type' => 'pending_material',
            'title' => 'WO menunggu bahan',
            'message' => 'WO ' . trim(($row['wo_type'] ?? '') . ' ' . ($row['level_name'] ?? '') . ' ' . $row['wo_number']) . ' pada ' . $row['pro_number'] . (! empty($row['product_name']) ? ' (' . $row['product_name'] . ')' : '') . ' menunggu bahan dari gudang dan belum bisa dikerjakan. Langkah berikutnya: tunggu stok dan SPBB gudang.',
            'url' => site_url('production/work-orders/' . (int) $row['id']),
            'occurred_at' => (string) $row['updated_at'],
        ], $rows);
    }
}

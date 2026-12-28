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

    /** @return array{events: list<array<string, mixed>>, pending_count: int} */
    public function listForUser(int $userId, string $roleCode, int $limit = 50): array
    {
        $roleCode = trim($roleCode);
        if ($userId <= 0 || ! in_array($roleCode, ['ppic_manager', 'production'], true)) {
            return ['events' => [], 'pending_count' => 0];
        }

        $limit = max(1, min(200, $limit));
        $result = $this->allEventsForUser($userId, $roleCode);
        $result['events'] = array_slice($result['events'], 0, $limit);

        return $result;
    }

    /** @return array{events: list<array<string, mixed>>, pending_count: int} */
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
        foreach ($this->qcShortageEvents($roleCode, $fetchLimit) as $event) {
            $events[$event['key']] = $event;
        }

        $events = array_values($events);
        $pending = 0;
        foreach ($events as &$event) {
            $event['is_resolved'] = ! empty($event['is_resolved']);
            $event['status_label'] = $event['is_resolved'] ? lang('Production.notifications.status_done') : lang('Production.notifications.status_pending');
            $event['time_label'] = D3Presenter::dateTimeSeconds($event['occurred_at']);
            if (! $event['is_resolved']) {
                $pending++;
            }
        }
        unset($event);

        // Badge hanya menghitung pekerjaan yang belum selesai. Klik
        // notifikasi tidak mengubah badge, badge turun saat pekerjaan
        // yang diminta sudah dikerjakan.
        usort($events, static function (array $a, array $b): int {
            $resolvedOrder = ((int) $a['is_resolved']) <=> ((int) $b['is_resolved']);
            if ($resolvedOrder !== 0) {
                return $resolvedOrder;
            }

            return strcmp((string) $b['occurred_at'], (string) $a['occurred_at']);
        });

        return [
            'events' => $events,
            'pending_count' => $pending,
        ];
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
                     log.id, log.domain_code, log.action, log.entity_type, log.entity_id,
                     log.document_number, log.entity_label, log.created_at,
                     log.new_values->>'status' AS new_status,
                     log.new_values->>'result_status' AS result_status,
                     log.new_values->>'reason' AS request_reason,
                     log.new_values->'items' AS request_items,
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
                        ON log.action = 'APPROVE' AND so.id = log.entity_id AND so.so_type = 'REGULER'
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
                         OR (wo.wo_type = 'L2' AND next_wo.wo_type = 'L3'))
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
                   AND (
                        (log.action = 'APPROVE' AND log.domain_code = 'D1' AND log.entity_type = 'sales_orders')
                     OR (log.action = 'POST_SPBB' AND log.domain_code = 'D2' AND log.entity_type = 'spbb_documents')
                     OR (log.action IN ('QC_PASS', 'QC_FAIL') AND log.domain_code = 'D4' AND log.entity_type = 'wo_qc_inspections')
                     OR (log.action = 'REQUEST_SPBB_LANJUTAN' AND log.domain_code = 'D3' AND log.entity_type = 'work_orders')
                   )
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
        $expected = [
            'APPROVE' => ['D1', 'sales_orders'],
            'POST_SPBB' => ['D2', 'spbb_documents'],
            'QC_PASS' => ['D4', 'wo_qc_inspections'],
            'QC_FAIL' => ['D4', 'wo_qc_inspections'],
            'REQUEST_SPBB_LANJUTAN' => ['D3', 'work_orders'],
        ][$action] ?? null;
        if ($expected === null
            || (isset($row['domain_code']) && (string) $row['domain_code'] !== $expected[0])
            || (isset($row['entity_type']) && (string) $row['entity_type'] !== $expected[1])) {
            return null;
        }
        $legacyKey = 'audit:' . (int) ($row['id'] ?? 0);
        $time = (string) ($row['created_at'] ?? '');
        $doc = (string) ($row['document_number'] ?? $row['entity_label'] ?? '');
        $woStarted = ! empty($row['wo_started_at'])
            || in_array((string) ($row['wo_status'] ?? ''), ['In Progress', 'Rework', 'Completed'], true);
        $requestItems = [];
        if (! empty($row['request_items'])) {
            $decodedItems = is_string($row['request_items']) ? json_decode($row['request_items'], true) : $row['request_items'];
            $requestItems = is_array($decodedItems) ? $decodedItems : [];
        }
        $qcRequestNames = [];
        foreach ($requestItems as $requestItem) {
            if (is_array($requestItem) && ($requestItem['item_type'] ?? '') === 'QC_CONSUMABLE') {
                $qcRequestNames[] = trim((string) ($requestItem['item_code'] ?? '') . ' ' . (string) ($requestItem['item_name'] ?? ''));
            }
        }
        $isQcLanjutan = $qcRequestNames !== [];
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
                'key' => 'qc:' . (int) ($row['qc_wo_id'] ?? 0) . ':' . (int) ($row['entity_id'] ?? 0),
                'legacy_key' => $legacyKey,
                'is_resolved' => $action === 'QC_PASS'
                    ? ($nextWoStarted
                        || ! empty($row['has_pro_result'])
                        || (string) ($row['pro_status'] ?? '') === 'Completed')
                    : (! empty($row['has_later_qc'])
                        || (string) ($row['wo_qc_status'] ?? '') === 'LULUS'),
                'resolved_label' => $action === 'QC_PASS' ? 'Tahap berikutnya sudah jalan' : 'Sudah diperiksa ulang QC',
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
                    // Completed menunggu QC bukan selesai. SPBB Lanjutan
                    // Perlengkapan QC tetap perlu ditindaklanjuti sampai
                    // gudang mempostingnya atau WO lulus QC.
                    'is_resolved' => (string) ($row['requested_spbb_status'] ?? '') === 'Posted'
                        || ! empty($row['requested_spbb_posted_at'])
                        || (string) ($row['wo_qc_status'] ?? '') === 'LULUS',
                    'resolved_label' => 'SPBB Lanjutan sudah diserahkan',
                    'type' => $isQcLanjutan ? 'spbb_lanjutan_qc' : 'spbb_lanjutan',
                    'title' => $isQcLanjutan ? 'Ada SPBB Lanjutan Perlengkapan QC' : 'Ada SPBB Lanjutan',
                    'message' => $doc . ' untuk WO ' . trim(($row['wo_type'] ?? '') . ' ' . ($row['wo_number'] ?? '')) . (! empty($row['pro_number']) ? ' pada ' . $row['pro_number'] : '') . (! empty($row['product_name']) ? ' (' . $row['product_name'] . ')' : '')
                        . ($isQcLanjutan
                            ? ' diajukan untuk Perlengkapan QC ' . implode(', ', $qcRequestNames) . ' karena cadangan dan sisa alokasi habis.'
                            : ' diajukan karena bahan cadangan habis.')
                        . (! empty($row['request_reason']) ? ' Alasan: ' . trim((string) $row['request_reason']) . '.' : '')
                        . ' Langkah berikutnya: PPIC memeriksa kebutuhan tambahan dan gudang memposting SPBB Lanjutan.',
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

    /** @return list<array<string, mixed>> */
    private function qcShortageEvents(string $roleCode, int $limit): array
    {
        try {
            $rows = $this->db->query(
                "/*d3-notification-qc-shortage*/ SELECT
                     wo.id, wo.wo_number, wo.wo_type, wo.level_name, wo.status, wo.qc_status, wo.updated_at,
                     po.pro_number, fg.name AS product_name,
                     i.code AS item_code, i.name AS item_name, u.code AS unit_code
                 FROM wo_bom_snapshots wbs
                 INNER JOIN work_orders wo ON wo.id = wbs.work_order_id
                 INNER JOIN production_orders po ON po.id = wo.pro_id
                 INNER JOIN items fg ON fg.id = po.item_fg_id
                 INNER JOIN items i ON i.id = wbs.item_id
                 INNER JOIN units u ON u.id = i.unit_id
                 WHERE wbs.item_type_snapshot = 'QC_CONSUMABLE'
                   AND wo.wo_type IN ('L1', 'L2', 'L3')
                   AND (wo.status IN ('In Progress', 'Rework')
                        OR (wo.status = 'Completed' AND wo.qc_status = 'PENDING'))
                   AND wbs.qty_reserve_used >= wbs.qty_reserve
                   AND wbs.qty_consumed >= wbs.qty_required + wbs.qty_additional
                   AND NOT EXISTS (
                       SELECT 1 FROM spbb_documents sd
                       INNER JOIN spbb_items si ON si.spbb_id = sd.id
                       WHERE sd.wo_id = wo.id AND sd.spbb_type = 'LANJUTAN'
                         AND sd.status = 'Requested' AND si.item_id = wbs.item_id
                   )
                 ORDER BY wo.updated_at DESC, wo.id DESC, i.code ASC
                 LIMIT ?",
                [$limit]
            )->getResultArray();
        } catch (Throwable) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'key' => 'qc-shortage:' . (int) $row['id'] . ':' . (string) $row['item_code'],
            'legacy_key' => 'qc-shortage:' . (int) $row['id'] . ':' . (string) $row['item_code'],
            'is_resolved' => false,
            'type' => 'qc_shortage',
            'title' => 'Perlengkapan QC habis',
            'message' => 'Perlengkapan QC ' . trim((string) $row['item_code'] . ' ' . (string) $row['item_name'])
                . ' untuk WO ' . trim(($row['wo_type'] ?? '') . ' ' . ($row['level_name'] ?? '') . ' ' . $row['wo_number'])
                . ' pada ' . $row['pro_number'] . (! empty($row['product_name']) ? ' (' . $row['product_name'] . ')' : '')
                . ' sudah habis cadangan dan sisa alokasinya.'
                . ($roleCode === 'production'
                    ? ' Langkah berikutnya: ajukan SPBB Lanjutan dengan alasan supaya gudang dapat memposting tambahan Perlengkapan QC.'
                    : ' Langkah berikutnya: PPIC memeriksa kebutuhan dan menunggu pengajuan SPBB Lanjutan dari Production, lalu gudang mempostingnya.'),
            'url' => site_url('production/work-orders/' . (int) $row['id']),
            'occurred_at' => (string) $row['updated_at'],
        ], $rows);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Modules\D2\Repositories\PgWarehouseNotificationRepository;
use App\Modules\D2\Repositories\WarehouseNotificationRepositoryInterface;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Warehouse (D2) real-time notification polling service.
 * Produces cursor-based new incoming queue events for SPBB, IR Receipt,
 * Delivery Orders (Siap Kirim), and Return Receipt.
 */
class WarehouseNotificationService
{
    private const MAX_EVENTS_PER_POLL = 10;
    private const MAX_RECENT_ITEMS    = 8;

    private WarehouseNotificationRepositoryInterface $repository;
    private DateTimeZone $timezone;

    public function __construct(?WarehouseNotificationRepositoryInterface $repository = null)
    {
        $this->repository = $repository ?? new PgWarehouseNotificationRepository();
        $this->timezone   = new DateTimeZone('Asia/Jakarta');
    }

    /**
     * @param array<string, mixed> $sinceCursors
     *
     * @return array<string, mixed>
     */
    public function poll(string $mode = 'poll', array $sinceCursors = [], int $limit = self::MAX_EVENTS_PER_POLL): array
    {
        $normalizedMode = strtolower(trim($mode)) === 'init' ? 'init' : 'poll';
        $effectiveLimit = max(1, min(self::MAX_EVENTS_PER_POLL, $limit));

        $cursors = [
            'spbb_last_id' => $this->toNonNegativeInt($sinceCursors['spbb_last_id'] ?? 0),
            'ir_last_id'   => $this->toNonNegativeInt($sinceCursors['ir_last_id'] ?? 0),
            'hold_last_id' => $this->toNonNegativeInt($sinceCursors['hold_last_id'] ?? 0),
            'do_last_id'   => $this->toNonNegativeInt($sinceCursors['do_last_id'] ?? 0),
            'ret_last_id'  => $this->toNonNegativeInt($sinceCursors['ret_last_id'] ?? 0),
        ];

        $summary    = $this->repository->fetchQueueSummary();
        $counts     = $summary['counts'];
        $maxIds     = $summary['max_ids'];
        $serverTime = (new DateTimeImmutable('now', $this->timezone))->format(DateTimeInterface::ATOM);

        $recentItems = $this->collectEvents(
            [
                'spbb_last_id' => 0,
                'ir_last_id'   => 0,
                'hold_last_id' => 0,
                'do_last_id'   => 0,
                'ret_last_id'  => 0,
            ],
            self::MAX_RECENT_ITEMS
        )['events'];

        if ($normalizedMode === 'init') {
            return [
                'mode'         => 'init',
                'cursors'      => $maxIds,
                'counts'       => $counts,
                'new_events'   => [],
                'recent_items' => $recentItems,
                'server_time'  => $serverTime,
            ];
        }

        $collected   = $this->collectEvents($cursors, $effectiveLimit);
        $nextCursors = [
            'spbb_last_id' => max($cursors['spbb_last_id'], $maxIds['spbb_last_id'], $collected['max_seen']['spbb_last_id']),
            'ir_last_id'   => max($cursors['ir_last_id'], $maxIds['ir_last_id'], $collected['max_seen']['ir_last_id']),
            'hold_last_id' => max($cursors['hold_last_id'], $maxIds['hold_last_id'], $collected['max_seen']['hold_last_id']),
            'do_last_id'   => max($cursors['do_last_id'], $maxIds['do_last_id'], $collected['max_seen']['do_last_id']),
            'ret_last_id'  => max($cursors['ret_last_id'], $maxIds['ret_last_id'], $collected['max_seen']['ret_last_id']),
        ];

        return [
            'mode'         => 'poll',
            'cursors'      => $nextCursors,
            'counts'       => $counts,
            'new_events'   => $collected['events'],
            'recent_items' => $recentItems,
            'server_time'  => $serverTime,
        ];
    }

    /**
     * @param array{spbb_last_id: int, ir_last_id: int, hold_last_id: int, do_last_id: int, ret_last_id: int} $afterCursors
     *
     * @return array{
     *     events: list<array<string, mixed>>,
     *     max_seen: array{spbb_last_id: int, ir_last_id: int, hold_last_id: int, do_last_id: int, ret_last_id: int}
     * }
     */
    private function collectEvents(array $afterCursors, int $limit): array
    {
        $events  = [];
        $maxSeen = [
            'spbb_last_id' => $afterCursors['spbb_last_id'],
            'ir_last_id'   => $afterCursors['ir_last_id'],
            'hold_last_id' => $afterCursors['hold_last_id'],
            'do_last_id'   => $afterCursors['do_last_id'],
            'ret_last_id'  => $afterCursors['ret_last_id'],
        ];

        foreach ($this->repository->fetchPendingSpbb($afterCursors['spbb_last_id'], $limit) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= $afterCursors['spbb_last_id']) {
                continue;
            }
            $maxSeen['spbb_last_id'] = max($maxSeen['spbb_last_id'], $id);
            $spbbNumber              = (string) ($row['spbb_number'] ?? "SPBB-{$id}");
            $spbbType                = strtoupper((string) ($row['spbb_type'] ?? 'AWAL'));
            $time                    = $this->formatTimestamp($row['created_at'] ?? null);
            $typeLabel               = match ($spbbType) {
                'LANJUTAN' => 'SPBB Lanjutan',
                'WO_QC'    => 'SPBB WO QC',
                default    => 'SPBB Awal',
            };

            $events[] = [
                'event_key'   => "spbb:{$id}",
                'id'          => $id,
                'category'    => 'spbb',
                'subtype'     => $spbbType,
                'title'       => $spbbType === 'LANJUTAN' ? 'SPBB Lanjutan Masuk' : 'SPBB Baru Masuk',
                'doc_number'  => $spbbNumber,
                'spbb_number' => $spbbNumber,
                'spbb_type'   => $spbbType,
                'summary'     => "{$spbbNumber} ({$typeLabel}) menunggu proses gudang.",
                'timestamp'   => $time['iso'],
                'time_label'  => $time['label'],
                'sort_ts'     => $time['unix'],
                'url'         => $this->buildUrl("warehouse/spbb/{$id}/process"),
            ];
        }

        foreach ($this->repository->fetchPendingInitialIr($afterCursors['ir_last_id'], $limit) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= $afterCursors['ir_last_id']) {
                continue;
            }
            $maxSeen['ir_last_id'] = max($maxSeen['ir_last_id'], $id);
            $irNumber              = (string) ($row['ir_number'] ?? "IR-{$id}");
            $qtyAccepted           = $this->formatQty($row['qty_accepted'] ?? 0);
            $qtyRejected           = $this->formatQty($row['qty_rejected'] ?? 0);
            $time                  = $this->formatTimestamp($row['event_at'] ?? ($row['inspected_at'] ?? null));

            $events[] = [
                'event_key'    => "ir_initial:{$id}",
                'id'           => $id,
                'category'     => 'ir_receipt',
                'subtype'      => 'INITIAL',
                'title'        => 'IR QC Siap Diterima',
                'doc_number'   => $irNumber,
                'ir_number'    => $irNumber,
                'qty_accepted' => $qtyAccepted,
                'qty_rejected' => $qtyRejected,
                'summary'      => "{$irNumber} • Lolos {$qtyAccepted}, Reject {$qtyRejected} siap diterima.",
                'timestamp'    => $time['iso'],
                'time_label'   => $time['label'],
                'sort_ts'      => $time['unix'],
                'url'          => $this->buildUrl("warehouse/receipts/ir/{$id}/form"),
            ];
        }

        foreach ($this->repository->fetchPendingHoldResolutions($afterCursors['hold_last_id'], $limit) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= $afterCursors['hold_last_id']) {
                continue;
            }
            $maxSeen['hold_last_id'] = max($maxSeen['hold_last_id'], $id);
            $irId                    = (int) ($row['inspection_report_id'] ?? 0);
            $irNumber                = (string) ($row['ir_number'] ?? "IR-{$irId}");
            $resolutionType          = strtoupper((string) ($row['resolution_type'] ?? 'RELEASE_ACCEPTED'));
            $qtyResolved             = $this->formatQty($row['qty_resolved'] ?? 0);
            $qtyAccepted             = $resolutionType === 'RELEASE_ACCEPTED' ? $qtyResolved : '0';
            $qtyRejected             = $resolutionType === 'CONFIRM_REJECTED' ? $qtyResolved : '0';
            $time                    = $this->formatTimestamp($row['event_at'] ?? ($row['resolved_at'] ?? null));
            $resLabel                = $resolutionType === 'RELEASE_ACCEPTED' ? 'Rilis Lolos' : 'Konfirmasi Reject';

            $events[] = [
                'event_key'       => "ir_hold:{$id}",
                'id'              => $id,
                'category'        => 'ir_receipt',
                'subtype'         => 'HOLD_RESOLUTION',
                'title'           => 'Keputusan Hold QC Baru',
                'doc_number'      => $irNumber,
                'ir_number'       => $irNumber,
                'resolution_type' => $resolutionType,
                'qty_accepted'    => $qtyAccepted,
                'qty_rejected'    => $qtyRejected,
                'summary'         => "{$irNumber} ({$resLabel}) • Qty {$qtyResolved} siap diposting.",
                'timestamp'       => $time['iso'],
                'time_label'      => $time['label'],
                'sort_ts'         => $time['unix'],
                'url'             => $this->buildUrl("warehouse/receipts/ir/{$irId}/form?hold_resolution_id={$id}"),
            ];
        }

        foreach ($this->repository->fetchReadyDeliveryOrders($afterCursors['do_last_id'], $limit) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= $afterCursors['do_last_id']) {
                continue;
            }
            $maxSeen['do_last_id'] = max($maxSeen['do_last_id'], $id);
            $doNumber              = (string) ($row['do_number'] ?? "DO-{$id}");
            $doType                = strtoupper((string) ($row['do_type'] ?? 'REGULER'));
            $time                  = $this->formatTimestamp($row['created_at'] ?? null);

            $events[] = [
                'event_key'  => "do:{$id}",
                'id'         => $id,
                'category'   => 'delivery_order',
                'subtype'    => $doType,
                'title'      => 'DO Siap Kirim',
                'doc_number' => $doNumber,
                'do_number'  => $doNumber,
                'do_type'    => $doType,
                'summary'    => "{$doNumber} (Tipe {$doType}) siap diproses barang keluar.",
                'timestamp'  => $time['iso'],
                'time_label' => $time['label'],
                'sort_ts'    => $time['unix'],
                'url'        => $this->buildUrl("warehouse/do-dispatch/{$id}/process"),
            ];
        }

        foreach ($this->repository->fetchPendingSalesReturns($afterCursors['ret_last_id'], $limit) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= $afterCursors['ret_last_id']) {
                continue;
            }
            $maxSeen['ret_last_id'] = max($maxSeen['ret_last_id'], $id);
            $returnNumber           = (string) ($row['return_number'] ?? "RET-{$id}");
            $time                   = $this->formatTimestamp($row['event_at'] ?? ($row['approved_at'] ?? ($row['created_at'] ?? null)));

            $events[] = [
                'event_key'     => "return:{$id}",
                'id'            => $id,
                'category'      => 'return_receipt',
                'subtype'       => 'APPROVED',
                'title'         => 'Retur Baru Disetujui',
                'doc_number'    => $returnNumber,
                'return_number' => $returnNumber,
                'summary'       => "{$returnNumber} menunggu penerimaan barang retur di gudang.",
                'timestamp'     => $time['iso'],
                'time_label'    => $time['label'],
                'sort_ts'       => $time['unix'],
                'url'           => $this->buildUrl("warehouse/receipts/return/{$id}/form"),
            ];
        }

        usort($events, static function (array $a, array $b): int {
            $tsCmp = ($b['sort_ts'] ?? 0) <=> ($a['sort_ts'] ?? 0);
            if ($tsCmp !== 0) {
                return $tsCmp;
            }

            return ($b['id'] ?? 0) <=> ($a['id'] ?? 0);
        });

        $events = array_slice($events, 0, $limit);
        foreach ($events as &$event) {
            unset($event['sort_ts']);
        }
        unset($event);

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
            } catch (\Throwable) {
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

    private function formatQty(mixed $value): string
    {
        $num = is_numeric($value) ? (float) $value : 0.0;
        $str = number_format($num, 4, '.', '');
        $str = rtrim(rtrim($str, '0'), '.');

        return $str === '' ? '0' : $str;
    }

    private function toNonNegativeInt(mixed $value): int
    {
        if (! is_numeric($value)) {
            return 0;
        }

        return max(0, (int) $value);
    }

    private function buildUrl(string $path): string
    {
        if (function_exists('site_url')) {
            return site_url($path);
        }

        return '/' . ltrim($path, '/');
    }
}

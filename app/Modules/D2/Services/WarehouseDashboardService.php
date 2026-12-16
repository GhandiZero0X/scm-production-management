<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Real-time Warehouse Dashboard & Stock Age Monitoring service (Domain D2 / UC-18).
 * Aggregates KPIs, 7-day mutation trends, WH-RM batch age monitoring, WH-DEFECT composition,
 * operational queues, sidebar badges, and WH-FG per-SO allocations directly from PostgreSQL.
 */
class WarehouseDashboardService
{
    private const TREND_WAREHOUSES = ['WH-RM', 'WH-FG'];
    private const ALL_WAREHOUSES   = [
        'WH-RM'     => 'Gudang Bahan Baku',
        'WH-PROD'   => 'Gudang Produksi',
        'WH-FG'     => 'Gudang Barang Jadi',
        'WH-DEFECT' => 'Gudang Barang Cacat / Reject',
    ];

    private BaseConnection $db;
    private StockMutationService $stockMutation;
    private ?string $clockDate;

    public function __construct(
        ?BaseConnection $db = null,
        ?StockMutationService $stockMutation = null,
        ?string $clockDate = null
    ) {
        $this->db            = $db ?? Database::connect();
        $this->stockMutation = $stockMutation ?? new StockMutationService(null, $this->db);
        $this->clockDate     = $clockDate;
    }

    /**
     * Collect all real-time Warehouse Dashboard datasets.
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(): array
    {
        $todayStr = $this->resolveTodayDate();
        $today    = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, new DateTimeZone('Asia/Jakarta'));

        $warehouseSummary   = $this->loadWarehouseSummary();
        $whRmBalances       = $this->loadWhRmBalances();
        $monitoring         = $this->buildWhRmMonitoring($whRmBalances, $todayStr, $today);
        $fgAllocations      = $this->loadWhFgAllocations();
        $rejectComposition  = $this->loadWhDefectComposition();
        $queues             = $this->loadOperationalQueues();
        $mutationTrend      = $this->getMutationTrend('WH-RM');

        $whRmSummary = $warehouseSummary['WH-RM'];
        $whFgSummary = $warehouseSummary['WH-FG'];

        $kpis = [
            'wh_rm_total_qty'           => $whRmSummary['total_qty'],
            'wh_rm_unit_label'          => $whRmSummary['unit_label'],
            'wh_rm_unit_breakdown'      => $whRmSummary['unit_breakdown'],
            'wh_rm_usable_batches'      => $monitoring['usable_batch_count'],
            'wh_fg_total_qty'           => $whFgSummary['total_qty'],
            'wh_fg_unit_label'          => 'PCS',
            'wh_fg_allocated_so_count'  => $fgAllocations['so_count'],
            'near_expiry_batches'       => $monitoring['counts'][StockMutationService::AGE_NEAR_EXPIRY],
            'wh_defect_total_qty'       => $rejectComposition['total_qty'],
            'wh_defect_siap_jual_qty'   => $rejectComposition['siap_jual_qty'],
            'wh_defect_pending_qc_qty'  => $rejectComposition['pending_qc_qty'],
            'expired_blocked_batches'   => $monitoring['counts'][StockMutationService::AGE_EXPIRED],
        ];

        $badges = [
            'pending_spbb'   => $queues['pending_spbb'],
            'near_expiry'    => $kpis['near_expiry_batches'],
            'ready_dispatch' => $queues['ready_dispatch'],
            'pending_ir_rcv' => $queues['pending_ir_receipt'],
            'pending_rr'     => $queues['pending_return_receipt'],
        ];

        return [
            'as_of_date'         => $todayStr,
            'kpis'               => $kpis,
            'mutation_trend'     => $mutationTrend,
            'age_proportion'     => $monitoring['age_proportion'],
            'reject_composition' => $rejectComposition,
            'monitoring_rows'    => $monitoring['rows'],
            'monitoring_counts'  => $monitoring['counts'],
            'queues'             => $queues,
            'badges'             => $badges,
            'fg_allocations'     => $fgAllocations,
            'warehouse_summary'  => array_values($warehouseSummary),
        ];
    }

    /**
     * Lightweight sidebar badges & topbar notification count for non-dashboard D2 pages.
     *
     * @return array{badges: array<string, int>, notif_count: int}
     */
    public function getSidebarSummary(): array
    {
        $tz         = new DateTimeZone('Asia/Jakarta');
        $todayStr   = $this->resolveTodayDate();
        $nearEndStr = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz)
            ->modify('+' . StockMutationService::NEAR_EXPIRY_DAYS . ' days')
            ->format('Y-m-d');

        $nearRow = $this->db->query(
            <<<'SQL'
            SELECT COUNT(DISTINCT sb.batch_id) AS total
            FROM stock_balances sb
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN batches b ON b.id = sb.batch_id
            INNER JOIN items i ON i.id = sb.item_id
            WHERE w.code = 'WH-RM'
              AND sb.qty_on_hand > 0
              AND i.item_type NOT IN ('FG', 'JASA')
              AND b.expired_date > ?
              AND b.expired_date <= ?
            SQL,
            [$todayStr, $nearEndStr]
        )->getRowArray();

        $queues = $this->loadOperationalQueues();

        return [
            'badges' => [
                'pending_spbb'   => $queues['pending_spbb'],
                'near_expiry'    => (int) ($nearRow['total'] ?? 0),
                'ready_dispatch' => $queues['ready_dispatch'],
                'pending_ir_rcv' => $queues['pending_ir_receipt'],
                'pending_rr'     => $queues['pending_return_receipt'],
            ],
            'notif_count' => $queues['total_queue'],
        ];
    }

    /**
     * Compute 7-day daily IN/OUT stock mutation trend for WH-RM or WH-FG.
     *
     * @return array<string, mixed>
     */
    public function getMutationTrend(string $warehouseCode = 'WH-RM'): array
    {
        $code = strtoupper(trim($warehouseCode));
        if (! in_array($code, self::TREND_WAREHOUSES, true)) {
            throw DomainValidationException::badRequest(
                'VAL-002',
                'Kode gudang tren mutasi tidak valid.',
                ['warehouse_code' => ['Nilai warehouse_code harus WH-RM atau WH-FG.']]
            );
        }

        $tz       = new DateTimeZone('Asia/Jakarta');
        $todayStr = $this->resolveTodayDate();
        $today    = DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz);

        $latestRow = $this->db->query(
            <<<'SQL'
            SELECT MAX((sl.created_at AT TIME ZONE 'Asia/Jakarta')::date) AS latest_date
            FROM stock_ledger sl
            INNER JOIN warehouses w ON w.id = sl.warehouse_id
            WHERE w.code = ?
            SQL,
            [$code]
        )->getRowArray();

        $latestDateStr = isset($latestRow['latest_date']) && is_string($latestRow['latest_date']) && $latestRow['latest_date'] !== ''
            ? $latestRow['latest_date']
            : null;

        $anchorEnd = $today;
        if ($latestDateStr !== null) {
            $latestDate = DateTimeImmutable::createFromFormat('!Y-m-d', $latestDateStr, $tz);
            if ($latestDate !== false) {
                $sevenDaysAgo = $today->modify('-6 days');
                if ($latestDate < $sevenDaysAgo || $latestDate > $today) {
                    $anchorEnd = $latestDate;
                }
            }
        }

        $startDate    = $anchorEnd->modify('-6 days');
        $startDateStr = $startDate->format('Y-m-d');
        $endDateStr   = $anchorEnd->format('Y-m-d');

        $dailyRows = $this->db->query(
            <<<'SQL'
            SELECT (sl.created_at AT TIME ZONE 'Asia/Jakarta')::date AS tx_date,
                   COALESCE(SUM(CASE WHEN sl.movement_type = 'IN' THEN sl.qty_change ELSE 0 END), 0) AS qty_in,
                   COALESCE(SUM(CASE WHEN sl.movement_type = 'OUT' THEN ABS(sl.qty_change) ELSE 0 END), 0) AS qty_out
            FROM stock_ledger sl
            INNER JOIN warehouses w ON w.id = sl.warehouse_id
            WHERE w.code = ?
              AND (sl.created_at AT TIME ZONE 'Asia/Jakarta')::date BETWEEN ? AND ?
            GROUP BY (sl.created_at AT TIME ZONE 'Asia/Jakarta')::date
            ORDER BY tx_date ASC
            SQL,
            [$code, $startDateStr, $endDateStr]
        )->getResultArray();

        $dailyMap = [];
        foreach ($dailyRows as $row) {
            $txDate = (string) ($row['tx_date'] ?? '');
            if ($txDate === '') {
                continue;
            }
            $dailyMap[$txDate] = [
                'qty_in'  => bcadd((string) ($row['qty_in'] ?? '0'), '0', 4),
                'qty_out' => bcadd((string) ($row['qty_out'] ?? '0'), '0', 4),
            ];
        }

        $unitLabel = 'PCS';
        if ($code === 'WH-RM') {
            $unitRows = $this->db->query(
                <<<'SQL'
                SELECT DISTINCT u.code AS unit_code
                FROM stock_ledger sl
                INNER JOIN warehouses w ON w.id = sl.warehouse_id
                INNER JOIN items i ON i.id = sl.item_id
                INNER JOIN units u ON u.id = i.unit_id
                WHERE w.code = ?
                  AND (sl.created_at AT TIME ZONE 'Asia/Jakarta')::date BETWEEN ? AND ?
                SQL,
                [$code, $startDateStr, $endDateStr]
            )->getResultArray();

            $unitCodes = array_values(array_filter(array_map(
                static fn (array $r): string => (string) ($r['unit_code'] ?? ''),
                $unitRows
            )));

            if (count($unitCodes) === 1) {
                $unitLabel = $unitCodes[0];
            } elseif (count($unitCodes) > 1) {
                $unitLabel = 'Unit';
            } else {
                $unitLabel = 'KG';
            }
        }

        $series   = [];
        $totalIn  = '0.0000';
        $totalOut = '0.0000';
        $maxVal   = '0.0000';

        for ($i = 0; $i < 7; $i++) {
            $day    = $startDate->modify('+' . $i . ' days');
            $ymd    = $day->format('Y-m-d');
            $qtyIn  = $dailyMap[$ymd]['qty_in'] ?? '0.0000';
            $qtyOut = $dailyMap[$ymd]['qty_out'] ?? '0.0000';

            $totalIn  = bcadd($totalIn, $qtyIn, 4);
            $totalOut = bcadd($totalOut, $qtyOut, 4);

            if (bccomp($qtyIn, $maxVal, 4) > 0) {
                $maxVal = $qtyIn;
            }
            if (bccomp($qtyOut, $maxVal, 4) > 0) {
                $maxVal = $qtyOut;
            }

            $series[] = [
                'date'    => $ymd,
                'label'   => $day->format('d/m'),
                'qty_in'  => $qtyIn,
                'qty_out' => $qtyOut,
            ];
        }

        $subtitlePrefix = $code === 'WH-RM'
            ? 'Perbandingan stok masuk (Receiving RM) dan keluar (SPBB FEFO)'
            : 'Perbandingan barang jadi masuk (IR Receipt) dan keluar (Delivery Order)';

        return [
            'warehouse_code'  => $code,
            'unit_label'      => $unitLabel,
            'start_date'      => $startDateStr,
            'end_date'        => $endDateStr,
            'total_in'        => $totalIn,
            'total_out'       => $totalOut,
            'max_value'       => $maxVal,
            'subtitle_prefix' => $subtitlePrefix,
            'days'            => $series,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadWarehouseSummary(): array
    {
        $rows = $this->db->query(
            <<<'SQL'
            SELECT w.code AS warehouse_code,
                   w.name AS warehouse_name,
                   u.code AS unit_code,
                   COALESCE(SUM(sb.qty_on_hand), 0) AS total_qty
            FROM stock_balances sb
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN items i ON i.id = sb.item_id
            INNER JOIN units u ON u.id = i.unit_id
            WHERE sb.qty_on_hand > 0
              AND i.item_type <> 'JASA'
            GROUP BY w.code, w.name, u.code
            ORDER BY w.code ASC, u.code ASC
            SQL
        )->getResultArray();

        $summary = [];
        foreach (self::ALL_WAREHOUSES as $code => $defaultName) {
            $summary[$code] = [
                'warehouse_code' => $code,
                'warehouse_name' => $defaultName,
                'total_qty'      => '0.0000',
                'unit_label'     => in_array($code, ['WH-FG', 'WH-DEFECT'], true) ? 'PCS' : 'KG',
                'unit_breakdown' => [],
            ];
        }

        foreach ($rows as $row) {
            $code = (string) ($row['warehouse_code'] ?? '');
            if (! isset($summary[$code])) {
                continue;
            }
            $qty      = bcadd((string) ($row['total_qty'] ?? '0'), '0', 4);
            $unitCode = (string) ($row['unit_code'] ?? '');
            $whName   = trim((string) ($row['warehouse_name'] ?? ''));

            if ($whName !== '') {
                $summary[$code]['warehouse_name'] = $whName;
            }

            $summary[$code]['total_qty'] = bcadd($summary[$code]['total_qty'], $qty, 4);
            if ($unitCode !== '') {
                $prev = $summary[$code]['unit_breakdown'][$unitCode] ?? '0.0000';
                $summary[$code]['unit_breakdown'][$unitCode] = bcadd($prev, $qty, 4);
            }
        }

        foreach ($summary as $code => &$entry) {
            $units = array_keys($entry['unit_breakdown']);
            if (count($units) === 1) {
                $entry['unit_label'] = $units[0];
            } elseif (count($units) > 1) {
                $entry['unit_label'] = 'Unit';
            }
        }
        unset($entry);

        return $summary;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadWhRmBalances(): array
    {
        return $this->db->query(
            <<<'SQL'
            SELECT sb.id AS balance_id,
                   sb.batch_id,
                   b.batch_number,
                   b.expired_date,
                   sb.item_id,
                   i.code AS item_code,
                   i.name AS item_name,
                   i.item_type,
                   u.code AS unit_code,
                   wl.code AS location_code,
                   wl.name AS location_name,
                   sb.qty_on_hand
            FROM stock_balances sb
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN warehouse_locations wl ON wl.id = sb.location_id
            INNER JOIN batches b ON b.id = sb.batch_id
            INNER JOIN items i ON i.id = sb.item_id
            INNER JOIN units u ON u.id = i.unit_id
            WHERE w.code = 'WH-RM'
              AND sb.qty_on_hand > 0
              AND i.item_type NOT IN ('FG', 'JASA')
            ORDER BY b.expired_date ASC NULLS LAST, sb.id ASC
            SQL
        )->getResultArray();
    }

    /**
     * Build WH-RM monitoring rows, FEFO ranks, counts, and donut proportions.
     *
     * @param list<array<string, mixed>> $rawRows
     *
     * @return array<string, mixed>
     */
    private function buildWhRmMonitoring(array $rawRows, string $todayStr, DateTimeImmutable $today): array
    {
        $tz            = new DateTimeZone('Asia/Jakarta');
        $rows          = [];
        $distinctBatch = [
            StockMutationService::AGE_AKTIF       => [],
            StockMutationService::AGE_NEAR_EXPIRY => [],
            StockMutationService::AGE_EXPIRED     => [],
        ];
        $rowCounts = [
            'all'                                 => 0,
            StockMutationService::AGE_NEAR_EXPIRY => 0,
            StockMutationService::AGE_EXPIRED     => 0,
            StockMutationService::AGE_AKTIF       => 0,
        ];

        $fefoCounter = 0;

        foreach ($rawRows as $raw) {
            $batchId     = (int) $raw['batch_id'];
            $expiredDate = (string) ($raw['expired_date'] ?? '');
            $ageStatus   = $expiredDate !== ''
                ? $this->stockMutation->classifyBatchAge($expiredDate, $todayStr)
                : StockMutationService::AGE_AKTIF;

            $daysRemaining = null;
            $expFormatted  = '-';
            if ($expiredDate !== '') {
                $expObj = DateTimeImmutable::createFromFormat('!Y-m-d', $expiredDate, $tz);
                if ($expObj !== false) {
                    $daysRemaining = (int) $today->diff($expObj)->format('%r%a');
                    $expFormatted  = $expObj->format('d/m/Y');
                }
            }

            $fefoRank   = null;
            $keterangan = 'Siap pakai';
            if ($ageStatus === StockMutationService::AGE_NEAR_EXPIRY) {
                $fefoCounter++;
                $fefoRank   = $fefoCounter;
                $keterangan = 'Prioritas FEFO #' . $fefoRank;
            } elseif ($ageStatus === StockMutationService::AGE_EXPIRED) {
                $keterangan = 'Tidak dapat dikeluarkan';
            }

            $distinctBatch[$ageStatus][$batchId] = true;
            $rowCounts['all']++;
            $rowCounts[$ageStatus]++;

            $rows[] = [
                'balance_id'             => (int) $raw['balance_id'],
                'batch_id'               => $batchId,
                'batch_number'           => (string) $raw['batch_number'],
                'item_id'                => (int) $raw['item_id'],
                'item_code'              => (string) $raw['item_code'],
                'item_name'              => (string) $raw['item_name'],
                'location_code'          => (string) $raw['location_code'],
                'location_name'          => (string) $raw['location_name'],
                'qty_on_hand'            => bcadd((string) $raw['qty_on_hand'], '0', 4),
                'unit_code'              => (string) $raw['unit_code'],
                'expired_date'           => $expiredDate,
                'expired_date_formatted' => $expFormatted,
                'days_remaining'         => $daysRemaining,
                'age_status'             => $ageStatus,
                'fefo_rank'              => $fefoRank,
                'keterangan'             => $keterangan,
            ];
        }

        $aktifCount      = count($distinctBatch[StockMutationService::AGE_AKTIF]);
        $nearExpiryCount = count($distinctBatch[StockMutationService::AGE_NEAR_EXPIRY]);
        $expiredCount    = count($distinctBatch[StockMutationService::AGE_EXPIRED]);
        $totalBatches    = $aktifCount + $nearExpiryCount + $expiredCount;

        $pcts = $this->computePercentages([$aktifCount, $nearExpiryCount, $expiredCount]);

        return [
            'rows'               => $rows,
            'usable_batch_count' => $aktifCount + $nearExpiryCount,
            'counts'             => [
                'all'                                 => $rowCounts['all'],
                StockMutationService::AGE_NEAR_EXPIRY => $nearExpiryCount,
                StockMutationService::AGE_EXPIRED     => $expiredCount,
                StockMutationService::AGE_AKTIF       => $aktifCount,
            ],
            'age_proportion'     => [
                'aktif_count'       => $aktifCount,
                'near_expiry_count' => $nearExpiryCount,
                'expired_count'     => $expiredCount,
                'total_batches'     => $totalBatches,
                'aktif_pct'         => $pcts[0],
                'near_expiry_pct'   => $pcts[1],
                'expired_pct'       => $pcts[2],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadWhDefectComposition(): array
    {
        $row = $this->db->query(
            <<<'SQL'
            SELECT
                COALESCE(SUM(CASE WHEN b.reject_disposition = 'SIAP_JUAL_REJECT' THEN sb.qty_on_hand ELSE 0 END), 0) AS siap_jual_qty,
                COALESCE(SUM(CASE WHEN b.reject_disposition <> 'SIAP_JUAL_REJECT' THEN sb.qty_on_hand ELSE 0 END), 0) AS pending_qc_qty,
                COALESCE(SUM(sb.qty_on_hand), 0) AS total_qty
            FROM stock_balances sb
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN batches b ON b.id = sb.batch_id
            WHERE w.code = 'WH-DEFECT'
              AND sb.qty_on_hand > 0
            SQL
        )->getRowArray();

        $siapJualQty  = bcadd((string) ($row['siap_jual_qty'] ?? '0'), '0', 4);
        $pendingQcQty = bcadd((string) ($row['pending_qc_qty'] ?? '0'), '0', 4);
        $totalQty     = bcadd((string) ($row['total_qty'] ?? '0'), '0', 4);

        $pcts = $this->computePercentages([(float) $siapJualQty, (float) $pendingQcQty]);

        return [
            'total_qty'      => $totalQty,
            'siap_jual_qty'  => $siapJualQty,
            'pending_qc_qty' => $pendingQcQty,
            'siap_jual_pct'  => $pcts[0],
            'pending_qc_pct' => $pcts[1],
        ];
    }

    /**
     * @return array<string, int>
     */
    private function loadOperationalQueues(): array
    {
        $spbbRow = $this->db->query(
            "SELECT COUNT(*) AS total FROM spbb_documents WHERE status = 'Requested'"
        )->getRowArray();

        $irPendingRow = $this->db->query(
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
                ) AS total
            SQL
        )->getRowArray();

        $doRow = $this->db->query(
            "SELECT COUNT(*) AS total FROM delivery_orders WHERE status = 'Siap Kirim'"
        )->getRowArray();

        $retRow = $this->db->query(
            <<<'SQL'
            SELECT COUNT(*) AS total
            FROM sales_returns sr
            WHERE sr.status = 'Approved'
              AND NOT EXISTS (
                  SELECT 1
                  FROM return_receipts rr
                  WHERE rr.sales_return_id = sr.id
              )
            SQL
        )->getRowArray();

        $pendingSpbb         = (int) ($spbbRow['total'] ?? 0);
        $pendingIrReceipt    = (int) ($irPendingRow['total'] ?? 0);
        $readyDispatch       = (int) ($doRow['total'] ?? 0);
        $pendingReturnReceipt = (int) ($retRow['total'] ?? 0);

        return [
            'pending_spbb'           => $pendingSpbb,
            'pending_ir_receipt'     => $pendingIrReceipt,
            'ready_dispatch'         => $readyDispatch,
            'pending_return_receipt' => $pendingReturnReceipt,
            'total_queue'            => $pendingSpbb + $pendingIrReceipt + $readyDispatch + $pendingReturnReceipt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadWhFgAllocations(): array
    {
        $rows = $this->db->query(
            <<<'SQL'
            SELECT sb.sales_order_id,
                   so.so_number,
                   c.name AS customer_name,
                   COALESCE(SUM(sb.qty_on_hand), 0) AS qty_locked
            FROM stock_balances sb
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN sales_orders so ON so.id = sb.sales_order_id
            INNER JOIN customers c ON c.id = so.customer_id
            WHERE w.code = 'WH-FG'
              AND sb.qty_on_hand > 0
              AND sb.sales_order_id IS NOT NULL
            GROUP BY sb.sales_order_id, so.so_number, c.name
            ORDER BY qty_locked DESC, so.so_number ASC
            SQL
        )->getResultArray();

        $totalLocked = '0.0000';
        $maxQty      = '0.0000';

        foreach ($rows as $r) {
            $q           = bcadd((string) ($r['qty_locked'] ?? '0'), '0', 4);
            $totalLocked = bcadd($totalLocked, $q, 4);
            if (bccomp($q, $maxQty, 4) > 0) {
                $maxQty = $q;
            }
        }

        $allocations = [];
        foreach ($rows as $r) {
            $q        = bcadd((string) ($r['qty_locked'] ?? '0'), '0', 4);
            $widthPct = bccomp($maxQty, '0.0000', 4) > 0
                ? (int) round(((float) $q / (float) $maxQty) * 100)
                : 0;

            $allocations[] = [
                'sales_order_id' => (int) $r['sales_order_id'],
                'so_number'      => (string) $r['so_number'],
                'customer_name'  => (string) $r['customer_name'],
                'qty_locked'     => $q,
                'width_pct'      => max(0, min(100, $widthPct)),
            ];
        }

        return [
            'total_qty_locked' => $totalLocked,
            'so_count'         => count($allocations),
            'rows'             => $allocations,
        ];
    }

    private function resolveTodayDate(): string
    {
        if ($this->clockDate !== null && trim($this->clockDate) !== '') {
            return trim($this->clockDate);
        }

        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    }

    /**
     * Compute integer percentages summing to 100 when total > 0.
     *
     * @param list<int|float> $values
     *
     * @return list<int>
     */
    private function computePercentages(array $values): array
    {
        $total = array_sum($values);
        if ($total <= 0) {
            return array_fill(0, count($values), 0);
        }

        $rounded = [];
        $remain  = 100;
        $lastIdx = count($values) - 1;

        foreach ($values as $idx => $val) {
            if ($idx === $lastIdx) {
                $rounded[] = max(0, $remain);
                break;
            }
            $pct       = (int) round(($val / $total) * 100);
            $pct       = max(0, min($remain, $pct));
            $rounded[] = $pct;
            $remain   -= $pct;
        }

        return $rounded;
    }
}

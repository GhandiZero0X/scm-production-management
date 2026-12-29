<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Support\D2ValidationHelper;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Rekap Saldo Batch (Domain D2, read-only).
 * Menggabungkan posisi saldo aktual dari stock_balances, agregat mutasi IN/OUT dari stock_ledger,
 * status umur batch bahan baku (WH-RM & sisa WH-PROD), serta kunci SO (WH-FG) / disposisi (WH-DEFECT).
 */
class BatchBalanceRecapService
{
    /**
     * @var list<string>
     */
    private const VALID_WAREHOUSE_CODES = ['WH-RM', 'WH-PROD', 'WH-FG', 'WH-DEFECT'];

    /**
     * @var list<string>
     */
    private const VALID_AGE_STATUSES = [
        StockMutationService::AGE_AKTIF,
        StockMutationService::AGE_NEAR_EXPIRY,
        StockMutationService::AGE_EXPIRED,
    ];

    /**
     * @var list<string>
     */
    private const VALID_DISPOSITIONS = ['NONE', 'SIAP_JUAL_REJECT'];

    /**
     * @var array<string, string>
     */
    private const SOURCE_LABELS = [
        'RECEIVING_RM'   => 'Receiving RM',
        'IR_RECEIPT'     => 'IR Receipt',
        'RETURN_RECEIPT' => 'Return Receipt',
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
     * @param array<string, mixed> $filter
     *
     * @return array<string, mixed>
     */
    public function getBatchRecap(array $filter = []): array
    {
        $page    = max(1, (int) ($filter['page'] ?? 1));
        $perPage = min(200, max(1, (int) ($filter['per_page'] ?? 25)));
        $offset  = ($page - 1) * $perPage;

        $tz         = new DateTimeZone('Asia/Jakarta');
        $todayStr   = $this->clockDate ?? (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $nearEndStr = (DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz))
            ->modify('+' . StockMutationService::NEAR_EXPIRY_DAYS . ' days')
            ->format('Y-m-d');

        $rawWarehouse = strtoupper(trim((string) ($filter['warehouse_code'] ?? '')));
        $warehouseCode = ($rawWarehouse === '' || $rawWarehouse === 'ALL') ? '' : $rawWarehouse;
        if ($warehouseCode !== '' && ! in_array($warehouseCode, self::VALID_WAREHOUSE_CODES, true)) {
            $msg = D2ValidationHelper::msg('param_warehouse_invalid', [], 'Parameter kode gudang tidak valid. Pilih WH-RM, WH-PROD, WH-FG, atau WH-DEFECT.');
            throw DomainValidationException::badRequest('VAL-002', $msg, ['warehouse_code' => [$msg]]);
        }

        $search = trim((string) ($filter['search'] ?? $filter['q'] ?? ''));

        $rawAgeStatus = strtoupper(str_replace('-', '_', trim((string) ($filter['age_status'] ?? ''))));
        $ageStatus    = ($rawAgeStatus === '' || $rawAgeStatus === 'ALL') ? '' : $rawAgeStatus;
        if ($ageStatus !== '' && ! in_array($ageStatus, self::VALID_AGE_STATUSES, true)) {
            $msg = D2ValidationHelper::msg('param_age_status_invalid', [], 'Parameter status umur tidak valid. Pilih AKTIF, NEAR_EXPIRY, atau EXPIRED.');
            throw DomainValidationException::badRequest('VAL-002', $msg, ['age_status' => [$msg]]);
        }

        $rawDisposition    = strtoupper(trim((string) ($filter['reject_disposition'] ?? '')));
        $rejectDisposition = ($rawDisposition === '' || $rawDisposition === 'ALL') ? '' : $rawDisposition;
        if ($rejectDisposition !== '' && ! in_array($rejectDisposition, self::VALID_DISPOSITIONS, true)) {
            $msg = D2ValidationHelper::msg('param_disposition_invalid', [], 'Parameter disposisi reject tidak valid. Pilih NONE atau SIAP_JUAL_REJECT.');
            throw DomainValidationException::badRequest('VAL-002', $msg, ['reject_disposition' => [$msg]]);
        }

        $nonWarehouseWhere  = ["i.item_type <> 'JASA'"];
        $nonWarehouseParams = [];

        if ($search !== '') {
            $like                 = '%' . $search . '%';
            $nonWarehouseWhere[]  = "(b.batch_number ILIKE ? OR i.code ILIKE ? OR i.name ILIKE ? OR COALESCE(so.so_number, '') ILIKE ?)";
            $nonWarehouseParams[] = $like;
            $nonWarehouseParams[] = $like;
            $nonWarehouseParams[] = $like;
            $nonWarehouseParams[] = $like;
        }

        if ($ageStatus !== '') {
            $nonWarehouseWhere[] = "b.source_type = 'RECEIVING_RM' AND w.code IN ('WH-RM', 'WH-PROD')";
            if ($ageStatus === StockMutationService::AGE_EXPIRED) {
                $nonWarehouseWhere[]  = 'b.expired_date <= ?';
                $nonWarehouseParams[] = $todayStr;
            } elseif ($ageStatus === StockMutationService::AGE_NEAR_EXPIRY) {
                $nonWarehouseWhere[]  = 'b.expired_date > ? AND b.expired_date <= ?';
                $nonWarehouseParams[] = $todayStr;
                $nonWarehouseParams[] = $nearEndStr;
            } else {
                $nonWarehouseWhere[]  = 'b.expired_date > ?';
                $nonWarehouseParams[] = $nearEndStr;
            }
        }

        if ($rejectDisposition !== '') {
            $nonWarehouseWhere[]  = "w.code = 'WH-DEFECT' AND b.reject_disposition = ?";
            $nonWarehouseParams[] = $rejectDisposition;
        }

        $nonWarehouseWhereSql = implode(' AND ', $nonWarehouseWhere);

        // Counter real-time untuk 5 Warehouse Filter Pills (mempertahankan filter selain warehouse_code)
        $countRows = $this->db->query(
            <<<SQL
            SELECT w.code AS warehouse_code, COUNT(*) AS row_count
            FROM stock_balances sb
            INNER JOIN items i ON i.id = sb.item_id
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN batches b ON b.id = sb.batch_id
            LEFT JOIN sales_orders so ON so.id = sb.sales_order_id
            WHERE {$nonWarehouseWhereSql}
            GROUP BY w.code
            SQL,
            $nonWarehouseParams
        )->getResultArray();

        $warehouseCounts = [
            'ALL'       => 0,
            'WH-RM'     => 0,
            'WH-PROD'   => 0,
            'WH-FG'     => 0,
            'WH-DEFECT' => 0,
        ];

        foreach ($countRows as $cRow) {
            $wCode = strtoupper((string) ($cRow['warehouse_code'] ?? ''));
            $cnt   = (int) ($cRow['row_count'] ?? 0);
            if (array_key_exists($wCode, $warehouseCounts)) {
                $warehouseCounts[$wCode] = $cnt;
            }
        }
        $warehouseCounts['ALL'] = $warehouseCounts['WH-RM']
            + $warehouseCounts['WH-PROD']
            + $warehouseCounts['WH-FG']
            + $warehouseCounts['WH-DEFECT'];

        $where  = $nonWarehouseWhere;
        $params = $nonWarehouseParams;
        if ($warehouseCode !== '') {
            $where[]  = 'w.code = ?';
            $params[] = $warehouseCode;
        }
        $whereSql = implode(' AND ', $where);

        $totalRow = $this->db->query(
            <<<SQL
            SELECT COUNT(*) AS total
            FROM stock_balances sb
            INNER JOIN items i ON i.id = sb.item_id
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN batches b ON b.id = sb.batch_id
            LEFT JOIN sales_orders so ON so.id = sb.sales_order_id
            WHERE {$whereSql}
            SQL,
            $params
        )->getRowArray();

        $total = (int) ($totalRow['total'] ?? 0);

        $rows = $this->db->query(
            <<<SQL
            SELECT sb.id AS balance_id,
                   sb.item_id,
                   i.code AS item_code,
                   i.name AS item_name,
                   i.item_type,
                   u.code AS unit_code,
                   u.name AS unit_name,
                   sb.warehouse_id,
                   w.code AS warehouse_code,
                   w.name AS warehouse_name,
                   sb.location_id,
                   wl.code AS location_code,
                   wl.name AS location_name,
                   sb.batch_id,
                   b.batch_number,
                   b.source_type,
                   b.expired_date,
                   b.reject_disposition,
                   sb.sales_order_id,
                   so.so_number,
                   COALESCE(sl_agg.total_in, 0) AS total_in,
                   COALESCE(sl_agg.total_out, 0) AS total_out,
                   sb.qty_on_hand,
                   sb.updated_at
            FROM stock_balances sb
            INNER JOIN items i ON i.id = sb.item_id
            INNER JOIN units u ON u.id = i.unit_id
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN warehouse_locations wl ON wl.id = sb.location_id
            INNER JOIN batches b ON b.id = sb.batch_id
            LEFT JOIN sales_orders so ON so.id = sb.sales_order_id
            LEFT JOIN (
                SELECT item_id,
                       warehouse_id,
                       location_id,
                       batch_id,
                       sales_order_id,
                       COALESCE(SUM(CASE WHEN movement_type = 'IN' THEN qty_change ELSE 0 END), 0) AS total_in,
                       COALESCE(SUM(CASE WHEN movement_type = 'OUT' THEN ABS(qty_change) ELSE 0 END), 0) AS total_out
                FROM stock_ledger
                GROUP BY item_id, warehouse_id, location_id, batch_id, sales_order_id
            ) sl_agg ON sl_agg.item_id = sb.item_id
                    AND sl_agg.warehouse_id = sb.warehouse_id
                    AND sl_agg.location_id = sb.location_id
                    AND sl_agg.batch_id = sb.batch_id
                    AND sl_agg.sales_order_id IS NOT DISTINCT FROM sb.sales_order_id
            WHERE {$whereSql}
            ORDER BY
                CASE
                    WHEN b.source_type = 'RECEIVING_RM' AND w.code IN ('WH-RM', 'WH-PROD') AND b.expired_date <= ? THEN 0
                    WHEN b.source_type = 'RECEIVING_RM' AND w.code IN ('WH-RM', 'WH-PROD') AND b.expired_date > ? AND b.expired_date <= ? THEN 1
                    ELSE 2
                END ASC,
                CASE w.code
                    WHEN 'WH-RM' THEN 1
                    WHEN 'WH-PROD' THEN 2
                    WHEN 'WH-FG' THEN 3
                    WHEN 'WH-DEFECT' THEN 4
                    ELSE 5
                END ASC,
                b.expired_date ASC NULLS LAST,
                b.batch_number ASC,
                sb.id ASC
            LIMIT ? OFFSET ?
            SQL,
            array_merge($params, [$todayStr, $todayStr, $nearEndStr, $perPage, $offset])
        )->getResultArray();

        $items = [];
        foreach ($rows as $row) {
            $whCode     = (string) $row['warehouse_code'];
            $sourceType = (string) $row['source_type'];
            $dispCode   = (string) $row['reject_disposition'];
            $soNumber   = $row['so_number'] !== null ? (string) $row['so_number'] : null;

            $totalIn    = bcadd((string) $row['total_in'], '0', 4);
            $totalOut   = bcadd((string) $row['total_out'], '0', 4);
            $saldoAkhir = bcadd((string) $row['qty_on_hand'], '0', 4);
            $isBalanced = bccomp(bcsub($totalIn, $totalOut, 4), $saldoAkhir, 4) === 0;

            // Aturan Status Umur (FR-D2-05): hanya untuk batch bahan baku (RECEIVING_RM) di WH-RM & WH-PROD
            $rowAgeStatus = null;
            if (
                $sourceType === 'RECEIVING_RM'
                && in_array($whCode, ['WH-RM', 'WH-PROD'], true)
                && $row['expired_date'] !== null
                && trim((string) $row['expired_date']) !== ''
            ) {
                $rowAgeStatus = $this->stockMutation->classifyBatchAge((string) $row['expired_date'], $todayStr);
            }

            $ageStatusLabel = match ($rowAgeStatus) {
                StockMutationService::AGE_EXPIRED     => 'Expired',
                StockMutationService::AGE_NEAR_EXPIRY => 'Near-Expiry',
                StockMutationService::AGE_AKTIF       => 'Aktif',
                default                               => '-',
            };

            // Aturan Kolom Sales Order / Disposisi
            if ($whCode === 'WH-FG') {
                if ($soNumber !== null && $soNumber !== '') {
                    $soDispType  = 'SO_LOCK';
                    $soDispLabel = $soNumber;
                } else {
                    $soDispType  = 'NONE';
                    $soDispLabel = '-';
                }
            } elseif ($whCode === 'WH-DEFECT') {
                if ($dispCode === 'SIAP_JUAL_REJECT') {
                    $soDispType  = 'REJECT_READY';
                    $soDispLabel = 'Siap Jual Reject';
                } else {
                    $soDispType  = 'REJECT_PENDING_QC';
                    $soDispLabel = 'Menunggu QC';
                }
            } else {
                $soDispType  = 'NONE';
                $soDispLabel = '-';
            }

            $items[] = [
                'balance_id'           => (int) $row['balance_id'],
                'item_id'              => (int) $row['item_id'],
                'item_code'            => (string) $row['item_code'],
                'item_name'            => (string) $row['item_name'],
                'item_type'            => (string) $row['item_type'],
                'unit_code'            => (string) $row['unit_code'],
                'unit_name'            => (string) $row['unit_name'],
                'warehouse_id'         => (int) $row['warehouse_id'],
                'warehouse_code'       => $whCode,
                'warehouse_name'       => (string) $row['warehouse_name'],
                'location_id'          => (int) $row['location_id'],
                'location_code'        => (string) $row['location_code'],
                'location_name'        => (string) $row['location_name'],
                'batch_id'             => (int) $row['batch_id'],
                'batch_number'         => (string) $row['batch_number'],
                'source_type'          => $sourceType,
                'source_label'         => self::SOURCE_LABELS[$sourceType] ?? $sourceType,
                'expired_date'         => $row['expired_date'] !== null ? (string) $row['expired_date'] : null,
                'age_status'           => $rowAgeStatus,
                'age_status_label'     => $ageStatusLabel,
                'reject_disposition'   => $dispCode,
                'sales_order_id'       => $row['sales_order_id'] !== null ? (int) $row['sales_order_id'] : null,
                'so_number'            => $soNumber,
                'so_disposition_type'  => $soDispType,
                'so_disposition_label' => $soDispLabel,
                'total_in'             => $totalIn,
                'total_out'            => $totalOut,
                'saldo_akhir'          => $saldoAkhir,
                'qty_on_hand'          => $saldoAkhir,
                'is_balanced'          => $isBalanced,
                'updated_at'           => $this->formatIsoWib((string) $row['updated_at']),
            ];
        }

        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 0;
        $itemGroups = self::groupBatchesByItem($items);

        return [
            'items'            => $items,
            'item_groups'      => $itemGroups,
            'warehouse_counts' => $warehouseCounts,
            'filters'          => [
                'warehouse_code'     => $warehouseCode,
                'search'             => $search,
                'age_status'         => $ageStatus !== '' ? strtolower($ageStatus) : 'all',
                'reject_disposition' => $rejectDisposition !== '' ? $rejectDisposition : 'all',
            ],
            'as_of_date' => $todayStr,
            'pagination' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => $totalPages,
                'from'        => $total > 0 ? ($offset + 1) : 0,
                'to'          => min($total, $offset + count($items)),
            ],
        ];
    }

    /**
     * Mengelompokkan baris saldo batch berdasarkan item_id dengan agregasi presisi desimal (bcadd).
     *
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    public static function groupBatchesByItem(array $items): array
    {
        $groups = [];

        foreach ($items as $row) {
            $itemId = (int) ($row['item_id'] ?? 0);
            if (! isset($groups[$itemId])) {
                $groups[$itemId] = [
                    'item_id'              => $itemId,
                    'item_code'            => (string) ($row['item_code'] ?? ''),
                    'item_name'            => (string) ($row['item_name'] ?? ''),
                    'item_type'            => (string) ($row['item_type'] ?? ''),
                    'unit_code'            => (string) ($row['unit_code'] ?? ''),
                    'batch_count'          => 0,
                    'total_in'             => '0.0000',
                    'total_out'            => '0.0000',
                    'total_ending_balance' => '0.0000',
                    'expired_count'        => 0,
                    'near_expiry_count'    => 0,
                    'batches'              => [],
                ];
            }

            $inVal    = bcadd((string) ($row['total_in'] ?? '0'), '0', 4);
            $outVal   = bcadd((string) ($row['total_out'] ?? '0'), '0', 4);
            $saldoVal = bcadd((string) ($row['saldo_akhir'] ?? ($row['qty_on_hand'] ?? '0')), '0', 4);

            $groups[$itemId]['batch_count']++;
            $groups[$itemId]['total_in']             = bcadd($groups[$itemId]['total_in'], $inVal, 4);
            $groups[$itemId]['total_out']            = bcadd($groups[$itemId]['total_out'], $outVal, 4);
            $groups[$itemId]['total_ending_balance'] = bcadd($groups[$itemId]['total_ending_balance'], $saldoVal, 4);

            $ageStatus = $row['age_status'] ?? null;
            if ($ageStatus === StockMutationService::AGE_EXPIRED) {
                $groups[$itemId]['expired_count']++;
            } elseif ($ageStatus === StockMutationService::AGE_NEAR_EXPIRY) {
                $groups[$itemId]['near_expiry_count']++;
            }

            $groups[$itemId]['batches'][] = $row;
        }

        // Urutkan detail batch di setiap grup secara FEFO (expired_date ASC, batch_number ASC)
        foreach ($groups as &$group) {
            usort($group['batches'], static function (array $a, array $b): int {
                $expA = (string) ($a['expired_date'] ?? '9999-12-31');
                $expB = (string) ($b['expired_date'] ?? '9999-12-31');
                if ($expA === '') {
                    $expA = '9999-12-31';
                }
                if ($expB === '') {
                    $expB = '9999-12-31';
                }
                $cmp = strcmp($expA, $expB);
                if ($cmp !== 0) {
                    return $cmp;
                }

                return strcmp((string) ($a['batch_number'] ?? ''), (string) ($b['batch_number'] ?? ''));
            });
        }
        unset($group);

        $groupList = array_values($groups);

        // Prioritaskan item dengan batch Expired / Near-Expiry, lalu urutkan berdasarkan item_code ASC
        usort($groupList, static function (array $a, array $b): int {
            $prioA = $a['expired_count'] > 0 ? 0 : ($a['near_expiry_count'] > 0 ? 1 : 2);
            $prioB = $b['expired_count'] > 0 ? 0 : ($b['near_expiry_count'] > 0 ? 1 : 2);
            if ($prioA !== $prioB) {
                return $prioA <=> $prioB;
            }

            return strcmp($a['item_code'], $b['item_code']);
        });

        return $groupList;
    }

    private function formatIsoWib(string $timestamp): string
    {
        return \App\Libraries\AppClock::toIsoWib($timestamp) ?? $timestamp;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Support\D2ValidationHelper;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * API-15: Read-only query for stock balances with batch age classification,
 * ledger IN/OUT totals, and FEFO sorting.
 */
class StockBalanceQueryService implements StockBalanceQueryServiceInterface
{
    /**
     * @var list<string>
     */
    private const VALID_WAREHOUSE_CODES = ['WH-RM', 'WH-PROD', 'WH-FG', 'WH-DEFECT'];

    /**
     * @var list<string>
     */
    private const VALID_DISPOSITIONS = ['NONE', 'SIAP_JUAL_REJECT'];

    /**
     * @var list<string>
     */
    private const VALID_AGE_STATUSES = [
        StockMutationService::AGE_AKTIF,
        StockMutationService::AGE_NEAR_EXPIRY,
        StockMutationService::AGE_EXPIRED,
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
    public function getAvailableBalances(array $filter = []): array
    {
        $page    = max(1, (int) ($filter['page'] ?? 1));
        $perPage = min(200, max(1, (int) ($filter['per_page'] ?? 25)));
        $offset  = ($page - 1) * $perPage;

        $includeExpiryStatus = ! array_key_exists('include_expiry_status', $filter)
            || filter_var($filter['include_expiry_status'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false;

        $tz         = new DateTimeZone('Asia/Jakarta');
        $todayStr   = $this->clockDate ?? (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $nearEndStr = (DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz))
            ->modify('+' . StockMutationService::NEAR_EXPIRY_DAYS . ' days')
            ->format('Y-m-d');

        $where  = ["i.item_type <> 'JASA'"];
        $params = [];

        $warehouseCode = null;
        if (! empty($filter['warehouse_code'])) {
            $warehouseCode = strtoupper(trim((string) $filter['warehouse_code']));
            if (! in_array($warehouseCode, self::VALID_WAREHOUSE_CODES, true)) {
                $msg = D2ValidationHelper::msg('param_warehouse_invalid', [], 'Parameter kode gudang tidak valid. Pilih WH-RM, WH-PROD, WH-FG, atau WH-DEFECT.');
                throw DomainValidationException::badRequest('VAL-002', $msg, ['warehouse_code' => [$msg]]);
            }
            $where[]  = 'w.code = ?';
            $params[] = $warehouseCode;
        }

        if (! empty($filter['warehouse_id'])) {
            $where[]  = 'sb.warehouse_id = ?';
            $params[] = (int) $filter['warehouse_id'];
        }

        if (! empty($filter['location_id'])) {
            $where[]  = 'sb.location_id = ?';
            $params[] = (int) $filter['location_id'];
        }

        $itemId = null;
        if (! empty($filter['item_id'])) {
            $itemId   = (int) $filter['item_id'];
            $where[]  = 'sb.item_id = ?';
            $params[] = $itemId;
        }

        if (! empty($filter['item_type'])) {
            $itemType = strtoupper(trim((string) $filter['item_type']));
            if (! in_array($itemType, ['FG', 'RM', 'QC_CONSUMABLE'], true)) {
                $msg = D2ValidationHelper::msg('param_item_type_invalid', [], 'Parameter tipe item tidak valid. Pilih FG, RM, atau QC_CONSUMABLE.');
                throw DomainValidationException::badRequest('VAL-002', $msg, ['item_type' => [$msg]]);
            }
            $where[]  = 'i.item_type = ?';
            $params[] = $itemType;
        }

        if (! empty($filter['batch_id'])) {
            $where[]  = 'sb.batch_id = ?';
            $params[] = (int) $filter['batch_id'];
        }

        $salesOrderId = null;
        if (! empty($filter['sales_order_id'])) {
            $salesOrderId = (int) $filter['sales_order_id'];
            $where[]      = 'sb.sales_order_id = ?';
            $params[]     = $salesOrderId;
        }

        if (! empty($filter['reject_disposition'])) {
            $disposition = strtoupper(trim((string) $filter['reject_disposition']));
            if (! in_array($disposition, self::VALID_DISPOSITIONS, true)) {
                $msg = D2ValidationHelper::msg('param_disposition_invalid', [], 'Parameter disposisi reject tidak valid. Pilih NONE atau SIAP_JUAL_REJECT.');
                throw DomainValidationException::badRequest('VAL-002', $msg, ['reject_disposition' => [$msg]]);
            }
            $where[]  = 'b.reject_disposition = ?';
            $params[] = $disposition;
        }

        if (! empty($filter['age_status'])) {
            $ageStatus = strtoupper(trim((string) $filter['age_status']));
            if (! in_array($ageStatus, self::VALID_AGE_STATUSES, true)) {
                $msg = D2ValidationHelper::msg('param_age_status_invalid', [], 'Parameter status umur tidak valid. Pilih AKTIF, NEAR_EXPIRY, atau EXPIRED.');
                throw DomainValidationException::badRequest('VAL-002', $msg, ['age_status' => [$msg]]);
            }
            if ($ageStatus === StockMutationService::AGE_EXPIRED) {
                $where[]  = 'b.expired_date <= ?';
                $params[] = $todayStr;
            } elseif ($ageStatus === StockMutationService::AGE_NEAR_EXPIRY) {
                $where[]  = 'b.expired_date > ? AND b.expired_date <= ?';
                $params[] = $todayStr;
                $params[] = $nearEndStr;
            } else {
                $where[]  = 'b.expired_date > ?';
                $params[] = $nearEndStr;
            }
        }

        $search = trim((string) ($filter['q'] ?? $filter['batch_number'] ?? ''));
        if ($search !== '') {
            $like     = '%' . $search . '%';
            $where[]  = "(b.batch_number ILIKE ? OR i.code ILIKE ? OR i.name ILIKE ? OR COALESCE(so.so_number, '') ILIKE ?)";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if (! isset($filter['include_zero']) || ! filter_var($filter['include_zero'], FILTER_VALIDATE_BOOLEAN)) {
            $where[] = 'sb.qty_on_hand > 0';
        }

        if (isset($filter['exclude_expired']) && filter_var($filter['exclude_expired'], FILTER_VALIDATE_BOOLEAN)) {
            $where[]  = '(b.expired_date IS NULL OR b.expired_date > ?)';
            $params[] = $todayStr;
        }

        $whereSql = implode(' AND ', $where);

        $summaryRow = $this->db->query(
            <<<SQL
            SELECT COUNT(*) AS total,
                   COALESCE(SUM(sb.qty_on_hand), 0) AS total_qty_on_hand
            FROM stock_balances sb
            INNER JOIN items i ON i.id = sb.item_id
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN batches b ON b.id = sb.batch_id
            LEFT JOIN sales_orders so ON so.id = sb.sales_order_id
            WHERE {$whereSql}
            SQL,
            $params
        )->getRowArray();

        $total          = (int) ($summaryRow['total'] ?? 0);
        $totalQtyOnHand = bcadd((string) ($summaryRow['total_qty_on_hand'] ?? '0'), '0', 4);

        $rows = $this->db->query(
            <<<SQL
            SELECT sb.id, sb.item_id, i.code AS item_code, i.name AS item_name, i.item_type,
                   u.code AS unit_code, u.name AS unit_name,
                   sb.warehouse_id, w.code AS warehouse_code, w.name AS warehouse_name,
                   sb.location_id, wl.code AS location_code, wl.name AS location_name,
                   sb.batch_id, b.batch_number, b.source_type, b.expired_date, b.reject_disposition,
                   sb.sales_order_id, so.so_number,
                   COALESCE(sl_agg.qty_in, 0) AS qty_in,
                   COALESCE(sl_agg.qty_out, 0) AS qty_out,
                   sb.qty_on_hand, sb.updated_at
            FROM stock_balances sb
            INNER JOIN items i ON i.id = sb.item_id
            INNER JOIN units u ON u.id = i.unit_id
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            INNER JOIN warehouse_locations wl ON wl.id = sb.location_id
            INNER JOIN batches b ON b.id = sb.batch_id
            LEFT JOIN sales_orders so ON so.id = sb.sales_order_id
            LEFT JOIN (
                SELECT item_id, warehouse_id, location_id, batch_id, sales_order_id,
                       COALESCE(SUM(CASE WHEN movement_type = 'IN' THEN qty_change ELSE 0 END), 0) AS qty_in,
                       COALESCE(SUM(CASE WHEN movement_type = 'OUT' THEN ABS(qty_change) ELSE 0 END), 0) AS qty_out
                FROM stock_ledger
                GROUP BY item_id, warehouse_id, location_id, batch_id, sales_order_id
            ) sl_agg ON sl_agg.item_id = sb.item_id
                    AND sl_agg.warehouse_id = sb.warehouse_id
                    AND sl_agg.location_id = sb.location_id
                    AND sl_agg.batch_id = sb.batch_id
                    AND sl_agg.sales_order_id IS NOT DISTINCT FROM sb.sales_order_id
            WHERE {$whereSql}
            ORDER BY b.expired_date ASC NULLS LAST, sb.id ASC
            LIMIT ? OFFSET ?
            SQL,
            array_merge($params, [$perPage, $offset])
        )->getResultArray();

        $details  = [];
        $unitList = [];

        foreach ($rows as $row) {
            $unitCode           = (string) $row['unit_code'];
            $unitList[$unitCode] = true;

            $detail = [
                'balance_id'         => (int) $row['id'],
                'item_id'            => (int) $row['item_id'],
                'item_code'          => (string) $row['item_code'],
                'item_name'          => (string) $row['item_name'],
                'item_type'          => (string) $row['item_type'],
                'unit_code'          => $unitCode,
                'unit_name'          => (string) $row['unit_name'],
                'warehouse_id'       => (int) $row['warehouse_id'],
                'warehouse_code'     => (string) $row['warehouse_code'],
                'warehouse_name'     => (string) $row['warehouse_name'],
                'location_id'        => (int) $row['location_id'],
                'location_code'      => (string) $row['location_code'],
                'location_name'      => (string) $row['location_name'],
                'batch_id'           => (int) $row['batch_id'],
                'batch_number'       => (string) $row['batch_number'],
                'source_type'        => (string) $row['source_type'],
                'reject_disposition' => (string) $row['reject_disposition'],
                'sales_order_id'     => $row['sales_order_id'] !== null ? (int) $row['sales_order_id'] : null,
                'so_number'          => $row['so_number'] !== null ? (string) $row['so_number'] : null,
                'expired_date'       => $row['expired_date'] !== null ? (string) $row['expired_date'] : null,
                'qty_in'             => bcadd((string) $row['qty_in'], '0', 4),
                'qty_out'            => bcadd((string) $row['qty_out'], '0', 4),
                'qty_on_hand'        => bcadd((string) $row['qty_on_hand'], '0', 4),
                'updated_at'         => $this->formatIsoWib((string) $row['updated_at']),
            ];

            if ($includeExpiryStatus) {
                $detail['age_status'] = $row['expired_date'] !== null
                    ? $this->stockMutation->classifyBatchAge((string) $row['expired_date'], $todayStr)
                    : StockMutationService::AGE_AKTIF;
            }

            $details[] = $detail;
        }

        $unitBase = count($unitList) === 1 ? (string) array_key_first($unitList) : null;

        return [
            'warehouse_code'    => $warehouseCode,
            'item_id'           => $itemId,
            'unit_base'         => $unitBase,
            'sales_order_id'    => $salesOrderId,
            'total_qty_on_hand' => $totalQtyOnHand,
            'details'           => $details,
            'pagination'        => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    /**
     * Rekap Saldo Batch lintas 4 gudang (termasuk saldo 0 & counter pill gudang).
     *
     * @param array<string, mixed> $filter
     *
     * @return array<string, mixed>
     */
    public function getBatchRecap(array $filter = []): array
    {
        return (new BatchBalanceRecapService($this->db, $this->stockMutation, $this->clockDate))
            ->getBatchRecap($filter);
    }

    private function formatIsoWib(string $timestamp): string
    {
        return \App\Libraries\AppClock::toIsoWib($timestamp) ?? $timestamp;
    }
}

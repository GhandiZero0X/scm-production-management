<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\StockLedgerQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Support\D2ValidationHelper;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * API-16: Read-only query for append-only stock ledger (kartu stok)
 * with CTE window running balance, batch age status, and VAL-091 date validation.
 */
class StockLedgerQueryService implements StockLedgerQueryServiceInterface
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
    public function getStockCard(array $filter = []): array
    {
        $startDate = trim((string) ($filter['start_date'] ?? $filter['date_from'] ?? ''));
        $endDate   = trim((string) ($filter['end_date'] ?? $filter['date_to'] ?? ''));

        $tz = new DateTimeZone('Asia/Jakarta');

        if ($startDate !== '') {
            $parsedStart = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $tz);
            if ($parsedStart === false || $parsedStart->format('Y-m-d') !== $startDate) {
                $msg = D2ValidationHelper::msg('date_start_invalid', [], 'Format tanggal awal filter harus YYYY-MM-DD.');
                throw DomainValidationException::badRequest('VAL-091', $msg, ['start_date' => [$msg]]);
            }
        }

        if ($endDate !== '') {
            $parsedEnd = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $tz);
            if ($parsedEnd === false || $parsedEnd->format('Y-m-d') !== $endDate) {
                $msg = D2ValidationHelper::msg('date_end_invalid', [], 'Format tanggal akhir filter harus YYYY-MM-DD.');
                throw DomainValidationException::badRequest('VAL-091', $msg, ['end_date' => [$msg]]);
            }
        }

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            $msg = D2ValidationHelper::msg('date_range_invalid', [], 'Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.');
            throw DomainValidationException::unprocessable('VAL-091', $msg, ['start_date' => [$msg]]);
        }

        $todayStr   = $this->clockDate ?? (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $nearEndStr = (DateTimeImmutable::createFromFormat('!Y-m-d', $todayStr, $tz))
            ->modify('+' . StockMutationService::NEAR_EXPIRY_DAYS . ' days')
            ->format('Y-m-d');

        $page    = max(1, (int) ($filter['page'] ?? 1));
        $perPage = min(200, max(1, (int) ($filter['per_page'] ?? 25)));
        $offset  = ($page - 1) * $perPage;

        $where  = ['1=1'];
        $params = [];

        $itemId = null;
        if (! empty($filter['item_id'])) {
            $itemId   = (int) $filter['item_id'];
            $where[]  = 'l.item_id = ?';
            $params[] = $itemId;
        }

        if (! empty($filter['warehouse_code'])) {
            $whCode = strtoupper(trim((string) $filter['warehouse_code']));
            if (! in_array($whCode, self::VALID_WAREHOUSE_CODES, true)) {
                $msg = D2ValidationHelper::msg('param_warehouse_invalid', [], 'Parameter kode gudang tidak valid. Pilih WH-RM, WH-PROD, WH-FG, atau WH-DEFECT.');
                throw DomainValidationException::badRequest('VAL-002', $msg, ['warehouse_code' => [$msg]]);
            }
            $where[]  = 'w.code = ?';
            $params[] = $whCode;
        }

        if (! empty($filter['warehouse_id'])) {
            $where[]  = 'l.warehouse_id = ?';
            $params[] = (int) $filter['warehouse_id'];
        }

        if (! empty($filter['location_id'])) {
            $where[]  = 'l.location_id = ?';
            $params[] = (int) $filter['location_id'];
        }

        if (! empty($filter['batch_id'])) {
            $where[]  = 'l.batch_id = ?';
            $params[] = (int) $filter['batch_id'];
        }

        if (! empty($filter['batch_number'])) {
            $where[]  = 'b.batch_number ILIKE ?';
            $params[] = '%' . trim((string) $filter['batch_number']) . '%';
        }

        if (! empty($filter['sales_order_id'])) {
            $where[]  = 'l.sales_order_id = ?';
            $params[] = (int) $filter['sales_order_id'];
        }

        if (! empty($filter['movement_type'])) {
            $movType = strtoupper(trim((string) $filter['movement_type']));
            if (! in_array($movType, [StockMutationService::MOVEMENT_IN, StockMutationService::MOVEMENT_OUT], true)) {
                $msg = D2ValidationHelper::msg('param_movement_type_invalid', [], 'Parameter jenis mutasi tidak valid. Pilih IN atau OUT.');
                throw DomainValidationException::badRequest('VAL-002', $msg, ['movement_type' => [$msg]]);
            }
            $where[]  = 'l.movement_type = ?';
            $params[] = $movType;
        }

        if (! empty($filter['reference_type'])) {
            $refType = strtoupper(trim((string) $filter['reference_type']));
            if (! in_array($refType, StockMutationService::VALID_REFERENCE_TYPES, true)) {
                $msg = D2ValidationHelper::msg('param_reference_type_invalid', [], 'Parameter tipe referensi mutasi tidak valid.');
                throw DomainValidationException::badRequest('VAL-002', $msg, ['reference_type' => [$msg]]);
            }
            $where[]  = 'l.reference_type = ?';
            $params[] = $refType;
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

        if ($startDate !== '') {
            $where[]  = 'l.created_at >= ?';
            $params[] = $startDate . ' 00:00:00+07';
        }

        if ($endDate !== '') {
            $where[]  = 'l.created_at <= ?';
            $params[] = $endDate . ' 23:59:59.999999+07';
        }

        $search = trim((string) ($filter['q'] ?? ''));
        if ($search !== '') {
            $like     = '%' . $search . '%';
            $where[]  = "(l.reference_number ILIKE ? OR b.batch_number ILIKE ? OR i.code ILIKE ? OR i.name ILIKE ? OR COALESCE(so.so_number, '') ILIKE ? OR COALESCE(l.notes, '') ILIKE ?)";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = implode(' AND ', $where);

        $cteSql = <<<'SQL'
        WITH ledger_running AS (
            SELECT
                sl.id AS ledger_id,
                sl.movement_type,
                sl.item_id,
                sl.warehouse_id,
                sl.location_id,
                sl.batch_id,
                sl.sales_order_id,
                sl.qty_change,
                SUM(sl.qty_change) OVER (
                    PARTITION BY sl.item_id, sl.warehouse_id, sl.location_id, sl.batch_id, sl.sales_order_id
                    ORDER BY sl.created_at ASC, sl.id ASC
                    ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
                ) AS running_balance,
                sl.reference_type,
                sl.reference_id,
                sl.reference_number,
                sl.notes,
                sl.created_by,
                sl.created_at
            FROM stock_ledger sl
        )
        SQL;

        $countRow = $this->db->query(
            <<<SQL
            {$cteSql}
            SELECT COUNT(*) AS total
            FROM ledger_running l
            INNER JOIN items i ON i.id = l.item_id
            INNER JOIN warehouses w ON w.id = l.warehouse_id
            INNER JOIN batches b ON b.id = l.batch_id
            LEFT JOIN sales_orders so ON so.id = l.sales_order_id
            WHERE {$whereSql}
            SQL,
            $params
        )->getRowArray();

        $total = (int) ($countRow['total'] ?? 0);

        $rows = $this->db->query(
            <<<SQL
            {$cteSql}
            SELECT l.ledger_id, l.movement_type,
                   l.item_id, i.code AS item_code, i.name AS item_name, u.code AS unit_code,
                   l.warehouse_id, w.code AS warehouse_code,
                   l.location_id, wl.code AS location_code,
                   l.batch_id, b.batch_number, b.expired_date,
                   l.sales_order_id, so.so_number,
                   l.qty_change, l.running_balance,
                   l.reference_type, l.reference_id, l.reference_number,
                   l.notes, l.created_by, l.created_at
            FROM ledger_running l
            INNER JOIN items i ON i.id = l.item_id
            INNER JOIN units u ON u.id = i.unit_id
            INNER JOIN warehouses w ON w.id = l.warehouse_id
            INNER JOIN warehouse_locations wl ON wl.id = l.location_id
            INNER JOIN batches b ON b.id = l.batch_id
            LEFT JOIN sales_orders so ON so.id = l.sales_order_id
            WHERE {$whereSql}
            ORDER BY l.created_at DESC, l.ledger_id DESC
            LIMIT ? OFFSET ?
            SQL,
            array_merge($params, [$perPage, $offset])
        )->getResultArray();

        $movements = [];
        $unitList  = [];

        foreach ($rows as $row) {
            $unitCode            = (string) $row['unit_code'];
            $unitList[$unitCode] = true;

            $movementType = (string) $row['movement_type'];
            $qtyChange    = bcadd((string) $row['qty_change'], '0', 4);
            $qtyIn        = $movementType === StockMutationService::MOVEMENT_IN ? $qtyChange : '0.0000';
            $qtyOut       = $movementType === StockMutationService::MOVEMENT_OUT ? bcsub('0.0000', $qtyChange, 4) : '0.0000';

            $ageStatus = $row['expired_date'] !== null
                ? $this->stockMutation->classifyBatchAge((string) $row['expired_date'], $todayStr)
                : StockMutationService::AGE_AKTIF;

            $movements[] = [
                'ledger_id'        => (int) $row['ledger_id'],
                'movement_type'    => $movementType,
                'item_id'          => (int) $row['item_id'],
                'item_code'        => (string) $row['item_code'],
                'item_name'        => (string) $row['item_name'],
                'unit_code'        => $unitCode,
                'warehouse_id'     => (int) $row['warehouse_id'],
                'warehouse_code'   => (string) $row['warehouse_code'],
                'location_id'      => (int) $row['location_id'],
                'location_code'    => (string) $row['location_code'],
                'batch_id'         => (int) $row['batch_id'],
                'batch_number'     => (string) $row['batch_number'],
                'expired_date'     => $row['expired_date'] !== null ? (string) $row['expired_date'] : null,
                'age_status'       => $ageStatus,
                'sales_order_id'   => $row['sales_order_id'] !== null ? (int) $row['sales_order_id'] : null,
                'so_number'        => $row['so_number'] !== null ? (string) $row['so_number'] : null,
                'qty_in'           => $qtyIn,
                'qty_out'          => $qtyOut,
                'qty_change'       => $qtyChange,
                'running_balance'  => bcadd((string) $row['running_balance'], '0', 4),
                'reference_type'   => (string) $row['reference_type'],
                'reference_id'     => (int) $row['reference_id'],
                'reference_number' => (string) $row['reference_number'],
                'notes'            => $row['notes'],
                'created_by'       => (int) $row['created_by'],
                'created_at'       => $this->formatIsoWib((string) $row['created_at']),
            ];
        }

        $unitBase = count($unitList) === 1 ? (string) array_key_first($unitList) : null;

        return [
            'item_id'    => $itemId,
            'unit_base'  => $unitBase,
            'movements'  => $movements,
            'pagination' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    private function formatIsoWib(string $timestamp): string
    {
        return \App\Libraries\AppClock::toIsoWib($timestamp) ?? $timestamp;
    }
}

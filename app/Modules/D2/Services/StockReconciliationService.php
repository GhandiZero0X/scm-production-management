<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Layanan Rekonsiliasi Otomatis Domain D2:
 * Memverifikasi keseimbangan 100% antara SUM(stock_ledger.qty_change) dan stock_balances.qty_on_hand
 * untuk setiap kombinasi unik (item_id, warehouse_id, location_id, batch_id, sales_order_id),
 * mendeteksi saldo negatif, aturan kunci sales_order_id (WH-FG vs non-WH-FG), serta larangan item JASA.
 */
class StockReconciliationService
{
    private const WAREHOUSE_CODES = ['WH-RM', 'WH-PROD', 'WH-FG', 'WH-DEFECT'];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Menjalankan audit rekonsiliasi penuh pada seluruh gudang Domain D2.
     *
     * @return array<string, mixed>
     */
    public function reconcile(): array
    {
        $mismatchRows = $this->db->query(
            <<<'SQL'
            WITH ledger_agg AS (
                SELECT item_id,
                       warehouse_id,
                       location_id,
                       batch_id,
                       sales_order_id,
                       COALESCE(SUM(CASE WHEN movement_type = 'IN' THEN qty_change ELSE 0 END), 0) AS total_in,
                       COALESCE(SUM(CASE WHEN movement_type = 'OUT' THEN ABS(qty_change) ELSE 0 END), 0) AS total_out,
                       COALESCE(SUM(qty_change), 0) AS ledger_sum
                FROM stock_ledger
                GROUP BY item_id, warehouse_id, location_id, batch_id, sales_order_id
            )
            SELECT COALESCE(sb.item_id, la.item_id) AS item_id,
                   i.code AS item_code,
                   i.name AS item_name,
                   COALESCE(sb.warehouse_id, la.warehouse_id) AS warehouse_id,
                   w.code AS warehouse_code,
                   COALESCE(sb.location_id, la.location_id) AS location_id,
                   wl.code AS location_code,
                   COALESCE(sb.batch_id, la.batch_id) AS batch_id,
                   b.batch_number,
                   COALESCE(sb.sales_order_id, la.sales_order_id) AS sales_order_id,
                   COALESCE(sb.qty_on_hand, 0) AS qty_on_hand,
                   COALESCE(la.total_in, 0) AS total_in,
                   COALESCE(la.total_out, 0) AS total_out,
                   COALESCE(la.ledger_sum, 0) AS ledger_sum,
                   CASE
                       WHEN sb.id IS NULL THEN 'MISSING_BALANCE'
                       WHEN la.ledger_sum IS NULL THEN 'ORPHAN_BALANCE'
                       ELSE 'MISMATCH'
                   END AS issue_type
            FROM stock_balances sb
            FULL OUTER JOIN ledger_agg la
              ON la.item_id = sb.item_id
             AND la.warehouse_id = sb.warehouse_id
             AND la.location_id = sb.location_id
             AND la.batch_id = sb.batch_id
             AND la.sales_order_id IS NOT DISTINCT FROM sb.sales_order_id
            LEFT JOIN items i ON i.id = COALESCE(sb.item_id, la.item_id)
            LEFT JOIN warehouses w ON w.id = COALESCE(sb.warehouse_id, la.warehouse_id)
            LEFT JOIN warehouse_locations wl ON wl.id = COALESCE(sb.location_id, la.location_id)
            LEFT JOIN batches b ON b.id = COALESCE(sb.batch_id, la.batch_id)
            WHERE sb.id IS NULL
               OR la.ledger_sum IS NULL
               OR sb.qty_on_hand <> la.ledger_sum
            ORDER BY w.code ASC, i.code ASC, b.batch_number ASC
            SQL
        )->getResultArray();

        $mismatches = [];
        foreach ($mismatchRows as $row) {
            $qtyOnHand = bcadd((string) ($row['qty_on_hand'] ?? '0'), '0', 4);
            $ledgerSum = bcadd((string) ($row['ledger_sum'] ?? '0'), '0', 4);
            $diff      = bcsub($qtyOnHand, $ledgerSum, 4);

            $mismatches[] = [
                'issue_type'     => (string) ($row['issue_type'] ?? 'MISMATCH'),
                'item_id'        => (int) ($row['item_id'] ?? 0),
                'item_code'      => (string) ($row['item_code'] ?? ''),
                'item_name'      => (string) ($row['item_name'] ?? ''),
                'warehouse_id'   => (int) ($row['warehouse_id'] ?? 0),
                'warehouse_code' => (string) ($row['warehouse_code'] ?? ''),
                'location_id'    => (int) ($row['location_id'] ?? 0),
                'location_code'  => (string) ($row['location_code'] ?? ''),
                'batch_id'       => (int) ($row['batch_id'] ?? 0),
                'batch_number'   => (string) ($row['batch_number'] ?? ''),
                'sales_order_id' => $row['sales_order_id'] !== null ? (int) $row['sales_order_id'] : null,
                'qty_on_hand'    => $qtyOnHand,
                'ledger_sum'     => $ledgerSum,
                'discrepancy'    => $diff,
            ];
        }

        $negativeRows = $this->db->query(
            <<<'SQL'
            SELECT sb.id, sb.item_id, i.code AS item_code, sb.warehouse_id, w.code AS warehouse_code,
                   sb.location_id, sb.batch_id, b.batch_number, sb.sales_order_id, sb.qty_on_hand
            FROM stock_balances sb
            LEFT JOIN items i ON i.id = sb.item_id
            LEFT JOIN warehouses w ON w.id = sb.warehouse_id
            LEFT JOIN batches b ON b.id = sb.batch_id
            WHERE sb.qty_on_hand < 0
            ORDER BY sb.id ASC
            SQL
        )->getResultArray();

        $negativeBalances = array_map(static fn (array $r): array => [
            'balance_id'     => (int) ($r['id'] ?? 0),
            'item_id'        => (int) ($r['item_id'] ?? 0),
            'item_code'      => (string) ($r['item_code'] ?? ''),
            'warehouse_code' => (string) ($r['warehouse_code'] ?? ''),
            'batch_number'   => (string) ($r['batch_number'] ?? ''),
            'qty_on_hand'    => bcadd((string) ($r['qty_on_hand'] ?? '0'), '0', 4),
        ], $negativeRows);

        $soViolationRows = $this->db->query(
            <<<'SQL'
            SELECT 'stock_balances' AS source_table, sb.id, w.code AS warehouse_code, sb.sales_order_id
            FROM stock_balances sb
            INNER JOIN warehouses w ON w.id = sb.warehouse_id
            WHERE (w.code = 'WH-FG' AND sb.sales_order_id IS NULL)
               OR (w.code <> 'WH-FG' AND sb.sales_order_id IS NOT NULL)
            UNION ALL
            SELECT 'stock_ledger' AS source_table, sl.id, w.code AS warehouse_code, sl.sales_order_id
            FROM stock_ledger sl
            INNER JOIN warehouses w ON w.id = sl.warehouse_id
            WHERE (w.code = 'WH-FG' AND sl.sales_order_id IS NULL)
               OR (w.code <> 'WH-FG' AND sl.sales_order_id IS NOT NULL)
            SQL
        )->getResultArray();

        $jasaRow = $this->db->query(
            <<<'SQL'
            SELECT (
                (SELECT COUNT(*) FROM stock_balances sb INNER JOIN items i ON i.id = sb.item_id WHERE i.item_type = 'JASA')
                +
                (SELECT COUNT(*) FROM stock_ledger sl INNER JOIN items i ON i.id = sl.item_id WHERE i.item_type = 'JASA')
            ) AS total
            SQL
        )->getRowArray();
        $jasaViolationCount = (int) ($jasaRow['total'] ?? 0);

        $whBalanceRows = $this->db->query(
            <<<'SQL'
            SELECT w.code AS warehouse_code,
                   COUNT(sb.id) AS balance_rows,
                   COALESCE(SUM(sb.qty_on_hand), 0) AS balance_total
            FROM warehouses w
            LEFT JOIN stock_balances sb ON sb.warehouse_id = w.id
            GROUP BY w.code
            ORDER BY w.code ASC
            SQL
        )->getResultArray();

        $whLedgerRows = $this->db->query(
            <<<'SQL'
            SELECT w.code AS warehouse_code,
                   COUNT(sl.id) AS ledger_rows,
                   COALESCE(SUM(CASE WHEN sl.movement_type = 'IN' THEN sl.qty_change ELSE 0 END), 0) AS total_in,
                   COALESCE(SUM(CASE WHEN sl.movement_type = 'OUT' THEN ABS(sl.qty_change) ELSE 0 END), 0) AS total_out,
                   COALESCE(SUM(sl.qty_change), 0) AS ledger_net
            FROM warehouses w
            LEFT JOIN stock_ledger sl ON sl.warehouse_id = w.id
            GROUP BY w.code
            ORDER BY w.code ASC
            SQL
        )->getResultArray();

        $warehouses = [];
        foreach (self::WAREHOUSE_CODES as $code) {
            $warehouses[$code] = [
                'warehouse_code' => $code,
                'balance_rows'   => 0,
                'ledger_rows'    => 0,
                'total_in'       => '0.0000',
                'total_out'      => '0.0000',
                'ledger_net'     => '0.0000',
                'balance_total'  => '0.0000',
                'discrepancy'    => '0.0000',
                'is_reconciled'  => true,
            ];
        }

        foreach ($whBalanceRows as $row) {
            $code = (string) ($row['warehouse_code'] ?? '');
            if ($code === '') {
                continue;
            }
            if (! isset($warehouses[$code])) {
                $warehouses[$code] = [
                    'warehouse_code' => $code,
                    'balance_rows'   => 0,
                    'ledger_rows'    => 0,
                    'total_in'       => '0.0000',
                    'total_out'      => '0.0000',
                    'ledger_net'     => '0.0000',
                    'balance_total'  => '0.0000',
                    'discrepancy'    => '0.0000',
                    'is_reconciled'  => true,
                ];
            }
            $warehouses[$code]['balance_rows']  = (int) ($row['balance_rows'] ?? 0);
            $warehouses[$code]['balance_total'] = bcadd((string) ($row['balance_total'] ?? '0'), '0', 4);
        }

        foreach ($whLedgerRows as $row) {
            $code = (string) ($row['warehouse_code'] ?? '');
            if ($code === '' || ! isset($warehouses[$code])) {
                continue;
            }
            $totalIn   = bcadd((string) ($row['total_in'] ?? '0'), '0', 4);
            $totalOut  = bcadd((string) ($row['total_out'] ?? '0'), '0', 4);
            $ledgerNet = bcsub($totalIn, $totalOut, 4);

            $warehouses[$code]['ledger_rows'] = (int) ($row['ledger_rows'] ?? 0);
            $warehouses[$code]['total_in']    = $totalIn;
            $warehouses[$code]['total_out']   = $totalOut;
            $warehouses[$code]['ledger_net']  = $ledgerNet;
        }

        $grandIn        = '0.0000';
        $grandOut       = '0.0000';
        $grandLedgerNet = '0.0000';
        $grandBalance   = '0.0000';
        $totalBalRows   = 0;
        $totalLedRows   = 0;

        foreach ($warehouses as &$wh) {
            $wh['discrepancy']   = bcsub($wh['balance_total'], $wh['ledger_net'], 4);
            $wh['is_reconciled'] = bccomp($wh['discrepancy'], '0.0000', 4) === 0;

            $grandIn        = bcadd($grandIn, $wh['total_in'], 4);
            $grandOut       = bcadd($grandOut, $wh['total_out'], 4);
            $grandLedgerNet = bcadd($grandLedgerNet, $wh['ledger_net'], 4);
            $grandBalance   = bcadd($grandBalance, $wh['balance_total'], 4);
            $totalBalRows  += $wh['balance_rows'];
            $totalLedRows  += $wh['ledger_rows'];
        }
        unset($wh);

        $refRows = $this->db->query(
            <<<'SQL'
            SELECT reference_type,
                   movement_type,
                   COUNT(*) AS row_count,
                   COALESCE(SUM(ABS(qty_change)), 0) AS total_qty
            FROM stock_ledger
            GROUP BY reference_type, movement_type
            ORDER BY reference_type ASC, movement_type ASC
            SQL
        )->getResultArray();

        $referenceSummary = array_map(static fn (array $r): array => [
            'reference_type' => (string) ($r['reference_type'] ?? ''),
            'movement_type'  => (string) ($r['movement_type'] ?? ''),
            'row_count'      => (int) ($r['row_count'] ?? 0),
            'total_qty'      => bcadd((string) ($r['total_qty'] ?? '0'), '0', 4),
        ], $refRows);

        $grandDiscrepancy = bcsub($grandBalance, $grandLedgerNet, 4);
        $isReconciled     = $mismatches === []
            && $negativeBalances === []
            && $soViolationRows === []
            && $jasaViolationCount === 0
            && bccomp($grandDiscrepancy, '0.0000', 4) === 0;

        return [
            'is_reconciled'           => $isReconciled,
            'total_balance_rows'      => $totalBalRows,
            'total_ledger_rows'       => $totalLedRows,
            'grand_total_in'          => $grandIn,
            'grand_total_out'         => $grandOut,
            'grand_ledger_net'        => $grandLedgerNet,
            'grand_balance_total'     => $grandBalance,
            'grand_discrepancy'       => $grandDiscrepancy,
            'mismatch_count'          => count($mismatches),
            'negative_balance_count'  => count($negativeBalances),
            'so_lock_violation_count' => count($soViolationRows),
            'jasa_violation_count'    => $jasaViolationCount,
            'warehouses'              => array_values($warehouses),
            'reference_summary'       => $referenceSummary,
            'mismatches'              => $mismatches,
            'negative_balances'       => $negativeBalances,
            'so_lock_violations'      => $soViolationRows,
        ];
    }
}

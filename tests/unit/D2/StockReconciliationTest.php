<?php

declare(strict_types=1);

namespace Tests\Unit\D2;

use App\Modules\D2\Services\StockLedgerQueryService;
use App\Modules\D2\Services\StockReconciliationService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\ResultInterface;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * Pengujian Unit & Integrasi Rekonsiliasi Saldo Domain D2:
 * SUM(stock_ledger.qty_change) == stock_balances.qty_on_hand vs Kartu Stok.
 */
final class StockReconciliationTest extends CIUnitTestCase
{
    public function testReconcileDetectsZeroDiscrepancyWhenBalanced(): void
    {
        $db = $this->createFakeReconcileDb(
            mismatches: [],
            negatives: [],
            soViolations: [],
            jasaCount: 0,
            whBalances: [
                ['warehouse_code' => 'WH-RM', 'balance_rows' => 2, 'balance_total' => '150.2500'],
                ['warehouse_code' => 'WH-PROD', 'balance_rows' => 1, 'balance_total' => '25.5000'],
                ['warehouse_code' => 'WH-FG', 'balance_rows' => 1, 'balance_total' => '100.0000'],
                ['warehouse_code' => 'WH-DEFECT', 'balance_rows' => 1, 'balance_total' => '5.0000'],
            ],
            whLedgers: [
                ['warehouse_code' => 'WH-RM', 'ledger_rows' => 4, 'total_in' => '200.2500', 'total_out' => '50.0000', 'ledger_net' => '150.2500'],
                ['warehouse_code' => 'WH-PROD', 'ledger_rows' => 2, 'total_in' => '50.0000', 'total_out' => '24.5000', 'ledger_net' => '25.5000'],
                ['warehouse_code' => 'WH-FG', 'ledger_rows' => 2, 'total_in' => '150.0000', 'total_out' => '50.0000', 'ledger_net' => '100.0000'],
                ['warehouse_code' => 'WH-DEFECT', 'ledger_rows' => 1, 'total_in' => '5.0000', 'total_out' => '0.0000', 'ledger_net' => '5.0000'],
            ],
            refSummary: [
                ['reference_type' => 'RECEIVING_RM', 'movement_type' => 'IN', 'row_count' => 2, 'total_qty' => '200.2500'],
            ]
        );

        $report = (new StockReconciliationService($db))->reconcile();

        $this->assertTrue($report['is_reconciled']);
        $this->assertSame(0, $report['mismatch_count']);
        $this->assertSame(0, $report['negative_balance_count']);
        $this->assertSame(0, $report['so_lock_violation_count']);
        $this->assertSame(0, $report['jasa_violation_count']);
        $this->assertSame('280.7500', $report['grand_balance_total']);
        $this->assertSame('280.7500', $report['grand_ledger_net']);
        $this->assertSame('0.0000', $report['grand_discrepancy']);
    }

    public function testReconcileDetectsMismatchOrphanAndMissingBalance(): void
    {
        $db = $this->createFakeReconcileDb(
            mismatches: [
                [
                    'issue_type'     => 'MISMATCH',
                    'item_id'        => 1,
                    'item_code'      => 'RM-001',
                    'item_name'      => 'Tepung Terigu',
                    'warehouse_id'   => 1,
                    'warehouse_code' => 'WH-RM',
                    'location_id'    => 1,
                    'location_code'  => 'RM-R01',
                    'batch_id'       => 1,
                    'batch_number'   => 'RM-20261001-001',
                    'sales_order_id' => null,
                    'qty_on_hand'    => '95.0000',
                    'total_in'       => '100.0000',
                    'total_out'      => '0.0000',
                    'ledger_sum'     => '100.0000',
                ],
                [
                    'issue_type'     => 'ORPHAN_BALANCE',
                    'item_id'        => 2,
                    'item_code'      => 'RM-002',
                    'item_name'      => 'Gula Pasir',
                    'warehouse_id'   => 1,
                    'warehouse_code' => 'WH-RM',
                    'location_id'    => 2,
                    'location_code'  => 'RM-R02',
                    'batch_id'       => 2,
                    'batch_number'   => 'RM-20261001-002',
                    'sales_order_id' => null,
                    'qty_on_hand'    => '12.5000',
                    'total_in'       => '0.0000',
                    'total_out'      => '0.0000',
                    'ledger_sum'     => '0.0000',
                ],
            ],
            negatives: [],
            soViolations: [],
            jasaCount: 0,
            whBalances: [
                ['warehouse_code' => 'WH-RM', 'balance_rows' => 2, 'balance_total' => '107.5000'],
            ],
            whLedgers: [
                ['warehouse_code' => 'WH-RM', 'ledger_rows' => 1, 'total_in' => '100.0000', 'total_out' => '0.0000', 'ledger_net' => '100.0000'],
            ],
            refSummary: []
        );

        $report = (new StockReconciliationService($db))->reconcile();

        $this->assertFalse($report['is_reconciled']);
        $this->assertSame(2, $report['mismatch_count']);
        $this->assertSame('-5.0000', $report['mismatches'][0]['discrepancy']);
        $this->assertSame('ORPHAN_BALANCE', $report['mismatches'][1]['issue_type']);
        $this->assertSame('7.5000', $report['grand_discrepancy']);
    }

    public function testReconcileDetectsNegativeBalanceSalesOrderViolationAndJasa(): void
    {
        $db = $this->createFakeReconcileDb(
            mismatches: [],
            negatives: [
                [
                    'id'             => 10,
                    'item_id'        => 1,
                    'item_code'      => 'RM-001',
                    'warehouse_id'   => 1,
                    'warehouse_code' => 'WH-RM',
                    'location_id'    => 1,
                    'batch_id'       => 1,
                    'batch_number'   => 'RM-001',
                    'sales_order_id' => null,
                    'qty_on_hand'    => '-3.2500',
                ],
            ],
            soViolations: [
                ['source_table' => 'stock_balances', 'id' => 22, 'warehouse_code' => 'WH-FG', 'sales_order_id' => null],
            ],
            jasaCount: 1,
            whBalances: [],
            whLedgers: [],
            refSummary: []
        );

        $report = (new StockReconciliationService($db))->reconcile();

        $this->assertFalse($report['is_reconciled']);
        $this->assertSame(1, $report['negative_balance_count']);
        $this->assertSame('-3.2500', $report['negative_balances'][0]['qty_on_hand']);
        $this->assertSame(1, $report['so_lock_violation_count']);
        $this->assertSame(1, $report['jasa_violation_count']);
    }

    public function testSeededPostgreSqlDatabaseIs100PercentReconciledAcrossAllWarehouses(): void
    {
        $db = Database::connect('tests');
        $service = new StockReconciliationService($db);
        $report  = $service->reconcile();

        $this->assertTrue(
            $report['is_reconciled'],
            'Seeded PostgreSQL 18 database must have 0 stock discrepancies. Found mismatches: ' . json_encode($report['mismatches'])
        );
        $this->assertGreaterThan(0, $report['total_balance_rows']);
        $this->assertGreaterThan(0, $report['total_ledger_rows']);
        $this->assertSame(0, $report['mismatch_count']);
        $this->assertSame(0, $report['negative_balance_count']);
        $this->assertSame(0, $report['so_lock_violation_count']);
        $this->assertSame(0, $report['jasa_violation_count']);
        $this->assertSame('0.0000', $report['grand_discrepancy']);
        $this->assertSame($report['grand_balance_total'], $report['grand_ledger_net']);

        $whByCode = [];
        foreach ($report['warehouses'] as $wh) {
            $whByCode[$wh['warehouse_code']] = $wh;
            $this->assertTrue($wh['is_reconciled'], "Warehouse {$wh['warehouse_code']} must be reconciled.");
            $this->assertSame('0.0000', $wh['discrepancy']);
        }

        foreach (['WH-RM', 'WH-PROD', 'WH-FG', 'WH-DEFECT'] as $requiredWh) {
            $this->assertArrayHasKey($requiredWh, $whByCode);
        }

        // Pastikan seluruh 8 jenis mutasi utama tercatat di seeder
        $refTypes = array_unique(array_column($report['reference_summary'], 'reference_type'));
        foreach (['RECEIVING_RM', 'SPBB_OUT_RM', 'SPBB_IN_PROD', 'PROD_CONSUME', 'QC_CONSUME', 'IR_RECEIPT', 'RETURN_RECEIPT', 'DO_OUT'] as $expectedRef) {
            $this->assertContains($expectedRef, $refTypes, "Expected reference_type {$expectedRef} in seeded stock_ledger.");
        }
    }

    public function testKartuStokOpeningInOutClosingMatchesStockBalancesWithDateFilter(): void
    {
        $db           = Database::connect('tests');
        $queryService = new StockLedgerQueryService($db);

        // Uji pada kombinasi item + gudang yang memiliki mutasi multi-tanggal (WH-RM & WH-PROD)
        $sampleRows = $db->query(
            <<<'SQL'
            SELECT sl.item_id, w.code AS warehouse_code,
                   (SELECT COALESCE(SUM(sb.qty_on_hand), 0)
                    FROM stock_balances sb
                    WHERE sb.item_id = sl.item_id
                      AND sb.warehouse_id = sl.warehouse_id) AS expected_balance,
                   MIN(sl.created_at)::date AS min_date,
                   MAX(sl.created_at)::date AS max_date
            FROM stock_ledger sl
            INNER JOIN warehouses w ON w.id = sl.warehouse_id
            GROUP BY sl.item_id, sl.warehouse_id, w.code
            HAVING COUNT(DISTINCT sl.created_at::date) >= 2
            ORDER BY sl.item_id ASC, w.code ASC
            LIMIT 5
            SQL
        )->getResultArray();

        $this->assertNotEmpty($sampleRows, 'Expected seeded multi-date ledger samples.');

        $today = date('Y-m-d');

        foreach ($sampleRows as $sample) {
            $itemId          = (int) $sample['item_id'];
            $warehouseCode   = (string) $sample['warehouse_code'];
            $expectedBalance = bcadd((string) $sample['expected_balance'], '0', 4);

            // 1. Tanpa filter tanggal: opening = 0.0000, closing == SUM(stock_balances.qty_on_hand)
            $fullCard = $queryService->getStockCard([
                'item_id'        => $itemId,
                'warehouse_code' => $warehouseCode,
                'per_page'       => 200,
            ]);

            $this->assertSame('0.0000', $fullCard['opening_balance']);
            $calcFullClosing = bcsub(bcadd($fullCard['opening_balance'], $fullCard['total_in'], 4), $fullCard['total_out'], 4);
            $this->assertSame($calcFullClosing, $fullCard['closing_balance']);
            $this->assertSame(
                $expectedBalance,
                $fullCard['closing_balance'],
                "Full Kartu Stok closing mismatch for item={$itemId} wh={$warehouseCode}"
            );

            // 2. Dengan filter start_date di tengah (max_date) .. today:
            //    opening_balance + total_in - total_out tetap == closing_balance == expected_balance
            $midDate = (string) $sample['max_date'];
            $rangeCard = $queryService->getStockCard([
                'item_id'        => $itemId,
                'warehouse_code' => $warehouseCode,
                'start_date'     => $midDate,
                'end_date'       => $today,
                'per_page'       => 200,
            ]);

            $calcRangeClosing = bcsub(bcadd($rangeCard['opening_balance'], $rangeCard['total_in'], 4), $rangeCard['total_out'], 4);
            $this->assertSame($calcRangeClosing, $rangeCard['closing_balance']);
            $this->assertSame(
                $expectedBalance,
                $rangeCard['closing_balance'],
                "Date-filtered Kartu Stok closing mismatch for item={$itemId} wh={$warehouseCode} start={$midDate}"
            );
        }
    }

    /**
     * @param list<array<string, mixed>> $mismatches
     * @param list<array<string, mixed>> $negatives
     * @param list<array<string, mixed>> $soViolations
     * @param list<array<string, mixed>> $whBalances
     * @param list<array<string, mixed>> $whLedgers
     * @param list<array<string, mixed>> $refSummary
     */
    private function createFakeReconcileDb(
        array $mismatches,
        array $negatives,
        array $soViolations,
        int $jasaCount,
        array $whBalances,
        array $whLedgers,
        array $refSummary
    ): BaseConnection {
        $db = $this->createMock(BaseConnection::class);
        $db->method('query')->willReturnCallback(function (string $sql) use (
            $mismatches,
            $negatives,
            $soViolations,
            $jasaCount,
            $whBalances,
            $whLedgers,
            $refSummary
        ): ResultInterface {
            $res = $this->createMock(ResultInterface::class);

            if (str_contains($sql, 'FULL OUTER JOIN ledger_agg')) {
                $res->method('getResultArray')->willReturn($mismatches);
            } elseif (str_contains($sql, 'WHERE sb.qty_on_hand < 0')) {
                $res->method('getResultArray')->willReturn($negatives);
            } elseif (str_contains($sql, "'stock_balances' AS source_table")) {
                $res->method('getResultArray')->willReturn($soViolations);
            } elseif (str_contains($sql, "WHERE i.item_type = 'JASA'")) {
                $res->method('getRowArray')->willReturn(['total' => $jasaCount]);
            } elseif (str_contains($sql, 'COUNT(sb.id) AS balance_rows')) {
                $res->method('getResultArray')->willReturn($whBalances);
            } elseif (str_contains($sql, 'COUNT(sl.id) AS ledger_rows')) {
                $res->method('getResultArray')->willReturn($whLedgers);
            } elseif (str_contains($sql, 'GROUP BY reference_type, movement_type')) {
                $res->method('getResultArray')->willReturn($refSummary);
            } else {
                $res->method('getResultArray')->willReturn([]);
                $res->method('getRowArray')->willReturn([]);
            }

            return $res;
        });

        return $db;
    }
}

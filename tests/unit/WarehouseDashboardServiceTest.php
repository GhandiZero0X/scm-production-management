<?php

declare(strict_types=1);

use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use App\Modules\D2\Services\StockMutationService;
use App\Modules\D2\Services\WarehouseDashboardService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Unit tests for WarehouseDashboardService (KPIs, WH-RM monitoring, 7-day trend, queues, badges, WH-FG SO allocations).
 */
final class WarehouseDashboardServiceTest extends CIUnitTestCase
{
    public function testGetDashboardDataComputesRealTimeKpisFefoRanksQueuesBadgesAndAllocations(): void
    {
        $db = new FakeWarehouseDashboardDbConnection([
            // loadWarehouseSummary()
            'GROUP BY w.code, w.name, u.code' => [
                ['warehouse_code' => 'WH-RM', 'warehouse_name' => 'Gudang Bahan Baku', 'unit_code' => 'KG', 'total_qty' => '545.0000'],
                ['warehouse_code' => 'WH-PROD', 'warehouse_name' => 'Gudang Produksi', 'unit_code' => 'KG', 'total_qty' => '120.0000'],
                ['warehouse_code' => 'WH-FG', 'warehouse_name' => 'Gudang Barang Jadi', 'unit_code' => 'PCS', 'total_qty' => '1250.0000'],
                ['warehouse_code' => 'WH-DEFECT', 'warehouse_name' => 'Gudang Barang Cacat / Reject', 'unit_code' => 'PCS', 'total_qty' => '60.0000'],
            ],
            // loadWhRmBalances() - strictly WH-RM, excludes FG/JASA
            "WHERE w.code = 'WH-RM'" => [
                [
                    'balance_id' => 1, 'batch_id' => 18, 'batch_number' => 'BTH-RM-202612-002',
                    'expired_date' => '2026-12-10', 'item_id' => 6, 'item_code' => 'RM-BMB-ORI',
                    'item_name' => 'Bumbu Original', 'item_type' => 'RM', 'unit_code' => 'KG',
                    'location_code' => 'LOC-RM-A1', 'location_name' => 'Rak A1', 'qty_on_hand' => '25.0000',
                ],
                [
                    'balance_id' => 2, 'batch_id' => 17, 'batch_number' => 'BTH-RM-202612-001',
                    'expired_date' => '2026-12-22', 'item_id' => 4, 'item_code' => 'RM-KTG-01',
                    'item_name' => 'Kentang Dieng Segar', 'item_type' => 'RM', 'unit_code' => 'KG',
                    'location_code' => 'LOC-RM-A1', 'location_name' => 'Rak A1', 'qty_on_hand' => '220.0000',
                ],
                [
                    'balance_id' => 3, 'batch_id' => 19, 'batch_number' => 'BTH-RM-202612-003',
                    'expired_date' => '2027-12-01', 'item_id' => 5, 'item_code' => 'RM-MYK-01',
                    'item_name' => 'Minyak Goreng Sawit', 'item_type' => 'RM', 'unit_code' => 'KG',
                    'location_code' => 'LOC-RM-A1', 'location_name' => 'Rak A1', 'qty_on_hand' => '300.0000',
                ],
            ],
            // loadWhFgAllocations()
            "WHERE w.code = 'WH-FG'" => [
                ['sales_order_id' => 11, 'so_number' => 'SO-202612-0004', 'customer_name' => 'PT Sumber Makmur', 'qty_locked' => '800.0000'],
                ['sales_order_id' => 12, 'so_number' => 'SO-202612-0005', 'customer_name' => 'CV Sinar Pangan', 'qty_locked' => '450.0000'],
            ],
            // loadWhDefectComposition()
            "WHERE w.code = 'WH-DEFECT'" => [
                ['siap_jual_qty' => '40.0000', 'pending_qc_qty' => '20.0000', 'total_qty' => '60.0000'],
            ],
            // loadOperationalQueues()
            "FROM spbb_documents WHERE status = 'Requested'" => [['total' => 3]],
            'FROM ir_hold_resolutions ihr'                   => [['total' => 2]],
            "FROM delivery_orders WHERE status = 'Siap Kirim'" => [['total' => 4]],
            "WHERE sr.status = 'Approved'"                  => [['total' => 1]],
            // getMutationTrend('WH-RM')
            'MAX((sl.created_at' => [['latest_date' => '2026-12-15']],
            'GROUP BY (sl.created_at' => [
                ['tx_date' => '2026-12-14', 'qty_in' => '500.0000', 'qty_out' => '150.0000'],
                ['tx_date' => '2026-12-15', 'qty_in' => '200.0000', 'qty_out' => '300.0000'],
            ],
            'SELECT DISTINCT u.code AS unit_code' => [['unit_code' => 'KG']],
        ]);

        $service = new WarehouseDashboardService($db, $this->makeStockMutationService(), '2026-12-15');
        $data    = $service->getDashboardData();

        // KPIs
        $this->assertSame('545.0000', $data['kpis']['wh_rm_total_qty']);
        $this->assertSame('KG', $data['kpis']['wh_rm_unit_label']);
        $this->assertSame(2, $data['kpis']['wh_rm_usable_batches']);
        $this->assertSame('1250.0000', $data['kpis']['wh_fg_total_qty']);
        $this->assertSame(2, $data['kpis']['wh_fg_allocated_so_count']);
        $this->assertSame(1, $data['kpis']['near_expiry_batches']);
        $this->assertSame('60.0000', $data['kpis']['wh_defect_total_qty']);
        $this->assertSame('40.0000', $data['kpis']['wh_defect_siap_jual_qty']);
        $this->assertSame(1, $data['kpis']['expired_blocked_batches']);

        // Monitoring rows (WH-RM only) & FEFO ranking
        $this->assertCount(3, $data['monitoring_rows']);
        $this->assertSame('EXPIRED', $data['monitoring_rows'][0]['age_status']);
        $this->assertSame(-5, $data['monitoring_rows'][0]['days_remaining']);
        $this->assertSame('Tidak dapat dikeluarkan', $data['monitoring_rows'][0]['keterangan']);

        $this->assertSame('NEAR_EXPIRY', $data['monitoring_rows'][1]['age_status']);
        $this->assertSame(7, $data['monitoring_rows'][1]['days_remaining']);
        $this->assertSame('Prioritas FEFO #1', $data['monitoring_rows'][1]['keterangan']);

        $this->assertSame('AKTIF', $data['monitoring_rows'][2]['age_status']);
        $this->assertSame('Siap pakai', $data['monitoring_rows'][2]['keterangan']);

        // Age proportion & Reject composition
        $this->assertSame(3, $data['age_proportion']['total_batches']);
        $this->assertSame(100, $data['age_proportion']['aktif_pct'] + $data['age_proportion']['near_expiry_pct'] + $data['age_proportion']['expired_pct']);
        $this->assertSame(67, $data['reject_composition']['siap_jual_pct']);
        $this->assertSame(33, $data['reject_composition']['pending_qc_pct']);

        // Operational queues & sidebar badges
        $this->assertSame(3, $data['queues']['pending_spbb']);
        $this->assertSame(2, $data['queues']['pending_ir_receipt']);
        $this->assertSame(4, $data['queues']['ready_dispatch']);
        $this->assertSame(1, $data['queues']['pending_return_receipt']);
        $this->assertSame(10, $data['queues']['total_queue']);

        $this->assertSame([
            'pending_spbb'   => 3,
            'near_expiry'    => 1,
            'ready_dispatch' => 4,
            'pending_ir_rcv' => 2,
            'pending_rr'     => 1,
        ], $data['badges']);

        // WH-FG allocations & 4-warehouse summary
        $this->assertSame('1250.0000', $data['fg_allocations']['total_qty_locked']);
        $this->assertSame(100, $data['fg_allocations']['rows'][0]['width_pct']);
        $this->assertSame(56, $data['fg_allocations']['rows'][1]['width_pct']);
        $this->assertCount(4, $data['warehouse_summary']);
    }

    public function testGetMutationTrendAnchorsToLatestHistoricalDateAndRejectsInvalidWarehouse(): void
    {
        $db = new FakeWarehouseDashboardDbConnection([
            'MAX((sl.created_at' => [['latest_date' => '2026-12-08']],
            'GROUP BY (sl.created_at' => [
                ['tx_date' => '2026-12-04', 'qty_in' => '400.0000', 'qty_out' => '0.0000'],
                ['tx_date' => '2026-12-08', 'qty_in' => '20.0000', 'qty_out' => '400.0000'],
            ],
        ]);

        $service = new WarehouseDashboardService($db, $this->makeStockMutationService(), '2026-12-15');
        $trend   = $service->getMutationTrend('WH-FG');

        $this->assertSame('WH-FG', $trend['warehouse_code']);
        $this->assertSame('PCS', $trend['unit_label']);
        $this->assertSame('2026-12-02', $trend['start_date']);
        $this->assertSame('2026-12-08', $trend['end_date']);
        $this->assertSame('420.0000', $trend['total_in']);
        $this->assertSame('400.0000', $trend['total_out']);
        $this->assertCount(7, $trend['days']);
        $this->assertSame('02/12', $trend['days'][0]['label']);
        $this->assertSame('08/12', $trend['days'][6]['label']);

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionCode(400);
        $service->getMutationTrend('WH-PROD');
    }

    public function testGetSidebarSummaryReturnsBadgesAndNotifCount(): void
    {
        $db = new FakeWarehouseDashboardDbConnection([
            'SELECT COUNT(DISTINCT sb.batch_id)'               => [['total' => 2]],
            "FROM spbb_documents WHERE status = 'Requested'"   => [['total' => 3]],
            'FROM ir_hold_resolutions ihr'                     => [['total' => 1]],
            "FROM delivery_orders WHERE status = 'Siap Kirim'" => [['total' => 4]],
            "WHERE sr.status = 'Approved'"                    => [['total' => 2]],
        ]);

        $service = new WarehouseDashboardService($db, $this->makeStockMutationService(), '2026-12-15');
        $summary = $service->getSidebarSummary();

        $this->assertSame([
            'pending_spbb'   => 3,
            'near_expiry'    => 2,
            'ready_dispatch' => 4,
            'pending_ir_rcv' => 1,
            'pending_rr'     => 2,
        ], $summary['badges']);
        $this->assertSame(10, $summary['notif_count']);
    }

    private function makeStockMutationService(): StockMutationService
    {
        $repo = new class implements StockMutationRepositoryInterface {
            public function transBegin(): void {}
            public function transCommit(): void {}
            public function transRollback(): void {}
            public function findItem(int $itemId): ?array { return null; }
            public function findWarehouse(int $warehouseId): ?array { return null; }
            public function findLocation(int $locationId): ?array { return null; }
            public function findBatch(int $batchId): ?array { return null; }
            public function ensureAndLockBalance(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId, string $nowWib): array { return []; }
            public function lockBalanceForOut(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): ?array { return null; }
            public function updateBalance(int $balanceId, string $newQty, string $nowWib): void {}
            public function insertLedger(array $entry): int { return 1; }
        };

        return new StockMutationService($repo);
    }
}

final class FakeWarehouseDashboardDbConnection extends BaseConnection
{
    /**
     * @var array<string, list<array<string, mixed>>>
     */
    private array $fixtures;

    /**
     * @param array<string, list<array<string, mixed>>> $fixtures
     */
    public function __construct(array $fixtures)
    {
        $this->fixtures = $fixtures;
    }

    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
    {
        $rows = [];
        foreach ($this->fixtures as $needle => $fixtureRows) {
            if (str_contains($sql, $needle)) {
                $rows = $fixtureRows;
                break;
            }
        }

        return new FakeWarehouseDashboardResult($rows);
    }

    public function initialize(): void {}
    public function connect(bool $persistent = false) { return true; }
    public function reconnect(): void {}
    protected function _close(): void {}
    public function setDatabase(string $databaseName): bool { return true; }
    public function getDatabase(): string { return 'fake'; }
    public function getPlatform(): string { return 'Postgre'; }
    public function getVersion(): string { return '18.0'; }
    protected function execute(string $sql) { return true; }
    public function affectedRows(): int { return 0; }
    public function insertID(): int { return 0; }
    protected function _listTables(bool $constrainByPrefix = false, ?string $tableName = null): string { return ''; }
    protected function _listColumns($table = ''): string { return ''; }
    protected function _fieldData(string $table): array { return []; }
    protected function _indexData(string $table): array { return []; }
    protected function _foreignKeyData(string $table): array { return []; }
    public function error(): array { return ['code' => 0, 'message' => '']; }
    public function _transBegin(): bool { return true; }
    public function _transCommit(): bool { return true; }
    public function _transRollback(): bool { return true; }
}

final class FakeWarehouseDashboardResult extends BaseResult
{
    /**
     * @var list<array<string, mixed>>
     */
    private array $rows;

    /**
     * @param list<array<string, mixed>> $rows
     */
    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }

    public function getResultArray(): array
    {
        return $this->rows;
    }

    public function getRowArray(int $n = 0): ?array
    {
        return $this->rows[$n] ?? null;
    }

    public function getNumRows(): int
    {
        return count($this->rows);
    }

    public function getFieldCount(): int { return 0; }
    public function getFieldNames(): array { return []; }
    public function getFieldData(): array { return []; }
    public function freeResult(): void {}
    public function dataSeek(int $n = 0): bool { return true; }
    protected function fetchAssoc() { return false; }
    protected function fetchObject(string $className = 'stdClass') { return false; }
}

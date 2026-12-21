<?php

declare(strict_types=1);

use App\Contracts\D1\SalesOrderQueryServiceInterface;
use App\Contracts\D2\SpbbQueryServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Modules\D3\Services\D3DashboardService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Test\CIUnitTestCase;

final class D3DashboardServiceTest extends CIUnitTestCase
{
    public function testGetPpicDashboardDataBuildsKpisAlertsAndBadges(): void
    {
        $db = new FakeD3DashboardDb([
            '/*d3-chart-trend*/' => [
                ['day' => '2026-12-17', 'target_pcs' => '400.0000', 'result_pcs' => '380.0000'],
                ['day' => '2026-12-18', 'target_pcs' => '800.0000', 'result_pcs' => '0.0000'],
            ],
            '/*d3-chart-wo-stage*/' => [
                ['wo_type' => 'L1', 'status' => 'Pending Material', 'cnt' => 2],
                ['wo_type' => 'L2', 'status' => 'Rework', 'cnt' => 1],
                ['wo_type' => 'QC', 'status' => 'Released', 'cnt' => 3],
            ],
            '/*d3-chart-hpp-product*/' => [
                ['item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g', 'avg_hpp' => '8000.00'],
            ],
            '/*d3-chart-bom-status*/' => [
                ['status' => 'ACTIVE', 'cnt' => 4],
                ['status' => 'WAITING_QC', 'cnt' => 1],
                ['status' => 'INACTIVE', 'cnt' => 2],
            ],
            'FROM bom_headers' => [['total' => 5]],
            'FROM item_standard_costs' => [['total' => 11]],
            'FROM production_orders GROUP BY status, pro_type' => [
                ['status' => 'In Progress', 'pro_type' => 'TUNGGAL', 'cnt' => 2],
                ['status' => 'In Progress', 'pro_type' => 'KONSOLIDASI', 'cnt' => 1],
                ['status' => 'Completed', 'pro_type' => 'TAMBAHAN_RETUR', 'cnt' => 1],
            ],
            'FROM work_orders GROUP BY status, qc_status' => [
                ['status' => 'Pending Material', 'qc_status' => 'PENDING', 'cnt' => 1],
                ['status' => 'Rework', 'qc_status' => 'TIDAK_LULUS', 'cnt' => 1],
                ['status' => 'Completed', 'qc_status' => 'LULUS', 'cnt' => 5],
                ['status' => 'Completed', 'qc_status' => 'PENDING', 'wo_type' => 'L3', 'cnt' => 3],
                ['status' => 'Released', 'qc_status' => 'PENDING', 'wo_type' => 'QC', 'cnt' => 2],
                ['status' => 'Draft', 'qc_status' => 'PENDING', 'wo_type' => 'L1', 'cnt' => 4],
            ],
            'FROM pro_results' => [['avg_hpp' => '5340.00']],
            'FROM bom_headers bh' => [
                ['id' => 1, 'version' => 1, 'is_active' => true, 'updated_at' => '2026-12-10 08:00:00', 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g'],
            ],
            'FROM production_orders po' => [
                ['id' => 1, 'pro_number' => 'PRO-202612-0001', 'pro_type' => 'KONSOLIDASI', 'qty_target' => '2500.0000', 'status' => 'In Progress', 'hpp_per_unit' => '5328.00', 'total_hpp' => '13320000.00', 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g', 'wo_passed_count' => 1, 'wo_total_count' => 4, 'has_rework' => 1, 'has_pending_material' => 0],
            ],
            "WHERE wo.status = 'Pending Material'" => [
                ['id' => 9, 'wo_number' => 'WO-202612-0003-L1', 'level_name' => 'Penggorengan', 'qty_target' => '1000.0000', 'pro_number' => 'PRO-202612-0003', 'item_name' => 'Keripik Kentang Balado 100g'],
            ],
            '/*d3-dashboard-so-queue*/' => [
                ['sales_order_id' => 15, 'so_number' => 'SO-202612-0015', 'so_type' => 'REGULER', 'so_date' => '2026-12-21', 'status' => 'Approved', 'created_at' => '2026-12-21 09:08:07+07', 'approved_at' => '2026-12-21 09:10:00+07', 'customer_name' => 'Pelanggan A', 'sales_order_item_id' => 1, 'item_id' => 10, 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g', 'qty_unallocated_base' => '100.0000'],
            ],
        ]);

        $stockQuery = new class implements StockBalanceQueryServiceInterface {
            public function getAvailableBalances(array $filter = []): array
            {
                return ['details' => [['item_code' => 'RM-KTG-01', 'item_name' => 'Kentang Dieng Segar', 'batch_number' => 'BTH-RM-001', 'expired_date' => '2026-12-18']], 'pagination' => ['total' => 7]];
            }
        };

        $spbbQuery = new class implements SpbbQueryServiceInterface {
            public function listByWorkOrder(array $filter = []): array
            {
                $docs = [];
                for ($i = 1; $i <= 7; $i++) {
                    $docs[] = ['spbb_id' => $i, 'spbb_number' => 'SPBB-202612-002' . $i, 'spbb_type' => 'LANJUTAN', 'status' => 'Requested', 'wo_id' => $i, 'parent_spbb_id' => 1, 'items' => []];
                }
                return $docs;
            }
        };

        $soQuery = new class implements SalesOrderQueryServiceInterface {
            public function getOpenOrders(array $filter = []): array
            {
                return [['sales_order_id' => 15, 'so_number' => 'SO-202612-0015', 'so_type' => 'REGULER', 'status' => 'Approved', 'items' => [['sales_order_item_id' => 1, 'qty_remaining_base' => '100.0000']]]];
            }
            public function getOrderDetail(int $soId): array
            {
                return [];
            }
        };

        $service = new D3DashboardService($db, $stockQuery, $spbbQuery, $soQuery);
        $data    = $service->getPpicDashboardData('year', 20);

        $this->assertSame(5, $data['kpis']['bom_active_count']);
        $this->assertSame(3, $data['kpis']['pro_active_count']);
        $this->assertSame(4, $data['kpis']['pro_total_count']);
        $this->assertSame(1, $data['kpis']['wo_pending_material']);
        $this->assertSame(1, $data['kpis']['wo_rework']);
        $this->assertSame('5340.00', $data['kpis']['avg_hpp_per_unit']);
        $this->assertSame(1, $data['kpis']['pro_type_breakdown']['TAMBAHAN_RETUR']);
        $this->assertSame(5, $data['qc_summary']['PENDING']);
        $this->assertSame(7, $data['spbb_lanjutan_total']);
        $this->assertCount(5, $data['spbb_lanjutan']);
        $this->assertSame(7, $data['near_expiry_total']);
        $this->assertSame(15, $data['notif_count']);
        $alertTitles = array_column($data['alerts'], 'title');
        $this->assertEmpty(array_filter($alertTitles, static fn ($t): bool => str_contains((string) $t, 'SO-202612-0015')));
        $this->assertSame(20, $data['so_limit']);
        $this->assertSame('SO-202612-0015', $data['open_sales_orders'][0]['so_number']);
        $this->assertSame('2026-12-21 09:08:07+07', $data['open_sales_orders'][0]['created_at']);
        $this->assertSame('100.0000', $data['open_sales_orders'][0]['qty_unallocated_total']);
        $this->assertSame(5, D3DashboardService::normalizeSoLimit(7));
        $this->assertSame(50, D3DashboardService::normalizeSoLimit('50'));
        $this->assertSame(1, $data['badges']['wo_rework']);
        $this->assertSame('1200.0000', $data['charts']['production_trend']['total_target']);
        $this->assertSame('380.0000', $data['charts']['production_trend']['total_result']);
        $this->assertArrayNotHasKey('wo_bottleneck', $data['charts']);
        $this->assertSame('8000.00', $data['charts']['hpp_by_product'][0]['avg_hpp']);
        $this->assertSame(7, $data['charts']['bom_status']['total']);
        $this->assertSame('year', $data['charts']['period']['key']);
        $this->assertSame('month', D3DashboardService::normalizePeriod('tidak-valid'));
    }

    public function testGetProductionDashboardDataBuildsOperationalQueuesAndKpis(): void
    {
        $db = new FakeD3DashboardDb([
            '/*d3-chart-trend*/' => [
                ['day' => '2026-12-17', 'target_pcs' => '400.0000', 'result_pcs' => '380.0000'],
                ['day' => '2026-12-18', 'target_pcs' => '800.0000', 'result_pcs' => '0.0000'],
            ],
            'FROM bom_headers' => [['total' => 5]],
            'FROM item_standard_costs' => [['total' => 11]],
            'FROM production_orders GROUP BY status, pro_type' => [
                ['status' => 'In Progress', 'pro_type' => 'TUNGGAL', 'cnt' => 2],
                ['status' => 'Draft', 'pro_type' => 'TUNGGAL', 'cnt' => 1],
            ],
            'FROM work_orders GROUP BY status, qc_status' => [
                ['status' => 'In Progress', 'qc_status' => 'PENDING', 'cnt' => 2],
                ['status' => 'Rework', 'qc_status' => 'TIDAK_LULUS', 'cnt' => 1],
                ['status' => 'Completed', 'qc_status' => 'LULUS', 'cnt' => 4],
            ],
            'WHERE NOT EXISTS (SELECT 1 FROM pro_results' => [['total' => 1]],
            'FROM production_orders po' => [
                ['id' => 1, 'pro_number' => 'PRO-202612-0001', 'pro_type' => 'TUNGGAL', 'qty_target' => '1000.0000', 'status' => 'In Progress', 'hpp_per_unit' => '5200.00', 'total_hpp' => '5200000.00', 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g', 'wo_passed_count' => 2, 'wo_total_count' => 4, 'has_rework' => 1, 'has_pending_material' => 0],
            ],
            'FROM work_orders wo' => [
                ['id' => 2, 'wo_number' => 'WO-202612-0001-L2', 'wo_type' => 'L2', 'level_name' => 'Pembumbuan', 'status' => 'Rework', 'qc_status' => 'TIDAK_LULUS', 'qty_target' => '1000.0000', 'qty_output' => '1000.0000', 'pro_number' => 'PRO-202612-0001', 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g'],
            ],
            '/*d3-chart-wo-stage*/' => [
                ['wo_type' => 'L1', 'status' => 'In Progress', 'cnt' => 2],
                ['wo_type' => 'L3', 'status' => 'Rework', 'cnt' => 1],
                ['wo_type' => 'QC', 'status' => 'Released', 'cnt' => 1],
            ],
            '/*d3-chart-pro-result-pending*/' => [['total' => 2]],
            'GROUP BY i.id, i.code, i.name' => [
                ['item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g', 'total_target' => '1000.0000', 'total_produced' => '800.0000'],
            ],
            '/*d3-dashboard-so-queue*/' => [
                ['sales_order_id' => 16, 'so_number' => 'SO-202612-0016', 'so_type' => 'REGULER', 'so_date' => '2026-12-21', 'status' => 'Approved', 'created_at' => '2026-12-21 10:11:12+07', 'approved_at' => '2026-12-21 10:12:00+07', 'customer_name' => 'Pelanggan B', 'sales_order_item_id' => 2, 'item_id' => 10, 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g', 'qty_unallocated_base' => '200.0000'],
            ],
        ]);

        $stockQuery = new class implements StockBalanceQueryServiceInterface {
            public function getAvailableBalances(array $filter = []): array
            {
                return ['details' => []];
            }
        };

        $spbbQuery = new class implements SpbbQueryServiceInterface {
            public function listByWorkOrder(array $filter = []): array
            {
                return [];
            }
        };

        $soQuery = new class implements SalesOrderQueryServiceInterface {
            public function getOpenOrders(array $filter = []): array
            {
                return [];
            }
            public function getOrderDetail(int $soId): array
            {
                return [];
            }
        };

        $service = new D3DashboardService($db, $stockQuery, $spbbQuery, $soQuery);
        $data    = $service->getProductionDashboardData('week', 10);

        $this->assertSame(2, $data['kpis']['pro_active_count']);
        $this->assertSame(1, $data['kpis']['pro_draft_count']);
        $this->assertSame(2, $data['kpis']['wo_in_progress']);
        $this->assertSame(1, $data['kpis']['wo_rework']);
        $this->assertSame(1, $data['kpis']['ready_pro_result']);
        $this->assertCount(1, $data['priority_wos']);
        $this->assertCount(1, $data['achievements']);
        $this->assertSame(1, $data['badges']['wo_rework']);
        $this->assertSame(4, $data['charts']['wo_queue']['total']);
        $this->assertSame('1200.0000', $data['charts']['production_trend']['total_target']);
        $this->assertSame('380.0000', $data['charts']['production_trend']['total_result']);
        $obstacles = array_column($data['charts']['obstacles'], 'value', 'key');
        $this->assertSame(2, $obstacles['pro_result_pending_qc']);
        $this->assertSame(1, $obstacles['ready_pro_result']);
        $this->assertSame('week', $data['charts']['period']['key']);
        $this->assertSame(10, $data['so_limit']);
        $this->assertSame('SO-202612-0016', $data['open_sales_orders'][0]['so_number']);
        $productionPayload = json_encode([
            'charts' => $data['charts'],
            'achievements' => $data['achievements'],
            'open_sales_orders' => $data['open_sales_orders'],
        ]);
        $this->assertIsString($productionPayload);
        foreach (['avg_hpp', 'hpp_per_unit', 'total_hpp', 'standard_cost', 'unit_price', 'margin'] as $financialKey) {
            $this->assertStringNotContainsString($financialKey, $productionPayload);
        }
        $soQueryLog = array_values(array_filter(
            $db->queries,
            static fn (array $query): bool => str_contains($query['sql'], '/*d3-dashboard-so-queue*/')
        ));
        $this->assertCount(1, $soQueryLog);
        $this->assertStringContainsString('ORDER BY so.created_at DESC, so.id DESC', $soQueryLog[0]['sql']);
        $this->assertSame([10], $soQueryLog[0]['binds']);
    }
}

final class FakeD3DashboardDb extends BaseConnection
{
    /** @var list<array{sql: string, binds: mixed}> */
    public array $queries = [];

    /** @param array<string, list<array<string, mixed>>> $fixtures */
    public function __construct(private array $fixtures)
    {
        parent::__construct(['database' => 'fake', 'DBDriver' => 'Postgre']);
    }

    public function initialize(): bool { return true; }
    public function connect(bool $persistent = false) { return true; }
    public function reconnect(): bool { return true; }
    public function setDatabase(string $databaseName): bool { return true; }
    public function getVersion(): string { return '18.0'; }
    public function _close(): void {}
    public function affectedRows(): int { return 0; }
    public function error(): array { return ['code' => 0, 'message' => '']; }
    public function insertID() { return 0; }

    protected function execute(string $sql) { return true; }
    protected function prepQuery(string $sql) { return $sql; }
    protected function _transBegin(): bool { return true; }
    protected function _transCommit(): bool { return true; }
    protected function _transRollback(): bool { return true; }
    protected function _listTables(bool $constrainByPrefix = false, ?string $tableName = null): array|string { return []; }
    protected function _listColumns($table = ''): array|string { return []; }
    protected function _fieldData(string $table): array { return []; }
    protected function _indexData(string $table): array { return []; }
    protected function _foreignKeyData(string $table): array { return []; }

    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
    {
        $this->queries[] = ['sql' => $sql, 'binds' => $binds];
        $rows = [];
        foreach ($this->fixtures as $needle => $fixtureRows) {
            if (str_contains($sql, $needle)) {
                $rows = $fixtureRows;
                break;
            }
        }

        return new FakeD3DashboardResult($rows);
    }
}

final class FakeD3DashboardResult extends BaseResult
{
    /** @param list<array<string, mixed>> $rows */
    public function __construct(private array $rows)
    {
        $conn = true;
        $res  = null;
        parent::__construct($conn, $res);
    }

    public function getNumRows(): int { return count($this->rows); }
    public function getResultArray(): array { return $this->rows; }
    public function getRowArray(int $n = 0): ?array { return $this->rows[$n] ?? null; }
    public function getFieldCount(): int { return 0; }
    public function getFieldNames(): array { return []; }
    public function getFieldData(): array { return []; }
    public function freeResult(): void {}
    public function dataSeek(int $n = 0): bool { return true; }
    protected function fetchAssoc() { return false; }
    protected function fetchObject(string $className = 'stdClass') { return false; }
}

<?php

declare(strict_types=1);

use App\Contracts\D3\HppEstimateServiceInterface;
use App\Contracts\D3\HppReportServiceInterface;
use App\Contracts\D3\ProAllocationServiceInterface;
use App\Contracts\D3\ProResultQueryServiceInterface;
use App\Contracts\D3\WorkOrderMaterialSyncServiceInterface;
use App\Contracts\D3\WorkOrderQcGateServiceInterface;
use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\ProResultRepositoryInterface;
use App\Modules\D3\Services\HppEstimateService;
use App\Modules\D3\Services\HppReportService;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Services\ProAllocationService;
use App\Modules\D3\Services\ProResultQueryService;
use App\Modules\D3\Services\ProResultService;
use App\Modules\D3\Services\ProductionReportService;
use App\Modules\D3\Services\WorkOrderMaterialSyncService;
use App\Modules\D3\Services\WorkOrderQcGateService;
use App\Modules\D3\Services\WorkOrderQueryService;
use App\Modules\D3\Services\WorkOrderService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Test\CIUnitTestCase;

final class D3ContractServicesTest extends CIUnitTestCase
{
    public function testNativeContractClassesExistAndImplementInterfaces(): void
    {
        $this->assertInstanceOf(HppEstimateServiceInterface::class, new HppEstimateService($this->ppicStub()));
        $this->assertInstanceOf(HppReportServiceInterface::class, new HppReportService($this->reportStub()));
        $this->assertInstanceOf(WorkOrderQueryServiceInterface::class, new WorkOrderQueryService(new D3ContractFakeDb([])));
        $this->assertInstanceOf(WorkOrderQcGateServiceInterface::class, new WorkOrderQcGateService($this->workOrderStub()));
        $this->assertInstanceOf(WorkOrderMaterialSyncServiceInterface::class, new WorkOrderMaterialSyncService(new D3ContractFakeDb([]), $this->auditStub(), $this->idempotencyStub()));
        $this->assertInstanceOf(ProAllocationServiceInterface::class, new ProAllocationService(new D3ContractFakeDb([]), $this->auditStub(), $this->idempotencyStub()));
        $this->assertInstanceOf(ProResultQueryServiceInterface::class, new ProResultQueryService($this->proResultStub()));

        foreach ([
            'HppEstimateService.php',
            'HppReportService.php',
            'WorkOrderQueryService.php',
            'WorkOrderQcGateService.php',
            'WorkOrderMaterialSyncService.php',
            'ProAllocationService.php',
            'ProResultQueryService.php',
            'ProResultService.php',
        ] as $file) {
            $this->assertFileExists(APPPATH . 'Modules/D3/Services/' . $file);
        }
    }

    public function testDelegateContractServicesKeepLegacyServiceBehavior(): void
    {
        $this->assertSame('7000.00', (new HppEstimateService($this->ppicStub()))->getLatestUnitHpp(1)['estimated_hpp_per_unit']);
        $this->assertSame('100.00', (new HppReportService($this->reportStub()))->getPeriodSummary('2026-12-01', '2026-12-31')['total_hpp_net']);
        $this->assertSame('LULUS', (new WorkOrderQcGateService($this->workOrderStub()))->updateQcStatus(1, [])['qc_status']);
        $this->assertSame('Inspected', (new ProResultQueryService($this->proResultStub()))->listPendingQc(['status' => 'Inspected'])[0]['status']);
    }

    public function testWorkOrderQuerySplitsQcStatusAppliesLimitAndBuildsContractPayload(): void
    {
        $db = new D3ContractFakeDb([
            'FROM wo_bom_snapshots' => [
                [
                    'work_order_id' => 4, 'item_id' => 8, 'item_type_snapshot' => 'RM',
                    'qty_recipe' => '50.0000', 'qty_reserve' => '5.0000', 'qty_required' => '55.0000',
                    'qty_from_wh_prod' => '5.0000', 'standard_cost_snapshot' => '1000.00',
                ],
            ],
            'FROM work_orders wo' => [
                [
                    'id' => 4, 'pro_id' => 1, 'pro_number' => 'PRO-202612-0001', 'pro_type' => 'TUNGGAL',
                    'pro_status' => 'In Progress', 'pro_qty_target' => '1000.0000', 'item_fg_id' => 1,
                    'fg_code' => 'FG-KTG-ORI', 'fg_name' => 'Keripik Kentang Original 100g',
                    'net_weight_grams' => '100.00', 'wo_number' => 'WO-202612-0001-L3', 'wo_type' => 'L3',
                    'level_name' => 'Pengemasan', 'status' => 'Completed', 'qc_status' => 'PENDING',
                    'qty_target' => '1000.0000', 'qty_output' => '1000.0000',
                    'output_uom' => 'PCS', 'output_item_name' => 'Keripik Kentang Original 100g',
                    'created_at' => '2026-12-03 10:00:00+07', 'l3_status' => 'Completed', 'l3_qc_status' => 'PENDING', 'l3_qty_output' => '1000.0000',
                ],
            ],
        ]);

        $rows = (new WorkOrderQueryService($db))->listByFilter([
            'status'    => 'Completed',
            'qc_status' => 'PENDING,TIDAK_LULUS',
            'limit'     => 2,
        ]);

        $this->assertCount(1, $rows);
        $this->assertSame(4, $rows[0]['work_order_id']);
        $this->assertSame('PCS', $rows[0]['output_uom']);
        $this->assertTrue($rows[0]['inspection_ready']);
        $this->assertSame('Completed', $rows[0]['l3_status']);
        $this->assertSame('50.0000', $rows[0]['rm_bom_snapshots'][0]['net_spbb_qty']);
        $this->assertStringContainsString('LIMIT 2', $db->queries[0]['sql']);
        $this->assertContains('PENDING', $db->queries[0]['binds']);
        $this->assertContains('TIDAK_LULUS', $db->queries[0]['binds']);
    }

    public function testWorkOrderQueryRejectsInvalidFilterWithBadRequest(): void
    {
        try {
            (new WorkOrderQueryService(new D3ContractFakeDb([])))->listByFilter(['status' => 'Selesai']);
            $this->fail('Filter status tidak valid harus ditolak.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(400, $e->getHttpStatus());
        }
    }

    public function testPeriodSummaryAddsContractTotalsAndBreakdown(): void
    {
        $db = new D3ContractFakeDb([
            'AS snapshot_rows' => [[
                'snapshot_rows' => 2, 'total_qty_recipe' => '2327.2727',
                'total_qty_reserve' => '232.7273', 'total_qty_required' => '2560.0000',
                'total_hpp_recipe' => '5610000.00',
            ]],
            'AS total_pro_count' => [[
                'total_pro_count' => 1, 'total_material' => '6120000.00', 'total_overhead' => '1020000.00',
                'total_spbb_lanjutan' => '80000.00', 'total_leftover_deduction' => '32000.00',
                'total_output' => '1000.0000',
            ]],
            'AS wo_total' => [[
                'id' => 1, 'pro_number' => 'PRO-202612-0001', 'pro_type' => 'TUNGGAL',
                'qty_target' => '1000.0000', 'status' => 'Completed',
                'total_hpp_material' => '6120000.00', 'total_hpp_overhead' => '1020000.00',
                'total_hpp_spbb_lanjutan' => '80000.00', 'total_hpp_leftover_deduction' => '32000.00',
                'total_hpp' => '7188000.00', 'hpp_per_unit' => '7188.00',
                'qty_produced' => '1000.0000', 'effective_total_hpp' => '7188000.00',
                'effective_hpp_per_unit' => '7188.00', 'item_code' => 'FG-KTG-ORI',
                'item_name' => 'Keripik Kentang Original 100g',
            ]],
            "WHERE item_type = 'FG'" => [['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang Original 100g']],
        ]);

        $res = (new ProductionReportService($db))->getPeriodSummary('2026-12-01', '2026-12-31');

        $this->assertSame(['start' => '2026-12-01', 'end' => '2026-12-31'], $res['period']);
        $this->assertSame('2327.2727', $res['total_qty_recipe']);
        $this->assertSame('5610000.00', $res['total_hpp_recipe']);
        $this->assertSame('510000.00', $res['total_hpp_reserve_used']);
        $this->assertSame('6120000.00', $res['total_hpp_material']);
        $this->assertSame('7188000.00', $res['total_hpp_net']);
        $this->assertSame('PRO-202612-0001', $res['breakdown_by_pro'][0]['pro_number']);
        $this->assertArrayHasKey('summary', $res);
        $this->assertArrayHasKey('rows', $res);
    }

    public function testProResultQueryHonorsInspectedStatusAndContractPayload(): void
    {
        $repo = new class implements ProResultRepositoryInterface {
            public array $lastFilters = [];
            public function connection(): BaseConnection { return new D3ContractFakeDb([]); }
            public function listResults(array $filters = []): array
            {
                $this->lastFilters = $filters;
                return [[
                    'id' => 1, 'pro_id' => 1, 'pro_number' => 'PRO-202612-0001', 'pro_type' => 'TUNGGAL',
                    'item_fg_id' => 1, 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g',
                    'net_weight_grams' => '100.00', 'unit_code' => 'PCS', 'qty_produced' => '1000.0000',
                    'status' => 'Inspected', 'created_at' => '2026-12-03 10:00:00+07',
                ]];
            }
            public function listReadyPros(): array { return []; }
            public function findResult(int $id): ?array { return null; }
            public function lockPro(int $proId): ?array { return null; }
            public function lockResult(int $id): ?array { return null; }
            public function findProWorkOrders(int $proId): array { return []; }
            public function hasResultForPro(int $proId): bool { return false; }
            public function insertResult(array $data): int { return 1; }
            public function updatePro(int $proId, array $data): void {}
            public function updateResult(int $id, array $data): void {}
        };

        $svc  = new ProResultService($repo, $this->auditStub(), $this->idempotencyStub());
        $rows = (new ProResultQueryService($svc))->listPendingQc(['status' => 'Inspected', 'limit' => 5]);

        $this->assertSame('Inspected', $repo->lastFilters['status']);
        $this->assertSame(5, $repo->lastFilters['limit']);
        $this->assertSame(1, $rows[0]['pro_result_id']);
        $this->assertSame('PCS', $rows[0]['output_uom']);
        $this->assertSame('Keripik Kentang Original 100g', $rows[0]['output_item_name']);
        $this->assertSame('100.00', $rows[0]['net_weight_grams']);
    }

    public function testProAllocationAddsSalesReturnStatus(): void
    {
        $db = new D3ContractFakeDb([
            'FROM pro_so_allocations psa' => [[
                'id' => 1, 'pro_id' => 1, 'sales_order_id' => 1, 'so_number' => 'SO-1',
                'customer_name' => 'Customer', 'sales_order_item_id' => 1, 'sales_return_id' => 2,
                'sales_return_status' => 'Replacement In Progress', 'priority_order' => 1,
                'qty_allocated' => '1000.0000', 'qty_fulfilled' => '0.0000',
                'so_qty_ordered' => '1000.0000', 'so_qty_ordered_base' => '1000.0000',
                'so_qty_delivered_base' => '0.0000', 'so_unit_code' => 'PCS', 'soi_sales_order_id' => 1, 'soi_item_id' => 1,
            ]],
            'FROM production_orders WHERE id = ?' => [[
                'id' => 1, 'pro_number' => 'PRO-1', 'pro_type' => 'TAMBAHAN_RETUR',
                'item_fg_id' => 1, 'qty_target' => '1000.0000', 'status' => 'In Progress',
            ]],
        ]);

        $res = (new ProAllocationService($db, $this->auditStub(), $this->idempotencyStub()))->getOrderedAllocations(1);

        $this->assertSame('Replacement In Progress', $res['allocations'][0]['sales_return_status']);
        $this->assertSame('1000.0000', $res['allocations'][0]['qty_open']);
        $this->assertStringContainsString('LEFT JOIN sales_returns sr', $db->queries[1]['sql']);
    }

    public function testSixContractRoutesUseConsumerPermissions(): void
    {
        $routes = (string) file_get_contents(APPPATH . 'Modules/D3/Config/Routes.php');

        $this->assertStringContainsString("get('api/v1/production/hpp-estimate'", $routes);
        $this->assertStringContainsString('auth:any,d1.so.create,d1.so.approve,d3.ppic.manage', $routes);
        $this->assertStringContainsString("get('api/v1/production/work-orders'", $routes);
        $this->assertStringContainsString('auth:any,d2.inventory.post,d4.qc.inspect,d3.ppic.manage,d3.production.manage', $routes);
        $this->assertStringContainsString("patch('api/v1/production/work-orders/(:num)/qc-status'", $routes);
        $this->assertStringContainsString("patch('api/v1/production/work-orders/(:num)/spbb-sync'", $routes);
        $this->assertStringContainsString("get('api/v1/production/pro-results'", $routes);
        $this->assertStringContainsString("patch('api/v1/production/pro-results/(:num)/status'", $routes);
        $this->assertStringContainsString("'filter' => 'auth:d4.qc.inspect'", $routes);
        $this->assertStringContainsString("'filter' => 'auth:d2.inventory.post'", $routes);

        $controller = (string) file_get_contents(APPPATH . 'Modules/D3/Controllers/Api/ProductionContractController.php');
        $this->assertStringContainsString('requiredIdempotencyKey()', $controller);
        $this->assertStringContainsString("session()->get('user_id')", $controller);
    }

    private function ppicStub(): PpicMasterService
    {
        return new class extends PpicMasterService {
            public function __construct() {}
            public function getLatestUnitHpp(int $itemFgId): array { return ['estimated_hpp_per_unit' => '7000.00']; }
        };
    }

    private function reportStub(): ProductionReportService
    {
        return new class extends ProductionReportService {
            public function __construct() {}
            public function getPeriodSummary(string $startDate, string $endDate, ?int $itemFgId = null): array { return ['total_hpp_net' => '100.00']; }
        };
    }

    private function workOrderStub(): WorkOrderService
    {
        return new class extends WorkOrderService {
            public function __construct() {}
            public function updateQcStatus(int $woId, array $payload, ?string $idempotencyKey = null): array { return ['qc_status' => 'LULUS']; }
        };
    }

    private function proResultStub(): ProResultService
    {
        return new class extends ProResultService {
            public function __construct() {}
            public function listPendingQc(array $filter = []): array { return [['status' => $filter['status'] ?? 'Pending QC']]; }
            public function getById(int $proResultId): array { return ['pro_result_id' => $proResultId]; }
        };
    }

    private function auditStub(): AuditLogServiceInterface
    {
        return new class implements AuditLogServiceInterface {
            public function record(array $dto): array { return ['id' => 1]; }
            public function search(array $filter = []): array { return []; }
        };
    }

    private function idempotencyStub(): IdempotencyGuard
    {
        return new class extends IdempotencyGuard {
            public function __construct() {}
            public function requireKey(?string $key): string { return (string) $key; }
            public function assertUniqueInAuditLog(string $domainCode, string $action, ?string $key, string $errorCode = 'VAL-086', ?string $message = null): void {}
        };
    }
}

final class D3ContractFakeDb extends BaseConnection
{
    /** @var list<array{sql: string, binds: array}> */
    public array $queries = [];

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
        $this->queries[] = ['sql' => $sql, 'binds' => is_array($binds) ? $binds : []];
        $rows = [];
        foreach ($this->fixtures as $needle => $fixtureRows) {
            if (str_contains($sql, $needle)) {
                $rows = $fixtureRows;
                break;
            }
        }

        return new class ($rows) extends BaseResult {
            public function __construct(private array $rows) { $c = true; $r = null; parent::__construct($c, $r); }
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
        };
    }
}

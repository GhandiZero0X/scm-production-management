<?php

declare(strict_types=1);

use App\Modules\D3\Services\ProductionReportService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Test\CIUnitTestCase;

final class ProductionReportServiceTest extends CIUnitTestCase
{
    public function testGetPeriodSummaryAggregatesHppAndAveragePerUnit(): void
    {
        $db = new FakeProductionReportDb([
            'FROM production_orders po' => [
                [
                    'id' => 1, 'pro_number' => 'PRO-1', 'pro_type' => 'TUNGGAL', 'qty_target' => '1000.0000',
                    'status' => 'Completed', 'total_hpp_material' => '4000000.00', 'total_hpp_overhead' => '1000000.00',
                    'total_hpp_spbb_lanjutan' => '100000.00', 'total_hpp_leftover_deduction' => '100000.00',
                    'total_hpp' => '5000000.00', 'hpp_per_unit' => '5000.00', 'qty_produced' => '1000.0000',
                    'effective_total_hpp' => '5000000.00', 'effective_hpp_per_unit' => '5000.00',
                    'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Original',
                ],
            ],
            "WHERE item_type = 'FG'" => [['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Original']],
        ]);

        $svc = new ProductionReportService($db);
        $res = $svc->getPeriodSummary('2026-12-01', '2026-12-31');

        $this->assertSame(1, $res['summary']['total_pro']);
        $this->assertSame('5000000.00', $res['summary']['total_hpp']);
        $this->assertSame('5000.00', $res['summary']['avg_hpp_per_unit']);
    }

    public function testGetMaterialUsageReportAggregatesRmAndJasaCosts(): void
    {
        $db = new FakeProductionReportDb([
            'FROM wo_bom_snapshots wbs' => [
                ['item_type_snapshot' => 'RM', 'qty_from_wh_prod' => '2.0000', 'qty_leftover' => '1.0000', 'subtotal_cost' => '180000.00'],
                ['item_type_snapshot' => 'JASA', 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'subtotal_cost' => '30000.00'],
            ],
        ]);

        $svc = new ProductionReportService($db);
        $res = $svc->getMaterialUsageReport();

        $this->assertSame(2, $res['kpis']['total_rows']);
        $this->assertSame('180000.00', $res['kpis']['total_rm_cost']);
        $this->assertSame('30000.00', $res['kpis']['total_jasa_cost']);
        $this->assertSame('1.0000', $res['kpis']['total_leftover']);
    }
}

final class FakeProductionReportDb extends BaseConnection
{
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

<?php

declare(strict_types=1);

use App\Modules\D3\Controllers\ProductionReports;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\ProductionReportService;
use App\Modules\D3\Services\SimplePdfBuilder;
use App\Modules\D3\Support\ExcelExporter;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Test\CIUnitTestCase;
use PhpOffice\PhpSpreadsheet\IOFactory;

final class ProductionReportServiceTest extends CIUnitTestCase
{
    public function testGetPeriodSummaryAggregatesHppAndAveragePerUnit(): void
    {
        $db = new FakeProductionReportDb([
            'AS total_pro_count' => [[
                'total_pro_count' => 1, 'total_material' => '4000000.00', 'total_overhead' => '1000000.00',
                'total_spbb_lanjutan' => '100000.00', 'total_leftover_deduction' => '100000.00',
                'total_output' => '1000.0000',
            ]],
            'AS wo_total' => [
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
        // Komponen KPI harus menjumlah tepat ke total HPP.
        $components = bcsub(
            bcadd(bcadd($res['summary']['total_material'], $res['summary']['total_overhead'], 2), $res['summary']['total_spbb_lanjutan'], 2),
            $res['summary']['total_leftover_deduction'],
            2
        );
        $this->assertSame($res['summary']['total_hpp'], $components);
        $this->assertFalse($res['truncated']);
    }

    public function testGetMaterialUsageReportAggregatesRmAndJasaCosts(): void
    {
        $db = new FakeProductionReportDb([
            'AS total_rows_count' => [[
                'total_rows_count' => 2, 'total_rm_cost' => '180000.00', 'total_jasa_cost' => '30000.00',
                'total_wh_prod' => '2.0000', 'total_leftover' => '1.0000',
            ]],
            'AS wo_date' => [
                ['item_type_snapshot' => 'RM', 'qty_from_wh_prod' => '2.0000', 'qty_leftover' => '1.0000', 'subtotal_cost' => '180000.00'],
                ['item_type_snapshot' => 'JASA', 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'subtotal_cost' => '30000.00'],
            ],
        ]);

        $svc = new ProductionReportService($db);
        $res = $svc->getMaterialUsageReport();

        $this->assertSame(2, $res['kpis']['total_rows']);
        $this->assertSame('180000.00', $res['kpis']['total_rm_cost']);
        $this->assertSame('30000.00', $res['kpis']['total_jasa_cost']);
        $this->assertArrayHasKey('total_qc_cost', $res['kpis']);
        $this->assertSame('1.0000', $res['kpis']['total_leftover']);
    }

    public function testMaterialUsageFiltersUseWoDateEscapedIlikeAndStageFilters(): void
    {
        $db  = new FakeProductionReportDb([
            'AS total_rows_count' => [['total_rows_count' => 0]],
            'AS wo_date'          => [],
        ]);
        $svc = new ProductionReportService($db);
        $svc->getMaterialUsageReport([
            'q'         => '100%_x\\',
            'date_from' => '2026-12-01',
            'date_to'   => '2026-12-31',
            'wo_type'   => 'L3',
            'item_type' => 'RM',
        ]);

        $rowsQuery = $db->queries[0];
        $this->assertStringContainsString('COALESCE(wo.completed_at, wo.started_at, wo.created_at)', $rowsQuery['sql']);
        $this->assertStringContainsString("AT TIME ZONE 'Asia/Jakarta'", $rowsQuery['sql']);
        $this->assertStringNotContainsString('(po.created_at AT TIME ZONE', $rowsQuery['sql']);
        $this->assertStringContainsString("ESCAPE '\\'", $rowsQuery['sql']);
        $this->assertStringContainsString('LIMIT ' . (ProductionReportService::MAX_REPORT_ROWS + 1), $rowsQuery['sql']);
        $this->assertContains('%100\\%\\_x\\\\%', $rowsQuery['binds']);
        $this->assertContains('L3', $rowsQuery['binds']);
        $this->assertContains('RM', $rowsQuery['binds']);
    }

    public function testMaterialUsageRowsAreBoundedAndFlaggedTruncated(): void
    {
        $many = array_fill(0, ProductionReportService::MAX_REPORT_ROWS + 1, ['item_type_snapshot' => 'RM']);
        $db   = new FakeProductionReportDb([
            'AS total_rows_count' => [['total_rows_count' => count($many)]],
            'AS wo_date'          => $many,
        ]);

        $res = (new ProductionReportService($db))->getMaterialUsageReport();

        $this->assertTrue($res['truncated']);
        $this->assertCount(ProductionReportService::MAX_REPORT_ROWS, $res['rows']);
        $this->assertSame(ProductionReportService::MAX_REPORT_ROWS + 1, $res['kpis']['total_rows']);
    }

    public function testInvalidReportDatesAndFiltersThrowValidationError(): void
    {
        $svc = new ProductionReportService(new FakeProductionReportDb([]));

        foreach ([
            static fn () => $svc->getProductionHppReport(['date_from' => '2026-02-30']),
            static fn () => $svc->getMaterialUsageReport(['date_from' => '31-12-2026']),
            static fn () => $svc->getMaterialUsageReport(['date_from' => '2026-12-31', 'date_to' => '2026-12-01']),
            static fn () => $svc->getMaterialUsageReport(['wo_type' => 'L4']),
            static fn () => $svc->getMaterialUsageReport(['item_type' => 'FG']),
            static fn () => $svc->getProductionHppReport(['pro_type' => 'LAIN']),
            static fn () => $svc->getProductionHppReport(['item_fg_id' => 'abc']),
            static fn () => $svc->getPeriodSummary('bukan-tanggal', '2026-12-31'),
        ] as $call) {
            try {
                $call();
                $this->fail('Filter tidak valid harus melempar DomainValidationException.');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-002', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
            }
        }
    }

    public function testExcelCellsNeutralizeSpreadsheetFormulas(): void
    {
        $content = ExcelExporter::build([
            ['Nilai'],
            ["=2+5+cmd|' /C calc'!A0"],
            ['+SUM(A1:A9)'],
            ['-2+3'],
            ['@SUM(A1:A9)'],
            ['  =HYPERLINK("x")'],
            ["\t=cmd"],
            ['-100000.00'],
            ['Keripik Original'],
        ], 'Laporan');
        $this->assertStringStartsWith("PK\x03\x04", $content, 'Export laporan harus workbook xlsx.');

        $path = tempnam(sys_get_temp_dir(), 'd3-excel-');
        $this->assertIsString($path);
        try {
            file_put_contents($path, $content);
            $sheet = IOFactory::load($path)->getActiveSheet();
            $this->assertSame("'=2+5+cmd|' /C calc'!A0", $sheet->getCell('A2')->getValue());
            $this->assertSame("'+SUM(A1:A9)", $sheet->getCell('A3')->getValue());
            $this->assertSame("'-2+3", $sheet->getCell('A4')->getValue());
            $this->assertSame("'@SUM(A1:A9)", $sheet->getCell('A5')->getValue());
            $this->assertSame("'  =HYPERLINK(\"x\")", $sheet->getCell('A6')->getValue());
            $this->assertSame("'\t=cmd", $sheet->getCell('A7')->getValue());
            // Angka murni dan teks biasa tidak diubah.
            $this->assertEqualsWithDelta(-100000.00, (float) $sheet->getCell('A8')->getValue(), 0.001);
            $this->assertSame('Keripik Original', $sheet->getCell('A9')->getValue());
        } finally {
            @unlink($path);
        }
    }

    public function testPdfDecimalFormattingUsesStringMath(): void
    {
        $format = new ReflectionMethod(ProductionReports::class, 'formatDecimal');

        $this->assertSame('5.000.000,00', $format->invoke(null, '5000000.00', 2));
        $this->assertSame('1.235', $format->invoke(null, '1234.5', 0));
        $this->assertSame('-1.235', $format->invoke(null, '-1234.5', 0));
        $this->assertSame('9.007.199.254.740.993,00', $format->invoke(null, '9007199254740993.00', 2));
        $this->assertSame('0,01', $format->invoke(null, '0.005', 2));
    }

    public function testPdfDatesAndPrintedAtUseWib(): void
    {
        $formatDate = new ReflectionMethod(ProductionReports::class, 'formatDateTimeWib');
        // 17:30 UTC = 00:30 WIB keesokan hari.
        $this->assertSame('02/12/2026 00:30:00 WIB', $formatDate->invoke(null, '2026-12-01 17:30:00+00'));
        $this->assertSame('01/12/2026 10:00:00 WIB', $formatDate->invoke(null, '2026-12-01 10:00:00+07'));
        $this->assertSame('-', $formatDate->invoke(null, null));

        $render = new ReflectionMethod(SimplePdfBuilder::class, 'renderTableHtml');
        $before = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('d/m/Y H:i:s') . ' WIB';
        $html   = $render->invoke(null, 'Judul', 'Sub', ['A'], [['1']], [10], []);
        $after  = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('d/m/Y H:i:s') . ' WIB';
        $this->assertTrue(str_contains($html, $before) || str_contains($html, $after));
    }
}

final class FakeProductionReportDb extends BaseConnection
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

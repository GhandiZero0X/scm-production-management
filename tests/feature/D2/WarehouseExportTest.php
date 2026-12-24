<?php

declare(strict_types=1);

namespace Tests\Feature\D2;

use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\D2\StockLedgerQueryServiceInterface;
use App\Contracts\D2\WarehouseQueryServiceInterface;
use App\Libraries\ExcelExportService;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\SpbbPostingService;
use App\Modules\D2\Services\StockMutationService;
use App\Modules\D2\Services\WarehouseDashboardService;
use App\Modules\D2\Services\WarehouseExportService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\D2\InMemoryAuditLogService;
use Tests\Support\D2\TestDbResult;

/**
 * Automated tests for Warehouse Excel (.xlsx) & PDF Export (UC-29, Tabel 2.4, FR-SYS-07*, FR-D2-14*, NFR-SEC-09*):
 * - TC-D2-14-1 (Export Kartu Stok, Saldo, Monitoring Umur, Master Gudang dalam XLSX & PDF + audit log + HTTP routes)
 * - TC-D2-14-2 (Export Dokumen SPBB PDF: SINGLE_SPBB 2 TTD & RECAP_BY_PRO 3 TTD + HTTP routes)
 * - TC-SYS-07-2 (Sanitasi Excel Formula Injection =, +, -, @, \t, \r)
 * - TC-SYS-07-3 (Tolak RBAC/format Tabel 2.4 VAL-123/124 + ACCESS_DENIED log, VAL-125..127)
 */
final class WarehouseExportTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const CLOCK_NOW = '2026-12-15 14:30:45+07:00';

    protected function tearDown(): void
    {
        Services::reset(true);
        parent::tearDown();
    }

    public function testTcD2141ExportsAllWarehouseReportsInXlsxAndPdfWithAuditAndHttpRoutes(): void
    {
        $h       = $this->createHarness();
        $service = $h['service'];
        $audit   = $h['audit'];
        $actor   = [
            'user_id'        => 6,
            'username'       => 'wh_jfn',
            'actor_username' => 'wh_jfn',
            'full_name'      => 'Agus Gudang',
            'role_code'      => 'warehouse',
            'ip_address'     => '127.0.0.1',
        ];

        // 1. Kartu Stok XLSX + PDF
        $scXlsx = $service->export('stock_card', 'xlsx', ['warehouse_code' => 'WH-RM', 'start_date' => '2026-12-01', 'end_date' => '2026-12-15'], $actor);
        $this->assertSame('kartu_stok_20261215_143045.xlsx', $scXlsx['filename']);
        $this->assertSame(ExcelExportService::MIME_XLSX, $scXlsx['mime_type']);
        $this->assertStringStartsWith("PK\x03\x04", $scXlsx['content']);
        $this->assertStringContainsString('RCV-202612-0001', $this->xlsxToText($scXlsx['content']));

        $scPdf = $service->export('stock_card', 'pdf', ['warehouse_code' => 'WH-RM'], $actor);
        $this->assertSame('kartu_stok_20261215_143045.pdf', $scPdf['filename']);
        $this->assertStringStartsWith('%PDF-', $scPdf['content']);
        $this->assertStringContainsString('PT JATIM FOOD NUSANTARA', (string) $scPdf['html_preview']);
        $this->assertStringContainsString('border: 0', (string) $scPdf['html_preview']);
        $this->assertStringContainsString('Gudang: WH-RM', (string) $scPdf['html_preview']);
        $this->assertStringContainsString('Agus Gudang', (string) $scPdf['html_preview']);
        $this->assertStringContainsString('15/12/2026 14:30 WIB', (string) $scPdf['html_preview']);

        // 2. Rekap Saldo XLSX + PDF
        $balXlsx = $service->export('stock_balances', 'xlsx', ['warehouse_code' => 'WH-FG'], $actor);
        $this->assertSame('saldo_stok_20261215_143045.xlsx', $balXlsx['filename']);
        $this->assertStringStartsWith("PK\x03\x04", $balXlsx['content']);
        $balPdf = $service->export('stock_balances', 'pdf', ['warehouse_code' => 'WH-FG'], $actor);
        $this->assertStringStartsWith('%PDF-', $balPdf['content']);

        // 3. Near-Expiry / Expired Dashboard Monitoring XLSX + PDF
        $expXlsx = $service->export('expiry_monitor', 'xlsx', ['age_filter' => 'NEAR_EXPIRY'], $actor);
        $this->assertSame('monitoring_umur_stok_20261215_143045.xlsx', $expXlsx['filename']);
        $this->assertSame(1, $expXlsx['row_count']);
        $this->assertStringStartsWith("PK\x03\x04", $expXlsx['content']);
        $expPdf = $service->export('expiry_monitor', 'pdf', ['age_filter' => 'NEAR_EXPIRY'], $actor);
        $this->assertStringStartsWith('%PDF-', $expPdf['content']);

        // 4. Master Warehouse & Location XLSX + PDF (ppic_manager also allowed)
        $ppicActor = ['user_id' => 4, 'username' => 'ppic_jfn', 'full_name' => 'Fajar PPIC', 'role_code' => 'ppic_manager'];
        $whXlsx    = $service->export('warehouses', 'xlsx', [], $ppicActor);
        $this->assertSame('master_warehouse_location_20261215_143045.xlsx', $whXlsx['filename']);
        $this->assertStringStartsWith("PK\x03\x04", $whXlsx['content']);
        $whPdf = $service->export('warehouses', 'pdf', [], $ppicActor);
        $this->assertStringStartsWith('%PDF-', $whPdf['content']);

        // 5. Production staff allowed read-only XLSX & PDF for Kartu Stok
        $prodActor = ['user_id' => 5, 'username' => 'prod_jfn', 'full_name' => 'Budi Produksi', 'role_code' => 'production'];
        $prodPdf   = $service->export('stock_card', 'pdf', [], $prodActor);
        $this->assertStringStartsWith('%PDF-', $prodPdf['content']);

        // Verify all 9 successful exports were logged to master_log_activities
        $this->assertCount(9, $audit->records);
        foreach ($audit->records as $log) {
            $this->assertSame('EXPORT', $log['event_category']);
            $this->assertSame('EXPORT', $log['action']);
            $this->assertSame('SUCCESS', $log['status']);
            $this->assertSame('D2', $log['domain_code']);
            $this->assertArrayHasKey('format', $log['payload']);
            $this->assertContains($log['payload']['format'], ['XLSX', 'PDF']);
            $this->assertArrayHasKey('filters', $log['payload']);
        }

        // 6. HTTP Feature route verification via CodeIgniter FeatureTestTrait
        Services::injectMock('warehouseExport', $service);

        $resXlsx = $this->withSession([
            'user_id'   => 6,
            'username'  => 'wh_jfn',
            'full_name' => 'Agus Gudang',
            'role_code' => 'warehouse',
        ])->get('warehouse/stock-card/export/xlsx?warehouse_code=WH-RM');
        $resXlsx->assertStatus(200);
        $this->assertStringContainsString(ExcelExportService::MIME_XLSX, $resXlsx->response()->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('attachment; filename="kartu_stok_20261215_143045.xlsx"', $resXlsx->response()->getHeaderLine('Content-Disposition'));
        $this->assertStringStartsWith("PK\x03\x04", (string) $resXlsx->response()->getBody());

        $resDashPdf = $this->withSession([
            'user_id'   => 6,
            'username'  => 'wh_jfn',
            'full_name' => 'Agus Gudang',
            'role_code' => 'warehouse',
        ])->get('warehouse/dashboard/export/pdf?age_filter=NEAR_EXPIRY');
        $resDashPdf->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', (string) $resDashPdf->response()->getBody());

        $resWhXlsx = $this->withSession([
            'user_id'   => 4,
            'username'  => 'ppic_jfn',
            'full_name' => 'Fajar PPIC',
            'role_code' => 'ppic_manager',
        ])->get('master/warehouses/export/xlsx');
        $resWhXlsx->assertStatus(200);
        $this->assertStringContainsString('master_warehouse_location_20261215_143045.xlsx', $resWhXlsx->response()->getHeaderLine('Content-Disposition'));
        $this->assertStringStartsWith("PK\x03\x04", (string) $resWhXlsx->response()->getBody());
    }

    public function testTcD2142ExportsSpbbPdfInSingleAndRecapByProModes(): void
    {
        $h       = $this->createHarness();
        $service = $h['service'];
        $actor   = ['user_id' => 6, 'username' => 'wh_jfn', 'full_name' => 'Agus Gudang', 'role_code' => 'warehouse'];

        // 1. scope=SINGLE_SPBB (2 blok TTD: Gudang & Produksi)
        $single = $service->export('spbb', 'pdf', ['scope' => 'SINGLE_SPBB', 'spbb_id' => 1], $actor);
        $this->assertSame('spbb_20261215_143045.pdf', $single['filename']);
        $this->assertStringStartsWith('%PDF-', $single['content']);
        $this->assertStringContainsString('SURAT PENGELUARAN BAHAN BAKU', (string) $single['html_preview']);
        $this->assertStringContainsString('SPBB-202612-0001', (string) $single['html_preview']);
        $this->assertStringContainsString('Staff Gudang (WH-RM)', (string) $single['html_preview']);
        $this->assertStringContainsString('Staff Produksi', (string) $single['html_preview']);
        $this->assertStringNotContainsString('Tim Quality Control', (string) $single['html_preview']);

        // 2. scope=RECAP_BY_PRO (gabungan semua SPBB Posted 1 PRO + 3 blok TTD)
        $recap = $service->export('spbb', 'pdf', ['scope' => 'RECAP_BY_PRO', 'pro_id' => 1], $actor);
        $this->assertSame('spbb_rekap_pro_20261215_143045.pdf', $recap['filename']);
        $this->assertStringStartsWith('%PDF-', $recap['content']);
        $this->assertSame(3, $recap['row_count']);
        $this->assertStringContainsString('REKAP SURAT PENGELUARAN BAHAN BAKU', (string) $recap['html_preview']);
        $this->assertStringContainsString('SPBB-202612-0001', (string) $recap['html_preview']);
        $this->assertStringContainsString('SPBB-202612-0002', (string) $recap['html_preview']);
        $this->assertStringContainsString('SPBB-202612-0003', (string) $recap['html_preview']);
        $this->assertStringContainsString('Staff Gudang (WH-RM)', (string) $recap['html_preview']);
        $this->assertStringContainsString('Staff Produksi', (string) $recap['html_preview']);
        $this->assertStringContainsString('Tim Quality Control', (string) $recap['html_preview']);

        // 3. scope=PER_SPBB_BY_PRO (semua SPBB pada 1 PRO dalam 1 PDF, terpisah per lembar)
        $perSpbb = $service->export('spbb', 'pdf', ['scope' => 'PER_SPBB_BY_PRO', 'pro_id' => 1], $actor);
        $this->assertSame('spbb_satuan_pro_20261215_143045.pdf', $perSpbb['filename']);
        $this->assertStringStartsWith('%PDF-', $perSpbb['content']);
        $this->assertSame(2, $perSpbb['row_count']);
        $perHtml = (string) $perSpbb['html_preview'];
        $this->assertSame(1, substr_count($perHtml, 'class="spbb-sheet spbb-sheet-break"'));
        $this->assertSame(2, substr_count($perHtml, 'SURAT PENGELUARAN BAHAN BAKU'));
        $this->assertStringContainsString('SPBB-202612-0001', $perHtml);
        $this->assertStringContainsString('SPBB-202612-0002', $perHtml);
        $this->assertStringContainsString('Lembar 1 dari 2', $perHtml);
        $this->assertStringContainsString('Lembar 2 dari 2', $perHtml);
        $this->assertStringContainsString('Staff Produksi', $perHtml);
        $this->assertStringNotContainsString('Tim Quality Control', $perHtml);

        // 4. HTTP routes for SPBB single, PRO recap, and PER_SPBB_BY_PRO PDF
        Services::injectMock('warehouseExport', $service);

        $resSingle = $this->withSession([
            'user_id'   => 6,
            'username'  => 'wh_jfn',
            'full_name' => 'Agus Gudang',
            'role_code' => 'warehouse',
        ])->get('warehouse/spbb/1/export/pdf?mode=single');
        $resSingle->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', (string) $resSingle->response()->getBody());
        $this->assertStringContainsString('spbb_20261215_143045.pdf', $resSingle->response()->getHeaderLine('Content-Disposition'));

        $resRecap = $this->withSession([
            'user_id'   => 6,
            'username'  => 'wh_jfn',
            'full_name' => 'Agus Gudang',
            'role_code' => 'warehouse',
        ])->get('warehouse/spbb/pro/1/export/pdf');
        $resRecap->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', (string) $resRecap->response()->getBody());
        $this->assertStringContainsString('spbb_rekap_pro_20261215_143045.pdf', $resRecap->response()->getHeaderLine('Content-Disposition'));

        $resPerSpbb = $this->withSession([
            'user_id'   => 6,
            'username'  => 'wh_jfn',
            'full_name' => 'Agus Gudang',
            'role_code' => 'warehouse',
        ])->get('warehouse/spbb/pro/1/export/pdf?mode=per_spbb');
        $resPerSpbb->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', (string) $resPerSpbb->response()->getBody());
        $this->assertStringContainsString('spbb_satuan_pro_20261215_143045.pdf', $resPerSpbb->response()->getHeaderLine('Content-Disposition'));
    }

    public function testSpbbPrintPreviewTitleAndExportLinkFollowOriginContext(): void
    {
        $h = $this->createHarness();
        Services::injectMock('spbbPosting', $h['spbbPosting']);
        Services::injectMock('warehouseDashboard', $h['dashboard']);

        $session = [
            'user_id'   => 6,
            'username'  => 'wh_jfn',
            'full_name' => 'Agus Gudang',
            'role_code' => 'warehouse',
        ];

        // 1. Entered from Rekap PRO -> Dokumen Satuan (Per SPBB) keeps PRO title and exports all PRO SPBBs per sheet
        $fromRecap = $this->withSession($session)->get('warehouse/spbb/1?mode=single&origin=pro');
        $fromRecap->assertStatus(200);
        $fromRecapBody = (string) $fromRecap->response()->getBody();
        $this->assertStringContainsString('Pratinjau Cetak SPBB &mdash; PRO-202612-0001', $fromRecapBody);
        $this->assertStringContainsString('warehouse/spbb/pro/1/export/pdf?mode=per_spbb', $fromRecapBody);
        $this->assertStringContainsString('mode=single&origin=pro', $fromRecapBody);

        // 2. Entered from Detail & Pratinjau on a single SPBB row -> keeps SPBB title and exports 1 SPBB sheet
        $fromDetail = $this->withSession($session)->get('warehouse/spbb/1?mode=single');
        $fromDetail->assertStatus(200);
        $fromDetailBody = (string) $fromDetail->response()->getBody();
        $this->assertStringContainsString('Pratinjau Cetak SPBB &mdash; SPBB-202612-0001', $fromDetailBody);
        $this->assertStringContainsString('warehouse/spbb/1/export/pdf?mode=single', $fromDetailBody);
        $this->assertStringNotContainsString('mode=per_spbb', $fromDetailBody);
    }

    public function testTcSys072SanitizesExcelFormulaInjectionCharacters(): void
    {
        $h = $this->createHarness([
            'injectionNotes' => [
                '=CMD("calc")',
                '+SUM(A1:A2)',
                '-10+20',
                '@IMPORTXML("http://evil")',
                "\tHYPERLINK(\"http://evil\")",
                "\r=1+1",
            ],
        ]);

        $actor = ['user_id' => 6, 'username' => 'wh_jfn', 'full_name' => 'Agus Gudang', 'role_code' => 'warehouse'];
        $res   = $h['service']->export('stock_card', 'xlsx', [], $actor);

        $this->assertStringStartsWith("PK\x03\x04", $res['content']);
        $text = $this->xlsxToText($res['content']);
        $this->assertStringContainsString("'=CMD(\"calc\")", $text);
        $this->assertStringContainsString("'+SUM(A1:A2)", $text);
        $this->assertStringContainsString("'-10+20", $text);
        $this->assertStringContainsString("'@IMPORTXML(\"http://evil\")", $text);
        $this->assertStringContainsString("'\tHYPERLINK", $text);
        $this->assertStringContainsString("'\n=1+1", $text);
    }

    public function testTcSys073EnforcesRbacFormatValidationBoundsAndLogsDenials(): void
    {
        $h       = $this->createHarness();
        $service = $h['service'];
        $audit   = $h['audit'];

        $whActor   = ['user_id' => 6, 'username' => 'wh_jfn', 'full_name' => 'Agus Gudang', 'role_code' => 'warehouse'];
        $ppicActor = ['user_id' => 4, 'username' => 'ppic_jfn', 'full_name' => 'Fajar PPIC', 'role_code' => 'ppic_manager'];
        $prodActor = ['user_id' => 5, 'username' => 'prod_jfn', 'full_name' => 'Budi Produksi', 'role_code' => 'production'];
        $admActor  = ['user_id' => 1, 'username' => 'admin_jfn', 'full_name' => 'Andi Admin', 'role_code' => 'admin_master'];
        $slsActor  = ['user_id' => 2, 'username' => 'sales_jfn', 'full_name' => 'Dina Sales', 'role_code' => 'sales'];

        // 1. Warehouse exports SPBB as XLSX -> 403 VAL-124
        try {
            $service->export('spbb', 'xlsx', ['scope' => 'SINGLE_SPBB', 'spbb_id' => 1], $whActor);
            $this->fail('Expected 403 VAL-124 for warehouse SPBB XLSX');
        } catch (DomainValidationException $e) {
            $this->assertSame(403, $e->getHttpStatus());
            $this->assertSame('VAL-124', $e->getErrorCode());
        }

        // 2. PPIC Manager exports SPBB -> 403 VAL-123
        try {
            $service->export('spbb', 'pdf', ['scope' => 'SINGLE_SPBB', 'spbb_id' => 1], $ppicActor);
            $this->fail('Expected 403 VAL-123 for ppic_manager SPBB');
        } catch (DomainValidationException $e) {
            $this->assertSame(403, $e->getHttpStatus());
            $this->assertSame('VAL-123', $e->getErrorCode());
        }

        // 3. Production exports non-stock-card (stock_balances, expiry_monitor, warehouses) -> 403 VAL-123
        foreach (['stock_balances', 'expiry_monitor', 'warehouses'] as $forbiddenType) {
            try {
                $service->export($forbiddenType, 'xlsx', [], $prodActor);
                $this->fail("Expected 403 VAL-123 for production {$forbiddenType}");
            } catch (DomainValidationException $e) {
                $this->assertSame(403, $e->getHttpStatus());
                $this->assertSame('VAL-123', $e->getErrorCode());
            }
        }

        // 4. Admin Master exports Master Warehouse as PDF (XLSX only in Tabel 2.4) -> 403 VAL-124
        try {
            $service->export('warehouses', 'pdf', [], $admActor);
            $this->fail('Expected 403 VAL-124 for admin_master warehouse PDF');
        } catch (DomainValidationException $e) {
            $this->assertSame(403, $e->getHttpStatus());
            $this->assertSame('VAL-124', $e->getErrorCode());
        }

        // 5. Sales exports Kartu Stok -> 403 VAL-123
        try {
            $service->export('stock_card', 'xlsx', [], $slsActor);
            $this->fail('Expected 403 VAL-123 for sales stock_card');
        } catch (DomainValidationException $e) {
            $this->assertSame(403, $e->getHttpStatus());
            $this->assertSame('VAL-123', $e->getErrorCode());
        }

        // Verify all 7 RBAC denials logged as ACCESS_DENIED / FAILED
        $deniedLogs = array_values(array_filter(
            $audit->records,
            static fn (array $r): bool => $r['action'] === 'ACCESS_DENIED' && $r['status'] === 'FAILED'
        ));
        $this->assertCount(7, $deniedLogs);

        // 6. VAL-125 reversed date range
        try {
            $service->export('stock_card', 'xlsx', ['start_date' => '2026-12-20', 'end_date' => '2026-12-01'], $whActor);
            $this->fail('Expected 422 VAL-125 for reversed date range');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-125', $e->getErrorCode());
        }

        // 7. VAL-126 empty dataset
        $emptyHarness = $this->createHarness(['empty' => true]);
        try {
            $emptyHarness['service']->export('stock_card', 'xlsx', [], $whActor);
            $this->fail('Expected 422 VAL-126 for empty dataset');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-126', $e->getErrorCode());
        }

        // 8. VAL-127 max rows exceeded (10,001 XLSX & 1,001 PDF)
        $bigHarness = $this->createHarness(['ledgerTotal' => 10001]);
        try {
            $bigHarness['service']->export('stock_card', 'xlsx', [], $whActor);
            $this->fail('Expected 422 VAL-127 for >10,000 XLSX rows');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-127', $e->getErrorCode());
        }

        $bigPdfHarness = $this->createHarness(['ledgerTotal' => 1001]);
        try {
            $bigPdfHarness['service']->export('stock_card', 'pdf', [], $whActor);
            $this->fail('Expected 422 VAL-127 for >1,000 PDF rows');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-127', $e->getErrorCode());
        }

        // 9. HTTP route returns 403 on SPBB XLSX, legacy CSV, and unauthorized role, and 401 on unauthenticated API
        Services::injectMock('warehouseExport', $service);

        $httpSpbbXlsx = $this->withSession([
            'user_id'   => 6,
            'username'  => 'wh_jfn',
            'full_name' => 'Agus Gudang',
            'role_code' => 'warehouse',
        ])->get('warehouse/spbb/1/export/xlsx');
        $httpSpbbXlsx->assertStatus(403);

        $httpLegacyCsv = $this->withSession([
            'user_id'   => 6,
            'username'  => 'wh_jfn',
            'full_name' => 'Agus Gudang',
            'role_code' => 'warehouse',
        ])->get('warehouse/stock-card/export/csv');
        $httpLegacyCsv->assertStatus(403);

        $httpSales = $this->withSession([
            'user_id'   => 2,
            'username'  => 'sales_jfn',
            'full_name' => 'Dina Sales',
            'role_code' => 'sales',
        ])->get('warehouse/dashboard/export/xlsx');
        $httpSales->assertStatus(403);

        $_SESSION      = [];
        $httpApiUnauth = $this->withSession([])
            ->withHeaders(['Accept' => 'application/json'])
            ->get('api/v1/inventory/exports/stock_card/xlsx');
        $httpApiUnauth->assertStatus(401);
    }

    private function xlsxToText(string $binary): string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'd2-xlsx-test-');
        $this->assertIsString($tmpFile);
        try {
            file_put_contents($tmpFile, $binary);
            $sheet = IOFactory::load($tmpFile)->getActiveSheet();
            $lines = [];
            foreach ($sheet->toArray(null, true, false, false) as $row) {
                $lines[] = implode(' | ', array_map(static fn ($v): string => (string) ($v ?? ''), $row));
            }

            return implode("\n", $lines);
        } finally {
            @unlink($tmpFile);
        }
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array{service: WarehouseExportService, audit: InMemoryAuditLogService}
     */
    private function createHarness(array $options = []): array
    {
        $isEmpty        = ! empty($options['empty']);
        $ledgerTotal    = $options['ledgerTotal'] ?? null;
        $injectionNotes = $options['injectionNotes'] ?? [];

        $ledgerQuery = new class ($isEmpty, $ledgerTotal, $injectionNotes) implements StockLedgerQueryServiceInterface {
            /** @param list<string> $notes */
            public function __construct(private bool $empty, private ?int $forcedTotal, private array $notes)
            {
            }

            public function getStockCard(array $filter = []): array
            {
                if ($this->empty) {
                    return ['item_id' => null, 'unit_base' => null, 'movements' => [], 'pagination' => ['page' => 1, 'per_page' => 200, 'total' => 0, 'total_pages' => 0]];
                }

                if ($this->forcedTotal !== null) {
                    return [
                        'item_id'    => null,
                        'unit_base'  => 'KG',
                        'movements'  => [['created_at' => '2026-12-15T10:00:00+07:00', 'movement_type' => 'IN', 'reference_type' => 'RECEIVING_RM', 'reference_number' => 'RCV-1', 'item_code' => 'RM-1', 'item_name' => 'Kentang', 'warehouse_code' => 'WH-RM', 'location_code' => 'LOC-1', 'batch_number' => 'BTH-1', 'age_status' => 'AKTIF', 'so_number' => null, 'qty_in' => '10.0000', 'qty_out' => '0.0000', 'running_balance' => '10.0000', 'unit_code' => 'KG', 'notes' => '']],
                        'pagination' => ['page' => 1, 'per_page' => 200, 'total' => $this->forcedTotal, 'total_pages' => (int) ceil($this->forcedTotal / 200)],
                    ];
                }

                $rows = [];
                if ($this->notes !== []) {
                    foreach ($this->notes as $idx => $note) {
                        $rows[] = [
                            'created_at' => '2026-12-15T10:00:00+07:00', 'movement_type' => 'IN',
                            'reference_type' => 'RECEIVING_RM', 'reference_number' => 'RCV-202612-000' . ($idx + 1),
                            'item_code' => 'RM-KTG-01', 'item_name' => 'Kentang Dieng Segar',
                            'warehouse_code' => 'WH-RM', 'location_code' => 'LOC-RM-A1',
                            'batch_number' => 'BTH-RM-00' . ($idx + 1), 'age_status' => 'AKTIF',
                            'so_number' => null, 'qty_in' => '50.0000', 'qty_out' => '0.0000',
                            'running_balance' => '50.0000', 'unit_code' => 'KG', 'notes' => $note,
                        ];
                    }
                } else {
                    $rows[] = [
                        'created_at' => '2026-12-15T09:00:00+07:00', 'movement_type' => 'IN',
                        'reference_type' => 'RECEIVING_RM', 'reference_number' => 'RCV-202612-0001',
                        'item_code' => 'RM-KTG-01', 'item_name' => 'Kentang Dieng Segar',
                        'warehouse_code' => 'WH-RM', 'location_code' => 'LOC-RM-A1',
                        'batch_number' => 'BTH-RM-202612-001', 'age_status' => 'NEAR_EXPIRY',
                        'so_number' => null, 'qty_in' => '500.0000', 'qty_out' => '0.0000',
                        'running_balance' => '500.0000', 'unit_code' => 'KG', 'notes' => 'Receiving awal',
                    ];
                }

                return [
                    'item_id'    => null,
                    'unit_base'  => 'KG',
                    'movements'  => $rows,
                    'pagination' => ['page' => 1, 'per_page' => 200, 'total' => count($rows), 'total_pages' => 1],
                ];
            }
        };

        $balanceQuery = new class ($isEmpty) implements StockBalanceQueryServiceInterface {
            public function __construct(private bool $empty)
            {
            }

            public function getAvailableBalances(array $filter = []): array
            {
                if ($this->empty) {
                    return ['warehouse_code' => '', 'item_id' => null, 'unit_base' => null, 'sales_order_id' => null, 'total_qty_on_hand' => '0.0000', 'details' => [], 'pagination' => ['page' => 1, 'per_page' => 200, 'total' => 0, 'total_pages' => 0]];
                }

                return [
                    'warehouse_code'    => 'WH-FG',
                    'item_id'           => 1,
                    'unit_base'         => 'PCS',
                    'sales_order_id'    => 1,
                    'total_qty_on_hand' => '910.0000',
                    'details'           => [
                        [
                            'batch_number' => 'BTH-FG-202612-001', 'source_type' => 'IR_RECEIPT',
                            'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g',
                            'warehouse_code' => 'WH-FG', 'location_code' => 'LOC-FG-A1',
                            'expired_date' => '2027-06-03', 'age_status' => 'AKTIF',
                            'so_number' => 'SO-202612-0001', 'reject_disposition' => 'NONE',
                            'qty_in' => '910.0000', 'qty_out' => '0.0000', 'qty_on_hand' => '910.0000', 'unit_code' => 'PCS',
                        ],
                    ],
                    'pagination'        => ['page' => 1, 'per_page' => 200, 'total' => 1, 'total_pages' => 1],
                ];
            }
        };

        $dashboardService = new class ($isEmpty) extends WarehouseDashboardService {
            public function __construct(private bool $empty)
            {
            }

            public function getSidebarSummary(): array
            {
                return ['badges' => [], 'notif_count' => 0];
            }

            public function getDashboardData(): array
            {
                if ($this->empty) {
                    return ['as_of_date' => '2026-12-15', 'monitoring_rows' => []];
                }

                return [
                    'as_of_date'      => '2026-12-15',
                    'monitoring_rows' => [
                        [
                            'batch_number' => 'BTH-RM-202612-001', 'item_code' => 'RM-KTG-01', 'item_name' => 'Kentang Dieng Segar',
                            'location_code' => 'LOC-RM-A1', 'qty_on_hand' => '242.0000', 'unit_code' => 'KG',
                            'expired_date' => '2026-12-20', 'expired_date_formatted' => '20/12/2026',
                            'days_remaining' => 5, 'age_status' => StockMutationService::AGE_NEAR_EXPIRY, 'keterangan' => 'Prioritas FEFO #1',
                        ],
                        [
                            'batch_number' => 'BTH-RM-202612-002', 'item_code' => 'RM-BMB-01', 'item_name' => 'Bumbu Original',
                            'location_code' => 'LOC-RM-A1', 'qty_on_hand' => '50.0000', 'unit_code' => 'KG',
                            'expired_date' => '2027-06-01', 'expired_date_formatted' => '01/06/2027',
                            'days_remaining' => 168, 'age_status' => StockMutationService::AGE_AKTIF, 'keterangan' => 'Siap pakai',
                        ],
                    ],
                ];
            }
        };

        $warehouseQuery = new class ($isEmpty) implements WarehouseQueryServiceInterface {
            public function __construct(private bool $empty)
            {
            }

            public function listWithLocations(array $filter = []): array
            {
                if ($this->empty) {
                    return [];
                }

                return [
                    [
                        'warehouse_id' => 1, 'code' => 'WH-RM', 'name' => 'Gudang Bahan Baku',
                        'is_active' => true, 'has_active_stock' => true,
                        'locations' => [
                            ['location_id' => 1, 'code' => 'LOC-RM-A1', 'name' => 'Rak Bahan Baku A1', 'is_active' => true, 'has_active_stock' => true, 'active_batch_count' => 2],
                        ],
                    ],
                ];
            }
        };

        $spbbPostingService = new class ($isEmpty) extends SpbbPostingService {
            public function __construct(private bool $empty)
            {
            }

            public function getProRecapPreviewData(int $proId): ?array
            {
                if ($this->empty || $proId !== 1) {
                    return null;
                }

                return $this->getPrintPreviewData(1, 'pro');
            }

            public function getPrintPreviewData(int $spbbId, string $mode = 'single'): ?array
            {
                if ($this->empty || $spbbId !== 1) {
                    return null;
                }

                return [
                    'is_requested' => false,
                    'mode'         => $mode,
                    'printed_at'   => '15/12/2026 14:30 WIB',
                    'spbb'         => [
                        'id' => 1, 'spbb_number' => 'SPBB-202612-0001', 'spbb_type' => 'AWAL',
                        'pro_id' => 1, 'wo_id' => 1, 'parent_spbb_number' => null, 'status' => 'Posted',
                        'request_notes' => 'Pengeluaran bahan baku awal WO L1',
                        'requested_by_name' => 'Budi Produksi', 'posted_by_name' => 'Agus Gudang',
                        'posted_at' => '2026-12-02 08:30:00+07', 'wo_number' => 'WO-202612-0001-L1',
                        'wo_type' => 'L1', 'level_name' => 'Penggorengan',
                        'items' => [
                            [
                                'item_code' => 'RM-KTG-01', 'item_name' => 'Kentang Dieng Segar',
                                'batch_number' => 'BTH-RM-202612-001', 'expired_date' => '2026-12-20',
                                'source_location_code' => 'LOC-RM-A1', 'dest_location_code' => 'LOC-PROD-L1',
                                'qty_issued' => '250.0000', 'unit_code' => 'KG',
                            ],
                        ],
                    ],
                    'pro' => [
                        'pro_id' => 1, 'pro_number' => 'PRO-202612-0001', 'pro_type' => 'TUNGGAL',
                        'fg_code' => 'FG-KTG-ORI', 'fg_name' => 'Keripik Kentang Original 100g',
                        'pro_qty_target' => '1000.0000', 'spbb_count' => 3,
                        'wo_scope_label' => 'WO-L1, WO-L2',
                        'min_posted_at' => '2026-12-02 08:30:00+07', 'max_posted_at' => '2026-12-03 08:00:00+07',
                        'notes' => [
                            ['spbb_number' => 'SPBB-202612-0002', 'spbb_type' => 'LANJUTAN', 'notes' => 'Tambahan kentang susut penggorengan'],
                        ],
                        'spbb_selector' => [
                            ['spbb_id' => 1, 'spbb_number' => 'SPBB-202612-0001', 'spbb_type' => 'AWAL', 'wo_type' => 'L1'],
                            ['spbb_id' => 2, 'spbb_number' => 'SPBB-202612-0002', 'spbb_type' => 'LANJUTAN', 'wo_type' => 'L1'],
                        ],
                        'spbb_documents' => [
                            [
                                'id' => 1, 'spbb_number' => 'SPBB-202612-0001', 'spbb_type' => 'AWAL',
                                'pro_id' => 1, 'wo_id' => 1, 'parent_spbb_number' => null, 'status' => 'Posted',
                                'request_notes' => 'Pengeluaran bahan baku awal WO L1',
                                'requested_by_name' => 'Budi Produksi', 'posted_by_name' => 'Agus Gudang',
                                'posted_at' => '2026-12-02 08:30:00+07', 'wo_number' => 'WO-202612-0001-L1',
                                'wo_type' => 'L1', 'level_name' => 'Penggorengan',
                                'items' => [
                                    [
                                        'item_code' => 'RM-KTG-01', 'item_name' => 'Kentang Dieng Segar',
                                        'batch_number' => 'BTH-RM-202612-001', 'expired_date' => '2026-12-20',
                                        'source_location_code' => 'LOC-RM-A1', 'dest_location_code' => 'LOC-PROD-L1',
                                        'qty_issued' => '250.0000', 'unit_code' => 'KG',
                                    ],
                                ],
                            ],
                            [
                                'id' => 2, 'spbb_number' => 'SPBB-202612-0002', 'spbb_type' => 'LANJUTAN',
                                'pro_id' => 1, 'wo_id' => 1, 'parent_spbb_number' => 'SPBB-202612-0001', 'status' => 'Posted',
                                'request_notes' => 'Tambahan kentang susut penggorengan',
                                'requested_by_name' => 'Budi Produksi', 'posted_by_name' => 'Agus Gudang',
                                'posted_at' => '2026-12-03 08:00:00+07', 'wo_number' => 'WO-202612-0001-L1',
                                'wo_type' => 'L1', 'level_name' => 'Penggorengan',
                                'items' => [
                                    [
                                        'item_code' => 'RM-KTG-01', 'item_name' => 'Kentang Dieng Segar',
                                        'batch_number' => 'BTH-RM-202612-001', 'expired_date' => '2026-12-20',
                                        'source_location_code' => 'LOC-RM-A1', 'dest_location_code' => 'LOC-PROD-L1',
                                        'qty_issued' => '5.0000', 'unit_code' => 'KG',
                                    ],
                                ],
                            ],
                        ],
                        'consolidated_rows' => [
                            ['spbb_number' => 'SPBB-202612-0001', 'spbb_type' => 'AWAL', 'parent_spbb_number' => null, 'wo_type' => 'L1', 'level_name' => 'Penggorengan', 'item_code' => 'RM-KTG-01', 'item_name' => 'Kentang Dieng Segar', 'batch_number' => 'BTH-RM-202612-001', 'expired_date' => '2026-12-20', 'source_location_code' => 'LOC-RM-A1', 'dest_location_code' => 'LOC-PROD-L1', 'qty_issued' => '250.0000', 'unit_code' => 'KG'],
                            ['spbb_number' => 'SPBB-202612-0002', 'spbb_type' => 'LANJUTAN', 'parent_spbb_number' => 'SPBB-202612-0001', 'wo_type' => 'L1', 'level_name' => 'Penggorengan', 'item_code' => 'RM-KTG-01', 'item_name' => 'Kentang Dieng Segar', 'batch_number' => 'BTH-RM-202612-001', 'expired_date' => '2026-12-20', 'source_location_code' => 'LOC-RM-A1', 'dest_location_code' => 'LOC-PROD-L1', 'qty_issued' => '5.0000', 'unit_code' => 'KG'],
                            ['spbb_number' => 'SPBB-202612-0003', 'spbb_type' => 'AWAL', 'parent_spbb_number' => null, 'wo_type' => 'L2', 'level_name' => 'Pembumbuan', 'item_code' => 'RM-BMB-ORI', 'item_name' => 'Bumbu Original', 'batch_number' => 'BTH-RM-202612-002', 'expired_date' => '2027-06-20', 'source_location_code' => 'LOC-RM-A1', 'dest_location_code' => 'LOC-PROD-L2', 'qty_issued' => '10.0000', 'unit_code' => 'KG'],
                        ],
                    ],
                    'signers' => [
                        'warehouse'  => 'Agus Gudang',
                        'production' => 'Budi Produksi',
                        'qc'         => 'Rina QC',
                    ],
                ];
            }
        };

        $audit   = new InMemoryAuditLogService();
        $service = new WarehouseExportService(
            $ledgerQuery,
            $balanceQuery,
            $dashboardService,
            $warehouseQuery,
            $spbbPostingService,
            $audit,
            self::CLOCK_NOW
        );

        return [
            'service'     => $service,
            'audit'       => $audit,
            'spbbPosting' => $spbbPostingService,
            'dashboard'   => $dashboardService,
        ];
    }
}

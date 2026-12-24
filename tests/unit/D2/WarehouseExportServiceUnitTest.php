<?php

declare(strict_types=1);

namespace Tests\Unit\D2;

use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\D2\StockLedgerQueryServiceInterface;
use App\Contracts\D2\WarehouseQueryServiceInterface;
use App\Libraries\ExcelExportService;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\BatchBalanceRecapService;
use App\Modules\D2\Services\SpbbPostingService;
use App\Modules\D2\Services\WarehouseDashboardService;
use App\Modules\D2\Services\WarehouseExportService;
use CodeIgniter\Test\CIUnitTestCase;
use DateTimeImmutable;
use DateTimeZone;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Tests\Support\D2\InMemoryAuditLogService;

final class WarehouseExportServiceUnitTest extends CIUnitTestCase
{
    private const CLOCK_NOW = '2026-12-15 14:30:45+07:00';

    public function testSanitizeCsvCellProtectsFormulaTriggersAndPreservesSafeValues(): void
    {
        $this->assertSame("'=1+1", WarehouseExportService::sanitizeCsvCell('=1+1'));
        $this->assertSame("'+CMD|'/C calc'!A0", WarehouseExportService::sanitizeCsvCell("+CMD|'/C calc'!A0"));
        $this->assertSame("'-2+3", WarehouseExportService::sanitizeCsvCell('-2+3'));
        $this->assertSame("'@SUM(1+1)", WarehouseExportService::sanitizeCsvCell('@SUM(1+1)'));
        $this->assertSame("'\tTAB", WarehouseExportService::sanitizeCsvCell("\tTAB"));
        $this->assertSame("'\rCR", WarehouseExportService::sanitizeCsvCell("\rCR"));

        // Safe values remain untouched
        $this->assertSame('', WarehouseExportService::sanitizeCsvCell(null));
        $this->assertSame('', WarehouseExportService::sanitizeCsvCell(''));
        $this->assertSame('Kentang Dieng Grade A', WarehouseExportService::sanitizeCsvCell('Kentang Dieng Grade A'));
        $this->assertSame('125.5000', WarehouseExportService::sanitizeCsvCell('125.5000'));
        $this->assertSame('42', WarehouseExportService::sanitizeCsvCell(42));
        $this->assertSame(' =leading-space', WarehouseExportService::sanitizeCsvCell(' =leading-space'));
        $this->assertSame('-', WarehouseExportService::sanitizeCsvCell('-'));
        $this->assertSame('+', WarehouseExportService::sanitizeCsvCell('+'));
    }

    public function testBatchRecapXlsxSeparatesItemCodeAndNameAndPreservesSingleDash(): void
    {
        $recapStub = $this->createStub(BatchBalanceRecapService::class);
        $recapStub->method('getBatchRecap')->willReturn([
            'items' => [
                [
                    'batch_number'         => 'BTH-RM-001',
                    'source_label'         => 'Receiving RM',
                    'item_code'            => 'RM-BMB-ORI',
                    'item_name'            => 'Bumbu Original',
                    'warehouse_code'       => 'WH-RM',
                    'location_code'        => 'LOC-RM-A1',
                    'expired_date'         => '2027-06-01',
                    'age_status_label'     => '-',
                    'so_disposition_label' => '-',
                    'total_in'             => '100.5000',
                    'total_out'            => '20.0000',
                    'saldo_akhir'          => '80.5000',
                    'unit_code'            => 'KG',
                ],
                [
                    'batch_number'         => 'BTH-FG-001',
                    'source_label'         => 'IR Receipt',
                    'item_code'            => 'FG-KTG-ORI',
                    'item_name'            => 'Keripik Kentang Original 100g',
                    'warehouse_code'       => 'WH-FG',
                    'location_code'        => 'LOC-FG-A1',
                    'expired_date'         => '2027-08-01',
                    'age_status_label'     => 'Aktif',
                    'so_disposition_label' => 'SO-202612-0001',
                    'total_in'             => '500',
                    'total_out'            => '100',
                    'saldo_akhir'          => '400',
                    'unit_code'            => 'PCS',
                ],
            ],
            'pagination' => ['page' => 1, 'per_page' => 200, 'total' => 2, 'total_pages' => 1],
        ]);

        $service = $this->createService(batchRecapService: $recapStub);
        $actor   = [
            'user_id'        => 6,
            'username'       => 'wh_jfn',
            'actor_username' => 'wh_jfn',
            'full_name'      => 'Agus Gudang',
            'role_code'      => 'warehouse',
        ];

        $result = $service->export(WarehouseExportService::TYPE_STOCK_BALANCES, 'xlsx', ['recap_mode' => true], $actor);
        $this->assertStringStartsWith('saldo_stok_', $result['filename']);
        $this->assertSame(ExcelExportService::MIME_XLSX, $result['mime_type']);

        $tmpFile = tempnam(sys_get_temp_dir(), 'd2-recap-xlsx-');
        $this->assertIsString($tmpFile);
        try {
            file_put_contents($tmpFile, $result['content']);
            $sheet = IOFactory::load($tmpFile)->getActiveSheet();

            $this->assertSame('Rekap Saldo Batch', $sheet->getTitle());
            $this->assertSame('M', $sheet->getHighestColumn());

            $expectedHeaders = [
                'A1' => 'Batch/Lot',
                'B1' => 'Sumber',
                'C1' => 'Kode Barang',
                'D1' => 'Nama Barang',
                'E1' => 'Gudang',
                'F1' => 'Lokasi',
                'G1' => 'Tgl Kedaluwarsa',
                'H1' => 'Status Umur',
                'I1' => 'Sales Order / Disposisi',
                'J1' => 'Masuk (IN)',
                'K1' => 'Keluar (OUT)',
                'L1' => 'Saldo Akhir',
                'M1' => 'Satuan',
            ];
            foreach ($expectedHeaders as $coord => $label) {
                $this->assertSame($label, $sheet->getCell($coord)->getValue(), "Mismatch header at {$coord}");
            }

            // Kode Barang & Nama Barang separated and Kode Barang forced to TYPE_STRING
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
            $this->assertSame('RM-BMB-ORI', $sheet->getCell('C2')->getValue());
            $this->assertSame('Bumbu Original', $sheet->getCell('D2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C3')->getDataType());
            $this->assertSame('FG-KTG-ORI', $sheet->getCell('C3')->getValue());
            $this->assertSame('Keripik Kentang Original 100g', $sheet->getCell('D3')->getValue());

            // Single dash '-' preserved cleanly (no leading apostrophe)
            $this->assertSame('-', $sheet->getCell('H2')->getValue());
            $this->assertSame('-', $sheet->getCell('I2')->getValue());

            // Numeric columns shifted correctly to J, K, L (indices 9, 10, 11)
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('J2')->getDataType());
            $this->assertEqualsWithDelta(100.5, (float) $sheet->getCell('J2')->getValue(), 0.0001);
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('K2')->getDataType());
            $this->assertEqualsWithDelta(20.0, (float) $sheet->getCell('K2')->getValue(), 0.0001);
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('L2')->getDataType());
            $this->assertEqualsWithDelta(80.5, (float) $sheet->getCell('L2')->getValue(), 0.0001);
            $this->assertSame('KG', $sheet->getCell('M2')->getValue());
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testBuildFilenameFollowsStandardConventionForAllTypesAndScopes(): void
    {
        $service = $this->createService();
        $dt      = new DateTimeImmutable('2026-12-15 09:05:07', new DateTimeZone('Asia/Jakarta'));

        $this->assertSame(
            'kartu_stok_20261215_090507.xlsx',
            $service->buildFilename(WarehouseExportService::TYPE_STOCK_CARD, 'xlsx', null, $dt)
        );
        $this->assertSame(
            'kartu_stok_20261215_090507.xlsx',
            $service->buildFilename(WarehouseExportService::TYPE_STOCK_CARD, 'excel', null, $dt)
        );
        $this->assertSame(
            'saldo_stok_20261215_090507.pdf',
            $service->buildFilename(WarehouseExportService::TYPE_STOCK_BALANCES, 'PDF', null, $dt)
        );
        $this->assertSame(
            'monitoring_umur_stok_20261215_090507.xlsx',
            $service->buildFilename(WarehouseExportService::TYPE_EXPIRY_MONITOR, 'XLSX', null, $dt)
        );
        $this->assertSame(
            'master_warehouse_location_20261215_090507.pdf',
            $service->buildFilename(WarehouseExportService::TYPE_WAREHOUSES, 'pdf', null, $dt)
        );
        $this->assertSame(
            'spbb_20261215_090507.pdf',
            $service->buildFilename(WarehouseExportService::TYPE_SPBB, 'pdf', WarehouseExportService::SCOPE_SINGLE_SPBB, $dt)
        );
        $this->assertSame(
            'spbb_rekap_pro_20261215_090507.pdf',
            $service->buildFilename(WarehouseExportService::TYPE_SPBB, 'pdf', WarehouseExportService::SCOPE_RECAP_BY_PRO, $dt)
        );
        $this->assertSame(
            'spbb_satuan_pro_20261215_090507.pdf',
            $service->buildFilename(WarehouseExportService::TYPE_SPBB, 'pdf', WarehouseExportService::SCOPE_PER_SPBB_BY_PRO, $dt)
        );
        $this->assertSame(
            'export_gudang_20261215_090507.xlsx',
            $service->buildFilename('unknown_type', 'xlsx', null, $dt)
        );
    }

    public function testResolveLogoDataUriFallsBackSafelyWhenMissingOrWithoutGd(): void
    {
        $missingService = $this->createService(logoPath: 'C:/nonexistent/path/logo.png');
        $missingUri     = $missingService->resolveLogoDataUri();
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $missingUri);

        $decodedSvg = base64_decode(substr($missingUri, strlen('data:image/svg+xml;base64,')), true);
        $this->assertIsString($decodedSvg);
        $this->assertStringContainsString('<svg', $decodedSvg);
        $this->assertStringContainsString('JFN', $decodedSvg);

        $realLogo = ROOTPATH . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo-snack-kentang.png';
        $realService = $this->createService(logoPath: $realLogo);
        $realUri     = $realService->resolveLogoDataUri();

        if (function_exists('imagecreatefrompng')) {
            $this->assertStringStartsWith('data:image/png;base64,', $realUri);
        } else {
            $this->assertStringStartsWith('data:image/svg+xml;base64,', $realUri);
        }
    }

    public function testRejectsUnauthenticatedActorWithVal009(): void
    {
        $audit   = new InMemoryAuditLogService();
        $service = $this->createService(auditLog: $audit);

        try {
            $service->export(WarehouseExportService::TYPE_STOCK_CARD, 'xlsx', [], ['user_id' => 0, 'role_code' => '']);
            $this->fail('Expected VAL-009 for unauthenticated actor.');
        } catch (DomainValidationException $e) {
            $this->assertSame(401, $e->getHttpStatus());
            $this->assertSame('VAL-009', $e->getErrorCode());
        }

        $this->assertCount(0, $audit->records);
    }

    public function testPerSpbbByProScopeAllowsPdfAndRejectsXlsxAndCsvForWarehouse(): void
    {
        $audit   = new InMemoryAuditLogService();
        $service = $this->createService(auditLog: $audit);
        $actor   = [
            'user_id'        => 6,
            'username'       => 'wh_jfn',
            'actor_username' => 'wh_jfn',
            'full_name'      => 'Agus Gudang',
            'role_code'      => 'warehouse',
        ];

        $pdf = $service->export('spbb', 'pdf', ['scope' => WarehouseExportService::SCOPE_PER_SPBB_BY_PRO, 'pro_id' => 1], $actor);
        $this->assertSame('spbb_satuan_pro_20261215_143045.pdf', $pdf['filename']);
        $this->assertStringStartsWith('%PDF-', $pdf['content']);
        $this->assertSame(WarehouseExportService::SCOPE_PER_SPBB_BY_PRO, $pdf['scope']);

        foreach (['xlsx', 'csv'] as $forbiddenFormat) {
            try {
                $service->export('spbb', $forbiddenFormat, ['scope' => WarehouseExportService::SCOPE_PER_SPBB_BY_PRO, 'pro_id' => 1], $actor);
                $this->fail("Expected VAL-124 when warehouse exports PER_SPBB_BY_PRO as {$forbiddenFormat}.");
            } catch (DomainValidationException $e) {
                $this->assertSame(403, $e->getHttpStatus());
                $this->assertSame('VAL-124', $e->getErrorCode());
            }
        }
    }

    public function testExcelFormattingDataTypesAndFormulaProtection(): void
    {
        $excel   = new ExcelExportService();
        $headers = ['No. Dokumen', 'Nomor Batch', 'Kode Lokasi', 'Qty Masuk', 'Qty Keluar', 'Catatan'];
        $rows    = [
            ['RCV-202612-0001', '00123', 'LOC-01', '125.5000', '0.0000', '=SUM(A1:A2)'],
            ['RCV-202612-0002', '00456', 'LOC-02', '10', '0', '+CMD|calc'],
        ];

        $result = $excel->exportXlsx('Kartu Stok/Mutasi: RM', $headers, $rows, 'test_export', [3, 4]);
        $this->assertSame('test_export.xlsx', $result['filename']);
        $this->assertSame(ExcelExportService::MIME_XLSX, $result['mime_type']);
        $this->assertStringStartsWith("PK\x03\x04", $result['content']);

        $tmpFile = tempnam(sys_get_temp_dir(), 'd2-xlsx-unit-');
        $this->assertIsString($tmpFile);
        try {
            file_put_contents($tmpFile, $result['content']);
            $sheet = IOFactory::load($tmpFile)->getActiveSheet();

            $this->assertSame('Kartu Stok Mutasi  RM', $sheet->getTitle());
            $this->assertSame('A2', $sheet->getFreezePane());
            $this->assertTrue($sheet->getStyle('A1')->getFont()->getBold());
            $this->assertGreaterThan(0, $sheet->getColumnDimension('A')->getWidth());

            // String columns stay explicit TYPE_STRING with leading zeros preserved
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
            $this->assertSame('00123', $sheet->getCell('B2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
            $this->assertSame('LOC-01', $sheet->getCell('C2')->getValue());

            // Numeric columns stay TYPE_NUMERIC; zero stays numeric 0 (not '-')
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('D2')->getDataType());
            $this->assertEqualsWithDelta(125.5, (float) $sheet->getCell('D2')->getValue(), 0.0001);
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('E2')->getDataType());
            $this->assertEqualsWithDelta(0.0, (float) $sheet->getCell('E2')->getValue(), 0.0001);

            // Formula injection neutralized and stored as string
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('F2')->getDataType());
            $this->assertSame("'=SUM(A1:A2)", $sheet->getCell('F2')->getValue());
            $this->assertSame("'+CMD|calc", $sheet->getCell('F3')->getValue());
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testFullNineRoleRbacMatrixEnforcesTabel24Rules(): void
    {
        $allowedMatrix = [
            'warehouse' => [
                'stock_card'     => ['XLSX', 'PDF'],
                'stock_balances' => ['XLSX', 'PDF'],
                'expiry_monitor' => ['XLSX', 'PDF'],
                'warehouses'     => ['XLSX', 'PDF'],
                'spbb'           => ['PDF'],
            ],
            'ppic_manager' => [
                'stock_card'     => ['XLSX', 'PDF'],
                'stock_balances' => ['XLSX', 'PDF'],
                'expiry_monitor' => ['XLSX', 'PDF'],
                'warehouses'     => ['XLSX', 'PDF'],
                'spbb'           => [],
            ],
            'production' => [
                'stock_card'     => ['XLSX', 'PDF'],
                'stock_balances' => [],
                'expiry_monitor' => [],
                'warehouses'     => [],
                'spbb'           => [],
            ],
            'admin_master' => [
                'stock_card'     => [],
                'stock_balances' => [],
                'expiry_monitor' => [],
                'warehouses'     => ['XLSX'],
                'spbb'           => [],
            ],
            'sales'        => ['stock_card' => [], 'stock_balances' => [], 'expiry_monitor' => [], 'warehouses' => [], 'spbb' => []],
            'manager_so'   => ['stock_card' => [], 'stock_balances' => [], 'expiry_monitor' => [], 'warehouses' => [], 'spbb' => []],
            'qc_inspector' => ['stock_card' => [], 'stock_balances' => [], 'expiry_monitor' => [], 'warehouses' => [], 'spbb' => []],
            'logistics'    => ['stock_card' => [], 'stock_balances' => [], 'expiry_monitor' => [], 'warehouses' => [], 'spbb' => []],
            'manajemen'    => ['stock_card' => [], 'stock_balances' => [], 'expiry_monitor' => [], 'warehouses' => [], 'spbb' => []],
        ];

        $audit   = new InMemoryAuditLogService();
        $service = $this->createService(auditLog: $audit);

        $expectedDenials = 0;
        foreach ($allowedMatrix as $role => $types) {
            $actor = [
                'user_id'        => 100,
                'username'       => $role . '_user',
                'actor_username' => $role . '_user',
                'full_name'      => strtoupper($role),
                'role_code'      => $role,
            ];

            foreach ($types as $type => $allowedFormats) {
                $filters = $type === 'spbb' ? ['scope' => 'SINGLE_SPBB', 'spbb_id' => 1] : [];

                foreach (['XLSX', 'PDF'] as $format) {
                    $isAllowed = in_array($format, $allowedFormats, true);
                    if ($isAllowed) {
                        $result = $service->export($type, $format, $filters, $actor);
                        $this->assertSame($format, $result['format']);
                        $this->assertSame($type, $result['export_type']);
                        if ($format === 'XLSX') {
                            $this->assertSame(ExcelExportService::MIME_XLSX, $result['mime_type']);
                            $this->assertStringStartsWith("PK\x03\x04", $result['content']);
                        }
                    } else {
                        $expectedDenials++;
                        try {
                            $service->export($type, $format, $filters, $actor);
                            $this->fail("Expected 403 for role={$role} type={$type} format={$format}");
                        } catch (DomainValidationException $e) {
                            $this->assertSame(403, $e->getHttpStatus());
                            $expectedCode = $allowedFormats === [] ? 'VAL-123' : 'VAL-124';
                            $this->assertSame($expectedCode, $e->getErrorCode());
                        }
                    }
                }
            }
        }

        // Reject legacy CSV format for stock_card
        $expectedDenials++;
        try {
            $service->export('stock_card', 'csv', [], ['user_id' => 6, 'username' => 'wh_jfn', 'role_code' => 'warehouse']);
            $this->fail('Expected 403 VAL-124 for legacy CSV format on stock_card');
        } catch (DomainValidationException $e) {
            $this->assertSame(403, $e->getHttpStatus());
            $this->assertSame('VAL-124', $e->getErrorCode());
        }

        $denialLogs = array_values(array_filter(
            $audit->records,
            static fn (array $r): bool => $r['action'] === 'ACCESS_DENIED'
        ));
        $this->assertCount($expectedDenials, $denialLogs);
    }

    public function testDatasetRowBoundsEnforceEmptyAndMaxXlsxPdfLimits(): void
    {
        $whActor = ['user_id' => 6, 'username' => 'wh_jfn', 'full_name' => 'Agus Gudang', 'role_code' => 'warehouse'];

        // 1. 0 rows -> VAL-126
        $emptyService = $this->createService(stockCardTotal: 0);
        try {
            $emptyService->export(WarehouseExportService::TYPE_STOCK_CARD, 'xlsx', [], $whActor);
            $this->fail('Expected VAL-126 for 0 rows');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-126', $e->getErrorCode());
        }

        // 2. Exactly 10,000 rows in XLSX -> allowed
        $xlsxMaxService = $this->createService(stockCardTotal: 10000);
        $xlsxOk         = $xlsxMaxService->export(WarehouseExportService::TYPE_STOCK_CARD, 'xlsx', [], $whActor);
        $this->assertSame('XLSX', $xlsxOk['format']);
        $this->assertStringStartsWith("PK\x03\x04", $xlsxOk['content']);

        // 3. 10,001 rows in XLSX -> VAL-127
        $xlsxOverService = $this->createService(stockCardTotal: 10001);
        try {
            $xlsxOverService->export(WarehouseExportService::TYPE_STOCK_CARD, 'xlsx', [], $whActor);
            $this->fail('Expected VAL-127 for 10,001 XLSX rows');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-127', $e->getErrorCode());
        }

        // 4. Exactly 1,000 rows in PDF -> allowed
        $pdfMaxService = $this->createService(stockCardTotal: 1000);
        $pdfOk         = $pdfMaxService->export(WarehouseExportService::TYPE_STOCK_CARD, 'pdf', [], $whActor);
        $this->assertSame('PDF', $pdfOk['format']);
        $this->assertStringStartsWith('%PDF-', $pdfOk['content']);

        // 5. 1,001 rows in PDF -> VAL-127
        $pdfOverService = $this->createService(stockCardTotal: 1001);
        try {
            $pdfOverService->export(WarehouseExportService::TYPE_STOCK_CARD, 'pdf', [], $whActor);
            $this->fail('Expected VAL-127 for 1,001 PDF rows');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-127', $e->getErrorCode());
        }
    }

    public function testWrapsUnexpectedDatasetAndRenderErrorsSafelyIntoVal128AndVal129(): void
    {
        $whActor = ['user_id' => 6, 'username' => 'wh_jfn', 'full_name' => 'Agus Gudang', 'role_code' => 'warehouse'];

        // VAL-128: cross-domain loader throws unexpected Throwable
        $brokenLedger = $this->createStub(StockLedgerQueryServiceInterface::class);
        $brokenLedger->method('getStockCard')->willThrowException(new RuntimeException('SQLSTATE[08006] connection failed'));

        $audit128   = new InMemoryAuditLogService();
        $service128 = $this->createService(ledgerQuery: $brokenLedger, auditLog: $audit128);

        try {
            $service128->export(WarehouseExportService::TYPE_STOCK_CARD, 'xlsx', [], $whActor);
            $this->fail('Expected VAL-128 on unexpected loader throwable');
        } catch (DomainValidationException $e) {
            $this->assertSame(500, $e->getHttpStatus());
            $this->assertSame('VAL-128', $e->getErrorCode());
            $this->assertStringNotContainsString('SQLSTATE', $e->getMessage());
        }
        $this->assertSame('FAILED', $audit128->records[0]['status']);
        $this->assertSame('VAL-128', $audit128->records[0]['payload']['error_code']);

        // VAL-129: render failure throws safe domain error (non-numeric item key causes TypeError in renderer)
        $spbbStub = $this->createStub(SpbbPostingService::class);
        $spbbStub->method('getPrintPreviewData')->willReturn([
            'is_requested' => false,
            'spbb'         => [
                'id'          => 1,
                'spbb_number' => 'SPBB-ERR',
                'status'      => 'POSTED',
                'items'       => ['bad-key' => ['item_code' => 'RM-1']],
            ],
            'pro'          => ['pro_number' => 'PRO-ERR'],
        ]);

        $audit129   = new InMemoryAuditLogService();
        $service129 = $this->createService(spbbPostingService: $spbbStub, auditLog: $audit129);

        try {
            $service129->export(WarehouseExportService::TYPE_SPBB, 'pdf', ['scope' => 'SINGLE_SPBB', 'spbb_id' => 1], $whActor);
            $this->fail('Expected VAL-129 on malformed PDF render payload');
        } catch (DomainValidationException $e) {
            $this->assertSame(500, $e->getHttpStatus());
            $this->assertSame('VAL-129', $e->getErrorCode());
        }
        $this->assertSame('FAILED', $audit129->records[0]['status']);
        $this->assertSame('VAL-129', $audit129->records[0]['payload']['error_code']);
    }

    public function testAllSpbbPdfModesUseLandscapeOfficialLetterheadWideSignatureAndNoTechnicalLabels(): void
    {
        $whActor = ['user_id' => 6, 'username' => 'wh_jfn', 'full_name' => 'Agus Gudang', 'role_code' => 'warehouse'];

        // Build preview with an AWAL document requested by a production user (signer regression test)
        $qcPreview = [
            'is_requested' => false,
            'spbb'         => [
                'id'                     => 47,
                'spbb_number'            => 'SPBB-202612-0047',
                'spbb_type'              => 'AWAL',
                'status'                 => 'Posted',
                'wo_number'              => 'WO-202612-0015-L3',
                'level_name'             => 'Pengemasan',
                'posted_at'              => '2026-12-15 10:00:00+07:00',
                'posted_by_name'         => 'Agus Gudang',
                'requested_by_name'      => 'Budi Produksi',
                'requested_by_role_code' => 'production',
                'items'                  => [[
                    'item_code'            => 'RM-KNT-01',
                    'item_name'            => 'Kentang Dieng Grade A',
                    'batch_number'         => 'B-20261215-01',
                    'expired_date'         => '2027-01-30',
                    'source_location_code' => 'RAK-A1',
                    'dest_location_code'   => 'LOC-PROD-L3',
                    'qty_issued'           => '2.5000',
                    'unit_code'            => 'KG',
                ]],
            ],
            'pro' => [
                'pro_id'            => 15,
                'pro_number'        => 'PRO-202612-0015',
                'fg_code'           => 'FG-KRP-100',
                'fg_name'           => 'Keripik Kentang Original 100g',
                'pro_qty_target'    => '500.00',
                'spbb_count'        => 2,
                'min_posted_at'     => '2026-12-15',
                'max_posted_at'     => '2026-12-15',
                'consolidated_rows' => [[
                    'spbb_number'          => 'SPBB-202612-0047',
                    'spbb_type'            => 'AWAL',
                    'wo_type'              => 'L3',
                    'level_name'           => 'Pengemasan',
                    'item_code'            => 'RM-KNT-01',
                    'item_name'            => 'Kentang Dieng Grade A',
                    'batch_number'         => 'B-20261215-01',
                    'expired_date'         => '2027-01-30',
                    'source_location_code' => 'RAK-A1',
                    'dest_location_code'   => 'LOC-PROD-L3',
                    'qty_issued'           => '2.5000',
                    'unit_code'            => 'KG',
                ]],
                'spbb_documents'    => [[
                    'id'                     => 47,
                    'spbb_number'            => 'SPBB-202612-0047',
                    'spbb_type'              => 'AWAL',
                    'status'                 => 'Posted',
                    'wo_number'              => 'WO-202612-0015-L3',
                    'level_name'             => 'Pengemasan',
                    'posted_at'              => '2026-12-15 10:00:00+07:00',
                    'posted_by_name'         => 'Agus Gudang',
                    'requested_by_name'      => 'Budi Produksi',
                    'requested_by_role_code' => 'production',
                    'items'                  => [[
                        'item_code'            => 'RM-KNT-01',
                        'item_name'            => 'Kentang Dieng Grade A',
                        'batch_number'         => 'B-20261215-01',
                        'expired_date'         => '2027-01-30',
                        'source_location_code' => 'RAK-A1',
                        'dest_location_code'   => 'LOC-PROD-L3',
                        'qty_issued'           => '2.5000',
                        'unit_code'            => 'KG',
                    ]],
                ]],
            ],
            'signers' => [
                'warehouse'  => 'Agus Gudang',
                'production' => 'Budi Produksi',
                'qc'         => 'Budi Produksi', // Simulate bad legacy input
            ],
        ];

        $spbbStub = $this->createStub(SpbbPostingService::class);
        $spbbStub->method('getPrintPreviewData')->willReturn($qcPreview);
        $spbbStub->method('getProRecapPreviewData')->willReturn($qcPreview);

        $audit   = new InMemoryAuditLogService();
        $service = $this->createService(spbbPostingService: $spbbStub, auditLog: $audit);

        foreach ([
            WarehouseExportService::SCOPE_SINGLE_SPBB     => ['scope' => 'SINGLE_SPBB', 'spbb_id' => 47],
            WarehouseExportService::SCOPE_PER_SPBB_BY_PRO => ['scope' => 'PER_SPBB_BY_PRO', 'pro_id' => 15],
            WarehouseExportService::SCOPE_RECAP_BY_PRO    => ['scope' => 'RECAP_BY_PRO', 'pro_id' => 15],
        ] as $scope => $filters) {
            $result = $service->export(WarehouseExportService::TYPE_SPBB, 'pdf', $filters, $whActor);
            $html   = (string) $result['html_preview'];

            $this->assertStringContainsString('size: A4 landscape;', $html, "Mode {$scope} must use A4 landscape");
            $this->assertStringContainsString('data-component="official-letterhead"', $html, "Mode {$scope} must use shared letterhead");
            $this->assertStringContainsString('PT JATIM FOOD NUSANTARA', $html);
            $this->assertStringContainsString('jfn-lh-rule-top', $html);
            $this->assertStringContainsString('jfn-lh-rule-bottom', $html);
            $this->assertStringContainsString('height: 80px;', $html, "Mode {$scope} must have >=75px signature space");
            if ($scope === WarehouseExportService::SCOPE_RECAP_BY_PRO) {
                $this->assertStringContainsString('Tim Quality Control', $html);
                $this->assertStringContainsString('( ............................ )', $html, "Mode {$scope} must not print production user in QC slot");
            } else {
                $this->assertStringContainsString('Staff Produksi', $html);
                $this->assertStringNotContainsString('Tim Quality Control', $html);
            }
            $this->assertStringContainsString('&#8594;', $html);

            // Must NOT leak internal technical labels
            $this->assertStringNotContainsString('SINGLE_SPBB', $html);
            $this->assertStringNotContainsString('PER_SPBB_BY_PRO', $html);
            $this->assertStringNotContainsString('RECAP_BY_PRO', $html);
            $this->assertStringNotContainsString('ID SPBB:', $html);
            $this->assertStringNotContainsString('ID PRO:', $html);

        }

        // Verify all 3 SPBB PDF exports logged EXPORT audit
        $this->assertCount(3, $audit->records);
        foreach ($audit->records as $rec) {
            $this->assertSame('EXPORT', $rec['event_category']);
            $this->assertSame('D2', $rec['domain_code']);
            $this->assertSame('EXPORT', $rec['action']);
            $this->assertSame('SUCCESS', $rec['status']);
            $this->assertSame('spbb', $rec['payload']['report_type'] ?? null);
            $this->assertSame('PDF', $rec['payload']['format'] ?? null);
        }
    }

    public function testReportPdfsUseOfficialLetterheadIndonesianNumbersAndRecordExportAudit(): void
    {
        $whActor = ['user_id' => 6, 'username' => 'wh_jfn', 'full_name' => 'Agus Gudang', 'role_code' => 'warehouse'];

        $ledgerQuery = $this->createStub(StockLedgerQueryServiceInterface::class);
        $ledgerQuery->method('getStockCard')->willReturn([
            'movements' => [[
                'created_at'       => '2026-12-15 08:00:00+07:00',
                'movement_type'    => 'IN',
                'reference_type'   => 'RECEIVING_RM',
                'reference_number' => 'RCV-202612-0001',
                'item_code'        => 'RM-KNT-01',
                'item_name'        => 'Kentang Dieng Grade A',
                'warehouse_code'   => 'WH-RM',
                'location_code'    => 'RAK-A1',
                'batch_number'     => 'B-20261215-01',
                'age_status'       => 'near_expiry',
                'so_number'        => '-',
                'qty_in'           => '1600.0000',
                'qty_out'          => '0.0000',
                'running_balance'  => '105.2000',
                'unit_code'        => 'KG',
                'notes'            => 'Test ID format',
            ]],
            'pagination' => ['page' => 1, 'per_page' => 200, 'total' => 1, 'total_pages' => 1],
        ]);

        $audit   = new InMemoryAuditLogService();
        $service = $this->createService(ledgerQuery: $ledgerQuery, auditLog: $audit);

        $stockCard = $service->export(WarehouseExportService::TYPE_STOCK_CARD, 'pdf', ['age_status' => 'near_expiry'], $whActor);
        $scHtml    = (string) $stockCard['html_preview'];

        $this->assertStringContainsString('data-component="official-letterhead"', $scHtml);
        $this->assertStringContainsString('size: A4 landscape;', $scHtml);
        $this->assertStringContainsString('1.600,00', $scHtml);
        $this->assertStringContainsString('105,20', $scHtml);
        $this->assertStringNotContainsString('1600.0000', $scHtml);
        $this->assertStringNotContainsString('0.0000', $scHtml);
        $this->assertStringNotContainsString('Stock Ledger (Append-Only)', $scHtml);
        $this->assertStringContainsString('Mendekati Kedaluwarsa', $scHtml);
        $this->assertStringNotContainsString('near_expiry', $scHtml);

        $expiry = $service->export(WarehouseExportService::TYPE_EXPIRY_MONITOR, 'pdf', ['age_filter' => 'near_expiry'], $whActor);
        $this->assertStringContainsString('data-component="official-letterhead"', (string) $expiry['html_preview']);

        $balance = $service->export(WarehouseExportService::TYPE_STOCK_BALANCES, 'pdf', [], $whActor);
        $this->assertStringContainsString('data-component="official-letterhead"', (string) $balance['html_preview']);

        $this->assertCount(3, $audit->records);
        foreach ($audit->records as $idx => $expectedType) {
            $rec = $audit->records[$idx];
            $this->assertSame('EXPORT', $rec['event_category']);
            $this->assertSame('D2', $rec['domain_code']);
            $this->assertSame('EXPORT', $rec['action']);
            $this->assertSame('SUCCESS', $rec['status']);
            $this->assertSame('PDF', $rec['payload']['format'] ?? null);
            $this->assertNotEmpty($rec['payload']['report_type'] ?? null);
        }
    }

    private function createService(
        ?StockLedgerQueryServiceInterface $ledgerQuery = null,
        ?StockBalanceQueryServiceInterface $balanceQuery = null,
        ?WarehouseDashboardService $dashboardService = null,
        ?WarehouseQueryServiceInterface $warehouseQuery = null,
        ?SpbbPostingService $spbbPostingService = null,
        ?InMemoryAuditLogService $auditLog = null,
        int $stockCardTotal = 1,
        ?string $logoPath = null,
        ?BatchBalanceRecapService $batchRecapService = null
    ): WarehouseExportService {
        if ($ledgerQuery === null) {
            $ledgerQuery = $this->createStub(StockLedgerQueryServiceInterface::class);
            $movements   = $stockCardTotal > 0 ? [[
                'created_at'       => '2026-12-15 08:00:00+07:00',
                'movement_type'    => 'IN',
                'reference_type'   => 'RECEIVING_RM',
                'reference_number' => 'RCV-202612-0001',
                'item_code'        => 'RM-KNT-01',
                'item_name'        => 'Kentang Dieng Grade A',
                'warehouse_code'   => 'WH-RM',
                'location_code'    => 'RAK-A1',
                'batch_number'     => 'B-20261215-01',
                'age_status'       => 'AKTIF',
                'so_number'        => '-',
                'qty'              => '100.0000',
                'balance_after'    => '100.0000',
                'unit_code'        => 'KG',
                'notes'            => 'Unit test entry',
            ]] : [];
            $ledgerQuery->method('getStockCard')->willReturn([
                'movements'  => $movements,
                'pagination' => [
                    'page'        => 1,
                    'per_page'    => 200,
                    'total'       => $stockCardTotal,
                    'total_pages' => 1,
                ],
                'summary' => ['total_in' => '100.0000', 'total_out' => '0.0000'],
            ]);
        }

        if ($balanceQuery === null) {
            $balanceQuery = $this->createStub(StockBalanceQueryServiceInterface::class);
            $balanceQuery->method('getAvailableBalances')->willReturn([
                'details' => [[
                    'batch_number'       => 'B-20261215-01',
                    'source_type'        => 'RECEIVING_RM',
                    'item_code'          => 'RM-KNT-01',
                    'item_name'          => 'Kentang Dieng Grade A',
                    'warehouse_code'     => 'WH-RM',
                    'location_code'      => 'RAK-A1',
                    'expired_date'       => '2027-01-30',
                    'age_status'         => 'AKTIF',
                    'so_number'          => '-',
                    'reject_disposition' => 'NONE',
                    'qty_in'             => '100.0000',
                    'qty_out'            => '0.0000',
                    'qty_on_hand'        => '100.0000',
                    'unit_code'          => 'KG',
                ]],
                'pagination'        => ['page' => 1, 'per_page' => 200, 'total' => 1, 'total_pages' => 1],
                'total_qty_on_hand' => '100.0000',
            ]);
        }

        if ($dashboardService === null) {
            $dashboardService = $this->createStub(WarehouseDashboardService::class);
            $dashboardService->method('getDashboardData')->willReturn([
                'as_of_date'      => '2026-12-15',
                'monitoring_rows' => [[
                    'batch_number'       => 'B-20261201-01',
                    'item_code'          => 'RM-KNT-01',
                    'item_name'          => 'Kentang Dieng Grade A',
                    'warehouse_code'     => 'WH-RM',
                    'location_code'      => 'RAK-A1',
                    'expired_date'       => '2026-12-20',
                    'age_status'         => 'NEAR_EXPIRY',
                    'days_to_expiry'     => 5,
                    'qty_on_hand'        => '50.0000',
                    'unit_code'          => 'KG',
                    'reject_disposition' => 'NONE',
                ]],
            ]);
        }

        if ($warehouseQuery === null) {
            $warehouseQuery = $this->createStub(WarehouseQueryServiceInterface::class);
            $warehouseQuery->method('listWithLocations')->willReturn([
                'warehouses' => [[
                    'warehouse_id'     => 1,
                    'code'             => 'WH-RM',
                    'name'             => 'Gudang Bahan Baku',
                    'is_active'        => true,
                    'has_active_stock' => true,
                    'locations'        => [[
                        'location_id' => 10,
                        'code'        => 'RAK-A1',
                        'name'        => 'Rak Bahan Baku A1',
                        'is_active'   => true,
                    ]],
                ]],
            ]);
        }

        if ($spbbPostingService === null) {
            $previewData = [
                'is_requested' => false,
                'spbb'         => [
                    'id'                => 1,
                    'spbb_number'       => 'SPBB-202612-0001',
                    'spbb_type'         => 'AWAL',
                    'status'            => 'Posted',
                    'wo_number'         => 'WO-202612-0001-L1',
                    'level_name'        => 'Level 1',
                    'posted_at'         => '2026-12-15 10:00:00+07:00',
                    'posted_by_name'    => 'Agus Gudang',
                    'requested_by_name' => 'Budi Produksi',
                    'items'             => [[
                        'item_code'            => 'RM-KNT-01',
                        'item_name'            => 'Kentang Dieng Grade A',
                        'batch_number'         => 'B-20261215-01',
                        'expired_date'         => '2027-01-30',
                        'source_location_code' => 'RAK-A1',
                        'dest_location_code'   => 'LINE-1',
                        'qty_issued'           => '50.0000',
                        'unit_code'            => 'KG',
                    ]],
                ],
                'pro' => [
                    'pro_id'         => 1,
                    'pro_number'     => 'PRO-202612-0001',
                    'fg_code'        => 'FG-KRP-100',
                    'fg_name'        => 'Keripik Kentang Original 100g',
                    'pro_qty_target' => '500.00',
                    'spbb_documents' => [[
                        'id'                => 1,
                        'spbb_number'       => 'SPBB-202612-0001',
                        'spbb_type'         => 'AWAL',
                        'status'            => 'Posted',
                        'wo_number'         => 'WO-202612-0001-L1',
                        'level_name'        => 'Level 1',
                        'posted_at'         => '2026-12-15 10:00:00+07:00',
                        'posted_by_name'    => 'Agus Gudang',
                        'requested_by_name' => 'Budi Produksi',
                        'items'             => [[
                            'item_code'            => 'RM-KNT-01',
                            'item_name'            => 'Kentang Dieng Grade A',
                            'batch_number'         => 'B-20261215-01',
                            'expired_date'         => '2027-01-30',
                            'source_location_code' => 'RAK-A1',
                            'dest_location_code'   => 'LINE-1',
                            'qty_issued'           => '50.0000',
                            'unit_code'            => 'KG',
                        ]],
                    ]],
                ],
                'signers' => [
                    'warehouse'  => 'Agus Gudang',
                    'production' => 'Budi Produksi',
                    'qc'         => 'Siti QC',
                ],
            ];
            $spbbPostingService = $this->createStub(SpbbPostingService::class);
            $spbbPostingService->method('getPrintPreviewData')->willReturn($previewData);
            $spbbPostingService->method('getProRecapPreviewData')->willReturn($previewData);
        }

        $auditLog ??= new InMemoryAuditLogService();

        return new WarehouseExportService(
            $ledgerQuery,
            $balanceQuery,
            $dashboardService,
            $warehouseQuery,
            $spbbPostingService,
            $auditLog,
            self::CLOCK_NOW,
            $logoPath,
            $batchRecapService
        );
    }
}

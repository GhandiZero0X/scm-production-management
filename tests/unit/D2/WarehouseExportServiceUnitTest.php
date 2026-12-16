<?php

declare(strict_types=1);

namespace Tests\Unit\D2;

use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\D2\StockLedgerQueryServiceInterface;
use App\Contracts\D2\WarehouseQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\SpbbPostingService;
use App\Modules\D2\Services\WarehouseDashboardService;
use App\Modules\D2\Services\WarehouseExportService;
use CodeIgniter\Test\CIUnitTestCase;
use DateTimeImmutable;
use DateTimeZone;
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
    }

    public function testBuildFilenameFollowsStandardConventionForAllTypesAndScopes(): void
    {
        $service = $this->createService();
        $dt      = new DateTimeImmutable('2026-12-15 09:05:07', new DateTimeZone('Asia/Jakarta'));

        $this->assertSame(
            'kartu_stok_20261215_090507.csv',
            $service->buildFilename(WarehouseExportService::TYPE_STOCK_CARD, 'csv', null, $dt)
        );
        $this->assertSame(
            'saldo_stok_20261215_090507.pdf',
            $service->buildFilename(WarehouseExportService::TYPE_STOCK_BALANCES, 'PDF', null, $dt)
        );
        $this->assertSame(
            'monitoring_umur_stok_20261215_090507.csv',
            $service->buildFilename(WarehouseExportService::TYPE_EXPIRY_MONITOR, 'CSV', null, $dt)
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
            'export_gudang_20261215_090507.csv',
            $service->buildFilename('unknown_type', 'csv', null, $dt)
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
            $service->export(WarehouseExportService::TYPE_STOCK_CARD, 'csv', [], ['user_id' => 0, 'role_code' => '']);
            $this->fail('Expected VAL-009 for unauthenticated actor.');
        } catch (DomainValidationException $e) {
            $this->assertSame(401, $e->getHttpStatus());
            $this->assertSame('VAL-009', $e->getErrorCode());
        }

        $this->assertCount(0, $audit->records);
    }

    public function testPerSpbbByProScopeAllowsPdfAndRejectsCsvForWarehouse(): void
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

        try {
            $service->export('spbb', 'csv', ['scope' => WarehouseExportService::SCOPE_PER_SPBB_BY_PRO, 'pro_id' => 1], $actor);
            $this->fail('Expected VAL-124 when warehouse exports PER_SPBB_BY_PRO as CSV.');
        } catch (DomainValidationException $e) {
            $this->assertSame(403, $e->getHttpStatus());
            $this->assertSame('VAL-124', $e->getErrorCode());
        }
    }

    public function testFullNineRoleRbacMatrixEnforcesTabel24Rules(): void
    {
        $allowedMatrix = [
            'warehouse' => [
                'stock_card'     => ['CSV', 'PDF'],
                'stock_balances' => ['CSV', 'PDF'],
                'expiry_monitor' => ['CSV', 'PDF'],
                'warehouses'     => ['CSV', 'PDF'],
                'spbb'           => ['PDF'],
            ],
            'ppic_manager' => [
                'stock_card'     => ['CSV', 'PDF'],
                'stock_balances' => ['CSV', 'PDF'],
                'expiry_monitor' => ['CSV', 'PDF'],
                'warehouses'     => ['CSV', 'PDF'],
                'spbb'           => [],
            ],
            'production' => [
                'stock_card'     => ['CSV', 'PDF'],
                'stock_balances' => [],
                'expiry_monitor' => [],
                'warehouses'     => [],
                'spbb'           => [],
            ],
            'admin_master' => [
                'stock_card'     => [],
                'stock_balances' => [],
                'expiry_monitor' => [],
                'warehouses'     => ['CSV'],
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

                foreach (['CSV', 'PDF'] as $format) {
                    $isAllowed = in_array($format, $allowedFormats, true);
                    if ($isAllowed) {
                        $result = $service->export($type, $format, $filters, $actor);
                        $this->assertSame($format, $result['format']);
                        $this->assertSame($type, $result['export_type']);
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

        $denialLogs = array_values(array_filter(
            $audit->records,
            static fn (array $r): bool => $r['action'] === 'ACCESS_DENIED'
        ));
        $this->assertCount($expectedDenials, $denialLogs);
    }

    public function testDatasetRowBoundsEnforceEmptyAndMaxCsvPdfLimits(): void
    {
        $whActor = ['user_id' => 6, 'username' => 'wh_jfn', 'full_name' => 'Agus Gudang', 'role_code' => 'warehouse'];

        // 1. 0 rows -> VAL-126
        $emptyService = $this->createService(stockCardTotal: 0);
        try {
            $emptyService->export(WarehouseExportService::TYPE_STOCK_CARD, 'csv', [], $whActor);
            $this->fail('Expected VAL-126 for 0 rows');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-126', $e->getErrorCode());
        }

        // 2. Exactly 10,000 rows in CSV -> allowed
        $csvMaxService = $this->createService(stockCardTotal: 10000);
        $csvOk         = $csvMaxService->export(WarehouseExportService::TYPE_STOCK_CARD, 'csv', [], $whActor);
        $this->assertSame('CSV', $csvOk['format']);

        // 3. 10,001 rows in CSV -> VAL-127
        $csvOverService = $this->createService(stockCardTotal: 10001);
        try {
            $csvOverService->export(WarehouseExportService::TYPE_STOCK_CARD, 'csv', [], $whActor);
            $this->fail('Expected VAL-127 for 10,001 CSV rows');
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
            $service128->export(WarehouseExportService::TYPE_STOCK_CARD, 'csv', [], $whActor);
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

    private function createService(
        ?StockLedgerQueryServiceInterface $ledgerQuery = null,
        ?StockBalanceQueryServiceInterface $balanceQuery = null,
        ?WarehouseDashboardService $dashboardService = null,
        ?WarehouseQueryServiceInterface $warehouseQuery = null,
        ?SpbbPostingService $spbbPostingService = null,
        ?InMemoryAuditLogService $auditLog = null,
        int $stockCardTotal = 1,
        ?string $logoPath = null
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
            $logoPath
        );
    }
}

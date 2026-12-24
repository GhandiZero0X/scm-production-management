<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Libraries\ExcelExportService;
use CodeIgniter\Test\CIUnitTestCase;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\MasterDataExportRepositoryInterface;
use Modules\Core\Services\MasterDataExportService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\Support\D2\InMemoryAuditLogService;

final class MasterDataExportServiceTest extends CIUnitTestCase
{
    private const CLOCK_NOW = '2026-12-16 14:30:45';

    /**
     * @param array<string, list<array<string, mixed>>> $dataset
     */
    private function makeService(array $dataset, ?InMemoryAuditLogService &$audit = null): MasterDataExportService
    {
        $audit = new InMemoryAuditLogService();
        $repo  = new class ($dataset) implements MasterDataExportRepositoryInterface {
            /**
             * @param array<string, list<array<string, mixed>>> $dataset
             */
            public function __construct(private array $dataset) {}

            public function fetchRows(string $type, array $filters = [], int $limit = 10001): array
            {
                $rows = $this->dataset[$type] ?? [];

                return array_slice($rows, 0, $limit);
            }
        };

        return new MasterDataExportService($repo, $audit, self::CLOCK_NOW);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminActor(): array
    {
        return [
            'user_id'        => 1,
            'actor_username' => 'admin_jfn',
            'role_code'      => 'admin_master',
            'ip_address'     => '127.0.0.1',
        ];
    }

    public function testTcSys081UsersExportExcludesSensitiveCredentials(): void
    {
        $service = $this->makeService([
            'users' => [
                [
                    'id'             => 1,
                    'full_name'      => 'Andi Pratama',
                    'username'       => 'admin_jfn',
                    'email'          => 'admin@jatimfood.co.id',
                    'role_code'      => 'admin_master',
                    'role_name'      => 'Admin Master Data',
                    'mfa_enabled'    => true,
                    'totp_enabled_at' => '2026-12-16 08:30:00+07',
                    'is_active'      => true,
                    'last_login_at'  => '2026-12-16 09:00:00+07',
                    'password_hash'  => '$2y$12$SecretBcryptPasswordHashValue',
                    'pin_hash'       => '$2y$12$SecretPinHashValue',
                    'otp_hash'       => 'secret-otp-hash-999999',
                    'otp_secret'            => 'JBSWY3DPEHPK3PXP',
                    'totp_secret_encrypted'   => 'enc-totp-secret-value-xyz',
                    'totp_last_used_timestep' => 59858123,
                    'code_hash'               => 'recovery-code-hash-abc',
                    'recovery_code'  => 'RCV-9999-SECRET',
                    'recovery_codes' => ['RCV-1111', 'RCV-2222'],
                ],
            ],
        ], $audit);

        $result = $service->export('users', 'xlsx', [], $this->adminActor());

        $this->assertSame('master_users_20261216_143045.xlsx', $result['filename']);
        $this->assertSame(ExcelExportService::MIME_XLSX, $result['mime']);
        $this->assertSame('XLSX', $result['format']);
        $this->assertStringStartsWith("PK\x03\x04", $result['content']);

        $text = $this->xlsxToText($result['content']);
        $this->assertStringContainsString('Andi Pratama', $text);
        $this->assertStringContainsString('admin_jfn', $text);
        $this->assertStringContainsString('TOTP Aktif', $text);
        $this->assertStringContainsString(' | Ya | ', $text);

        // Pastikan seluruh kolom/nilai kredensial tidak pernah muncul di Excel
        foreach ([
            'password_hash',
            'pin_hash',
            'otp_hash',
            'otp_secret',
            'totp_secret_encrypted',
            'totp_last_used_timestep',
            '59858123',
            'enc-totp-secret-value-xyz',
            'recovery_code',
            'active_session_token',
            'SecretBcryptPasswordHashValue',
            'SecretPinHashValue',
            'secret-otp-hash-999999',
            'JBSWY3DPEHPK3PXP',
            'recovery-code-hash-abc',
            'RCV-9999-SECRET',
            'RCV-1111',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $text);
        }

        $this->assertCount(1, $audit->records);
        $this->assertSame('EXPORT', $audit->records[0]['event_category']);
        $this->assertSame('EXPORT', $audit->records[0]['action']);
        $this->assertSame('SUCCESS', $audit->records[0]['status']);
        $this->assertSame('XLSX', $audit->records[0]['payload']['format'] ?? null);
    }

    public function testTcSys072NeutralizesExcelFormulaInjectionAndPreservesLeadingZeroPhone(): void
    {
        $service = $this->makeService([
            'customers' => [
                [
                    'id'               => 10,
                    'code'             => '=CMD()',
                    'name'             => '+SUM(A1:A2)',
                    'contact_info'     => '-2+3',
                    'shipping_address' => '@HYPERLINK("http://evil.example")',
                    'is_active'        => true,
                ],
                [
                    'id'               => 11,
                    'code'             => "\t=1+1",
                    'name'             => "\r=2+2",
                    'contact_info'     => '08123456789',
                    'shipping_address' => 'Surabaya',
                    'is_active'        => true,
                ],
                [
                    'id'               => 12,
                    'code'             => 'CUST-001',
                    'name'             => 'Toko Makmur',
                    'contact_info'     => '081298765432',
                    'shipping_address' => 'Sidoarjo',
                    'is_active'        => true,
                ],
            ],
        ], $audit);

        $result = $service->export('customers', 'xlsx', ['status' => 'active'], $this->adminActor());

        $this->assertMatchesRegularExpression('/^master_customers_\d{8}_\d{6}\.xlsx$/', $result['filename']);
        $this->assertSame(ExcelExportService::MIME_XLSX, $result['mime']);
        $this->assertStringStartsWith("PK\x03\x04", $result['content']);

        $text = $this->xlsxToText($result['content']);
        $this->assertStringContainsString("'=CMD()", $text);
        $this->assertStringContainsString("'+SUM(A1:A2)", $text);
        $this->assertStringContainsString("'-2+3", $text);
        $this->assertStringContainsString("'@HYPERLINK", $text);
        $this->assertStringContainsString("'\t=1+1", $text);
        $this->assertStringContainsString("'\n=2+2", $text);

        $this->withXlsxSheet($result['content'], function (Worksheet $sheet): void {
            $this->assertSame('A2', $sheet->getFreezePane());
            $this->assertTrue($sheet->getStyle('A1')->getFont()->getBold());
            $this->assertGreaterThan(0, $sheet->getColumnDimension('A')->getWidth());

            // Nomor telepon & kode customer harus tetap TYPE_STRING sehingga angka 0 depan tidak hilang
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('D3')->getDataType());
            $this->assertSame('08123456789', $sheet->getCell('D3')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B4')->getDataType());
            $this->assertSame('CUST-001', $sheet->getCell('B4')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('D4')->getDataType());
            $this->assertSame('081298765432', $sheet->getCell('D4')->getValue());
        });
    }

    public function testTcSys073RejectsPdfAndCsvForAdminMasterAndLogsAccessDenied(): void
    {
        $service = $this->makeService([
            'users'         => [['id' => 1, 'full_name' => 'Andi', 'username' => 'admin_jfn', 'email' => 'a@jfn.co.id', 'role_code' => 'admin_master', 'role_name' => 'Admin', 'mfa_enabled' => true, 'is_active' => true]],
            'items'         => [['id' => 1, 'code' => 'FG-0001', 'name' => 'Keripik', 'item_type' => 'FG', 'unit_code' => 'PCS', 'is_active' => true]],
            'qc_parameters' => [['id' => 1, 'code' => 'QCP-01', 'name' => 'Suhu', 'inspection_stage' => 'WO_L1', 'data_type' => 'NUMERIC_RANGE', 'min_value' => 160, 'max_value' => 180, 'unit_label' => 'C', 'pass_label' => 'Lulus', 'fail_label' => 'Gagal', 'is_mandatory' => true, 'is_active' => true]],
        ], $audit);

        foreach (['users', 'items', 'qc_parameters'] as $type) {
            foreach (['pdf', 'csv'] as $forbiddenFormat) {
                $caught = null;
                try {
                    $service->export($type, $forbiddenFormat, [], $this->adminActor());
                    $this->fail('Expected VAL-124 403 for admin_master requesting ' . strtoupper($forbiddenFormat) . ' on ' . $type);
                } catch (DomainValidationException $e) {
                    $caught = $e;
                }

                $this->assertSame(403, $caught->getHttpStatus());
                $this->assertSame('VAL-124', $caught->getErrorCode());
            }
        }

        // Peran tidak berwenang (mis. logistics mengekspor users) -> 403 VAL-123
        $caughtRbac = null;
        try {
            $service->export('users', 'xlsx', [], [
                'user_id'        => 8,
                'actor_username' => 'log_jfn',
                'role_code'      => 'logistics',
                'ip_address'     => '127.0.0.1',
            ]);
            $this->fail('Expected VAL-123 403 for logistics exporting users');
        } catch (DomainValidationException $e) {
            $caughtRbac = $e;
        }

        $this->assertSame(403, $caughtRbac->getHttpStatus());
        $this->assertSame('VAL-123', $caughtRbac->getErrorCode());

        // Seluruh 7 penolakan tercatat sebagai ACCESS_DENIED
        $this->assertCount(7, $audit->records);
        foreach ($audit->records as $log) {
            $this->assertSame('SECURITY', $log['event_category']);
            $this->assertSame('ACCESS_DENIED', $log['action']);
            $this->assertSame('FAILED', $log['status']);
        }
    }

    public function testTcSys082RejectsEmptyAndOverLimitDatasets(): void
    {
        // 1. Dataset kosong -> VAL-126
        $emptyService = $this->makeService(['items' => []], $auditEmpty);
        try {
            $emptyService->export('items', 'xlsx', ['q' => 'tidak-ada'], $this->adminActor());
            $this->fail('Expected VAL-126 for empty dataset');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-126', $e->getErrorCode());
        }
        $this->assertCount(0, $auditEmpty->records);

        // 2. Dataset > 10.000 baris -> VAL-127
        $overRows = [];
        for ($i = 1; $i <= 10001; $i++) {
            $overRows[] = ['id' => $i, 'code' => 'U-' . $i, 'name' => 'Unit ' . $i, 'description' => '', 'item_count' => 0, 'is_active' => true];
        }
        $overService = $this->makeService(['units' => $overRows], $auditOver);
        try {
            $overService->export('units', 'xlsx', [], $this->adminActor());
            $this->fail('Expected VAL-127 for > 10.000 rows');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-127', $e->getErrorCode());
        }
        $this->assertCount(0, $auditOver->records);
    }

    public function testExportsAllTwelveMasterTypesForAdminMaster(): void
    {
        $dataset = [
            'users'            => [['id' => 1, 'full_name' => 'Andi', 'username' => 'admin_jfn', 'email' => 'a@jfn.co.id', 'role_code' => 'admin_master', 'role_name' => 'Admin', 'mfa_enabled' => true, 'is_active' => true]],
            'roles'            => [['id' => 1, 'code' => 'admin_master', 'name' => 'Admin Master Data', 'description' => 'Pengelola master', 'user_count' => 0, 'perm_count' => 18]],
            'units'            => [['id' => 1, 'code' => 'PCS', 'name' => 'Pieces', 'description' => 'Satuan dasar', 'item_count' => 5, 'is_active' => true]],
            'unit_conversions' => [['id' => 1, 'item_code' => 'FG-0001', 'item_name' => 'Original', 'sales_unit_code' => 'DUS', 'conversion_factor' => '40.0000', 'base_unit_code' => 'PCS', 'is_default_sales' => true, 'is_active' => true]],
            'customers'        => [['id' => 1, 'code' => 'CUST-001', 'name' => 'PT Sumber', 'contact_info' => '081234', 'shipping_address' => 'Surabaya', 'is_active' => true]],
            'items'            => [['id' => 1, 'code' => 'FG-0001', 'name' => 'Original', 'item_type' => 'FG', 'unit_code' => 'PCS', 'is_active' => true]],
            'selling_prices'   => [['id' => 1, 'item_code' => 'FG-0001', 'item_name' => 'Original', 'unit_code' => 'PCS', 'standard_margin_pct' => '40.00', 'effective_date' => '2026-12-01', 'is_active' => true]],
            'discount_schemes' => [['id' => 1, 'name' => 'Tier Reguler', 'item_id' => null, 'method' => 'PROGRESIF', 'tiers' => [['min_qty' => 100, 'max_qty' => 500, 'discount_pct' => 3]], 'min_margin_pct' => '15.00', 'danger_zone_action' => 'AUTO_CAP', 'is_active' => true]],
            'reject_prices'    => [['id' => 1, 'item_code' => 'FG-0001', 'item_name' => 'Original', 'unit_code' => 'PCS', 'reject_price' => '3500.00', 'updated_at' => '2026-12-01', 'is_active' => true]],
            'warehouses'       => [['warehouse_code' => 'WH-RM', 'warehouse_name' => 'Gudang Bahan Baku', 'warehouse_active' => true, 'location_code' => 'RM-A1', 'location_name' => 'Rak A1', 'location_active' => true]],
            'standard_costs'   => [['id' => 1, 'item_code' => 'RM-0001', 'item_name' => 'Kentang', 'item_type' => 'RM', 'unit_code' => 'KG', 'standard_cost' => '16000.00', 'effective_date' => '2026-12-01', 'actor_name' => 'Andi', 'is_active' => true]],
            'qc_parameters'    => [['id' => 1, 'code' => 'QCP-L1-01', 'name' => 'Suhu Goreng', 'inspection_stage' => 'WO_L1', 'data_type' => 'NUMERIC_RANGE', 'min_value' => 160, 'max_value' => 180, 'unit_label' => 'C', 'pass_label' => 'Lulus', 'fail_label' => 'Gagal', 'is_mandatory' => true, 'is_active' => true]],
        ];

        $service = $this->makeService($dataset, $audit);

        foreach (MasterDataExportService::SUPPORTED_TYPES as $type) {
            $res = $service->export($type, 'xlsx', [], $this->adminActor());
            $this->assertSame('master_' . $type . '_20261216_143045.xlsx', $res['filename']);
            $this->assertSame(ExcelExportService::MIME_XLSX, $res['mime']);
            $this->assertSame(1, $res['row_count']);
            $this->assertStringStartsWith("PK\x03\x04", $res['content']);

            if ($type === 'roles') {
                $this->withXlsxSheet($res['content'], function (Worksheet $sheet): void {
                    $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('E2')->getDataType());
                    $this->assertSame(0, $sheet->getCell('E2')->getValue());
                });
            }

            if ($type === 'qc_parameters') {
                $this->withXlsxSheet($res['content'], function (Worksheet $sheet): void {
                    $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
                    $this->assertSame('QCP-L1-01', $sheet->getCell('A2')->getValue());
                    $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('E2')->getDataType());
                    $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('F2')->getDataType());
                });
            }
        }

        $this->assertCount(12, $audit->records);
    }

    /**
     * @param callable(Worksheet): void $callback
     */
    private function withXlsxSheet(string $binary, callable $callback): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'core-xlsx-');
        $this->assertIsString($tmpFile);
        try {
            file_put_contents($tmpFile, $binary);
            $sheet = IOFactory::load($tmpFile)->getActiveSheet();
            $callback($sheet);
        } finally {
            @unlink($tmpFile);
        }
    }

    private function xlsxToText(string $binary): string
    {
        $text = '';
        $this->withXlsxSheet($binary, static function (Worksheet $sheet) use (&$text): void {
            $lines = [];
            foreach ($sheet->toArray(null, true, false, false) as $row) {
                $lines[] = implode(' | ', array_map(static fn ($v): string => (string) ($v ?? ''), $row));
            }
            $text = implode("\n", $lines);
        });

        return $text;
    }
}

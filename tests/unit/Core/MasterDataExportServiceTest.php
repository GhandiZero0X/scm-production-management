<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\MasterDataExportRepositoryInterface;
use Modules\Core\Services\MasterDataExportService;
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

        $result = $service->export('users', 'csv', [], $this->adminActor());

        $this->assertSame('master_users_20261216_143045.csv', $result['filename']);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $result['content']);
        $this->assertStringContainsString('Andi Pratama', $result['content']);
        $this->assertStringContainsString('admin_jfn', $result['content']);

        $this->assertStringContainsString('TOTP Aktif', $result['content']);
        $this->assertStringContainsString(',Ya,', $result['content']);

        // Pastikan seluruh kolom/nilai kredensial tidak pernah muncul di CSV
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
            'SecretBcryptPasswordHashValue',
            'SecretPinHashValue',
            'secret-otp-hash-999999',
            'JBSWY3DPEHPK3PXP',
            'recovery-code-hash-abc',
            'RCV-9999-SECRET',
            'RCV-1111',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $result['content']);
        }

        $this->assertCount(1, $audit->records);
        $this->assertSame('EXPORT', $audit->records[0]['event_category']);
        $this->assertSame('EXPORT', $audit->records[0]['action']);
        $this->assertSame('SUCCESS', $audit->records[0]['status']);
        $this->assertSame('CSV', $audit->records[0]['payload']['format'] ?? null);
    }

    public function testTcSys072NeutralizesCsvInjectionCharacters(): void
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
            ],
        ], $audit);

        $result = $service->export('customers', 'csv', ['status' => 'active'], $this->adminActor());

        $this->assertMatchesRegularExpression('/^master_customers_\d{8}_\d{6}\.csv$/', $result['filename']);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $result['content']);
        $this->assertStringContainsString("'=CMD()", $result['content']);
        $this->assertStringContainsString("'+SUM(A1:A2)", $result['content']);
        $this->assertStringContainsString("'-2+3", $result['content']);
        $this->assertStringContainsString("'@HYPERLINK", $result['content']);
        $this->assertStringContainsString("'\t=1+1", $result['content']);
        $this->assertStringContainsString("'\r=2+2", $result['content']);
    }

    public function testTcSys073RejectsPdfForAdminMasterAndLogsAccessDenied(): void
    {
        $service = $this->makeService([
            'users'         => [['id' => 1, 'full_name' => 'Andi', 'username' => 'admin_jfn', 'email' => 'a@jfn.co.id', 'role_code' => 'admin_master', 'role_name' => 'Admin', 'mfa_enabled' => true, 'is_active' => true]],
            'items'         => [['id' => 1, 'code' => 'FG-0001', 'name' => 'Keripik', 'item_type' => 'FG', 'unit_code' => 'PCS', 'is_active' => true]],
            'qc_parameters' => [['id' => 1, 'code' => 'QCP-01', 'name' => 'Suhu', 'inspection_stage' => 'WO_L1', 'data_type' => 'NUMERIC_RANGE', 'min_value' => 160, 'max_value' => 180, 'unit_label' => 'C', 'pass_label' => 'Lulus', 'fail_label' => 'Gagal', 'is_mandatory' => true, 'is_active' => true]],
        ], $audit);

        foreach (['users', 'items', 'qc_parameters'] as $type) {
            $caught = null;
            try {
                $service->export($type, 'pdf', [], $this->adminActor());
                $this->fail('Expected VAL-124 403 for admin_master requesting PDF on ' . $type);
            } catch (DomainValidationException $e) {
                $caught = $e;
            }

            $this->assertSame(403, $caught->getHttpStatus());
            $this->assertSame('VAL-124', $caught->getErrorCode());
        }

        // Peran tidak berwenang (mis. logistics mengekspor users) -> 403 VAL-123
        $caughtRbac = null;
        try {
            $service->export('users', 'csv', [], [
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

        // Seluruh 4 penolakan tercatat sebagai ACCESS_DENIED
        $this->assertCount(4, $audit->records);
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
            $emptyService->export('items', 'csv', ['q' => 'tidak-ada'], $this->adminActor());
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
            $overService->export('units', 'csv', [], $this->adminActor());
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
            'roles'            => [['id' => 1, 'code' => 'admin_master', 'name' => 'Admin Master Data', 'description' => 'Pengelola master', 'user_count' => 1, 'perm_count' => 18]],
            'units'            => [['id' => 1, 'code' => 'PCS', 'name' => 'Pieces', 'description' => 'Satuan dasar', 'item_count' => 5, 'is_active' => true]],
            'unit_conversions' => [['id' => 1, 'item_code' => 'FG-0001', 'item_name' => 'Original', 'sales_unit_code' => 'DUS', 'conversion_factor' => '40.0000', 'base_unit_code' => 'PCS', 'is_default_sales' => true, 'is_active' => true]],
            'customers'        => [['id' => 1, 'code' => 'CUST-001', 'name' => 'PT Sumber', 'contact_info' => '081', 'shipping_address' => 'Surabaya', 'is_active' => true]],
            'items'            => [['id' => 1, 'code' => 'FG-0001', 'name' => 'Original', 'item_type' => 'FG', 'unit_code' => 'PCS', 'is_active' => true]],
            'selling_prices'   => [['id' => 1, 'item_code' => 'FG-0001', 'item_name' => 'Original', 'unit_code' => 'PCS', 'standard_margin_pct' => '40.00', 'effective_date' => '2026-12-01', 'is_active' => true]],
            'discount_schemes' => [['id' => 1, 'name' => 'Tier Reguler', 'item_id' => null, 'method' => 'PROGRESIF', 'tiers' => [['min_qty' => 100, 'max_qty' => 500, 'discount_pct' => 3]], 'min_margin_pct' => '15.00', 'danger_zone_action' => 'AUTO_CAP', 'is_active' => true]],
            'reject_prices'    => [['id' => 1, 'item_code' => 'FG-0001', 'item_name' => 'Original', 'unit_code' => 'PCS', 'reject_price' => '3500.00', 'updated_at' => '2026-12-01', 'is_active' => true]],
            'warehouses'       => [['warehouse_code' => 'WH-RM', 'warehouse_name' => 'Gudang Bahan Baku', 'warehouse_active' => true, 'location_code' => 'RM-A1', 'location_name' => 'Rak A1', 'location_active' => true]],
            'standard_costs'   => [['id' => 1, 'item_code' => 'RM-0001', 'item_name' => 'Kentang', 'item_type' => 'RM', 'unit_code' => 'KG', 'standard_cost' => '16000.00', 'effective_date' => '2026-12-01', 'actor_name' => 'Andi', 'is_active' => true]],
            'qc_parameters'    => [['id' => 1, 'code' => 'QCP-01', 'name' => 'Suhu Goreng', 'inspection_stage' => 'WO_L1', 'data_type' => 'NUMERIC_RANGE', 'min_value' => 160, 'max_value' => 180, 'unit_label' => 'C', 'pass_label' => 'Lulus', 'fail_label' => 'Gagal', 'is_mandatory' => true, 'is_active' => true]],
        ];

        $service = $this->makeService($dataset, $audit);

        foreach (MasterDataExportService::SUPPORTED_TYPES as $type) {
            $res = $service->export($type, 'csv', [], $this->adminActor());
            $this->assertSame('master_' . $type . '_20261216_143045.csv', $res['filename']);
            $this->assertSame(1, $res['row_count']);
            $this->assertStringStartsWith("\xEF\xBB\xBF", $res['content']);
        }

        $this->assertCount(12, $audit->records);
    }
}

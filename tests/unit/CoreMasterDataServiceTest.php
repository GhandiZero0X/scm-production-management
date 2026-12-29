<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\CoreMasterDataRepository;
use Modules\Core\Services\CoreCsvExportService;
use Modules\Core\Services\CoreMasterDataService;
use Tests\Support\D2\AbstractFakeDbConnection;
use Tests\Support\D2\InMemoryAuditLogService;
use Tests\Support\D2\TestDbResult;

final class CoreMasterDataServiceTest extends CIUnitTestCase
{
    private function makeFakeDb(): AbstractFakeDbConnection
    {
        return new class extends AbstractFakeDbConnection {
            public array $units = [
                1 => ['id' => 1, 'code' => 'PCS', 'name' => 'Pieces', 'description' => null, 'is_active' => 't'],
                2 => ['id' => 2, 'code' => 'DUS', 'name' => 'Dus', 'description' => null, 'is_active' => 't'],
                3 => ['id' => 3, 'code' => 'OLD', 'name' => 'Nonaktif', 'description' => null, 'is_active' => 'f'],
            ];
            public array $customers = [
                1 => ['id' => 1, 'code' => 'CUST-001', 'name' => 'PT A', 'shipping_address' => 'Jl A', 'contact_info' => '081', 'is_active' => 't'],
            ];
            public array $items = [
                1 => ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Ori', 'item_type' => 'FG', 'unit_id' => 1, 'unit_code' => 'PCS', 'unit_name' => 'Pieces', 'is_active' => 't'],
                2 => ['id' => 2, 'code' => 'RM-KTG-01', 'name' => 'Kentang', 'item_type' => 'RM', 'unit_id' => 1, 'unit_code' => 'PCS', 'unit_name' => 'Pieces', 'is_active' => 't'],
            ];
            public array $conversions = [
                1 => ['id' => 1, 'item_id' => 1, 'unit_id' => 1, 'conversion_factor' => '1.0000', 'is_default_sales' => 't', 'is_active' => 't', 'item_code' => 'FG-KTG-ORI', 'sales_unit_code' => 'PCS'],
            ];
            public int $nextId = 10;

            public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
            {
                $binds = is_array($binds) ? $binds : [];

                if (str_contains($sql, 'FROM units WHERE LOWER(code) = LOWER(?)')) {
                    $code = strtolower((string) ($binds[0] ?? ''));
                    foreach ($this->units as $u) {
                        if (strtolower($u['code']) === $code) {
                            return new TestDbResult([['id' => $u['id']]]);
                        }
                    }
                    return new TestDbResult([]);
                }

                if (str_contains($sql, 'INSERT INTO units')) {
                    $id              = $this->nextId++;
                    $this->units[$id] = ['id' => $id, 'code' => $binds[0], 'name' => $binds[1], 'description' => $binds[2], 'is_active' => $binds[3]];
                    return new TestDbResult([['id' => $id]]);
                }

                if (str_contains($sql, 'FROM customers WHERE LOWER(code) = LOWER(?)')) {
                    $code = strtolower((string) ($binds[0] ?? ''));
                    foreach ($this->customers as $c) {
                        if (strtolower($c['code']) === $code) {
                            return new TestDbResult([['id' => $c['id']]]);
                        }
                    }
                    return new TestDbResult([]);
                }

                if (str_contains($sql, 'INSERT INTO customers')) {
                    $id                  = $this->nextId++;
                    $this->customers[$id] = ['id' => $id, 'code' => $binds[0], 'name' => $binds[1], 'shipping_address' => $binds[2], 'contact_info' => $binds[3], 'is_active' => $binds[4]];
                    return new TestDbResult([['id' => $id]]);
                }

                if (str_contains($sql, 'FROM items i JOIN units u ON u.id = i.unit_id WHERE i.id = ?')) {
                    $id = (int) ($binds[0] ?? 0);
                    return isset($this->items[$id]) ? new TestDbResult([$this->items[$id]]) : new TestDbResult([]);
                }

                if (str_contains($sql, 'FROM items WHERE LOWER(code) = LOWER(?)')) {
                    $code = strtolower((string) ($binds[0] ?? ''));
                    foreach ($this->items as $it) {
                        if (strtolower($it['code']) === $code) {
                            return new TestDbResult([['id' => $it['id']]]);
                        }
                    }
                    return new TestDbResult([]);
                }

                if (str_contains($sql, 'INSERT INTO items')) {
                    $id              = $this->nextId++;
                    $this->items[$id] = [
                        'id'                => $id,
                        'code'              => $binds[0],
                        'name'              => $binds[1],
                        'item_type'         => $binds[2],
                        'unit_id'           => $binds[3],
                        'shelf_life_months' => $binds[4],
                        'is_active'         => $binds[5],
                    ];
                    return new TestDbResult([['id' => $id]]);
                }

                if (str_contains($sql, 'FROM item_unit_conversions WHERE item_id = ? AND unit_id = ?')) {
                    $iid = (int) ($binds[0] ?? 0);
                    $uid = (int) ($binds[1] ?? 0);
                    foreach ($this->conversions as $c) {
                        if ((int) $c['item_id'] === $iid && (int) $c['unit_id'] === $uid) {
                            return new TestDbResult([['id' => $c['id']]]);
                        }
                    }
                    return new TestDbResult([]);
                }

                if (str_contains($sql, 'UPDATE item_unit_conversions SET is_default_sales = FALSE')) {
                    $iid = (int) ($binds[1] ?? 0);
                    foreach ($this->conversions as &$c) {
                        if ((int) $c['item_id'] === $iid) {
                            $c['is_default_sales'] = false;
                        }
                    }
                    return new TestDbResult([]);
                }

                if (str_contains($sql, 'INSERT INTO item_unit_conversions')) {
                    $id                    = $this->nextId++;
                    $this->conversions[$id] = [
                        'id'                => $id,
                        'item_id'           => (int) $binds[0],
                        'unit_id'           => (int) $binds[1],
                        'conversion_factor' => (string) $binds[2],
                        'is_default_sales'  => (bool) $binds[3],
                        'is_active'         => (bool) $binds[4],
                    ];
                    return new TestDbResult([['id' => $id]]);
                }

                return new TestDbResult([]);
            }

            public function table($tableName)
            {
                $db = $this;
                return new class($db, $tableName) {
                    private int $id = 0;

                    public function __construct(private $db, private string $table) {}

                    public function where(string $col, $val)
                    {
                        $this->id = (int) $val;
                        return $this;
                    }

                    public function get()
                    {
                        $row = match ($this->table) {
                            'units'     => $this->db->units[$this->id] ?? null,
                            'customers' => $this->db->customers[$this->id] ?? null,
                            default     => null,
                        };
                        return new TestDbResult($row !== null ? [$row] : []);
                    }
                };
            }
        };
    }

    public function testBcmathDecimalScale4Normalization(): void
    {
        $this->assertSame('40.0000', CoreMasterDataService::normalizeDecimalScale4('40'));
        $this->assertSame('0.1250', CoreMasterDataService::normalizeDecimalScale4('0,125'));
        $this->assertSame('12.3456', CoreMasterDataService::normalizeDecimalScale4('12.34567'));

        try {
            CoreMasterDataService::normalizeDecimalScale4('0');
            $this->fail('Expected VAL-018b for zero factor');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-018b', $e->getErrorCode());
        }
    }

    public function testUnitCustomerItemAndConversionBusinessRules(): void
    {
        $db      = $this->makeFakeDb();
        $audit   = new InMemoryAuditLogService();
        $service = new CoreMasterDataService(new CoreMasterDataRepository($db), $audit, $db);

        // Unit duplicate case-insensitive -> VAL-018b
        try {
            $service->createUnit(['code' => 'pcs', 'name' => 'Pieces']);
            $this->fail('Expected VAL-018b for duplicate unit code');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-018b', $e->getErrorCode());
        }

        // Customer validations VAL-015, VAL-016, VAL-017
        try {
            $service->createCustomer(['code' => 'cust-001', 'name' => 'PT B', 'shipping_address' => 'Jl B', 'contact_info' => '082']);
            $this->fail('Expected VAL-015');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-015', $e->getErrorCode());
        }
        try {
            $service->createCustomer(['code' => 'CUST-002', 'name' => 'PT B', 'shipping_address' => '', 'contact_info' => '082']);
            $this->fail('Expected VAL-017');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-017', $e->getErrorCode());
        }

        // Item: inactive unit rejected (VAL-018b); 4 types accepted
        try {
            $service->createItem(['item_type' => 'JASA', 'code' => 'JSA-01', 'name' => 'Listrik', 'unit_id' => 3]);
            $this->fail('Expected VAL-018b for inactive unit');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-018b', $e->getErrorCode());
        }
        $jasaId = $service->createItem(
            ['item_type' => 'JASA', 'code' => 'JSA-01', 'name' => 'Listrik', 'unit_id' => 1, 'shelf_life_months' => 6],
            ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']
        );
        $this->assertGreaterThan(0, $jasaId);
        // Non-FG item must always persist NULL shelf_life_months
        $this->assertNull($db->items[$jasaId]['shelf_life_months']);

        // FG item persists shelf_life_months (default 6 when omitted, explicit integer when given) and rejects <= 0
        $fgId = $service->createItem(
            ['item_type' => 'FG', 'code' => 'FG-NEW-01', 'name' => 'Keripik Baru', 'unit_id' => 1, 'shelf_life_months' => '9'],
            ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']
        );
        $this->assertSame(9, $db->items[$fgId]['shelf_life_months']);

        try {
            $service->createItem(['item_type' => 'FG', 'code' => 'FG-BAD-01', 'name' => 'Keripik Bad', 'unit_id' => 1, 'shelf_life_months' => '0']);
            $this->fail('Expected VAL-002 for FG shelf_life_months <= 0');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
        }

        // Conversion: non-FG rejected, duplicate rejected, is_default_sales unsets old default
        try {
            $service->createConversion(['item_id' => 2, 'unit_id' => 2, 'conversion_factor' => '10']);
            $this->fail('Expected VAL-018b for non-FG item');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-018b', $e->getErrorCode());
        }

        $convId = $service->createConversion(
            ['item_id' => 1, 'unit_id' => 2, 'conversion_factor' => '40', 'is_default_sales' => '1'],
            ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']
        );
        $this->assertSame('40.0000', $db->conversions[$convId]['conversion_factor']);
        $this->assertFalse($db->conversions[1]['is_default_sales']);
        $this->assertTrue($db->conversions[$convId]['is_default_sales']);
    }

    public function testCoreCsvExportNeutralizesFormulasAndValidatesEmptyDataset(): void
    {
        $audit   = new InMemoryAuditLogService();
        $service = new CoreCsvExportService($audit);

        $csv = $service->buildCsv(
            'customers',
            'Export CSV Master Customer',
            'master_customers',
            ['ID', 'Nama'],
            [[1, '=CMD()'], [2, '+SUM(A1:A2)']],
            ['user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master']
        );

        $this->assertStringContainsString("'=CMD()", $csv['content']);
        $this->assertStringContainsString("'+SUM(A1:A2)", $csv['content']);
        $this->assertCount(1, $audit->records);
        $this->assertSame('EXPORT', $audit->records[0]['action']);

        try {
            $service->buildCsv('customers', 'Empty', 'empty', ['ID'], []);
            $this->fail('Expected VAL-126');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-126', $e->getErrorCode());
        }
    }
}

<?php

declare(strict_types=1);

use App\Contracts\D1\SalesOrderQueryServiceInterface;
use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\ProRepositoryInterface;
use App\Modules\D3\Services\ProService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

final class ProServiceTest extends CIUnitTestCase
{
    public function testCreateTunggalProGeneratesProAllocationsFourWosAndSnapshots(): void
    {
        $repo = new InMemoryProRepository();
        $seq  = new class implements DocumentSequenceServiceInterface {
            public function generateNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array
            {
                return ['document_number' => 'PRO-202612-0099'];
            }
        };
        $audit = new class implements AuditLogServiceInterface {
            public array $records = [];
            public function record(array $dto): array
            {
                $this->records[] = $dto;
                return ['id' => count($this->records)];
            }
            public function search(array $filter = []): array { return []; }
        };
        $idemp = new class extends IdempotencyGuard {
            public function __construct() {}
            public function requireKey(?string $key): string { return (string) $key; }
            public function assertUniqueInAuditLog(string $domainCode, string $action, ?string $key, string $errorCode = 'VAL-086', ?string $message = null): void {}
        };
        $soQuery = new class implements SalesOrderQueryServiceInterface {
            public function getOpenOrders(array $filter = []): array { return []; }
            public function getOrderDetail(int $soId): array { return []; }
        };
        $retQuery = new class implements SalesReturnQueryServiceInterface {
            public function listByStatus(array $filter = []): array { return []; }
            public function getById(int $retId): array { return []; }
        };

        $service = new ProService($repo, $seq, $audit, $idemp, $soQuery, $retQuery);
        $detail  = $service->createPro([
            'pro_type'    => 'TUNGGAL',
            'item_fg_id'  => 1,
            'allocations' => [
                ['sales_order_id' => 10, 'sales_order_item_id' => 101, 'priority_order' => 1, 'qty_allocated' => '100.0000'],
            ],
        ], ['id' => 5, 'username' => 'prod_jfn', 'role_code' => 'production']);

        $this->assertSame('PRO-202612-0099', $detail['pro']['pro_number']);
        $this->assertSame('100.0000', $detail['pro']['qty_target']);
        $this->assertCount(1, $repo->allocations);
        $this->assertCount(4, $repo->workOrders);
        $this->assertSame('QC', $repo->workOrders[3]['wo_type']);
        $this->assertSame('0.00', $repo->workOrders[3]['overhead_rate_snapshot']);
        $this->assertCount(5, $repo->snapshots); // 3 RM + 1 JASA L1..L3 + 1 QC_CONSUMABLE WO-QC
        $this->assertSame('522500.00', $detail['pro']['total_hpp']); // (2000+1500+1000+25)*100 + 700*100 = 522500
        $this->assertSame('5225.00', $detail['pro']['hpp_per_unit']);
        $this->assertCount(1, $audit->records);
        $this->assertSame('CREATE_PRO', $audit->records[0]['action']);
        $this->assertSame('prod_jfn', $audit->records[0]['actor_username']);
        $this->assertSame('PRO-202612-0099', $audit->records[0]['document_number']);
    }

    public function testCreateTunggalProRejectsMultipleAllocations(): void
    {
        $repo  = new InMemoryProRepository();
        $seq   = new class implements DocumentSequenceServiceInterface {
            public function generateNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array { return ['document_number' => 'PRO-X']; }
        };
        $audit = new class implements AuditLogServiceInterface {
            public function record(array $dto): array { return ['id' => 1]; }
            public function search(array $filter = []): array { return []; }
        };
        $idemp = new class extends IdempotencyGuard {
            public function __construct() {}
        };
        $soQuery = new class implements SalesOrderQueryServiceInterface {
            public function getOpenOrders(array $filter = []): array { return []; }
            public function getOrderDetail(int $soId): array { return []; }
        };
        $retQuery = new class implements SalesReturnQueryServiceInterface {
            public function listByStatus(array $filter = []): array { return []; }
            public function getById(int $retId): array { return []; }
        };

        $service = new ProService($repo, $seq, $audit, $idemp, $soQuery, $retQuery);

        $this->expectException(DomainValidationException::class);
        $service->createPro([
            'pro_type'    => 'TUNGGAL',
            'item_fg_id'  => 1,
            'allocations' => [
                ['sales_order_id' => 10, 'sales_order_item_id' => 101, 'priority_order' => 1, 'qty_allocated' => '50'],
                ['sales_order_id' => 11, 'sales_order_item_id' => 102, 'priority_order' => 2, 'qty_allocated' => '50'],
            ],
        ], ['id' => 5]);
    }
}

final class InMemoryProRepository implements ProRepositoryInterface
{
    public array $pros = [];
    public array $allocations = [];
    public array $workOrders = [];
    public array $snapshots = [];

    public function connection(): BaseConnection
    {
        return new class extends BaseConnection {
            public function __construct() { parent::__construct(['database' => 'fake', 'DBDriver' => 'Postgre']); }
            public function initialize(): bool { return true; }
            public function connect(bool $persistent = false) { return true; }
            public function reconnect(): bool { return true; }
            public function setDatabase(string $databaseName): bool { return true; }
            public function getVersion(): string { return '18.0'; }
            public function _close(): void {}
            public function affectedRows(): int { return 0; }
            public function error(): array { return ['code' => 0, 'message' => '']; }
            public function insertID() { return 0; }
            public function transBegin(bool $testMode = false): bool { return true; }
            public function transCommit(): bool { return true; }
            public function transRollback(): bool { return true; }
            public function transStatus(): bool { return true; }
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
        };
    }

    public function listPros(array $filters = []): array { return $this->pros; }
    public function findProHeader(int $proId): ?array { return $this->pros[$proId] ?? null; }
    public function findProAllocations(int $proId): array { return $this->allocations; }
    public function findProWorkOrders(int $proId): array { return $this->workOrders; }
    public function findWoSnapshots(int $proId): array { return $this->snapshots; }
    public function lockSalesOrderItems(array $salesOrderItemIds): void {}

    public function findSalesOrderItemForAllocation(int $salesOrderItemId): ?array
    {
        return [
            'so_status' => 'Approved', 'so_type' => 'REGULER',
            'sales_order_id' => $salesOrderItemId === 101 ? 10 : 11,
            'item_id' => 1, 'qty_ordered_base' => '1000.0000',
            'qty_delivered_base' => '0.0000', 'qty_already_allocated' => '0.0000',
        ];
    }

    public function findReturnItemForAllocation(int $salesReturnId, int $salesOrderItemId): ?array
    {
        return null;
    }

    public function findActiveBomForProduct(int $itemFgId): ?array
    {
        if ($itemFgId !== 1) {
            return null;
        }
        return [
            'id' => 1,
            'levels' => [
                ['level_no' => 1, 'level_name' => 'Penggorengan', 'overhead_utility_rate' => '700.00', 'items' => [
                    ['item_id' => 4, 'item_code' => 'RM-KTG-01', 'item_type' => 'RM', 'qty_per_unit' => '0.1000', 'active_standard_cost' => '20000.00', 'standard_cost_id' => 1],
                    ['item_id' => 9, 'item_code' => 'JSA-LST-01', 'item_type' => 'JASA', 'qty_per_unit' => '0.5000', 'active_standard_cost' => '1400.00', 'standard_cost_id' => 2],
                ]],
                ['level_no' => 2, 'level_name' => 'Pembumbuan', 'overhead_utility_rate' => '0.00', 'items' => [
                    ['item_id' => 6, 'item_code' => 'RM-BMB-ORI', 'item_type' => 'RM', 'qty_per_unit' => '0.0500', 'active_standard_cost' => '30000.00', 'standard_cost_id' => 3],
                ]],
                ['level_no' => 3, 'level_name' => 'Pengemasan', 'overhead_utility_rate' => '0.00', 'items' => [
                    ['item_id' => 8, 'item_code' => 'RM-KMS-01', 'item_type' => 'RM', 'qty_per_unit' => '1.0000', 'active_standard_cost' => '1000.00', 'standard_cost_id' => 4],
                ]],
                ['level_no' => 4, 'level_name' => 'Inspeksi Mutu', 'overhead_utility_rate' => '0.00', 'items' => [
                    ['item_id' => 12, 'item_code' => 'QC-SGL-01', 'item_type' => 'QC_CONSUMABLE', 'qty_per_unit' => '0.0500', 'active_standard_cost' => '500.00', 'standard_cost_id' => 5],
                ]],
            ],
        ];
    }

    public function insertPro(array $data): int
    {
        $id = count($this->pros) + 1;
        $data['id'] = $id;
        $this->pros[$id] = $data;
        return $id;
    }

    public function insertAllocation(array $data): int
    {
        $id = count($this->allocations) + 1;
        $data['id'] = $id;
        $this->allocations[] = $data;
        return $id;
    }

    public function insertWorkOrder(array $data): int
    {
        $id = count($this->workOrders) + 1;
        $data['id'] = $id;
        $this->workOrders[] = $data;
        return $id;
    }

    public function insertWoSnapshot(array $data): int
    {
        $id = count($this->snapshots) + 1;
        $data['id'] = $id;
        $this->snapshots[] = $data;
        return $id;
    }
}

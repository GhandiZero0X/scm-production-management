<?php

declare(strict_types=1);

use App\Contracts\D2\InventoryAvailabilityServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\WorkOrderRepositoryInterface;
use App\Modules\D3\Services\WorkOrderService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

final class WorkOrderServiceTest extends CIUnitTestCase
{
    public function testReleaseBlocksL2WhenL1NotCompletedAndPassedQc(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = ['id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'level_name' => 'Penggorengan', 'status' => 'In Progress', 'qc_status' => 'PENDING', 'qty_target' => '100', 'overhead_rate_snapshot' => '0'];
        $repo->workOrders[2] = ['id' => 2, 'pro_id' => 1, 'wo_number' => 'WO-1-L2', 'wo_type' => 'L2', 'level_name' => 'Pembumbuan', 'status' => 'Draft', 'qc_status' => 'PENDING', 'qty_target' => '100', 'overhead_rate_snapshot' => '0'];

        $service = new WorkOrderService($repo, $this->fakeAudit());
        $this->expectException(DomainValidationException::class);
        $service->releaseWorkOrder(2, ['id' => 5]);
    }

    public function testReleaseMarksPendingMaterialWhenStockInsufficient(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = ['id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'level_name' => 'Penggorengan', 'status' => 'Draft', 'qc_status' => 'PENDING', 'qty_target' => '100', 'overhead_rate_snapshot' => '0'];
        $repo->snapshots = [
            10 => ['id' => 10, 'work_order_id' => 1, 'item_id' => 4, 'item_code' => 'RM-KTG-01', 'item_type_snapshot' => 'RM', 'qty_required' => '10.0000', 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'qty_consumed' => '0.0000', 'standard_cost_snapshot' => '18000.00', 'subtotal_cost' => '180000.00'],
        ];

        $avail = new class implements InventoryAvailabilityServiceInterface {
            public function checkRmStock(array $requiredItems): array
            {
                return ['is_sufficient' => false, 'items' => []];
            }
        };

        $service = new WorkOrderService($repo, $this->fakeAudit(), $avail);
        $res     = $service->releaseWorkOrder(1, ['id' => 5]);

        $this->assertFalse($res['released']);
        $this->assertSame('Pending Material', $res['status']);
        $this->assertSame('Pending Material', $repo->workOrders[1]['status']);
    }

    public function testExecuteComputesUtilityMetersAndMaterialLeftover(): void
    {
        $repo = new InMemoryWorkOrderRepository();
        $repo->workOrders[1] = [
            'id' => 1, 'pro_id' => 1, 'wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'level_name' => 'Penggorengan',
            'status' => 'Released', 'qc_status' => 'PENDING', 'qty_target' => '100.0000', 'qty_output' => '0.0000',
            'overhead_rate_snapshot' => '500.00', 'started_at' => null, 'operator_name' => null, 'execution_notes' => null,
            'pro_number' => 'PRO-1', 'pro_type' => 'TUNGGAL', 'pro_status' => 'In Progress', 'item_fg_id' => 1, 'pro_qty_target' => '100.0000',
            'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Original', 'unit_code' => 'PCS', 'released_by_name' => 'Budi',
        ];
        $repo->snapshots = [
            10 => ['id' => 10, 'work_order_id' => 1, 'item_id' => 4, 'item_code' => 'RM-KTG-01', 'item_name' => 'Kentang', 'unit_code' => 'KG', 'item_type_snapshot' => 'RM', 'qty_required' => '12.0000', 'qty_from_wh_prod' => '2.0000', 'qty_leftover' => '0.0000', 'qty_consumed' => '0.0000', 'standard_cost_snapshot' => '18000.00', 'subtotal_cost' => '216000.00'],
            11 => ['id' => 11, 'work_order_id' => 1, 'item_id' => 9, 'item_code' => 'JSA-LST-01', 'item_name' => 'Listrik', 'unit_code' => 'KWH', 'item_type_snapshot' => 'JASA', 'qty_required' => '10.0000', 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => null, 'meter_end' => null, 'qty_consumed' => '10.0000', 'standard_cost_snapshot' => '1500.00', 'subtotal_cost' => '15000.00'],
        ];

        $service = new WorkOrderService($repo, $this->fakeAudit());
        $service->executeWorkOrder(1, [
            'submit_action' => 'complete',
            'qty_output'    => '100',
            'operator_name' => 'Budi',
            'rm'            => [10 => ['qty_leftover' => '2.0000']],
            'jasa'          => [11 => ['meter_start' => '100.0000', 'meter_end' => '112.0000']],
        ], ['id' => 5]);

        $this->assertSame('Completed', $repo->workOrders[1]['status']);
        $this->assertSame('PENDING', $repo->workOrders[1]['qc_status']);
        $this->assertSame('10.0000', $repo->snapshots[10]['qty_consumed']); // 12 - 2
        $this->assertSame('12.0000', $repo->snapshots[11]['qty_consumed']); // 112 - 100
        $this->assertSame('180000.00', $repo->workOrders[1]['hpp_material_snapshot']); // 10 * 18000
        $this->assertSame('18000.00', $repo->workOrders[1]['hpp_overhead_snapshot']);  // 12 * 1500
    }

    private function fakeAudit(): AuditLogServiceInterface
    {
        return new class implements AuditLogServiceInterface {
            public function record(array $dto): array { return ['id' => 1]; }
            public function search(array $filter = []): array { return []; }
        };
    }
}

final class InMemoryWorkOrderRepository implements WorkOrderRepositoryInterface
{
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

    public function listWorkOrders(array $filters = []): array { return array_values($this->workOrders); }
    public function findWorkOrder(int $woId): ?array { return $this->workOrders[$woId] ?? null; }
    public function findProWorkOrders(int $proId): array { return array_values($this->workOrders); }
    public function findWoSnapshots(int $woId): array { return array_values($this->snapshots); }
    public function lockWorkOrder(int $woId): ?array { return $this->workOrders[$woId] ?? null; }
    public function updateWorkOrder(int $woId, array $data): void { $this->workOrders[$woId] = array_merge($this->workOrders[$woId], $data); }
    public function updateWoSnapshot(int $snapId, array $data): void { $this->snapshots[$snapId] = array_merge($this->snapshots[$snapId], $data); }
    public function updatePro(int $proId, array $data): void {}
    public function recalculateProHpp(int $proId): void {}
}

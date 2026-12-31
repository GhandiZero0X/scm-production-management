<?php

declare(strict_types=1);

use App\Contracts\D4\InspectionReportQueryServiceInterface;
use App\Contracts\D4\QcQueueServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Repositories\ProResultRepositoryInterface;
use App\Modules\D3\Services\ProResultService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;

final class ProResultServiceTest extends CIUnitTestCase
{
    public function testRecordResultBlocksWhenAnyWorkOrderNotCompletedAndLulusQc(): void
    {
        $repo = new InMemoryProResultRepository();
        $repo->pro = ['id' => 1, 'pro_number' => 'PRO-1', 'item_fg_id' => 1, 'total_hpp_material' => '1000.00', 'total_hpp_overhead' => '200.00', 'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '0.00'];
        $repo->workOrders = [
            ['wo_number' => 'WO-1-L1', 'status' => 'Completed', 'qc_status' => 'LULUS'],
            ['wo_number' => 'WO-1-L2', 'status' => 'Rework', 'qc_status' => 'TIDAK_LULUS'],
        ];

        $svc = new ProResultService($repo, $this->fakeAudit(), $this->fakeIdemp());
        $this->expectException(DomainValidationException::class);
        $svc->recordResult(['pro_id' => 1, 'qty_produced' => '100'], ['id' => 5]);
    }

    public function testRecordResultLocksSnapshotHppAndMarksProCompleted(): void
    {
        $repo = new InMemoryProResultRepository();
        $repo->pro = [
            'id' => 1, 'pro_number' => 'PRO-1', 'item_fg_id' => 1, 'batch_number' => 'BTH-PRO-202612-000001',
            'shelf_life_months' => 6,
            'total_hpp_material' => '1000000.00', 'total_hpp_overhead' => '200000.00',
            'total_hpp_spbb_lanjutan' => '50000.00', 'total_hpp_leftover_deduction' => '50000.00',
        ];
        $repo->workOrders = [
            ['wo_number' => 'WO-1-L1', 'wo_type' => 'L1', 'status' => 'Completed', 'qc_status' => 'LULUS', 'qty_output' => '1000.0000'],
            ['wo_number' => 'WO-1-L2', 'wo_type' => 'L2', 'status' => 'Completed', 'qc_status' => 'LULUS', 'qty_output' => '1000.0000'],
            ['wo_number' => 'WO-1-L3', 'wo_type' => 'L3', 'status' => 'Completed', 'qc_status' => 'LULUS', 'qty_output' => '1000.0000', 'completed_at' => '2026-12-03 18:00:00+07', 'execution_notes' => 'Hasil sesuai target'],
        ];

        $queue = $this->fakeQcQueue();
        $svc = new ProResultService($repo, $this->fakeAudit(), $this->fakeIdemp(), $queue);
        $res = $svc->recordResult(['pro_id' => 1, 'qty_produced' => '1000'], ['id' => 5, 'username' => 'prod_jfn', 'role_code' => 'production']);

        $this->assertSame('Pending QC', $res['result']['status']);
        $this->assertSame('1200000.00', $res['result']['total_hpp_snapshot']);
        $this->assertSame('1200.00', $res['result']['hpp_per_unit_snapshot']);
        $this->assertSame(6, $res['result']['shelf_life_months_snapshot']);
        $this->assertSame('2027-06-03', $res['result']['expired_date']);
        $this->assertSame('1000.0000', $res['result']['qty_good']);
        $this->assertSame('0.0000', $res['result']['qty_reject']);
        $this->assertSame('0.0000', $res['result']['qty_rework']);
        $this->assertSame('Completed', $repo->pro['status']);
        $this->assertSame(5, $queue->lastPayload['created_by']);
        $this->assertSame('2027-06-03', $queue->lastPayload['expired_date']);
        $this->assertSame('BTH-PRO-202612-000001', $queue->lastPayload['batch_number']);
    }

    public function testRecordResultRejectsManualExpiredDateTamperingAndUsesLatestReworkL3Date(): void
    {
        $repo = new InMemoryProResultRepository();
        $repo->pro = [
            'id' => 2, 'pro_number' => 'PRO-2', 'item_fg_id' => 1, 'batch_number' => 'BTH-PRO-202612-000002',
            'qty_target' => '500.0000',
            'shelf_life_months' => 6,
            'total_hpp_material' => '500000.00', 'total_hpp_overhead' => '100000.00',
            'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '0.00',
        ];
        // Reworked WO L3 completed on 2026-08-31 (tests end-of-month clamping too -> 2027-02-28)
        $repo->workOrders = [
            ['wo_number' => 'WO-2-L1', 'wo_type' => 'L1', 'status' => 'Completed', 'qc_status' => 'LULUS', 'qty_output' => '500.0000'],
            ['wo_number' => 'WO-2-L2', 'wo_type' => 'L2', 'status' => 'Completed', 'qc_status' => 'LULUS', 'qty_output' => '500.0000'],
            ['wo_number' => 'WO-2-L3', 'wo_type' => 'L3', 'status' => 'Completed', 'qc_status' => 'LULUS', 'qty_output' => '500.0000', 'completed_at' => '2026-08-31 19:30:00+07', 'execution_notes' => 'Rework selesai lulus QC'],
        ];

        $svc = new ProResultService($repo, $this->fakeAudit(), $this->fakeIdemp(), $this->fakeQcQueue());

        // Client tampering with expired_date must be rejected with 422
        try {
            $svc->recordResult(['pro_id' => 2, 'qty_produced' => '500', 'expired_date' => '2027-12-31'], ['id' => 5, 'role_code' => 'production']);
            $this->fail('Manipulasi expired_date manual pada PRO Result harus ditolak.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Server calculates and locks 2027-02-28 from reworked L3 completed_at
        $res = $svc->recordResult(['pro_id' => 2, 'qty_produced' => '500'], ['id' => 5, 'role_code' => 'production']);
        $this->assertSame('2027-02-28', $res['result']['expired_date']);
        $this->assertSame(6, $res['result']['shelf_life_months_snapshot']);
    }

    public function testMarkInspectedValidatesIrAndReplayIsIdempotent(): void
    {
        $repo = new InMemoryProResultRepository();
        $repo->results[1] = ['id' => 1, 'pro_id' => 1, 'pro_number' => 'PRO-1', 'status' => 'Pending QC', 'ir_id' => null];
        $audit = new class implements AuditLogServiceInterface {
            public array $records = [];
            public function record(array $dto): array { $this->records[] = $dto; return ['id' => count($this->records)]; }
            public function search(array $filter = []): array { return []; }
        };
        $irQuery = new class implements InspectionReportQueryServiceInterface {
            public function listOrGetEvidence(array $filter = []): array { return []; }
            public function getEvidence(int $irId): array
            {
                return ['id' => $irId, 'ir_number' => 'IR-1', 'pro_result_id' => 1, 'inspector_id' => 7, 'inspector_username' => 'qc_jfn'];
            }
        };
        $svc = new ProResultService($repo, $audit, $this->fakeIdemp(), $this->fakeQcQueue(), $irQuery);
        $res = $svc->markInspected(1, 9, 'key-1');
        $this->assertSame('Inspected', $repo->results[1]['status']);
        $this->assertCount(1, $audit->records);
        $replay = $svc->markInspected(1, 9, 'key-1');
        $this->assertTrue($replay['already_done'] ?? false);
        $this->assertCount(1, $audit->records);
    }

    public function testRecordResultRejectsQcActor(): void
    {
        $svc = new ProResultService(new InMemoryProResultRepository(), $this->fakeAudit(), $this->fakeIdemp(), $this->fakeQcQueue());
        try {
            $svc->recordResult(['pro_id' => 1, 'qty_produced' => '10'], ['id' => 7, 'role_code' => 'qc_inspector']);
            $this->fail('QC harus ditolak mencatat PRO Result.');
        } catch (DomainValidationException $e) {
            $this->assertSame(403, $e->getHttpStatus());
        }
    }

    public function testRecordResultRejectsDecimalQtyProduced(): void
    {
        $svc = new ProResultService(new InMemoryProResultRepository(), $this->fakeAudit(), $this->fakeIdemp(), $this->fakeQcQueue());
        try {
            $svc->recordResult(['pro_id' => 1, 'qty_produced' => '10.5'], ['id' => 5, 'role_code' => 'production']);
            $this->fail('Qty hasil produksi desimal harus ditolak.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertMatchesRegularExpression('/bilangan bulat|whole number/i', $e->getMessage());
        }
    }

    private function fakeQcQueue(): QcQueueServiceInterface
    {
        return new class implements QcQueueServiceInterface {
            public array $lastPayload = [];
            public function registerProResult(array $payload, ?string $idempotencyKey = null): array
            {
                $this->lastPayload = $payload;
                return ['registered' => true];
            }
        };
    }

    private function fakeAudit(): AuditLogServiceInterface
    {
        return new class implements AuditLogServiceInterface {
            public function record(array $dto): array { return ['id' => 1]; }
            public function search(array $filter = []): array { return []; }
        };
    }

    private function fakeIdemp(): IdempotencyGuard
    {
        return new class extends IdempotencyGuard {
            public function __construct() {}
            public function requireKey(?string $key): string { return (string) $key; }
            public function assertUniqueInAuditLog(string $domainCode, string $action, ?string $key, string $errorCode = 'VAL-086', ?string $message = null): void {}
            public function claimInAuditLog(string $domainCode, string $action, ?string $key, string $errorCode = 'VAL-086', ?string $message = null): void {}
        };
    }
}

final class InMemoryProResultRepository implements ProResultRepositoryInterface
{
    public array $pro = [];
    public array $workOrders = [];
    public array $results = [];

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
            public function fieldExists(string $fieldName, string $tableName): bool { return false; }
            public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
            {
                return new class {
                    public function getResultArray(): array { return []; }
                };
            }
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

    public function listResults(array $filters = []): array { return array_values($this->results); }
    public function listReadyPros(): array { return []; }
    public function findResult(int $id): ?array { return $this->results[$id] ?? null; }
    public function lockPro(int $proId): ?array { return $this->pro ?: null; }
    public function lockResult(int $id): ?array { return $this->results[$id] ?? null; }
    public function findProWorkOrders(int $proId): array { return $this->workOrders; }
    public function hasResultForPro(int $proId): bool { return $this->results !== []; }
    public function insertResult(array $data): int { $id = count($this->results) + 1; $data['id'] = $id; $this->results[$id] = $data; return $id; }
    public function updatePro(int $proId, array $data): void { $this->pro = array_merge($this->pro, $data); }
    public function updateResult(int $id, array $data): void { $this->results[$id] = array_merge($this->results[$id], $data); }
}

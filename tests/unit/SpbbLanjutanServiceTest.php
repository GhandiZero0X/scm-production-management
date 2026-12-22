<?php

declare(strict_types=1);

use App\Contracts\D2\SpbbQueryServiceInterface;
use App\Contracts\D2\SpbbRequestServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D3\Exceptions\DomainValidationException;
use App\Modules\D3\Services\SpbbLanjutanService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Test\CIUnitTestCase;

final class SpbbLanjutanServiceTest extends CIUnitTestCase
{
    public function testSubmitRequestRequiresReasonAndParentSpbb(): void
    {
        $db  = new FakeSpbbLanjutanDb([]);
        $svc = new SpbbLanjutanService($db, $this->fakeSpbbReq(), $this->fakeSpbbQuery(), $this->fakeBal(), $this->fakeAudit());

        $this->expectException(DomainValidationException::class);
        $svc->submitRequest([
            'wo_id'          => 1,
            'parent_spbb_id' => 0,
            'request_notes'  => '',
            'items'          => [],
        ], ['id' => 5]);
    }

    public function testSubmitRequestCallsD2SpbbRequestAndLogsAudit(): void
    {
        $db = new FakeSpbbLanjutanDb([
            'FROM work_orders' => [['id' => 1, 'pro_id' => 10, 'wo_number' => 'WO-1-L1', 'status' => 'Rework']],
            'FROM wo_bom_snapshots' => [['item_id' => 4, 'qty_leftover' => '0.0000', 'standard_cost_snapshot' => '18000.00']],
        ]);
        $reqSpy = new class implements SpbbRequestServiceInterface {
            public array $lastPayload = [];
            public function createRequest(array $payload, ?string $idempotencyKey = null): array
            {
                $this->lastPayload = $payload;
                return ['spbb_number' => 'SPBB-202612-0099'];
            }
        };
        $auditSpy = new class implements AuditLogServiceInterface {
            public array $records = [];
            public function record(array $dto): array { $this->records[] = $dto; return ['id' => 1]; }
            public function search(array $filter = []): array { return []; }
        };

        $svc = new SpbbLanjutanService($db, $reqSpy, $this->fakeSpbbQuery(), $this->fakeBal(), $auditSpy);
        $res = $svc->submitRequest([
            'wo_id'          => 1,
            'parent_spbb_id' => 15,
            'request_notes'  => 'Cadangan habis saat Rework ke-2',
            'items'          => [['item_id' => 4, 'qty_required' => '5.0000']],
        ], ['id' => 5, 'username' => 'prod_jfn', 'role_code' => 'production']);

        $this->assertSame('SPBB-202612-0099', $res['spbb_number']);
        $this->assertSame('LANJUTAN', $reqSpy->lastPayload['spbb_type']);
        $this->assertSame(15, $reqSpy->lastPayload['parent_spbb_id']);
        $this->assertCount(1, $auditSpy->records);
        $this->assertSame('REQUEST_SPBB_LANJUTAN', $auditSpy->records[0]['action']);
    }

    public function testSubmitRequestRejectsReleasedWorkOrder(): void
    {
        $db = new FakeSpbbLanjutanDb([
            'FROM work_orders' => [['id' => 1, 'pro_id' => 10, 'wo_number' => 'WO-1-L1', 'status' => 'Released']],
            'FROM wo_bom_snapshots' => [['item_id' => 4, 'qty_leftover' => '0.0000', 'standard_cost_snapshot' => '18000.00']],
        ]);
        $svc = new SpbbLanjutanService($db, $this->fakeSpbbReq(), $this->fakeSpbbQuery(), $this->fakeBal(), $this->fakeAudit());
        $this->expectException(DomainValidationException::class);
        $svc->submitRequest([
            'wo_id' => 1, 'parent_spbb_id' => 15, 'request_notes' => 'Cadangan habis',
            'items' => [['item_id' => 4, 'qty_required' => '5.0000']],
        ], ['id' => 5, 'role_code' => 'production']);
    }

    public function testSubmitRequestRejectsWhileReserveLeftoverRemains(): void
    {
        $db = new FakeSpbbLanjutanDb([
            'FROM work_orders' => [['id' => 1, 'pro_id' => 10, 'wo_number' => 'WO-1-L1', 'status' => 'Rework']],
            'FROM wo_bom_snapshots' => [['item_id' => 4, 'qty_leftover' => '2.0000', 'qty_recipe' => '10.0000', 'qty_reserve' => '2.0000', 'qty_reserve_used' => '0.0000', 'standard_cost_snapshot' => '18000.00']],
        ]);
        $svc = new SpbbLanjutanService($db, $this->fakeSpbbReq(), $this->fakeSpbbQuery(), $this->fakeBal(), $this->fakeAudit());
        $this->expectException(DomainValidationException::class);
        $svc->submitRequest([
            'wo_id' => 1, 'parent_spbb_id' => 15, 'request_notes' => 'Minta lagi',
            'items' => [['item_id' => 4, 'qty_required' => '5.0000']],
        ], ['id' => 5, 'role_code' => 'production']);
    }

    public function testSubmitRequestRejectsPpicActor(): void
    {
        $svc = new SpbbLanjutanService(new FakeSpbbLanjutanDb([]), $this->fakeSpbbReq(), $this->fakeSpbbQuery(), $this->fakeBal(), $this->fakeAudit());
        try {
            $svc->submitRequest(['wo_id' => 1, 'request_notes' => 'x', 'items' => [['item_id' => 4, 'qty_required' => '1']]], ['id' => 4, 'role_code' => 'ppic_manager']);
            $this->fail('PPIC harus ditolak mengajukan SPBB Lanjutan.');
        } catch (DomainValidationException $e) {
            $this->assertSame(403, $e->getHttpStatus());
        }
    }

    private function fakeSpbbReq(): SpbbRequestServiceInterface
    {
        return new class implements SpbbRequestServiceInterface {
            public function createRequest(array $payload, ?string $idempotencyKey = null): array { return []; }
        };
    }

    private function fakeSpbbQuery(): SpbbQueryServiceInterface
    {
        return new class implements SpbbQueryServiceInterface {
            public function listByWorkOrder(array $filter = []): array
            {
                if (($filter['spbb_type'] ?? '') === 'AWAL') {
                    return [['spbb_id' => 15, 'spbb_number' => 'SPBB-AWAL-1', 'spbb_type' => 'AWAL', 'status' => 'Posted', 'wo_id' => 1, 'items' => []]];
                }
                return [];
            }
        };
    }

    private function fakeBal(): StockBalanceQueryServiceInterface
    {
        return new class implements StockBalanceQueryServiceInterface {
            public function getAvailableBalances(array $filter = []): array { return ['details' => [], 'pagination' => ['total' => 0]]; }
        };
    }

    private function fakeAudit(): AuditLogServiceInterface
    {
        return new class implements AuditLogServiceInterface {
            public function record(array $dto): array { return ['id' => 1]; }
            public function search(array $filter = []): array { return []; }
        };
    }
}

final class FakeSpbbLanjutanDb extends BaseConnection
{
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

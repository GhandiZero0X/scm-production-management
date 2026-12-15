<?php

declare(strict_types=1);

use App\Filters\WarehouseRbacFilter;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use App\Modules\D2\Services\DispatchTraceService;
use App\Modules\D2\Services\InventoryAvailabilityService;
use App\Modules\D2\Services\StockBalanceQueryService;
use App\Modules\D2\Services\StockLedgerQueryService;
use App\Modules\D2\Services\StockMutationService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\URI;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

/**
 * Unit tests for Domain D2 read services (API-08..18) and WarehouseRbacFilter.
 */
final class D2ReadServicesTest extends CIUnitTestCase
{
    public function testInventoryAvailabilityRejectsJasaItemWithVal077(): void
    {
        $db      = new FakeD2ReadDbConnection([
            'FROM items i' => [
                ['id' => 9, 'code' => 'JSA-LST-01', 'name' => 'Listrik Produksi', 'item_type' => 'JASA', 'is_active' => true, 'unit_code' => 'KWH'],
            ],
        ]);
        $service = new InventoryAvailabilityService($db, $this->makeStockMutationService(), '2026-12-15');

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionCode(422);

        try {
            $service->checkRmStock([['item_id' => 9, 'qty_required' => '10.0000']]);
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-077', $e->getErrorCode());
            throw $e;
        }
    }

    public function testInventoryAvailabilityPrioritizesWhProdFefoBlocksExpiredAndFlagsNearExpiry(): void
    {
        $db = new FakeD2ReadDbConnection([
            'FROM items i' => [
                ['id' => 4, 'code' => 'RM-KTG-01', 'name' => 'Kentang Dieng Segar', 'item_type' => 'RM', 'is_active' => true, 'unit_code' => 'KG'],
            ],
            'FROM stock_balances sb' => [
                ['warehouse_code' => 'WH-PROD', 'batch_id' => 1, 'batch_number' => 'BTH-EXP', 'expired_date' => '2026-12-10', 'qty_on_hand' => '50.0000'],
                ['warehouse_code' => 'WH-PROD', 'batch_id' => 2, 'batch_number' => 'BTH-NEAR', 'expired_date' => '2026-12-20', 'qty_on_hand' => '2.0000'],
                ['warehouse_code' => 'WH-RM', 'batch_id' => 3, 'batch_number' => 'BTH-AKTIF', 'expired_date' => '2027-01-15', 'qty_on_hand' => '10.0000'],
            ],
        ]);
        $service = new InventoryAvailabilityService($db, $this->makeStockMutationService(), '2026-12-15');

        $result = $service->checkRmStock([['item_id' => 4, 'qty_required' => '5.0000']]);

        $this->assertTrue($result['is_sufficient']);
        $this->assertTrue($result['has_near_expiry_warning']);
        $item = $result['items'][0];
        $this->assertSame('2.0000', $item['wh_prod_active_qty']);
        $this->assertSame('10.0000', $item['wh_rm_active_qty']);
        $this->assertSame('50.0000', $item['expired_qty_blocked']);
        $this->assertSame('2.0000', $item['recommended_from_wh_prod']);
        $this->assertSame('3.0000', $item['net_spbb_qty']);
        $this->assertSame('0.0000', $item['shortage_qty']);
        $this->assertCount(1, $item['wh_prod_batches']);
        $this->assertSame('NEAR_EXPIRY', $item['wh_prod_batches'][0]['age_status']);
        $this->assertCount(1, $item['near_expiry_warnings']);
    }

    public function testInventoryAvailabilityReportsShortageWhenCombinedActiveStockInsufficient(): void
    {
        $db = new FakeD2ReadDbConnection([
            'FROM items i' => [
                ['id' => 4, 'code' => 'RM-KTG-01', 'name' => 'Kentang Dieng Segar', 'item_type' => 'RM', 'is_active' => true, 'unit_code' => 'KG'],
            ],
            'FROM stock_balances sb' => [
                ['warehouse_code' => 'WH-PROD', 'batch_id' => 2, 'batch_number' => 'BTH-NEAR', 'expired_date' => '2026-12-20', 'qty_on_hand' => '2.0000'],
                ['warehouse_code' => 'WH-RM', 'batch_id' => 3, 'batch_number' => 'BTH-AKTIF', 'expired_date' => '2027-01-15', 'qty_on_hand' => '1.5000'],
            ],
        ]);
        $service = new InventoryAvailabilityService($db, $this->makeStockMutationService(), '2026-12-15');

        $result = $service->checkRmStock([['item_id' => 4, 'qty_required' => '5.0000']]);

        $this->assertFalse($result['is_sufficient']);
        $this->assertSame('2.0000', $result['items'][0]['recommended_from_wh_prod']);
        $this->assertSame('3.0000', $result['items'][0]['net_spbb_qty']);
        $this->assertSame('1.5000', $result['items'][0]['shortage_qty']);
    }

    public function testStockLedgerRejectsReversedDateRangeWithVal091(): void
    {
        $db      = new FakeD2ReadDbConnection([]);
        $service = new StockLedgerQueryService($db, $this->makeStockMutationService(), '2026-12-15');

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionCode(422);

        try {
            $service->getStockCard([
                'start_date' => '2026-12-20',
                'end_date'   => '2026-12-01',
            ]);
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-091', $e->getErrorCode());
            throw $e;
        }
    }

    public function testStockBalanceRejectsInvalidWarehouseCode(): void
    {
        $db      = new FakeD2ReadDbConnection([]);
        $service = new StockBalanceQueryService($db, $this->makeStockMutationService(), '2026-12-15');

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionCode(400);

        $service->getAvailableBalances(['warehouse_code' => 'WH-UNKNOWN']);
    }

    public function testStockBalanceRejectsInvalidRejectDisposition(): void
    {
        $db      = new FakeD2ReadDbConnection([]);
        $service = new StockBalanceQueryService($db, $this->makeStockMutationService(), '2026-12-15');

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionCode(400);

        $service->getAvailableBalances(['reject_disposition' => 'INVALID']);
    }

    public function testDispatchTraceRejectsNonPositiveDeliveryOrderId(): void
    {
        $db      = new FakeD2ReadDbConnection([]);
        $service = new DispatchTraceService($db);

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionCode(400);

        $service->getByDeliveryOrder(0);
    }

    public function testWarehouseRbacEnforcesVal023AndVal092(): void
    {
        $filter  = new WarehouseRbacFilter();
        $session = Services::session();

        // 1. warehouse role attempting write on master/warehouses -> 403 VAL-023
        $session->set(['user_id' => 6, 'role_code' => 'warehouse']);
        $reqWrite = $this->makeRequest('master/warehouses', true);
        $resWrite = $filter->before($reqWrite, ['err=VAL-023', 'admin_master']);
        $this->assertNotNull($resWrite);
        $this->assertSame(403, $resWrite->getStatusCode());
        $bodyWrite = json_decode((string) $resWrite->getBody(), true);
        $this->assertSame('VAL-023', $bodyWrite['error_code']);

        // 2. sales role attempting stock-ledger -> 403 VAL-092
        $session->set(['user_id' => 2, 'role_code' => 'sales']);
        $reqLedger = $this->makeRequest('api/v1/inventory/stock-ledger', true);
        $resLedger = $filter->before($reqLedger, ['err=VAL-092', 'warehouse', 'ppic_manager', 'production']);
        $this->assertNotNull($resLedger);
        $this->assertSame(403, $resLedger->getStatusCode());
        $bodyLedger = json_decode((string) $resLedger->getBody(), true);
        $this->assertSame('VAL-092', $bodyLedger['error_code']);

        // 3. ppic_manager allowed on warehouses and stock-ledger
        $session->set(['user_id' => 4, 'role_code' => 'ppic_manager']);
        $this->assertNull($filter->before($this->makeRequest('api/v1/inventory/warehouses', true), ['err=VAL-023', 'admin_master', 'warehouse', 'ppic_manager']));
        $this->assertNull($filter->before($reqLedger, ['err=VAL-092', 'warehouse', 'ppic_manager', 'production']));
    }

    private function makeRequest(string $path, bool $ajax): IncomingRequest
    {
        $uri = new URI('http://example.com/' . ltrim($path, '/'));
        $req = new IncomingRequest(new \Config\App(), $uri, null, new \CodeIgniter\HTTP\UserAgent());
        if ($ajax) {
            $req->setHeader('X-Requested-With', 'XMLHttpRequest');
        }

        return $req;
    }

    private function makeStockMutationService(): StockMutationService
    {
        $repo = new class implements StockMutationRepositoryInterface {
            public function transBegin(): void {}
            public function transCommit(): void {}
            public function transRollback(): void {}
            public function findItem(int $itemId): ?array { return null; }
            public function findWarehouse(int $warehouseId): ?array { return null; }
            public function findLocation(int $locationId): ?array { return null; }
            public function findBatch(int $batchId): ?array { return null; }
            public function ensureAndLockBalance(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId, string $nowWib): array { return []; }
            public function lockBalanceForOut(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): ?array { return null; }
            public function updateBalance(int $balanceId, string $newQty, string $nowWib): void {}
            public function insertLedger(array $data): int { return 1; }
        };

        return new StockMutationService($repo);
    }
}

/**
 * Lightweight BaseConnection fake for unit testing D2 read services without PostgreSQL.
 */
final class FakeD2ReadDbConnection extends BaseConnection
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $fixtures;

    /** @param array<string, list<array<string, mixed>>> $fixtures */
    public function __construct(array $fixtures)
    {
        $this->fixtures = $fixtures;
    }

    public function initialize(): void {}
    public function connect(bool $persistent = false) { return true; }
    public function reconnect(): void {}
    protected function _close(): void {}
    public function setDatabase(string $databaseName): bool { return true; }
    public function getVersion(): string { return '18.0'; }
    protected function execute(string $sql) { return true; }
    public function affectedRows(): int { return 0; }
    public function error(): array { return ['code' => 0, 'message' => '']; }
    public function insertID(): int { return 0; }
    protected function _transBegin(): bool { return true; }
    protected function _transCommit(): bool { return true; }
    protected function _transRollback(): bool { return true; }
    protected function _listTables(bool $constrainByPrefix = false, ?string $tableName = null): string { return ''; }
    protected function _listColumns($table = ''): string { return ''; }
    protected function _fieldData(string $table): array { return []; }
    protected function _indexData(string $table): array { return []; }
    protected function _foreignKeyData(string $table): array { return []; }
    public function escape($str) { return "'" . addslashes((string) $str) . "'"; }

    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
    {
        $matched = [];
        foreach ($this->fixtures as $needle => $rows) {
            if (str_contains($sql, $needle)) {
                $matched = $rows;
                break;
            }
        }

        return new FakeD2ReadResult($matched);
    }
}

final class FakeD2ReadResult extends BaseResult
{
    /** @var list<array<string, mixed>> */
    private array $rows;

    /** @param list<array<string, mixed>> $rows */
    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }

    public function getResultArray(): array { return $this->rows; }
    public function getRowArray(?int $n = null): ?array { return $this->rows[$n ?? 0] ?? null; }
    public function getFieldCount(): int { return 0; }
    public function getFieldNames(): array { return []; }
    public function getFieldData(): array { return []; }
    public function freeResult(): void {}
    public function dataSeek(int $n = 0): bool { return true; }
    protected function fetchAssoc() { return false; }
    protected function fetchObject(string $className = 'stdClass') { return false; }
}

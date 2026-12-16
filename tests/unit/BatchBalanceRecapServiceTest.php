<?php

declare(strict_types=1);

use App\Filters\WarehouseRbacFilter;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use App\Modules\D2\Services\BatchBalanceRecapService;
use App\Modules\D2\Services\StockMutationService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\URI;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

/**
 * Unit tests for BatchBalanceRecapService and Rekap Saldo Batch RBAC (VAL-092).
 */
final class BatchBalanceRecapServiceTest extends CIUnitTestCase
{
    public function testGetBatchRecapExcludesJasaClassifiesAgeAndMapsDispositions(): void
    {
        $db = new FakeBatchRecapDbConnection([
            'GROUP BY w.code' => [
                ['warehouse_code' => 'WH-RM', 'row_count' => 2],
                ['warehouse_code' => 'WH-PROD', 'row_count' => 1],
                ['warehouse_code' => 'WH-FG', 'row_count' => 1],
                ['warehouse_code' => 'WH-DEFECT', 'row_count' => 2],
            ],
            'SELECT COUNT(*) AS total' => [
                ['total' => 6],
            ],
            'SELECT sb.id AS balance_id' => [
                [
                    'balance_id'         => 1,
                    'item_id'            => 6,
                    'item_code'          => 'RM-MYK-01',
                    'item_name'          => 'Minyak Sawit',
                    'item_type'          => 'RM',
                    'unit_code'          => 'LITER',
                    'unit_name'          => 'Liter',
                    'warehouse_id'       => 1,
                    'warehouse_code'     => 'WH-RM',
                    'warehouse_name'     => 'Gudang Bahan Baku',
                    'location_id'        => 1,
                    'location_code'      => 'LOC-RM-A1',
                    'location_name'      => 'Rak Bahan Baku A1',
                    'batch_id'           => 18,
                    'batch_number'       => 'BTH-RM-202612-002',
                    'source_type'        => 'RECEIVING_RM',
                    'expired_date'       => '2026-12-10',
                    'reject_disposition' => 'NONE',
                    'sales_order_id'     => null,
                    'so_number'          => null,
                    'total_in'           => '25.0000',
                    'total_out'          => '0.0000',
                    'qty_on_hand'        => '25.0000',
                    'updated_at'         => '2026-12-01 08:30:00+07',
                ],
                [
                    'balance_id'         => 2,
                    'item_id'            => 4,
                    'item_code'          => 'RM-KTG-01',
                    'item_name'          => 'Kentang Dieng Segar',
                    'item_type'          => 'RM',
                    'unit_code'          => 'KG',
                    'unit_name'          => 'Kilogram',
                    'warehouse_id'       => 1,
                    'warehouse_code'     => 'WH-RM',
                    'warehouse_name'     => 'Gudang Bahan Baku',
                    'location_id'        => 1,
                    'location_code'      => 'LOC-RM-A1',
                    'location_name'      => 'Rak Bahan Baku A1',
                    'batch_id'           => 17,
                    'batch_number'       => 'BTH-RM-202612-001',
                    'source_type'        => 'RECEIVING_RM',
                    'expired_date'       => '2026-12-22',
                    'reject_disposition' => 'NONE',
                    'sales_order_id'     => null,
                    'so_number'          => null,
                    'total_in'           => '500.0000',
                    'total_out'          => '255.0000',
                    'qty_on_hand'        => '245.0000',
                    'updated_at'         => '2026-12-10 09:00:00+07',
                ],
                [
                    'balance_id'         => 3,
                    'item_id'            => 4,
                    'item_code'          => 'RM-KTG-01',
                    'item_name'          => 'Kentang Dieng Segar',
                    'item_type'          => 'RM',
                    'unit_code'          => 'KG',
                    'unit_name'          => 'Kilogram',
                    'warehouse_id'       => 2,
                    'warehouse_code'     => 'WH-PROD',
                    'warehouse_name'     => 'Gudang Produksi',
                    'location_id'        => 3,
                    'location_code'      => 'LOC-PROD-L1',
                    'location_name'      => 'Area L1',
                    'batch_id'           => 1,
                    'batch_number'       => 'BTH-RM-202610-001',
                    'source_type'        => 'RECEIVING_RM',
                    'expired_date'       => '2027-04-01',
                    'reject_disposition' => 'NONE',
                    'sales_order_id'     => null,
                    'so_number'          => null,
                    'total_in'           => '200.0000',
                    'total_out'          => '195.0000',
                    'qty_on_hand'        => '5.0000',
                    'updated_at'         => '2026-12-11 09:00:00+07',
                ],
                [
                    'balance_id'         => 4,
                    'item_id'            => 1,
                    'item_code'          => 'FG-KTG-ORI',
                    'item_name'          => 'Keripik Kentang Original 100g',
                    'item_type'          => 'FG',
                    'unit_code'          => 'PCS',
                    'unit_name'          => 'Pieces',
                    'warehouse_id'       => 3,
                    'warehouse_code'     => 'WH-FG',
                    'warehouse_name'     => 'Gudang Barang Jadi',
                    'location_id'        => 6,
                    'location_code'      => 'LOC-FG-A1',
                    'location_name'      => 'Rak Barang Jadi A1',
                    'batch_id'           => 22,
                    'batch_number'       => 'BTH-FG-202612-001',
                    'source_type'        => 'IR_RECEIPT',
                    'expired_date'       => '2027-06-04',
                    'reject_disposition' => 'NONE',
                    'sales_order_id'     => 8,
                    'so_number'          => 'SO-202612-0001',
                    'total_in'           => '400.0000',
                    'total_out'          => '400.0000',
                    'qty_on_hand'        => '0.0000',
                    'updated_at'         => '2026-12-04 16:30:00+07',
                ],
                [
                    'balance_id'         => 5,
                    'item_id'            => 1,
                    'item_code'          => 'FG-KTG-ORI',
                    'item_name'          => 'Keripik Kentang Original 100g',
                    'item_type'          => 'FG',
                    'unit_code'          => 'PCS',
                    'unit_name'          => 'Pieces',
                    'warehouse_id'       => 4,
                    'warehouse_code'     => 'WH-DEFECT',
                    'warehouse_name'     => 'Gudang Reject',
                    'location_id'        => 8,
                    'location_code'      => 'LOC-DEF-A1',
                    'location_name'      => 'Rak Karantina Reject A1',
                    'batch_id'           => 23,
                    'batch_number'       => 'BTH-RET-202612-001',
                    'source_type'        => 'RETURN_RECEIPT',
                    'expired_date'       => '2027-06-04',
                    'reject_disposition' => 'SIAP_JUAL_REJECT',
                    'sales_order_id'     => null,
                    'so_number'          => null,
                    'total_in'           => '20.0000',
                    'total_out'          => '0.0000',
                    'qty_on_hand'        => '20.0000',
                    'updated_at'         => '2026-12-06 15:00:00+07',
                ],
                [
                    'balance_id'         => 6,
                    'item_id'            => 2,
                    'item_code'          => 'FG-KTG-BBQ',
                    'item_name'          => 'Keripik Kentang BBQ 100g',
                    'item_type'          => 'FG',
                    'unit_code'          => 'PCS',
                    'unit_name'          => 'Pieces',
                    'warehouse_id'       => 4,
                    'warehouse_code'     => 'WH-DEFECT',
                    'warehouse_name'     => 'Gudang Reject',
                    'location_id'        => 8,
                    'location_code'      => 'LOC-DEF-A1',
                    'location_name'      => 'Rak Karantina Reject A1',
                    'batch_id'           => 24,
                    'batch_number'       => 'BTH-DEF-202612-002',
                    'source_type'        => 'IR_RECEIPT',
                    'expired_date'       => '2027-06-10',
                    'reject_disposition' => 'NONE',
                    'sales_order_id'     => null,
                    'so_number'          => null,
                    'total_in'           => '15.0000',
                    'total_out'          => '0.0000',
                    'qty_on_hand'        => '15.0000',
                    'updated_at'         => '2026-12-10 15:00:00+07',
                ],
            ],
        ]);

        $service = new BatchBalanceRecapService($db, $this->makeStockMutationService(), '2026-12-15');
        $result  = $service->getBatchRecap();

        // 1. SQL queries exclude JASA
        foreach ($db->recordedSql as $sql) {
            $this->assertStringContainsString("i.item_type <> 'JASA'", $sql);
        }

        // 2. Warehouse pill counters sum accurately
        $this->assertSame([
            'ALL'       => 6,
            'WH-RM'     => 2,
            'WH-PROD'   => 1,
            'WH-FG'     => 1,
            'WH-DEFECT' => 2,
        ], $result['warehouse_counts']);

        $items = $result['items'];
        $this->assertCount(6, $items);

        // 3. Age status strictly for RECEIVING_RM in WH-RM & WH-PROD; '-' for WH-FG & WH-DEFECT
        $this->assertSame('EXPIRED', $items[0]['age_status']);
        $this->assertSame('Expired', $items[0]['age_status_label']);
        $this->assertSame('NEAR_EXPIRY', $items[1]['age_status']);
        $this->assertSame('Near-Expiry', $items[1]['age_status_label']);
        $this->assertSame('AKTIF', $items[2]['age_status']);
        $this->assertSame('Aktif', $items[2]['age_status_label']);
        $this->assertNull($items[3]['age_status']);
        $this->assertSame('-', $items[3]['age_status_label']);
        $this->assertNull($items[4]['age_status']);
        $this->assertSame('-', $items[4]['age_status_label']);

        // 4. Sales Order / Disposisi rules per warehouse
        $this->assertSame('NONE', $items[0]['so_disposition_type']);
        $this->assertSame('-', $items[0]['so_disposition_label']);
        $this->assertSame('SO_LOCK', $items[3]['so_disposition_type']);
        $this->assertSame('SO-202612-0001', $items[3]['so_disposition_label']);
        $this->assertSame('REJECT_READY', $items[4]['so_disposition_type']);
        $this->assertSame('Siap Jual Reject', $items[4]['so_disposition_label']);
        $this->assertSame('REJECT_PENDING_QC', $items[5]['so_disposition_type']);
        $this->assertSame('Menunggu QC', $items[5]['so_disposition_label']);

        // 5. Strict bcmath balance check (including zero saldo_akhir)
        foreach ($items as $row) {
            $this->assertTrue($row['is_balanced']);
        }
        $this->assertSame('0.0000', $items[3]['saldo_akhir']);
        $this->assertSame('400.0000', $items[3]['total_in']);
        $this->assertSame('400.0000', $items[3]['total_out']);
    }

    public function testFilterSqlBuildsExpectedClausesForAgeAndDisposition(): void
    {
        $db      = new FakeBatchRecapDbConnection([]);
        $service = new BatchBalanceRecapService($db, $this->makeStockMutationService(), '2026-12-15');

        $service->getBatchRecap([
            'warehouse_code'     => 'WH-DEFECT',
            'search'             => 'BTH-RET',
            'age_status'         => 'near_expiry',
            'reject_disposition' => 'SIAP_JUAL_REJECT',
        ]);

        $mainSql = $db->recordedSql[2] ?? '';
        $this->assertStringContainsString("b.source_type = 'RECEIVING_RM' AND w.code IN ('WH-RM', 'WH-PROD')", $mainSql);
        $this->assertStringContainsString("w.code = 'WH-DEFECT' AND b.reject_disposition = ?", $mainSql);
        $this->assertStringContainsString('b.batch_number ILIKE ?', $mainSql);
    }

    public function testInvalidFiltersThrowVal002(): void
    {
        $db      = new FakeBatchRecapDbConnection([]);
        $service = new BatchBalanceRecapService($db, $this->makeStockMutationService(), '2026-12-15');

        foreach ([
            ['warehouse_code' => 'WH-INVALID'],
            ['age_status' => 'UNKNOWN'],
            ['reject_disposition' => 'SCRAP'],
        ] as $badFilter) {
            try {
                $service->getBatchRecap($badFilter);
                $this->fail('Expected VAL-002 for invalid filter: ' . json_encode($badFilter));
            } catch (DomainValidationException $e) {
                $this->assertSame(400, $e->getHttpStatus());
                $this->assertSame('VAL-002', $e->getErrorCode());
            }
        }
    }

    public function testBatchBalancesRbacEnforcesVal092ForAllowedAndDeniedRoles(): void
    {
        $filter  = new WarehouseRbacFilter();
        $session = Services::session();

        foreach (['warehouse', 'ppic_manager', 'production'] as $allowedRole) {
            $session->set(['user_id' => 10, 'role_code' => $allowedRole]);
            $req = $this->makeRequest('warehouse/batch-balances', false);
            $this->assertNull($filter->before($req, ['err=VAL-092', 'warehouse', 'ppic_manager', 'production']));
        }

        foreach (['sales', 'manager_so', 'qc_inspector', 'logistics', 'manajemen', 'admin_master'] as $deniedRole) {
            $session->set(['user_id' => 20, 'role_code' => $deniedRole]);
            $req = $this->makeRequest('warehouse/batch-balances', true);
            $res = $filter->before($req, ['err=VAL-092', 'warehouse', 'ppic_manager', 'production']);
            $this->assertNotNull($res);
            $this->assertSame(403, $res->getStatusCode());
            $body = json_decode((string) $res->getBody(), true);
            $this->assertSame('VAL-092', $body['error_code']);
        }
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

final class FakeBatchRecapDbConnection extends BaseConnection
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $fixtures;

    /** @var list<string> */
    public array $recordedSql = [];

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
        $this->recordedSql[] = $sql;
        $matched             = [];
        foreach ($this->fixtures as $needle => $rows) {
            if (str_contains($sql, $needle)) {
                $matched = $rows;
                break;
            }
        }

        return new FakeBatchRecapResult($matched);
    }
}

final class FakeBatchRecapResult extends BaseResult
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

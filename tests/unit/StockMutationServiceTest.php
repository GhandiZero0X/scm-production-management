<?php

declare(strict_types=1);

use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use App\Modules\D2\Services\StockMutationService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Unit tests for StockMutationService using an in-memory repository double.
 */
final class StockMutationServiceTest extends CIUnitTestCase
{
    public function testStockInUpdatesBalanceAndAppendsLedger(): void
    {
        $repo    = new InMemoryStockMutationRepository();
        $service = new StockMutationService($repo);

        $result = $service->stockIn([
            'reference_type'   => 'RECEIVING_RM',
            'reference_id'     => 10,
            'reference_number' => 'RCV-202612-0001',
            'item_id'          => 4,
            'warehouse_id'     => 1,
            'location_id'      => 1,
            'batch_id'         => 100,
            'qty'              => '100.0000',
            'created_by'       => 6,
            'notes'            => 'Penerimaan RM awal',
        ]);

        $this->assertSame('IN', $result['movement_type']);
        $this->assertSame('0.0000', $result['previous_balance']);
        $this->assertSame('100.0000', $result['new_balance']);
        $this->assertSame('100.0000', $result['qty_change']);
        $this->assertCount(1, $repo->ledger);
        $this->assertSame('IN', $repo->ledger[0]['movement_type']);
        $this->assertSame('100.0000', $repo->ledger[0]['qty_change']);
        $this->assertSame(1, $repo->commits);
        $this->assertSame(0, $repo->rollbacks);
    }

    public function testStockOutDeductsBalanceAndAppendsNegativeLedger(): void
    {
        $repo    = new InMemoryStockMutationRepository();
        $service = new StockMutationService($repo);

        $service->stockIn([
            'reference_type'   => 'RECEIVING_RM',
            'reference_id'     => 10,
            'reference_number' => 'RCV-202612-0001',
            'item_id'          => 4,
            'warehouse_id'     => 1,
            'location_id'      => 1,
            'batch_id'         => 100,
            'qty'              => '100.0000',
            'created_by'       => 6,
        ]);

        $result = $service->stockOut([
            'reference_type'   => 'SPBB_OUT_RM',
            'reference_id'     => 20,
            'reference_number' => 'SPBB-202612-0001',
            'item_id'          => 4,
            'warehouse_id'     => 1,
            'location_id'      => 1,
            'batch_id'         => 100,
            'qty'              => '64.5000',
            'created_by'       => 6,
        ]);

        $this->assertSame('OUT', $result['movement_type']);
        $this->assertSame('100.0000', $result['previous_balance']);
        $this->assertSame('35.5000', $result['new_balance']);
        $this->assertSame('-64.5000', $result['qty_change']);
        $this->assertCount(2, $repo->ledger);
        $this->assertSame('-64.5000', $repo->ledger[1]['qty_change']);
        $this->assertSame('SPBB_OUT_RM', $repo->ledger[1]['reference_type']);
        $this->assertSame('35.5000', $result['new_balance']);
    }

    public function testStockOutExceedingBalanceThrowsVal094AndRollsBack(): void
    {
        $repo    = new InMemoryStockMutationRepository();
        $service = new StockMutationService($repo);

        $service->stockIn([
            'reference_type'   => 'RECEIVING_RM',
            'reference_id'     => 10,
            'reference_number' => 'RCV-202612-0001',
            'item_id'          => 4,
            'warehouse_id'     => 1,
            'location_id'      => 1,
            'batch_id'         => 100,
            'qty'              => '25.0000',
            'created_by'       => 6,
        ]);

        try {
            $service->stockOut([
                'reference_type'   => 'SPBB_OUT_RM',
                'reference_id'     => 21,
                'reference_number' => 'SPBB-202612-0002',
                'item_id'          => 4,
                'warehouse_id'     => 1,
                'location_id'      => 1,
                'batch_id'         => 100,
                'qty'              => '30.0000',
                'created_by'       => 6,
            ]);
            $this->fail('Expected DomainValidationException VAL-094 was not thrown.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-094', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Balance and ledger remain unchanged after rollback
        $this->assertSame(1, $repo->rollbacks);
        $this->assertCount(1, $repo->ledger);
        $key = '4|1|1|100|null';
        $this->assertSame('25.0000', $repo->balances[$key]['qty_on_hand']);
    }

    public function testJasaItemIsRejectedOnInAndOut(): void
    {
        $repo    = new InMemoryStockMutationRepository();
        $service = new StockMutationService($repo);

        foreach (['IN' => 'RECEIVING_RM', 'OUT' => 'SPBB_OUT_RM'] as $dir => $refType) {
            try {
                $service->mutate([
                    'movement_type'    => $dir,
                    'reference_type'   => $refType,
                    'reference_id'     => 30,
                    'reference_number' => 'DOC-202612-0001',
                    'item_id'          => 9, // JASA
                    'warehouse_id'     => 1,
                    'location_id'      => 1,
                    'batch_id'         => 100,
                    'qty'              => '5.0000',
                    'created_by'       => 6,
                ]);
                $this->fail("Expected DomainValidationException VAL-077 for {$dir} was not thrown.");
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-077', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
            }
        }
    }

    public function testWhFgSalesOrderIdRules(): void
    {
        $repo    = new InMemoryStockMutationRepository();
        $service = new StockMutationService($repo);

        // WH-FG without sales_order_id -> VAL-095
        try {
            $service->stockIn([
                'reference_type'   => 'IR_RECEIPT',
                'reference_id'     => 40,
                'reference_number' => 'IRR-RCV-202612-0001',
                'item_id'          => 1, // FG
                'warehouse_id'     => 3, // WH-FG
                'location_id'      => 3,
                'batch_id'         => 101,
                'qty'              => '10.0000',
                'created_by'       => 6,
            ]);
            $this->fail('Expected VAL-095 when WH-FG missing sales_order_id.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-095', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Non-WH-FG with sales_order_id -> VAL-095
        try {
            $service->stockIn([
                'reference_type'   => 'RECEIVING_RM',
                'reference_id'     => 41,
                'reference_number' => 'RCV-202612-0002',
                'item_id'          => 4,
                'warehouse_id'     => 1, // WH-RM
                'location_id'      => 1,
                'batch_id'         => 100,
                'sales_order_id'   => 99,
                'qty'              => '10.0000',
                'created_by'       => 6,
            ]);
            $this->fail('Expected VAL-095 when WH-RM receives sales_order_id.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-095', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }
    }

    public function testClassifyBatchAge(): void
    {
        $service = new StockMutationService(new InMemoryStockMutationRepository());
        $ref     = '2026-12-15';

        $this->assertSame(StockMutationService::AGE_EXPIRED, $service->classifyBatchAge('2026-12-14', $ref));
        $this->assertSame(StockMutationService::AGE_EXPIRED, $service->classifyBatchAge('2026-12-15', $ref));
        $this->assertSame(StockMutationService::AGE_NEAR_EXPIRY, $service->classifyBatchAge('2026-12-16', $ref));
        $this->assertSame(StockMutationService::AGE_NEAR_EXPIRY, $service->classifyBatchAge('2026-12-29', $ref));
        $this->assertSame(StockMutationService::AGE_AKTIF, $service->classifyBatchAge('2026-12-30', $ref));
    }
}

final class InMemoryStockMutationRepository implements StockMutationRepositoryInterface
{
    /** @var array<string, array{id: int, qty_on_hand: string}> */
    public array $balances = [];

    /** @var array<string, array{id: int, qty_on_hand: string}> */
    private array $snapshotBalances = [];

    /** @var list<array<string, mixed>> */
    public array $ledger = [];

    /** @var list<array<string, mixed>> */
    private array $snapshotLedger = [];

    public int $commits   = 0;
    public int $rollbacks = 0;
    private int $nextBalanceId = 1;
    private int $nextLedgerId  = 1;

    private array $items = [
        1 => ['id' => 1, 'code' => 'FG-001', 'name' => 'Keripik Pisang', 'item_type' => 'FG', 'is_active' => true],
        4 => ['id' => 4, 'code' => 'RM-001', 'name' => 'Pisang Mentah', 'item_type' => 'RM', 'is_active' => true],
        9 => ['id' => 9, 'code' => 'SVC-001', 'name' => 'Jasa Maklon', 'item_type' => 'JASA', 'is_active' => true],
    ];

    private array $warehouses = [
        1 => ['id' => 1, 'code' => 'WH-RM', 'name' => 'Gudang Bahan Baku', 'is_active' => true],
        3 => ['id' => 3, 'code' => 'WH-FG', 'name' => 'Gudang Barang Jadi', 'is_active' => true],
    ];

    private array $locations = [
        1 => ['id' => 1, 'warehouse_id' => 1, 'code' => 'RM-A1', 'name' => 'Rak RM A1', 'is_active' => true],
        3 => ['id' => 3, 'warehouse_id' => 3, 'code' => 'FG-A1', 'name' => 'Rak FG A1', 'is_active' => true],
    ];

    private array $batches = [
        100 => [
            'id'                 => 100,
            'batch_number'       => 'BTH-RM-202612-0001',
            'item_id'            => 4,
            'source_type'        => 'RECEIVING_RM',
            'expired_date'       => '2027-06-01',
            'reject_disposition' => 'NONE',
        ],
        101 => [
            'id'                 => 101,
            'batch_number'       => 'BTH-FG-202612-0001',
            'item_id'            => 1,
            'source_type'        => 'IR_RECEIPT',
            'expired_date'       => '2027-06-01',
            'reject_disposition' => 'NONE',
        ],
    ];

    public function transBegin(): void
    {
        $this->snapshotBalances = $this->balances;
        $this->snapshotLedger   = $this->ledger;
    }

    public function transCommit(): void
    {
        $this->commits++;
    }

    public function transRollback(): void
    {
        $this->balances = $this->snapshotBalances;
        $this->ledger   = $this->snapshotLedger;
        $this->rollbacks++;
    }

    public function findItem(int $itemId): ?array
    {
        return $this->items[$itemId] ?? null;
    }

    public function findWarehouse(int $warehouseId): ?array
    {
        return $this->warehouses[$warehouseId] ?? null;
    }

    public function findLocation(int $locationId): ?array
    {
        return $this->locations[$locationId] ?? null;
    }

    public function findBatch(int $batchId): ?array
    {
        return $this->batches[$batchId] ?? null;
    }

    public function ensureAndLockBalance(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId,
        string $updatedAt
    ): array {
        $key = $this->key($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
        if (! isset($this->balances[$key])) {
            $this->balances[$key] = [
                'id'          => $this->nextBalanceId++,
                'qty_on_hand' => '0.0000',
            ];
        }

        return $this->balances[$key];
    }

    public function lockBalanceForOut(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId
    ): ?array {
        $key = $this->key($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);

        return $this->balances[$key] ?? null;
    }

    public function updateBalance(int $balanceId, string $newQty, string $updatedAt): void
    {
        foreach ($this->balances as &$row) {
            if ($row['id'] === $balanceId) {
                $row['qty_on_hand'] = $newQty;
                return;
            }
        }
    }

    public function insertLedger(array $row): int
    {
        $id             = $this->nextLedgerId++;
        $row['id']      = $id;
        $this->ledger[] = $row;

        return $id;
    }

    private function key(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): string
    {
        return sprintf('%d|%d|%d|%d|%s', $itemId, $warehouseId, $locationId, $batchId, $salesOrderId ?? 'null');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\D2;

use App\Contracts\D1\SalesOrderProgressServiceInterface;
use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\D1\SalesReturnStateServiceInterface;
use App\Contracts\D2\DispatchTraceServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\D4\DeliveryOrderDispatchServiceInterface;
use App\Contracts\D4\DeliveryOrderQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use App\Modules\D2\Services\DoDispatchService;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D2\Services\StockMutationService;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\D2\AbstractFakeDbConnection;
use Tests\Support\D2\TestDbResult;

/**
 * Automated tests for Barang Keluar DO & Atomic Concurrency:
 * - TC-D2-12-1..12-4 (do_dispatch_allocations, kunci so_id WH-FG, DO-REJ WH-DEFECT, DO Pengganti)
 * - TC-D2-13-1 (Rollback penuh saat gagal di tengah transaksi)
 * - TC-D2-13-4 (Simulasi row-lock SELECT ... FOR UPDATE anti saldo minus)
 */
final class DoDispatchTest extends CIUnitTestCase
{
    private const CLOCK_DATE = '2026-12-15';

    public function testTcD2121RegulerDoDispatchRecordsPickingAllocationsLedgerDoStatusAndSoProgress(): void
    {
        $h = $this->createHarness();

        // DO #1 (REGULER, SO #1, 24 DUS = 960 PCS) split across Batch 40 (500) & Batch 41 (460)
        $res = $h['service']->postDispatch(
            1,
            [
                'notes'       => 'Muat penuh 24 dus',
                'allocations' => [
                    ['delivery_order_item_id' => 101, 'location_id' => 30, 'batch_id' => 40, 'qty_picked' => '500.0000'],
                    ['delivery_order_item_id' => 101, 'location_id' => 31, 'batch_id' => 41, 'qty_picked' => '460.0000'],
                ],
            ],
            6,
            'idem-tc-12-1',
            ['actor_username' => 'wh_jfn', 'role_code' => 'warehouse']
        );

        $this->assertSame('DO-202612-0001', $res['do_number']);
        $this->assertSame('Kirim', $res['status']);
        $this->assertSame(1, $h['db']->commits);
        $this->assertCount(2, $h['db']->doAllocations);
        $this->assertSame(1, $h['db']->doAllocations[0]['sales_order_id']);
        $this->assertSame('500.0000', $h['db']->doAllocations[0]['qty_picked']);
        $this->assertSame('460.0000', $h['db']->doAllocations[1]['qty_picked']);

        $this->assertCount(2, $h['stockRepo']->ledger);
        $this->assertSame('DO_OUT', $h['stockRepo']->ledger[0]['reference_type']);
        $this->assertSame('-500.0000', $h['stockRepo']->ledger[0]['qty_change']);
        $this->assertSame('-460.0000', $h['stockRepo']->ledger[1]['qty_change']);
        $this->assertSame('0.0000', $h['stockRepo']->findBalance(1, 3, 30, 40, 1)['qty_on_hand']);
        $this->assertSame('140.0000', $h['stockRepo']->findBalance(1, 3, 31, 41, 1)['qty_on_hand']);

        $this->assertSame('Kirim', $h['db']->doStatusMap[1]);
        $this->assertCount(1, $h['soProgressCalls']);
        $this->assertSame('INCREASE', $h['soProgressCalls'][0]['payload']['direction']);
        $this->assertSame('960.0000', $h['soProgressCalls'][0]['payload']['items'][0]['qty_delta_base']);
    }

    public function testTcD2122WhFgEnforcesSalesOrderIdLockAndExactPickingSum(): void
    {
        $h = $this->createHarness();

        // Batch 49 belongs to SO #99 -> blocked for SO #1 DO (VAL-095)
        try {
            $h['service']->postDispatch(
                1,
                [
                    'allocations' => [
                        ['delivery_order_item_id' => 101, 'location_id' => 30, 'batch_id' => 49, 'qty_picked' => '960.0000'],
                    ],
                ],
                6,
                'idem-tc-12-2-so'
            );
            $this->fail('Expected VAL-095 when picking stock locked to SO #99');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-095', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // SUM(qty_picked) = 900 != 960 -> VAL-095b
        try {
            $h['service']->postDispatch(
                1,
                [
                    'allocations' => [
                        ['delivery_order_item_id' => 101, 'location_id' => 30, 'batch_id' => 40, 'qty_picked' => '500.0000'],
                        ['delivery_order_item_id' => 101, 'location_id' => 31, 'batch_id' => 41, 'qty_picked' => '400.0000'],
                    ],
                ],
                6,
                'idem-tc-12-2-sum'
            );
            $this->fail('Expected VAL-095b when sum != qty_delivered_base');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-095b', $e->getErrorCode());
        }
    }

    public function testTcD2123RejectDoPicksOnlySiapJualRejectAndBlocksDoubleDispatch(): void
    {
        $h = $this->createHarness();

        // Batch 51 has reject_disposition = 'NONE' -> blocked (VAL-094)
        try {
            $h['service']->postDispatch(
                2,
                [
                    'allocations' => [
                        ['delivery_order_item_id' => 102, 'location_id' => 40, 'batch_id' => 51, 'qty_picked' => '40.0000'],
                    ],
                ],
                6,
                'idem-tc-12-3-none'
            );
            $this->fail('Expected VAL-094 when picking NONE disposition batch');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-094', $e->getErrorCode());
        }

        // Batch 50 has SIAP_JUAL_REJECT -> succeeds
        $res = $h['service']->postDispatch(
            2,
            [
                'allocations' => [
                    ['delivery_order_item_id' => 102, 'location_id' => 40, 'batch_id' => 50, 'qty_picked' => '40.0000'],
                ],
            ],
            6,
            'idem-tc-12-3-ok'
        );

        $this->assertSame('WH-DEFECT', $res['warehouse_code']);
        $this->assertSame('Kirim', $res['status']);
        $this->assertSame('0.0000', $h['stockRepo']->findBalance(1, 4, 40, 50, null)['qty_on_hand']);

        // Second dispatch of DO #2 -> VAL-093 (409)
        try {
            $h['service']->postDispatch(
                2,
                [
                    'allocations' => [
                        ['delivery_order_item_id' => 102, 'location_id' => 40, 'batch_id' => 50, 'qty_picked' => '40.0000'],
                    ],
                ],
                6,
                'idem-tc-12-3-dup'
            );
            $this->fail('Expected VAL-093 on already Kirim DO');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-093', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }
    }

    public function testTcD2124PenggantiDoUpdatesReturnCompletedAndMultiUomSoProgress(): void
    {
        $h = $this->createHarness();

        $res = $h['service']->postDispatch(
            3,
            [
                'allocations' => [
                    ['delivery_order_item_id' => 103, 'location_id' => 30, 'batch_id' => 42, 'qty_picked' => '20.0000'],
                ],
            ],
            6,
            'idem-tc-12-4'
        );

        $this->assertSame('PENGGANTI', $res['do_type']);
        $this->assertSame('Kirim', $res['status']);
        $this->assertSame('Completed', $res['return_status']);
        $this->assertCount(1, $h['soProgressCalls']);
        $this->assertSame('20.0000', $h['soProgressCalls'][0]['payload']['items'][0]['qty_delta_base']);
        $this->assertCount(1, $h['retStateCalls']);
        $this->assertSame('Completed', $h['retStateCalls'][0]['payload']['target_status']);
    }

    public function testTcD2131FullRollbackOnMidTransactionFailureLeavesStockAndAllocationsIntact(): void
    {
        $h = $this->createHarness(['failSoProgress' => true]);

        $initialBal = $h['stockRepo']->findBalance(1, 3, 30, 42, 1)['qty_on_hand'];
        $this->assertSame('20.0000', $initialBal);

        try {
            $h['service']->postDispatch(
                3,
                [
                    'allocations' => [
                        ['delivery_order_item_id' => 103, 'location_id' => 30, 'batch_id' => 42, 'qty_picked' => '20.0000'],
                    ],
                ],
                6,
                'idem-tc-13-1-fail'
            );
            $this->fail('Expected RuntimeException when downstream API-05 fails mid-transaction');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Simulated DB/API failure', $e->getMessage());
        }

        // Everything must be rolled back cleanly
        $this->assertSame(0, $h['db']->commits);
        $this->assertSame(1, $h['db']->rollbacks);
        $this->assertSame('20.0000', $h['stockRepo']->findBalance(1, 3, 30, 42, 1)['qty_on_hand']);
        $this->assertCount(0, $h['stockRepo']->ledger);
        $this->assertCount(0, $h['db']->doAllocations);
        $this->assertSame('Siap Kirim', $h['db']->doStatusMap[3]);
    }

    public function testTcD2134RowLockSimulationPreventsNegativeBalanceOnConcurrentDispatch(): void
    {
        // Simulates 2 competing dispatches (DO #5 needs 70 PCS, DO #6 needs 60 PCS) against 100 PCS balance.
        // Under SELECT ... FOR UPDATE row-level lock, DO #5 locks & commits first (leaving 30 PCS),
        // then DO #6 acquires the lock, sees 30 PCS (< 60 PCS), fails with VAL-094, and balance stays >= 0.
        $h = $this->createHarness(['concurrentSeed' => true]);

        $first = $h['service']->postDispatch(
            5,
            [
                'allocations' => [
                    ['delivery_order_item_id' => 105, 'location_id' => 30, 'batch_id' => 43, 'qty_picked' => '70.0000'],
                ],
            ],
            6,
            'idem-tc-13-4-first'
        );

        $this->assertSame('Kirim', $first['status']);
        $this->assertSame('30.0000', $h['stockRepo']->findBalance(1, 3, 30, 43, 3)['qty_on_hand']);
        $this->assertGreaterThanOrEqual(1, $h['db']->rowLockQueries);

        try {
            $h['service']->postDispatch(
                6,
                [
                    'allocations' => [
                        ['delivery_order_item_id' => 106, 'location_id' => 30, 'batch_id' => 43, 'qty_picked' => '60.0000'],
                    ],
                ],
                6,
                'idem-tc-13-4-second'
            );
            $this->fail('Expected VAL-094 when second concurrent dispatch reads locked remaining 30 PCS');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-094', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Balance never goes negative and matches ledger sum (100 - 70 = 30.0000)
        $remaining = $h['stockRepo']->findBalance(1, 3, 30, 43, 3)['qty_on_hand'];
        $this->assertSame('30.0000', $remaining);
        $this->assertGreaterThanOrEqual(0, bccomp($remaining, '0.0000', 4));

        $ledgerSum = '0.0000';
        foreach ($h['stockRepo']->ledger as $entry) {
            if ((int) $entry['batch_id'] === 43) {
                $ledgerSum = bcadd($ledgerSum, (string) $entry['qty_change'], 4);
            }
        }
        $this->assertSame('-70.0000', $ledgerSum);
        $this->assertSame('30.0000', bcadd('100.0000', $ledgerSum, 4));
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function createHarness(array $options = []): array
    {
        $db        = new DispatchFeatureDbConnection(! empty($options['concurrentSeed']));
        $stockRepo = new DispatchFeatureStockRepo($db);
        $stockMut  = new StockMutationService($stockRepo);

        $auditLogs = [];
        $auditLog  = new class ($auditLogs, $db) implements AuditLogServiceInterface {
            /** @var array<int, array<string, mixed>> */
            public array $logs;

            public function __construct(array &$logs, private DispatchFeatureDbConnection $db)
            {
                $this->logs = &$logs;
            }

            public function record(array $dto): array
            {
                $this->logs[]          = $dto;
                $this->db->auditLogs[] = $dto;

                return ['log_id' => count($this->logs), 'created_at' => '2026-12-15T10:00:00+07:00'];
            }

            public function search(array $filter = []): array
            {
                return ['items' => $this->logs, 'pagination' => ['total' => count($this->logs)]];
            }
        };

        $idempotency = new IdempotencyGuard($db);

        $dos = [
            1 => [
                'id' => 1, 'do_number' => 'DO-202612-0001', 'do_type' => 'REGULER', 'sales_order_id' => 1,
                'so_number' => 'SO-202612-0001', 'customer_id' => 1, 'customer_name' => 'PT Sumber Makmur Jaya',
                'sales_return_id' => null, 'return_number' => null, 'is_billable' => true, 'status' => 'Siap Kirim',
                'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya', 'delivery_notes' => null,
                'items' => [['id' => 101, 'delivery_order_item_id' => 101, 'delivery_order_id' => 1, 'sales_order_item_id' => 1, 'item_id' => 1, 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g', 'unit_id' => 6, 'unit_code' => 'DUS', 'base_unit_code' => 'PCS', 'conversion_factor_snapshot' => '40.0000', 'qty_delivered' => '24.0000', 'qty_delivered_base' => '960.0000']],
            ],
            2 => [
                'id' => 2, 'do_number' => 'DO-REJ-202612-0001', 'do_type' => 'REJECT', 'sales_order_id' => 2,
                'so_number' => 'SO-REJ-202612-0001', 'customer_id' => 2, 'customer_name' => 'CV Berkah Pakan Ternak',
                'sales_return_id' => null, 'return_number' => null, 'is_billable' => true, 'status' => 'Siap Kirim',
                'shipping_address' => 'Jl. Raya Krian No. 12, Sidoarjo', 'delivery_notes' => null,
                'items' => [['id' => 102, 'delivery_order_item_id' => 102, 'delivery_order_id' => 2, 'sales_order_item_id' => 2, 'item_id' => 1, 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g', 'unit_id' => 6, 'unit_code' => 'DUS', 'base_unit_code' => 'PCS', 'conversion_factor_snapshot' => '40.0000', 'qty_delivered' => '1.0000', 'qty_delivered_base' => '40.0000']],
            ],
            3 => [
                'id' => 3, 'do_number' => 'DO-202612-0002', 'do_type' => 'PENGGANTI', 'sales_order_id' => 1,
                'so_number' => 'SO-202612-0001', 'customer_id' => 1, 'customer_name' => 'PT Sumber Makmur Jaya',
                'sales_return_id' => 1, 'return_number' => 'RET-202612-0001', 'is_billable' => false, 'status' => 'Siap Kirim',
                'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya', 'delivery_notes' => null,
                'items' => [['id' => 103, 'delivery_order_item_id' => 103, 'delivery_order_id' => 3, 'sales_order_item_id' => 1, 'item_id' => 1, 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g', 'unit_id' => 1, 'unit_code' => 'PCS', 'base_unit_code' => 'PCS', 'conversion_factor_snapshot' => '1.0000', 'qty_delivered' => '20.0000', 'qty_delivered_base' => '20.0000']],
            ],
            5 => [
                'id' => 5, 'do_number' => 'DO-202612-0005', 'do_type' => 'REGULER', 'sales_order_id' => 3,
                'so_number' => 'SO-202612-0003', 'customer_id' => 1, 'customer_name' => 'PT Sumber Makmur Jaya',
                'sales_return_id' => null, 'return_number' => null, 'is_billable' => true, 'status' => 'Siap Kirim',
                'shipping_address' => 'Surabaya', 'delivery_notes' => null,
                'items' => [['id' => 105, 'delivery_order_item_id' => 105, 'delivery_order_id' => 5, 'sales_order_item_id' => 3, 'item_id' => 1, 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g', 'unit_id' => 1, 'unit_code' => 'PCS', 'base_unit_code' => 'PCS', 'conversion_factor_snapshot' => '1.0000', 'qty_delivered' => '70.0000', 'qty_delivered_base' => '70.0000']],
            ],
            6 => [
                'id' => 6, 'do_number' => 'DO-202612-0006', 'do_type' => 'REGULER', 'sales_order_id' => 3,
                'so_number' => 'SO-202612-0003', 'customer_id' => 1, 'customer_name' => 'PT Sumber Makmur Jaya',
                'sales_return_id' => null, 'return_number' => null, 'is_billable' => true, 'status' => 'Siap Kirim',
                'shipping_address' => 'Surabaya', 'delivery_notes' => null,
                'items' => [['id' => 106, 'delivery_order_item_id' => 106, 'delivery_order_id' => 6, 'sales_order_item_id' => 3, 'item_id' => 1, 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g', 'unit_id' => 1, 'unit_code' => 'PCS', 'base_unit_code' => 'PCS', 'conversion_factor_snapshot' => '1.0000', 'qty_delivered' => '60.0000', 'qty_delivered_base' => '60.0000']],
            ],
        ];

        $doQuery = new class ($dos, $db) implements DeliveryOrderQueryServiceInterface {
            public function __construct(private array $dos, private DispatchFeatureDbConnection $db)
            {
            }

            public function listByStatus(array $filter = []): array
            {
                return array_values($this->dos);
            }

            public function getById(int $doId): array
            {
                $do           = $this->dos[$doId];
                $do['status'] = $this->db->doStatusMap[$doId] ?? $do['status'];

                return $do;
            }
        };

        $dispatchCalls = [];
        $doDispatch    = new class ($dispatchCalls, $db) implements DeliveryOrderDispatchServiceInterface {
            public function __construct(private array &$calls, private DispatchFeatureDbConnection $db)
            {
            }

            public function markDispatched(int $doId, array $payload, ?string $idempotencyKey = null): array
            {
                $this->calls[]              = ['do_id' => $doId, 'payload' => $payload];
                $this->db->doStatusMap[$doId] = 'Kirim';

                return ['delivery_order_id' => $doId, 'status' => 'Kirim', 'new_status' => 'Kirim', 'dispatched_at' => $payload['dispatched_at'] ?? '2026-12-15 10:00:00+07'];
            }
        };

        $soProgressCalls = [];
        $failSoProgress  = ! empty($options['failSoProgress']);
        $soProgress      = new class ($soProgressCalls, $failSoProgress) implements SalesOrderProgressServiceInterface {
            public function __construct(private array &$calls, private bool $shouldFail)
            {
            }

            public function adjustProgress(int $soId, array $payload, ?string $idempotencyKey = null): array
            {
                if ($this->shouldFail) {
                    throw new \RuntimeException('Simulated DB/API failure mid-transaction');
                }
                $this->calls[] = ['so_id' => $soId, 'payload' => $payload];

                return ['sales_order_id' => $soId, 'new_status' => 'Partially Delivered', 'status' => 'Partially Delivered'];
            }
        };

        $salesReturnQuery = new class () implements SalesReturnQueryServiceInterface {
            public function listByStatus(array $filter = []): array
            {
                return [];
            }

            public function getById(int $retId): array
            {
                return [
                    'id' => $retId, 'return_number' => 'RET-202612-0001', 'status' => 'Replacement In Progress',
                    'items' => [['id' => 501, 'sales_return_item_id' => 501, 'sales_order_item_id' => 1, 'item_id' => 1, 'qty_received_defect_base' => '20.0000', 'qty_replaced_base' => '0.0000']],
                ];
            }
        };

        $retStateCalls    = [];
        $salesReturnState = new class ($retStateCalls) implements SalesReturnStateServiceInterface {
            public function __construct(private array &$calls)
            {
            }

            public function updateStatus(int $retId, array $payload, ?string $idempotencyKey = null): array
            {
                $this->calls[] = ['ret_id' => $retId, 'payload' => $payload];

                return ['sales_return_id' => $retId, 'new_status' => (string) ($payload['target_status'] ?? 'Completed'), 'status' => (string) ($payload['target_status'] ?? 'Completed')];
            }
        };

        $stockBalanceQuery = new class ($db) implements StockBalanceQueryServiceInterface {
            public function __construct(private DispatchFeatureDbConnection $db)
            {
            }

            public function getAvailableBalances(array $filter = []): array
            {
                return ['warehouse_code' => '', 'item_id' => 1, 'total_qty_on_hand' => '0.0000', 'details' => []];
            }
        };

        $dispatchTrace = new class ($db) implements DispatchTraceServiceInterface {
            public function __construct(private DispatchFeatureDbConnection $db)
            {
            }

            public function getByDeliveryOrder(int $deliveryOrderId): array
            {
                return [];
            }
        };

        $service = new DoDispatchService(
            $db,
            $stockMut,
            $auditLog,
            $idempotency,
            $doQuery,
            $doDispatch,
            $soProgress,
            $salesReturnQuery,
            $salesReturnState,
            $stockBalanceQuery,
            $dispatchTrace,
            self::CLOCK_DATE
        );

        return [
            'db'              => $db,
            'stockRepo'       => $stockRepo,
            'service'         => $service,
            'soProgressCalls' => &$soProgressCalls,
            'retStateCalls'   => &$retStateCalls,
        ];
    }
}

final class DispatchFeatureStockRepo implements StockMutationRepositoryInterface
{
    public array $ledger = [];
    private array $snapshotBalances = [];
    private array $snapshotLedger   = [];
    private int $balSeq = 500;
    private int $ledSeq = 1;

    public function __construct(private DispatchFeatureDbConnection $db)
    {
        $this->ledger = &$this->db->stockLedger;
    }

    public function transBegin(): void
    {
        $this->snapshotBalances = $this->db->stockBalances;
        $this->snapshotLedger   = $this->ledger;
    }

    public function transCommit(): void
    {
    }

    public function transRollback(): void
    {
        $this->db->stockBalances = $this->snapshotBalances;
        $this->ledger            = $this->snapshotLedger;
    }

    public function findItem(int $itemId): ?array
    {
        return $this->db->items[$itemId] ?? null;
    }

    public function findWarehouse(int $warehouseId): ?array
    {
        return $this->db->warehouses[$warehouseId] ?? null;
    }

    public function findLocation(int $locationId): ?array
    {
        return $this->db->locations[$locationId] ?? null;
    }

    public function findBatch(int $batchId): ?array
    {
        return $this->db->batches[$batchId] ?? null;
    }

    public function ensureAndLockBalance(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId, string $nowWib): array
    {
        $existing = $this->findBalance($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
        if ($existing !== null) {
            return $existing;
        }
        $id                           = $this->balSeq++;
        $this->db->stockBalances[$id] = ['id' => $id, 'item_id' => $itemId, 'warehouse_id' => $warehouseId, 'location_id' => $locationId, 'batch_id' => $batchId, 'sales_order_id' => $salesOrderId, 'qty_on_hand' => '0.0000'];

        return $this->db->stockBalances[$id];
    }

    public function lockBalanceForOut(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): ?array
    {
        $this->db->rowLockQueries++;

        return $this->findBalance($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
    }

    public function updateBalance(int $balanceId, string $newQty, string $nowWib): void
    {
        if (isset($this->db->stockBalances[$balanceId])) {
            $this->db->stockBalances[$balanceId]['qty_on_hand'] = $newQty;
        }
    }

    public function insertLedger(array $row): int
    {
        $row['id']      = $this->ledSeq++;
        $this->ledger[] = $row;

        return $row['id'];
    }

    public function findBalance(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): ?array
    {
        foreach ($this->db->stockBalances as $sb) {
            if ((int) $sb['item_id'] === $itemId && (int) $sb['warehouse_id'] === $warehouseId && (int) $sb['location_id'] === $locationId && (int) $sb['batch_id'] === $batchId && $sb['sales_order_id'] === $salesOrderId) {
                return $sb;
            }
        }

        return null;
    }
}

final class DispatchFeatureDbConnection extends AbstractFakeDbConnection
{
    public int $commits = 0;
    public int $rollbacks = 0;
    public int $rowLockQueries = 0;
    public array $auditLogs = [];
    public array $doAllocations = [];
    private int $allocSeq = 1;
    private array $snapshot = [];

    public array $items = [
        1 => ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang Original 100g', 'item_type' => 'FG'],
    ];

    public array $warehouses = [
        3 => ['id' => 3, 'code' => 'WH-FG', 'name' => 'Gudang Barang Jadi'],
        4 => ['id' => 4, 'code' => 'WH-DEFECT', 'name' => 'Gudang Barang Reject'],
    ];

    public array $locations = [
        30 => ['id' => 30, 'warehouse_id' => 3, 'code' => 'LOC-FG-A1', 'name' => 'Rak FG A1', 'is_active' => true],
        31 => ['id' => 31, 'warehouse_id' => 3, 'code' => 'LOC-FG-A2', 'name' => 'Rak FG A2', 'is_active' => true],
        40 => ['id' => 40, 'warehouse_id' => 4, 'code' => 'LOC-DEF-A1', 'name' => 'Rak Defect A1', 'is_active' => true],
    ];

    public array $batches = [
        40 => ['id' => 40, 'batch_number' => 'BTH-FG-202612-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-03', 'reject_disposition' => 'NONE'],
        41 => ['id' => 41, 'batch_number' => 'BTH-FG-202612-004', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-05', 'reject_disposition' => 'NONE'],
        42 => ['id' => 42, 'batch_number' => 'BTH-FG-202612-002', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-07', 'reject_disposition' => 'NONE'],
        43 => ['id' => 43, 'batch_number' => 'BTH-FG-202612-003', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-08', 'reject_disposition' => 'NONE'],
        49 => ['id' => 49, 'batch_number' => 'BTH-FG-202612-099', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-09', 'reject_disposition' => 'NONE'],
        50 => ['id' => 50, 'batch_number' => 'BTH-DEF-202612-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-03', 'reject_disposition' => 'SIAP_JUAL_REJECT'],
        51 => ['id' => 51, 'batch_number' => 'BTH-DEF-202612-002', 'item_id' => 1, 'source_type' => 'RETURN_RECEIPT', 'expired_date' => '2027-06-04', 'reject_disposition' => 'NONE'],
    ];

    public array $stockBalances = [];
    public array $stockLedger = [];
    public array $doStatusMap = [1 => 'Siap Kirim', 2 => 'Siap Kirim', 3 => 'Siap Kirim', 5 => 'Siap Kirim', 6 => 'Siap Kirim'];

    public function __construct(bool $concurrentSeed = false)
    {
        $this->stockBalances = [
            1 => ['id' => 1, 'item_id' => 1, 'warehouse_id' => 3, 'location_id' => 30, 'batch_id' => 40, 'sales_order_id' => 1, 'qty_on_hand' => '500.0000'],
            2 => ['id' => 2, 'item_id' => 1, 'warehouse_id' => 3, 'location_id' => 31, 'batch_id' => 41, 'sales_order_id' => 1, 'qty_on_hand' => '600.0000'],
            3 => ['id' => 3, 'item_id' => 1, 'warehouse_id' => 3, 'location_id' => 30, 'batch_id' => 42, 'sales_order_id' => 1, 'qty_on_hand' => '20.0000'],
            4 => ['id' => 4, 'item_id' => 1, 'warehouse_id' => 3, 'location_id' => 30, 'batch_id' => 49, 'sales_order_id' => 99, 'qty_on_hand' => '1000.0000'],
            5 => ['id' => 5, 'item_id' => 1, 'warehouse_id' => 4, 'location_id' => 40, 'batch_id' => 50, 'sales_order_id' => null, 'qty_on_hand' => '40.0000'],
            6 => ['id' => 6, 'item_id' => 1, 'warehouse_id' => 4, 'location_id' => 40, 'batch_id' => 51, 'sales_order_id' => null, 'qty_on_hand' => '40.0000'],
        ];
        if ($concurrentSeed) {
            $this->stockBalances[7] = ['id' => 7, 'item_id' => 1, 'warehouse_id' => 3, 'location_id' => 30, 'batch_id' => 43, 'sales_order_id' => 3, 'qty_on_hand' => '100.0000'];
        }
    }

    public function transBegin(bool $testMode = false): bool
    {
        if ($this->transDepth === 0) {
            $this->snapshot = [
                'stockBalances' => $this->stockBalances,
                'stockLedger'   => $this->stockLedger,
                'doAllocations' => $this->doAllocations,
                'auditLogs'     => $this->auditLogs,
                'doStatusMap'   => $this->doStatusMap,
            ];
        }
        $this->transDepth++;

        return true;
    }

    public function transCommit(): bool
    {
        if ($this->transDepth > 1) {
            $this->transDepth--;
            return true;
        }
        $this->transDepth = 0;
        $this->commits++;

        return true;
    }

    public function transRollback(): bool
    {
        if ($this->transDepth > 1) {
            $this->transDepth--;
            return true;
        }
        if ($this->snapshot !== []) {
            $this->stockBalances = $this->snapshot['stockBalances'];
            $this->stockLedger   = $this->snapshot['stockLedger'];
            $this->doAllocations = $this->snapshot['doAllocations'];
            $this->auditLogs     = $this->snapshot['auditLogs'];
            $this->doStatusMap   = $this->snapshot['doStatusMap'];
            $this->snapshot      = [];
        }
        $this->transDepth = 0;
        $this->rollbacks++;

        return true;
    }

    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
    {
        $binds = is_array($binds) ? $binds : [];

        if (str_contains($sql, 'FROM master_log_activities')) {
            $domain = (string) ($binds[0] ?? '');
            $action = (string) ($binds[1] ?? '');
            $key    = (string) ($binds[2] ?? '');
            foreach ($this->auditLogs as $log) {
                if (($log['domain_code'] ?? '') === $domain && ($log['action'] ?? '') === $action && (($log['payload']['idempotency_key'] ?? '') === $key)) {
                    return new TestDbResult([['id' => 1]]);
                }
            }

            return new TestDbResult([]);
        }

        if (str_contains($sql, 'FROM warehouses WHERE code = ?')) {
            $code = (string) ($binds[0] ?? '');
            foreach ($this->warehouses as $w) {
                if ($w['code'] === $code) {
                    return new TestDbResult([$w]);
                }
            }

            return new TestDbResult([]);
        }

        if (str_contains($sql, 'FROM do_dispatch_allocations WHERE delivery_order_id = ?')) {
            $doId = (int) ($binds[0] ?? 0);
            foreach ($this->doAllocations as $a) {
                if ((int) $a['delivery_order_id'] === $doId) {
                    return new TestDbResult([['id' => $a['id']]]);
                }
            }

            return new TestDbResult([]);
        }

        if (str_contains($sql, 'FROM warehouse_locations WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->locations[$id]) ? [$this->locations[$id]] : []);
        }

        if (str_contains($sql, 'FROM batches WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->batches[$id]) ? [$this->batches[$id]] : []);
        }

        if (str_contains($sql, 'FROM stock_balances') && str_contains($sql, 'sales_order_id <> ?')) {
            $itemId = (int) $binds[0];
            $whId   = (int) $binds[1];
            $locId  = (int) $binds[2];
            $bId    = (int) $binds[3];
            $expSo  = (int) $binds[4];
            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['item_id'] === $itemId && (int) $sb['warehouse_id'] === $whId && (int) $sb['location_id'] === $locId && (int) $sb['batch_id'] === $bId && $sb['sales_order_id'] !== null && (int) $sb['sales_order_id'] !== $expSo && bccomp((string) $sb['qty_on_hand'], '0.0000', 4) > 0) {
                    return new TestDbResult([['id' => $sb['id']]]);
                }
            }

            return new TestDbResult([]);
        }

        if (str_contains($sql, 'FROM stock_balances') && str_contains($sql, 'FOR UPDATE')) {
            $this->rowLockQueries++;
            $itemId = (int) $binds[0];
            $whId   = (int) $binds[1];
            $locId  = (int) $binds[2];
            $bId    = (int) $binds[3];
            $soId   = str_contains($sql, 'sales_order_id IS NULL') ? null : (int) $binds[4];

            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['item_id'] === $itemId && (int) $sb['warehouse_id'] === $whId && (int) $sb['location_id'] === $locId && (int) $sb['batch_id'] === $bId && $sb['sales_order_id'] === $soId) {
                    return new TestDbResult([$sb]);
                }
            }

            return new TestDbResult([]);
        }

        if (str_contains($sql, 'INSERT INTO do_dispatch_allocations')) {
            $id                    = $this->allocSeq++;
            $this->doAllocations[] = [
                'id' => $id, 'delivery_order_id' => (int) $binds[0], 'delivery_order_item_id' => (int) $binds[1],
                'item_id' => (int) $binds[2], 'warehouse_id' => (int) $binds[3], 'location_id' => (int) $binds[4],
                'batch_id' => (int) $binds[5], 'sales_order_id' => $binds[6] !== null ? (int) $binds[6] : null,
                'qty_picked' => $binds[7], 'dispatched_by' => (int) $binds[8], 'dispatched_at' => $binds[9],
            ];

            return new TestDbResult([['id' => $id]]);
        }

        return new TestDbResult([]);
    }
}

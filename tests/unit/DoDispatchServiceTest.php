<?php

declare(strict_types=1);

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
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Unit tests for DoDispatchService (UC-19, FR-D2-12, FR-D2-13, VAL-093..VAL-095b).
 */
final class DoDispatchServiceTest extends CIUnitTestCase
{
    private const CLOCK_DATE = '2026-12-15';

    public function testQueueAndProcessFormFilterWhFgBySoAndWhDefectBySellableReject(): void
    {
        $h = $this->createHarness();

        $queue = $h['service']->listQueue();
        $this->assertSame(3, $queue['total_rows']);
        $this->assertSame(3, $queue['kpi']['ready_count']);
        $this->assertSame('1020.0000', $queue['kpi']['ready_qty_base']);

        // Process form for DO-1 (REGULER, SO #1, 24 DUS = 960 PCS) -> split across BTH-FG-1 (500) & BTH-FG-4 (460 of 600), excludes SO #99 stock
        $formReg = $h['service']->getProcessFormData(1);
        $this->assertNotNull($formReg);
        $this->assertFalse($formReg['already_dispatched']);
        $this->assertSame('WH-FG', $formReg['source_warehouse_code']);
        $this->assertSame(1, $formReg['lock_sales_order_id']);
        $this->assertTrue($formReg['all_sufficient']);

        $item0 = $formReg['items'][0];
        $this->assertCount(3, $item0['eligible_balances']);
        $eligibleBatchIds = array_column($item0['eligible_balances'], 'batch_id');
        $this->assertNotContains(49, $eligibleBatchIds);
        $this->assertCount(2, $item0['suggested_allocations']);
        $this->assertSame('500.0000', $item0['suggested_allocations'][0]['qty_picked']);
        $this->assertSame('460.0000', $item0['suggested_allocations'][1]['qty_picked']);

        // Process form for DO-2 (REJECT, SO #2, 1 DUS = 40 PCS) -> WH-DEFECT SIAP_JUAL_REJECT only (excludes NONE batch 51)
        $formRej = $h['service']->getProcessFormData(2);
        $this->assertNotNull($formRej);
        $this->assertSame('WH-DEFECT', $formRej['source_warehouse_code']);
        $this->assertNull($formRej['lock_sales_order_id']);
        $this->assertCount(1, $formRej['items'][0]['eligible_balances']);
        $this->assertSame(50, $formRej['items'][0]['eligible_balances'][0]['batch_id']);
    }

    public function testPostRegulerDoWithSplitBatchCallsApi33Api05StockOutAndAudit(): void
    {
        $h = $this->createHarness();

        $res = $h['service']->postDispatch(
            1,
            [
                'notes'       => 'Muat penuh 24 dus',
                'allocations' => [
                    [
                        'delivery_order_item_id' => 101,
                        'location_id'            => 30,
                        'batch_id'               => 40,
                        'qty_picked'             => '500.0000',
                    ],
                    [
                        'delivery_order_item_id' => 101,
                        'location_id'            => 31,
                        'batch_id'               => 41,
                        'qty_picked'             => '460.0000',
                    ],
                ],
            ],
            6,
            'idem-do-reg-1',
            ['actor_username' => 'wh_jfn', 'role_code' => 'warehouse']
        );

        $this->assertSame('DO-202612-0001', $res['do_number']);
        $this->assertSame('Kirim', $res['status']);
        $this->assertSame('Partially Delivered', $res['so_status']);
        $this->assertNull($res['return_status']);
        $this->assertSame(1, $h['db']->commits);
        $this->assertSame(0, $h['db']->rollbacks);

        // 2 do_dispatch_allocations rows + 2 DO_OUT ledger rows
        $this->assertCount(2, $h['db']->doAllocations);
        $this->assertCount(2, $h['stockRepo']->ledger);
        $this->assertSame('-500.0000', $h['stockRepo']->ledger[0]['qty_change']);
        $this->assertSame('-460.0000', $h['stockRepo']->ledger[1]['qty_change']);
        $this->assertSame('DO_OUT', $h['stockRepo']->ledger[0]['reference_type']);

        // Balances deducted atomically
        $this->assertSame('0.0000', $h['stockRepo']->findBalance(1, 3, 30, 40, 1)['qty_on_hand']);
        $this->assertSame('140.0000', $h['stockRepo']->findBalance(1, 3, 31, 41, 1)['qty_on_hand']);

        // API-33, API-05 called; API-07 NOT called
        $this->assertCount(1, $h['dispatchCalls']);
        $this->assertSame('Kirim', $h['doStatusMap'][1]);
        $this->assertCount(1, $h['soProgressCalls']);
        $this->assertSame('INCREASE', $h['soProgressCalls'][0]['payload']['direction']);
        $this->assertSame('960.0000', $h['soProgressCalls'][0]['payload']['items'][0]['qty_delta_base']);
        $this->assertCount(0, $h['retStateCalls']);

        // AuditLogService recorded DISPATCH
        $dispatchLogs = array_values(array_filter(
            $h['auditLogs'],
            static fn (array $l): bool => ($l['action'] ?? '') === 'DISPATCH'
        ));
        $this->assertCount(1, $dispatchLogs);
        $this->assertSame('D2', $dispatchLogs[0]['domain_code']);
        $this->assertSame('DO-202612-0001', $dispatchLogs[0]['document_number']);
    }

    public function testPostRejectDoDeductsWhDefectSellableAndBlocksNonSellable(): void
    {
        $h = $this->createHarness();

        // Batch 51 has reject_disposition = 'NONE' -> blocked
        try {
            $h['service']->postDispatch(
                2,
                [
                    'allocations' => [
                        [
                            'delivery_order_item_id' => 102,
                            'location_id'            => 40,
                            'batch_id'               => 51,
                            'qty_picked'             => '40.0000',
                        ],
                    ],
                ],
                6,
                'idem-do-rej-bad'
            );
            $this->fail('Expected VAL-094 when picking NONE disposition batch for DO-REJ');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-094', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame(1, $h['db']->rollbacks);
        }

        // Batch 50 has reject_disposition = 'SIAP_JUAL_REJECT' -> succeeds
        $res = $h['service']->postDispatch(
            2,
            [
                'allocations' => [
                    [
                        'delivery_order_item_id' => 102,
                        'location_id'            => 40,
                        'batch_id'               => 50,
                        'qty_picked'             => '40.0000',
                    ],
                ],
            ],
            6,
            'idem-do-rej-ok'
        );

        $this->assertSame('WH-DEFECT', $res['warehouse_code']);
        $this->assertSame('Kirim', $res['status']);
        $this->assertSame('0.0000', $h['stockRepo']->findBalance(1, 4, 40, 50, null)['qty_on_hand']);
    }

    public function testPostPenggantiDoCallsApi07CompletedAndConvertsMultiUomSoProgress(): void
    {
        $h = $this->createHarness();

        // DO-3 is PENGGANTI for SO #1 (ordered in DUS = 40 PCS, replacement is 20 PCS) and RET #1
        $res = $h['service']->postDispatch(
            3,
            [
                'allocations' => [
                    [
                        'delivery_order_item_id' => 103,
                        'location_id'            => 30,
                        'batch_id'               => 42,
                        'qty_picked'             => '20.0000',
                    ],
                ],
            ],
            6,
            'idem-do-repl-3'
        );

        $this->assertSame('PENGGANTI', $res['do_type']);
        $this->assertSame('Kirim', $res['status']);
        $this->assertSame('Completed', $res['return_status']);

        // API-05 receives qty_delta_base = 20.0000 (and omits qty_delta so Bridge converts 20 / 40 = 0.5000 DUS)
        $this->assertCount(1, $h['soProgressCalls']);
        $soEntry = $h['soProgressCalls'][0]['payload']['items'][0];
        $this->assertSame('20.0000', $soEntry['qty_delta_base']);
        $this->assertArrayNotHasKey('qty_delta', $soEntry);

        // API-07 called with Completed & qty_replaced(_base) = 20.0000
        $this->assertCount(1, $h['retStateCalls']);
        $retCall = $h['retStateCalls'][0];
        $this->assertSame(1, $retCall['ret_id']);
        $this->assertSame('Completed', $retCall['payload']['target_status']);
        $this->assertSame('20.0000', $retCall['payload']['items_progress'][0]['qty_replaced']);
        $this->assertSame('20.0000', $retCall['payload']['items_progress'][0]['qty_replaced_base']);
    }

    public function testValidationRulesVal093Val094Val095Val095bAndVal086(): void
    {
        $h = $this->createHarness();

        // 1. VAL-095: Trying to pick WH-FG batch belonging to SO #99 for DO #1 (SO #1)
        try {
            $h['service']->postDispatch(
                1,
                [
                    'allocations' => [
                        [
                            'delivery_order_item_id' => 101,
                            'location_id'            => 30,
                            'batch_id'               => 49, // belongs to SO #99
                            'qty_picked'             => '960.0000',
                        ],
                    ],
                ],
                6,
                'idem-val-095'
            );
            $this->fail('Expected VAL-095 when picking WH-FG stock locked to another SO');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-095', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // 2. VAL-094: Exceeding rack/batch balance
        try {
            $h['service']->postDispatch(
                1,
                [
                    'allocations' => [
                        [
                            'delivery_order_item_id' => 101,
                            'location_id'            => 30,
                            'batch_id'               => 40, // only 500 available
                            'qty_picked'             => '960.0000',
                        ],
                    ],
                ],
                6,
                'idem-val-094'
            );
            $this->fail('Expected VAL-094 when qty_picked exceeds balance');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-094', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // 3. VAL-095b: SUM(qty_picked) !== qty_delivered_base
        try {
            $h['service']->postDispatch(
                1,
                [
                    'allocations' => [
                        [
                            'delivery_order_item_id' => 101,
                            'location_id'            => 30,
                            'batch_id'               => 40,
                            'qty_picked'             => '500.0000',
                        ],
                        [
                            'delivery_order_item_id' => 101,
                            'location_id'            => 31,
                            'batch_id'               => 41,
                            'qty_picked'             => '400.0000', // total 900 != 960
                        ],
                    ],
                ],
                6,
                'idem-val-095b'
            );
            $this->fail('Expected VAL-095b when sum of qty_picked != qty_delivered_base');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-095b', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // 4. VAL-002: qty_picked <= 0
        try {
            $h['service']->postDispatch(
                3,
                [
                    'allocations' => [
                        [
                            'delivery_order_item_id' => 103,
                            'location_id'            => 30,
                            'batch_id'               => 42,
                            'qty_picked'             => '0',
                        ],
                    ],
                ],
                6,
                'idem-val-002'
            );
            $this->fail('Expected VAL-002 when qty_picked <= 0');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // 5. VAL-093: Already Kirim/Diterima
        try {
            $h['service']->postDispatch(
                4, // status = Kirim
                [
                    'allocations' => [
                        [
                            'delivery_order_item_id' => 104,
                            'location_id'            => 30,
                            'batch_id'               => 40,
                            'qty_picked'             => '40.0000',
                        ],
                    ],
                ],
                6,
                'idem-val-093'
            );
            $this->fail('Expected VAL-093 when DO is already Kirim');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-093', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }

        // 6. VAL-086: Duplicate Idempotency-Key after successful dispatch
        $h['service']->postDispatch(
            3,
            [
                'allocations' => [
                    [
                        'delivery_order_item_id' => 103,
                        'location_id'            => 30,
                        'batch_id'               => 42,
                        'qty_picked'             => '20.0000',
                    ],
                ],
            ],
            6,
            'idem-unique-key-3'
        );

        try {
            $h['service']->postDispatch(
                1,
                [
                    'allocations' => [
                        [
                            'delivery_order_item_id' => 101,
                            'location_id'            => 30,
                            'batch_id'               => 40,
                            'qty_picked'             => '500.0000',
                        ],
                    ],
                ],
                6,
                'idem-unique-key-3'
            );
            $this->fail('Expected VAL-086 on duplicate Idempotency-Key');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-086', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }
    }

    public function testRollbackOnDownstreamServiceFailure(): void
    {
        $h = $this->createHarness(['failSoProgress' => true]);

        try {
            $h['service']->postDispatch(
                3,
                [
                    'allocations' => [
                        [
                            'delivery_order_item_id' => 103,
                            'location_id'            => 30,
                            'batch_id'               => 42,
                            'qty_picked'             => '20.0000',
                        ],
                    ],
                ],
                6,
                'idem-fail-so'
            );
            $this->fail('Expected failure from API-05 to bubble and trigger rollback');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-004', $e->getErrorCode());
            $this->assertSame(0, $h['db']->commits);
            $this->assertSame(1, $h['db']->rollbacks);
        }
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function createHarness(array $options = []): array
    {
        $db        = new DispatchTestDbConnection();
        $stockRepo = new DispatchTestStockMutationRepo($db);
        $stockMut  = new StockMutationService($stockRepo);

        $auditLogs = [];
        $auditLog  = new class ($auditLogs, $db) implements AuditLogServiceInterface {
            /** @var array<int, array<string, mixed>> */
            public array $logs;

            public function __construct(array &$logs, private DispatchTestDbConnection $db)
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
                'id'               => 1,
                'do_number'        => 'DO-202612-0001',
                'do_type'          => 'REGULER',
                'sales_order_id'   => 1,
                'so_number'        => 'SO-202612-0001',
                'customer_id'      => 1,
                'customer_name'    => 'PT Sumber Makmur Jaya',
                'sales_return_id'  => null,
                'return_number'    => null,
                'is_billable'      => true,
                'status'           => 'Siap Kirim',
                'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya',
                'delivery_notes'   => null,
                'dispatched_at'    => null,
                'created_at'       => '2026-12-15 08:00:00+07',
                'items'            => [
                    [
                        'id'                         => 101,
                        'delivery_order_item_id'     => 101,
                        'delivery_order_id'          => 1,
                        'sales_order_item_id'        => 1,
                        'item_id'                    => 1,
                        'item_code'                  => 'FG-KTG-ORI',
                        'item_name'                  => 'Keripik Kentang Original 100g',
                        'unit_id'                    => 6,
                        'unit_code'                  => 'DUS',
                        'base_unit_code'             => 'PCS',
                        'conversion_factor_snapshot' => '40.0000',
                        'qty_delivered'              => '24.0000',
                        'qty_delivered_base'         => '960.0000',
                    ],
                ],
            ],
            2 => [
                'id'               => 2,
                'do_number'        => 'DO-REJ-202612-0001',
                'do_type'          => 'REJECT',
                'sales_order_id'   => 2,
                'so_number'        => 'SO-REJ-202612-0001',
                'customer_id'      => 2,
                'customer_name'    => 'CV Berkah Pakan Ternak',
                'sales_return_id'  => null,
                'return_number'    => null,
                'is_billable'      => true,
                'status'           => 'Siap Kirim',
                'shipping_address' => 'Jl. Raya Krian No. 12, Sidoarjo',
                'delivery_notes'   => null,
                'dispatched_at'    => null,
                'created_at'       => '2026-12-15 08:30:00+07',
                'items'            => [
                    [
                        'id'                         => 102,
                        'delivery_order_item_id'     => 102,
                        'delivery_order_id'          => 2,
                        'sales_order_item_id'        => 2,
                        'item_id'                    => 1,
                        'item_code'                  => 'FG-KTG-ORI',
                        'item_name'                  => 'Keripik Kentang Original 100g',
                        'unit_id'                    => 6,
                        'unit_code'                  => 'DUS',
                        'base_unit_code'             => 'PCS',
                        'conversion_factor_snapshot' => '40.0000',
                        'qty_delivered'              => '1.0000',
                        'qty_delivered_base'         => '40.0000',
                    ],
                ],
            ],
            3 => [
                'id'               => 3,
                'do_number'        => 'DO-202612-0002',
                'do_type'          => 'PENGGANTI',
                'sales_order_id'   => 1,
                'so_number'        => 'SO-202612-0001',
                'customer_id'      => 1,
                'customer_name'    => 'PT Sumber Makmur Jaya',
                'sales_return_id'  => 1,
                'return_number'    => 'RET-202612-0001',
                'is_billable'      => false,
                'status'           => 'Siap Kirim',
                'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya',
                'delivery_notes'   => null,
                'dispatched_at'    => null,
                'created_at'       => '2026-12-15 09:00:00+07',
                'items'            => [
                    [
                        'id'                         => 103,
                        'delivery_order_item_id'     => 103,
                        'delivery_order_id'          => 3,
                        'sales_order_item_id'        => 1,
                        'item_id'                    => 1,
                        'item_code'                  => 'FG-KTG-ORI',
                        'item_name'                  => 'Keripik Kentang Original 100g',
                        'unit_id'                    => 1,
                        'unit_code'                  => 'PCS',
                        'base_unit_code'             => 'PCS',
                        'conversion_factor_snapshot' => '1.0000',
                        'qty_delivered'              => '20.0000',
                        'qty_delivered_base'         => '20.0000',
                    ],
                ],
            ],
            4 => [
                'id'               => 4,
                'do_number'        => 'DO-202612-0000',
                'do_type'          => 'REGULER',
                'sales_order_id'   => 1,
                'so_number'        => 'SO-202612-0001',
                'customer_id'      => 1,
                'customer_name'    => 'PT Sumber Makmur Jaya',
                'sales_return_id'  => null,
                'return_number'    => null,
                'is_billable'      => true,
                'status'           => 'Kirim',
                'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya',
                'delivery_notes'   => null,
                'dispatched_at'    => '2026-12-14 14:00:00+07',
                'created_at'       => '2026-12-14 13:00:00+07',
                'items'            => [
                    [
                        'id'                         => 104,
                        'delivery_order_item_id'     => 104,
                        'delivery_order_id'          => 4,
                        'sales_order_item_id'        => 1,
                        'item_id'                    => 1,
                        'item_code'                  => 'FG-KTG-ORI',
                        'item_name'                  => 'Keripik Kentang Original 100g',
                        'unit_id'                    => 6,
                        'unit_code'                  => 'DUS',
                        'base_unit_code'             => 'PCS',
                        'conversion_factor_snapshot' => '40.0000',
                        'qty_delivered'              => '1.0000',
                        'qty_delivered_base'         => '40.0000',
                    ],
                ],
            ],
        ];

        $doStatusMap = [1 => 'Siap Kirim', 2 => 'Siap Kirim', 3 => 'Siap Kirim', 4 => 'Kirim'];

        $doQuery = new class ($dos, $doStatusMap) implements DeliveryOrderQueryServiceInterface {
            public function __construct(private array $dos, private array &$statusMap)
            {
            }

            public function listByStatus(array $filter = []): array
            {
                $statuses = $filter['status'] ?? null;
                $allowed  = $statuses === null
                    ? null
                    : (is_array($statuses) ? $statuses : explode(',', (string) $statuses));

                $out = [];
                foreach ($this->dos as $id => $do) {
                    $curStatus = $this->statusMap[$id] ?? $do['status'];
                    if ($allowed !== null && ! in_array($curStatus, $allowed, true)) {
                        continue;
                    }
                    $do['status'] = $curStatus;
                    $out[]        = $do;
                }

                return $out;
            }

            public function getById(int $doId): array
            {
                if (! isset($this->dos[$doId])) {
                    throw DomainValidationException::notFound('VAL-004', 'Delivery Order tidak ditemukan.');
                }
                $do           = $this->dos[$doId];
                $do['status'] = $this->statusMap[$doId] ?? $do['status'];

                return $do;
            }
        };

        $dispatchCalls = [];
        $doDispatch    = new class ($dispatchCalls, $doStatusMap) implements DeliveryOrderDispatchServiceInterface {
            public function __construct(private array &$calls, private array &$statusMap)
            {
            }

            public function markDispatched(int $doId, array $payload, ?string $idempotencyKey = null): array
            {
                $this->calls[]            = ['do_id' => $doId, 'payload' => $payload];
                $this->statusMap[$doId]   = 'Kirim';

                return [
                    'delivery_order_id' => $doId,
                    'status'            => 'Kirim',
                    'new_status'        => 'Kirim',
                    'dispatched_at'     => $payload['dispatched_at'] ?? '2026-12-15 10:00:00+07',
                ];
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
                    throw DomainValidationException::notFound('VAL-004', 'Simulated API-05 failure');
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
                    'id'            => $retId,
                    'return_number' => 'RET-202612-0001',
                    'status'        => 'Replacement In Progress',
                    'items'         => [
                        [
                            'id'                         => 501,
                            'sales_return_item_id'       => 501,
                            'sales_order_item_id'        => 1,
                            'item_id'                    => 1,
                            'conversion_factor_snapshot' => '1.0000',
                            'qty_return'                 => '20.0000',
                            'qty_return_base'            => '20.0000',
                            'qty_received_defect'        => '20.0000',
                            'qty_received_defect_base'   => '20.0000',
                            'qty_replaced'               => '0.0000',
                            'qty_replaced_base'          => '0.0000',
                        ],
                    ],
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

                return [
                    'sales_return_id' => $retId,
                    'new_status'      => (string) ($payload['target_status'] ?? 'Completed'),
                    'status'          => (string) ($payload['target_status'] ?? 'Completed'),
                ];
            }
        };

        $stockBalanceQuery = new class ($db) implements StockBalanceQueryServiceInterface {
            public function __construct(private DispatchTestDbConnection $db)
            {
            }

            public function getAvailableBalances(array $filter = []): array
            {
                $whCode = (string) ($filter['warehouse_code'] ?? '');
                $itemId = (int) ($filter['item_id'] ?? 0);
                $soId   = isset($filter['sales_order_id']) ? (int) $filter['sales_order_id'] : null;
                $disp   = isset($filter['reject_disposition']) ? (string) $filter['reject_disposition'] : null;

                $details  = [];
                $totalQty = '0.0000';

                foreach ($this->db->stockBalances as $bal) {
                    $wh = $this->db->warehouses[$bal['warehouse_id']] ?? null;
                    $b  = $this->db->batches[$bal['batch_id']] ?? null;
                    $l  = $this->db->locations[$bal['location_id']] ?? null;
                    if ($wh === null || $b === null || $l === null) {
                        continue;
                    }
                    if ($whCode !== '' && $wh['code'] !== $whCode) {
                        continue;
                    }
                    if ($itemId > 0 && (int) $bal['item_id'] !== $itemId) {
                        continue;
                    }
                    if ($soId !== null && (int) ($bal['sales_order_id'] ?? 0) !== $soId) {
                        continue;
                    }
                    if ($disp !== null && (string) ($b['reject_disposition'] ?? '') !== $disp) {
                        continue;
                    }
                    if (bccomp((string) $bal['qty_on_hand'], '0.0000', 4) <= 0) {
                        continue;
                    }

                    $totalQty  = bcadd($totalQty, (string) $bal['qty_on_hand'], 4);
                    $details[] = [
                        'balance_id'         => $bal['id'],
                        'item_id'            => $bal['item_id'],
                        'warehouse_id'       => $bal['warehouse_id'],
                        'warehouse_code'     => $wh['code'],
                        'location_id'        => $bal['location_id'],
                        'location_code'      => $l['code'],
                        'location_name'      => $l['name'],
                        'batch_id'           => $bal['batch_id'],
                        'batch_number'       => $b['batch_number'],
                        'expired_date'       => $b['expired_date'],
                        'reject_disposition' => $b['reject_disposition'],
                        'sales_order_id'     => $bal['sales_order_id'],
                        'qty_on_hand'        => $bal['qty_on_hand'],
                    ];
                }

                usort($details, static fn (array $a, array $b): int => strcmp((string) $a['expired_date'], (string) $b['expired_date']));

                return [
                    'warehouse_code'    => $whCode,
                    'item_id'           => $itemId,
                    'total_qty_on_hand' => $totalQty,
                    'details'           => $details,
                ];
            }
        };

        $dispatchTrace = new class ($db) implements DispatchTraceServiceInterface {
            public function __construct(private DispatchTestDbConnection $db)
            {
            }

            public function getByDeliveryOrder(int $deliveryOrderId): array
            {
                return array_values(array_filter(
                    $this->db->doAllocations,
                    static fn (array $a): bool => (int) $a['delivery_order_id'] === $deliveryOrderId
                ));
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
            'auditLogs'       => &$auditLogs,
            'doStatusMap'     => &$doStatusMap,
            'dispatchCalls'   => &$dispatchCalls,
            'soProgressCalls' => &$soProgressCalls,
            'retStateCalls'   => &$retStateCalls,
        ];
    }
}

final class DispatchTestStockMutationRepo implements StockMutationRepositoryInterface
{
    public array $ledger = [];
    private int $balSeq  = 500;
    private int $ledSeq  = 1;

    public function __construct(private DispatchTestDbConnection $db)
    {
    }

    public function transBegin(): void
    {
    }

    public function transCommit(): void
    {
    }

    public function transRollback(): void
    {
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
        $this->db->stockBalances[$id] = [
            'id'             => $id,
            'item_id'        => $itemId,
            'warehouse_id'   => $warehouseId,
            'location_id'    => $locationId,
            'batch_id'       => $batchId,
            'sales_order_id' => $salesOrderId,
            'qty_on_hand'    => '0.0000',
        ];

        return $this->db->stockBalances[$id];
    }

    public function lockBalanceForOut(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): ?array
    {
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
            if ((int) $sb['item_id'] === $itemId
                && (int) $sb['warehouse_id'] === $warehouseId
                && (int) $sb['location_id'] === $locationId
                && (int) $sb['batch_id'] === $batchId
                && $sb['sales_order_id'] === $salesOrderId
            ) {
                return $sb;
            }
        }

        return null;
    }
}

final class DispatchTestDbConnection extends BaseConnection
{
    public int $commits     = 0;
    public int $rollbacks   = 0;
    public array $auditLogs = [];
    public array $doAllocations = [];
    private int $allocSeq   = 1;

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
        49 => ['id' => 49, 'batch_number' => 'BTH-FG-202612-099', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-09', 'reject_disposition' => 'NONE'],
        50 => ['id' => 50, 'batch_number' => 'BTH-DEF-202612-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-03', 'reject_disposition' => 'SIAP_JUAL_REJECT'],
        51 => ['id' => 51, 'batch_number' => 'BTH-DEF-202612-002', 'item_id' => 1, 'source_type' => 'RETURN_RECEIPT', 'expired_date' => '2027-06-04', 'reject_disposition' => 'NONE'],
    ];

    public array $stockBalances = [
        1 => ['id' => 1, 'item_id' => 1, 'warehouse_id' => 3, 'location_id' => 30, 'batch_id' => 40, 'sales_order_id' => 1, 'qty_on_hand' => '500.0000'],
        2 => ['id' => 2, 'item_id' => 1, 'warehouse_id' => 3, 'location_id' => 31, 'batch_id' => 41, 'sales_order_id' => 1, 'qty_on_hand' => '600.0000'],
        3 => ['id' => 3, 'item_id' => 1, 'warehouse_id' => 3, 'location_id' => 30, 'batch_id' => 42, 'sales_order_id' => 1, 'qty_on_hand' => '20.0000'],
        4 => ['id' => 4, 'item_id' => 1, 'warehouse_id' => 3, 'location_id' => 30, 'batch_id' => 49, 'sales_order_id' => 99, 'qty_on_hand' => '1000.0000'],
        5 => ['id' => 5, 'item_id' => 1, 'warehouse_id' => 4, 'location_id' => 40, 'batch_id' => 50, 'sales_order_id' => null, 'qty_on_hand' => '40.0000'],
        6 => ['id' => 6, 'item_id' => 1, 'warehouse_id' => 4, 'location_id' => 40, 'batch_id' => 51, 'sales_order_id' => null, 'qty_on_hand' => '40.0000'],
    ];

    public function __construct()
    {
        parent::__construct(['database' => 'test_stub', 'DBDriver' => 'Postgre']);
    }

    public function transBegin(bool $testMode = false): bool
    {
        return true;
    }

    public function transCommit(): bool
    {
        $this->commits++;

        return true;
    }

    public function transRollback(): bool
    {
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
                if (($log['domain_code'] ?? '') === $domain
                    && ($log['action'] ?? '') === $action
                    && (($log['payload']['idempotency_key'] ?? '') === $key)
                ) {
                    return $this->makeResult([['id' => 1]]);
                }
            }

            return $this->makeResult([]);
        }

        if (str_contains($sql, 'FROM warehouses WHERE code = ?')) {
            $code = (string) ($binds[0] ?? '');
            foreach ($this->warehouses as $w) {
                if ($w['code'] === $code) {
                    return $this->makeResult([$w]);
                }
            }

            return $this->makeResult([]);
        }

        if (str_contains($sql, 'FROM do_dispatch_allocations WHERE delivery_order_id = ?')) {
            $doId = (int) ($binds[0] ?? 0);
            foreach ($this->doAllocations as $a) {
                if ((int) $a['delivery_order_id'] === $doId) {
                    return $this->makeResult([['id' => $a['id']]]);
                }
            }

            return $this->makeResult([]);
        }

        if (str_contains($sql, 'FROM warehouse_locations WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return $this->makeResult(isset($this->locations[$id]) ? [$this->locations[$id]] : []);
        }

        if (str_contains($sql, 'FROM batches WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return $this->makeResult(isset($this->batches[$id]) ? [$this->batches[$id]] : []);
        }

        if (str_contains($sql, 'FROM stock_balances') && str_contains($sql, 'sales_order_id <> ?')) {
            $itemId = (int) $binds[0];
            $whId   = (int) $binds[1];
            $locId  = (int) $binds[2];
            $bId    = (int) $binds[3];
            $expSo  = (int) $binds[4];
            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['item_id'] === $itemId
                    && (int) $sb['warehouse_id'] === $whId
                    && (int) $sb['location_id'] === $locId
                    && (int) $sb['batch_id'] === $bId
                    && $sb['sales_order_id'] !== null
                    && (int) $sb['sales_order_id'] !== $expSo
                    && bccomp((string) $sb['qty_on_hand'], '0.0000', 4) > 0
                ) {
                    return $this->makeResult([['id' => $sb['id']]]);
                }
            }

            return $this->makeResult([]);
        }

        if (str_contains($sql, 'FROM stock_balances') && str_contains($sql, 'FOR UPDATE')) {
            $itemId = (int) $binds[0];
            $whId   = (int) $binds[1];
            $locId  = (int) $binds[2];
            $bId    = (int) $binds[3];
            $soId   = str_contains($sql, 'sales_order_id IS NULL') ? null : (int) $binds[4];

            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['item_id'] === $itemId
                    && (int) $sb['warehouse_id'] === $whId
                    && (int) $sb['location_id'] === $locId
                    && (int) $sb['batch_id'] === $bId
                    && $sb['sales_order_id'] === $soId
                ) {
                    return $this->makeResult([$sb]);
                }
            }

            return $this->makeResult([]);
        }

        if (str_contains($sql, 'INSERT INTO do_dispatch_allocations')) {
            $id                    = $this->allocSeq++;
            $this->doAllocations[] = [
                'id'                     => $id,
                'delivery_order_id'      => (int) $binds[0],
                'delivery_order_item_id' => (int) $binds[1],
                'item_id'                => (int) $binds[2],
                'warehouse_id'           => (int) $binds[3],
                'location_id'            => (int) $binds[4],
                'batch_id'               => (int) $binds[5],
                'sales_order_id'         => $binds[6] !== null ? (int) $binds[6] : null,
                'qty_picked'             => $binds[7],
                'dispatched_by'          => (int) $binds[8],
                'dispatched_at'          => $binds[9],
            ];

            return $this->makeResult([['id' => $id]]);
        }

        return $this->makeResult([]);
    }

    /** @param list<array<string, mixed>> $rows */
    private function makeResult(array $rows): BaseResult
    {
        return new class ($rows) extends BaseResult {
            /** @param list<array<string, mixed>> $rows */
            public function __construct(private array $rows)
            {
            }

            public function getNumRows(): int
            {
                return count($this->rows);
            }

            protected function fetchAssoc()
            {
                return false;
            }

            protected function fetchObject(string $className = 'stdClass')
            {
                return false;
            }

            public function getFieldData(): array
            {
                return [];
            }

            public function getFieldCount(): int
            {
                return 0;
            }

            public function getFieldNames(): array
            {
                return [];
            }

            public function dataSeek(int $n = 0): bool
            {
                return true;
            }

            public function freeResult(): void
            {
            }

            public function getResultArray(): array
            {
                return $this->rows;
            }

            public function getRowArray(?int $n = 0): ?array
            {
                return $this->rows[$n ?? 0] ?? null;
            }
        };
    }

    public function initialize(): bool
    {
        return true;
    }

    public function connect(bool $persistent = false)
    {
        return $this;
    }

    public function reconnect()
    {
        return true;
    }

    protected function _close(): void
    {
    }

    public function setDatabase(string $databaseName): bool
    {
        return true;
    }

    public function getVersion(): string
    {
        return '18.0';
    }

    protected function execute(string $sql)
    {
        return true;
    }

    public function affectedRows(): int
    {
        return 1;
    }

    public function error(): array
    {
        return ['code' => 0, 'message' => ''];
    }

    public function insertID()
    {
        return 0;
    }

    protected function _listTables(bool $constrainByPrefix = false, ?string $tableName = null): array
    {
        return [];
    }

    protected function _listColumns($table = ''): array
    {
        return [];
    }

    protected function _fieldData(string $table): array
    {
        return [];
    }

    protected function _indexData(string $table): array
    {
        return [];
    }

    protected function _foreignKeyData(string $table): array
    {
        return [];
    }

    protected function _transBegin(): bool
    {
        return true;
    }

    protected function _transCommit(): bool
    {
        return true;
    }

    protected function _transRollback(): bool
    {
        return true;
    }
}

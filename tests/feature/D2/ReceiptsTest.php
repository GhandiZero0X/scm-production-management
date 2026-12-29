<?php

declare(strict_types=1);

namespace Tests\Feature\D2;

use App\Contracts\D1\SalesOrderProgressServiceInterface;
use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\D1\SalesReturnStateServiceInterface;
use App\Contracts\D2\DispatchTraceServiceInterface;
use App\Contracts\D3\ProAllocationServiceInterface;
use App\Contracts\D4\InspectionReportQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D2\Services\IrReceiptPostingService;
use App\Modules\D2\Services\ReturnReceiptPostingService;
use App\Modules\D2\Services\StockMutationService;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\D2\AbstractFakeDbConnection;
use Tests\Support\D2\InMemorySequenceService;
use Tests\Support\D2\TestDbResult;

/**
 * Automated tests for IR Receipt & Return Receipt:
 * - TC-D2-09-1..09-2 (IR Accepted->WH-FG locked so_id, Rejected->WH-DEFECT, Hold never posted, Hold Resolution)
 * - TC-D2-10-1..10-2 (Alokasi priority_order pada PRO konsolidasi & hold release fulfillment)
 * - TC-D2-11-1..11-4 (Return Receipt -> WH-DEFECT, API-05 DECREASE, API-07 status, VAL-086..VAL-090)
 */
final class ReceiptsTest extends CIUnitTestCase
{
    private const CLOCK_DATE = '2026-12-15';

    public function testTcD2091IrReceiptPostsAcceptedToWhFgAndRejectedToWhDefectWithoutPostingHold(): void
    {
        $h = $this->createHarness();

        // VAL-087: client tampering with expired_date different from locked pro_results.expired_date
        try {
            $h['irPosting']->postIrReceipt([
                'inspection_report_id' => 10,
                'receipt_date'         => self::CLOCK_DATE,
                'expired_date'         => '2027-07-01',
                'fg_locations'         => [1 => 6, 2 => 6],
                'defect_location_id'   => 8,
            ], 6, 'idem-tc-09-1-tamper');
            $this->fail('Expected VAL-087 when client tampers with locked expired_date');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-087', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // VAL-087: official pro_results.expired_date <= receipt_date rejected
        try {
            $h['irPosting']->postIrReceipt([
                'inspection_report_id' => 10,
                'receipt_date'         => '2027-06-15',
                'fg_locations'         => [1 => 6, 2 => 6],
                'defect_location_id'   => 8,
            ], 6, 'idem-tc-09-1-exp');
            $this->fail('Expected VAL-087 when official expired_date <= receipt_date');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-087', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Valid IR #10: Accepted=900, Hold=50, Rejected=50 (official expired_date locked from pro_results)
        $res = $h['irPosting']->postIrReceipt([
            'inspection_report_id' => 10,
            'receipt_date'         => self::CLOCK_DATE,
            'fg_locations'         => [1 => 6, 2 => 6],
            'defect_location_id'   => 8,
        ], 6, 'idem-tc-09-1-ok');

        $this->assertSame('IRR-RCV-202612-0001', $res['ir_receipt_number']);
        $this->assertSame('900.0000', $res['qty_accepted_posted']);
        $this->assertSame('50.0000', $res['qty_rejected_posted']);
        $this->assertSame('2027-06-15', $res['expired_date']);
        foreach ($h['db']->irReceiptItems as $ri) {
            $this->assertSame('2027-06-15', $ri['expired_date']);
        }

        // Total stock ledger IN = 950 (50 Hold is NEVER posted)
        $sumIn = '0.0000';
        foreach ($h['db']->stockLedgers as $sl) {
            $sumIn = bcadd($sumIn, (string) $sl['qty_change'], 4);
        }
        $this->assertSame('950.0000', $sumIn);

        // Duplicate initial IR -> VAL-086 (409)
        try {
            $h['irPosting']->postIrReceipt([
                'inspection_report_id' => 10,
                'receipt_date'         => self::CLOCK_DATE,
                'expired_date'         => '2027-06-15',
                'fg_locations'         => [1 => 6, 2 => 6],
                'defect_location_id'   => 8,
            ], 6, 'idem-tc-09-1-dup');
            $this->fail('Expected VAL-086 on duplicate IR posting');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-086', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }
    }

    public function testTcD2092IrReceiptPostsHoldResolutionReleaseAcceptedAndConfirmRejected(): void
    {
        $h = $this->createHarness();

        // Release Accepted 50 PCS (hold_resolution_id = 20)
        $resRelease = $h['irPosting']->postIrReceipt([
            'inspection_report_id' => 10,
            'hold_resolution_id'   => 20,
            'receipt_date'         => self::CLOCK_DATE,
            'expired_date'         => '2027-06-15',
            'fg_location_id'       => 6,
        ], 6, 'idem-tc-09-2-rel');

        $this->assertSame(20, $resRelease['hold_resolution_id']);
        $this->assertSame('50.0000', $resRelease['qty_accepted_posted']);
        $this->assertSame('0.0000', $resRelease['qty_rejected_posted']);

        // Confirm Rejected 30 PCS (hold_resolution_id = 21) -> goes to WH-DEFECT (sales_order_id = NULL)
        $resConfirm = $h['irPosting']->postIrReceipt([
            'inspection_report_id' => 10,
            'hold_resolution_id'   => 21,
            'receipt_date'         => self::CLOCK_DATE,
            'expired_date'         => '2027-06-15',
            'defect_location_id'   => 8,
        ], 6, 'idem-tc-09-2-conf');

        $this->assertSame(21, $resConfirm['hold_resolution_id']);
        $this->assertSame('0.0000', $resConfirm['qty_accepted_posted']);
        $this->assertSame('30.0000', $resConfirm['qty_rejected_posted']);
        $lastItem = $h['db']->irReceiptItems[count($h['db']->irReceiptItems) - 1];
        $this->assertSame('REJECTED', $lastItem['qc_category']);
        $this->assertNull($lastItem['sales_order_id']);
        $this->assertSame(4, $lastItem['warehouse_id']);
    }

    public function testTcD2101ConsolidatedProAllocatesAcceptedByPriorityOrderFifoSo(): void
    {
        $h = $this->createHarness();

        // PRO #10 has SO #1 (priority_order 1, qty_allocated 600) & SO #2 (priority_order 2, qty_allocated 400)
        // Accepted = 900 (< 1000 target) -> SO #1 gets 600 (100% fulfilled), SO #2 gets 300 (short 100)
        $h['irPosting']->postIrReceipt([
            'inspection_report_id' => 10,
            'receipt_date'         => self::CLOCK_DATE,
            'expired_date'         => '2027-06-15',
            'fg_locations'         => [1 => 6, 2 => 6],
            'defect_location_id'   => 8,
        ], 6, 'idem-tc-10-1');

        $this->assertSame(1, $h['db']->irReceiptItems[0]['sales_order_id']);
        $this->assertSame('600.0000', $h['db']->irReceiptItems[0]['qty_received']);
        $this->assertSame(2, $h['db']->irReceiptItems[1]['sales_order_id']);
        $this->assertSame('300.0000', $h['db']->irReceiptItems[1]['qty_received']);

        $this->assertSame('600.0000', $h['db']->proAllocations[10][0]['qty_fulfilled']);
        $this->assertSame('300.0000', $h['db']->proAllocations[10][1]['qty_fulfilled']);
    }

    public function testTcD2102HoldReleaseFulfillsRemainingPriorityOrderWithoutExceedingAllocated(): void
    {
        $h = $this->createHarness();

        // Step 1: initial IR fills SO #1=600, SO #2=300
        $h['irPosting']->postIrReceipt([
            'inspection_report_id' => 10,
            'receipt_date'         => self::CLOCK_DATE,
            'expired_date'         => '2027-06-15',
            'fg_locations'         => [1 => 6, 2 => 6],
            'defect_location_id'   => 8,
        ], 6, 'idem-tc-10-2-init');

        // Step 2: Hold Release 50 PCS -> SO #1 is already full (600/600), so all 50 goes to SO #2 (350/400)
        $h['irPosting']->postIrReceipt([
            'inspection_report_id' => 10,
            'hold_resolution_id'   => 20,
            'receipt_date'         => self::CLOCK_DATE,
            'expired_date'         => '2027-06-15',
            'fg_location_id'       => 6,
        ], 6, 'idem-tc-10-2-hold');

        $lastFg = $h['db']->irReceiptItems[count($h['db']->irReceiptItems) - 1];
        $this->assertSame('ACCEPTED', $lastFg['qc_category']);
        $this->assertSame(2, $lastFg['sales_order_id']);
        $this->assertSame('50.0000', $lastFg['qty_received']);
        $this->assertSame('600.0000', $h['db']->proAllocations[10][0]['qty_fulfilled']);
        $this->assertSame('350.0000', $h['db']->proAllocations[10][1]['qty_fulfilled']);
    }

    public function testTcD2111ReturnReceiptPostsToWhDefectDecreasesSoAndUpdatesReturnStatus(): void
    {
        $h = $this->createHarness();

        $posted = $h['returnPosting']->postReturnReceipt([
            'sales_return_id' => 30,
            'warehouse_code'  => 'WH-DEFECT',
            'receipt_date'    => self::CLOCK_DATE,
            'notes'           => '20 pcs kemasan bocor diterima',
            'items'           => [
                [
                    'sales_return_item_id' => 301,
                    'qty_received'         => '20.0000',
                    'location_id'          => 8,
                    'source_batch_id'      => 201,
                    'expired_date'         => '2027-06-04',
                ],
            ],
        ], 6, 'idem-tc-11-1');

        $this->assertSame('RR-202612-0001', $posted['rr_number']);
        $this->assertSame('WH-DEFECT', $posted['warehouse_code']);
        $this->assertSame('Replacement In Progress', $posted['return_status']);
        $this->assertSame(201, $posted['items'][0]['source_batch_id']);

        $newBatchId = $posted['items'][0]['batch_id'];
        $this->assertSame('RETURN_RECEIPT', $h['db']->batches[$newBatchId]['source_type']);
        $this->assertSame('2027-06-04', $h['db']->batches[$newBatchId]['expired_date']);

        $this->assertCount(1, $h['db']->stockLedgers);
        $this->assertSame('RETURN_RECEIPT', $h['db']->stockLedgers[0]['reference_type']);
        $this->assertSame(4, $h['db']->stockLedgers[0]['warehouse_id']);
        $this->assertNull($h['db']->stockLedgers[0]['sales_order_id']);

        $this->assertCount(1, $h['soProgressCalls']);
        $this->assertSame('DECREASE', $h['soProgressCalls'][0]['payload']['direction']);
        $this->assertSame('20.0000', $h['soProgressCalls'][0]['payload']['items'][0]['qty_delta_base']);

        $this->assertCount(1, $h['retStateCalls']);
        $this->assertSame('Replacement In Progress', $h['retStateCalls'][0]['payload']['target_status']);
    }

    public function testTcD2112ReturnReceiptRejectsNonApprovedAndDuplicatePosting(): void
    {
        $h = $this->createHarness();

        // Non-Approved RET (#31 Pending QC) -> VAL-088
        try {
            $h['returnPosting']->postReturnReceipt([
                'sales_return_id' => 31,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => self::CLOCK_DATE,
                'items'           => [['sales_return_item_id' => 302, 'qty_received' => '10', 'location_id' => 8, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-tc-11-2-nonapp');
            $this->fail('Expected VAL-088 for Pending QC RET');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-088', $e->getErrorCode());
        }

        // First Approved RET #30 succeeds
        $h['returnPosting']->postReturnReceipt([
            'sales_return_id' => 30,
            'warehouse_code'  => 'WH-DEFECT',
            'receipt_date'    => self::CLOCK_DATE,
            'items'           => [['sales_return_item_id' => 301, 'qty_received' => '20', 'location_id' => 8, 'expired_date' => '2027-06-04']],
        ], 6, 'idem-tc-11-2-ok');

        // Duplicate -> VAL-086 (409)
        try {
            $h['returnPosting']->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => self::CLOCK_DATE,
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '20', 'location_id' => 8, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-tc-11-2-dup');
            $this->fail('Expected VAL-086 on duplicate Return Receipt');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-086', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }
    }

    public function testTcD2113ReturnReceiptRejectsInvalidQtyAndMissingExpiredDate(): void
    {
        $h = $this->createHarness();

        // qty_received > qty_return_base -> VAL-089
        try {
            $h['returnPosting']->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => self::CLOCK_DATE,
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '25', 'location_id' => 8, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-tc-11-3-qty');
            $this->fail('Expected VAL-089 when qty_received > qty_return_base');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-089', $e->getErrorCode());
        }

        // missing expired_date -> VAL-089b
        try {
            $h['returnPosting']->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => self::CLOCK_DATE,
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '10', 'location_id' => 8, 'expired_date' => '']],
            ], 6, 'idem-tc-11-3-exp');
            $this->fail('Expected VAL-089b when expired_date is missing');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-089b', $e->getErrorCode());
        }
    }

    public function testTcD2114ReturnReceiptBlocksNonWhDefectWarehouseAndLocation(): void
    {
        $h = $this->createHarness();

        try {
            $h['returnPosting']->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-FG',
                'receipt_date'    => self::CLOCK_DATE,
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '10', 'location_id' => 8, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-tc-11-4-wh');
            $this->fail('Expected VAL-090 for WH-FG');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-090', $e->getErrorCode());
        }

        try {
            $h['returnPosting']->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => self::CLOCK_DATE,
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '10', 'location_id' => 6, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-tc-11-4-loc');
            $this->fail('Expected VAL-090 for WH-FG location');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-090', $e->getErrorCode());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function createHarness(): array
    {
        $db = new ReceiptsFeatureDb();

        $auditLog = new class ($db) implements AuditLogServiceInterface {
            public function __construct(private ReceiptsFeatureDb $db)
            {
            }

            public function record(array $dto): array
            {
                $id = count($this->db->auditLogs) + 1;
                $this->db->auditLogs[] = array_merge($dto, ['id' => $id]);

                return ['log_id' => $id, 'created_at' => '2026-12-15T10:00:00+07:00'];
            }

            public function search(array $filter = []): array
            {
                return ['items' => $this->db->auditLogs, 'pagination' => ['total' => count($this->db->auditLogs)]];
            }
        };

        $sequence = new InMemorySequenceService();

        $stockRepo = new class ($db) implements StockMutationRepositoryInterface {
            public function __construct(private ReceiptsFeatureDb $db)
            {
            }

            public function transBegin(): void
            {
                $this->db->transBegin();
            }

            public function transCommit(): void
            {
                $this->db->transCommit();
            }

            public function transRollback(): void
            {
                $this->db->transRollback();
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

            public function ensureAndLockBalance(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId, string $updatedAt): array
            {
                $key = sprintf('%d|%d|%d|%d|%s', $itemId, $warehouseId, $locationId, $batchId, $salesOrderId ?? 'null');
                if (! isset($this->db->stockBalances[$key])) {
                    $this->db->stockBalances[$key] = [
                        'id' => count($this->db->stockBalances) + 1, 'item_id' => $itemId,
                        'warehouse_id' => $warehouseId, 'location_id' => $locationId,
                        'batch_id' => $batchId, 'sales_order_id' => $salesOrderId,
                        'qty_on_hand' => '0.0000', 'updated_at' => $updatedAt,
                    ];
                }

                return ['id' => (int) $this->db->stockBalances[$key]['id'], 'qty_on_hand' => (string) $this->db->stockBalances[$key]['qty_on_hand']];
            }

            public function lockBalanceForOut(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): ?array
            {
                $key = sprintf('%d|%d|%d|%d|%s', $itemId, $warehouseId, $locationId, $batchId, $salesOrderId ?? 'null');

                return isset($this->db->stockBalances[$key])
                    ? ['id' => (int) $this->db->stockBalances[$key]['id'], 'qty_on_hand' => (string) $this->db->stockBalances[$key]['qty_on_hand']]
                    : null;
            }

            public function updateBalance(int $balanceId, string $newQty, string $updatedAt): void
            {
                foreach ($this->db->stockBalances as &$sb) {
                    if ((int) $sb['id'] === $balanceId) {
                        $sb['qty_on_hand'] = $newQty;
                        $sb['updated_at']  = $updatedAt;
                    }
                }
            }

            public function insertLedger(array $row): int
            {
                $id = count($this->db->stockLedgers) + 1;
                $this->db->stockLedgers[] = array_merge($row, ['id' => $id]);

                return $id;
            }
        };

        $stockMutation = new StockMutationService($stockRepo);
        $idempotency   = new IdempotencyGuard($db);

        $irQuery = new class ($db) implements InspectionReportQueryServiceInterface {
            public function __construct(private ReceiptsFeatureDb $db)
            {
            }

            public function listOrGetEvidence(array $filter = []): array
            {
                return array_values($this->db->inspectionReports);
            }

            public function getEvidence(int $irId): array
            {
                return $this->db->inspectionReports[$irId] ?? [];
            }
        };

        $proAllocation = new class ($db) implements ProAllocationServiceInterface {
            public function __construct(private ReceiptsFeatureDb $db)
            {
            }

            public function getOrderedAllocations(int $proId): array
            {
                return [
                    'pro_id' => $proId, 'pro_number' => 'PRO-202612-0010', 'pro_type' => 'KONSOLIDASI',
                    'item_fg_id' => 1, 'qty_target' => '1000.0000',
                    'allocations' => $this->db->proAllocations[$proId] ?? [],
                ];
            }

            public function recordFulfillment(int $proId, array $payload, ?string $idempotencyKey = null): array
            {
                foreach ($payload['allocations'] ?? [] as $upd) {
                    $allocId = (int) $upd['pro_so_allocation_id'];
                    $delta   = (string) $upd['qty_fulfilled_delta'];
                    foreach ($this->db->proAllocations[$proId] as &$row) {
                        if ((int) $row['pro_so_allocation_id'] === $allocId) {
                            $row['qty_fulfilled'] = bcadd((string) $row['qty_fulfilled'], $delta, 4);
                        }
                    }
                }

                return ['pro_id' => $proId, 'updated_allocations' => $this->db->proAllocations[$proId]];
            }
        };

        $salesReturnQuery = new class ($db) implements SalesReturnQueryServiceInterface {
            public function __construct(private ReceiptsFeatureDb $db)
            {
            }

            public function listByStatus(array $filter = []): array
            {
                return array_values($this->db->salesReturns);
            }

            public function getById(int $retId): array
            {
                if (! isset($this->db->salesReturns[$retId])) {
                    return [];
                }
                $ret      = $this->db->salesReturns[$retId];
                $retItems = [];
                foreach ($this->db->salesReturnItems[$retId] ?? [] as $ri) {
                    $retItems[] = array_merge($ri, ['sales_return_item_id' => $ri['id'], 'item_code' => 'FG-KTG-ORI', 'item_name' => 'Keripik Kentang Original 100g', 'unit_code' => 'PCS']);
                }

                return array_merge($ret, ['sales_return_id' => $retId, 'do_number' => 'DO-202612-0008', 'so_number' => 'SO-202612-0001', 'customer_name' => 'PT Sumber Makmur Jaya', 'items' => $retItems]);
            }
        };

        $soProgressCalls = new \ArrayObject();
        $soProgress      = new class ($soProgressCalls) implements SalesOrderProgressServiceInterface {
            public function __construct(private \ArrayObject $calls)
            {
            }

            public function adjustProgress(int $soId, array $payload, ?string $idempotencyKey = null): array
            {
                $this->calls->append(['so_id' => $soId, 'payload' => $payload]);

                return ['sales_order_id' => $soId, 'new_status' => 'Partially Delivered', 'status' => 'Partially Delivered'];
            }
        };

        $retStateCalls = new \ArrayObject();
        $retState      = new class ($db, $retStateCalls) implements SalesReturnStateServiceInterface {
            public function __construct(private ReceiptsFeatureDb $db, private \ArrayObject $calls)
            {
            }

            public function updateStatus(int $retId, array $payload, ?string $idempotencyKey = null): array
            {
                $this->calls->append(['ret_id' => $retId, 'payload' => $payload]);
                if (isset($this->db->salesReturns[$retId])) {
                    $this->db->salesReturns[$retId]['status'] = $payload['target_status'];
                }

                return ['sales_return_id' => $retId, 'new_status' => $payload['target_status'], 'status' => $payload['target_status']];
            }
        };

        $dispatchTrace = new class ($db) implements DispatchTraceServiceInterface {
            public function __construct(private ReceiptsFeatureDb $db)
            {
            }

            public function getByDeliveryOrder(int $deliveryOrderId): array
            {
                return $this->db->dispatchTraces[$deliveryOrderId] ?? [];
            }
        };

        return [
            'db'              => $db,
            'irPosting'       => new IrReceiptPostingService($db, $sequence, $stockMutation, $auditLog, $idempotency, $irQuery, $proAllocation, self::CLOCK_DATE),
            'returnPosting'   => new ReturnReceiptPostingService($db, $sequence, $stockMutation, $auditLog, $idempotency, $salesReturnQuery, $soProgress, $retState, $dispatchTrace, self::CLOCK_DATE),
            'soProgressCalls' => $soProgressCalls,
            'retStateCalls'   => $retStateCalls,
        ];
    }
}

final class ReceiptsFeatureDb extends AbstractFakeDbConnection
{
    public int $commits = 0;
    public int $rollbacks = 0;

    /** @var array<string, mixed> */
    private array $snapshot = [];

    /** @var array<int, array<string, mixed>> */
    public array $items = [
        1 => ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang Original 100g', 'item_type' => 'FG', 'is_active' => true],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $warehouses = [
        3 => ['id' => 3, 'code' => 'WH-FG', 'name' => 'Gudang Barang Jadi', 'is_active' => true],
        4 => ['id' => 4, 'code' => 'WH-DEFECT', 'name' => 'Gudang Barang Cacat', 'is_active' => true],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $locations = [
        6 => ['id' => 6, 'warehouse_id' => 3, 'code' => 'LOC-FG-A1', 'name' => 'Rak FG A1', 'is_active' => true],
        8 => ['id' => 8, 'warehouse_id' => 4, 'code' => 'LOC-DEF-A1', 'name' => 'Rak Defect A1', 'is_active' => true],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $batches = [
        201 => ['id' => 201, 'batch_number' => 'BTH-FG-202612-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-04', 'reject_disposition' => 'NONE'],
    ];

    /** @var array<string, array<string, mixed>> */
    public array $stockBalances = [];
    /** @var list<array<string, mixed>> */
    public array $stockLedgers = [];

    /** @var array<int, array<string, mixed>> */
    public array $inspectionReports = [
        10 => ['id' => 10, 'ir_number' => 'IR-202612-0010', 'pro_result_id' => 10, 'pro_id' => 10, 'pro_number' => 'PRO-202612-0010', 'batch_number' => 'BTH-PRO-202612-0010', 'item_fg_id' => 1, 'pro_expired_date' => '2027-06-15', 'shelf_life_months_snapshot' => 6, 'qty_accepted' => '900.0000', 'qty_hold' => '50.0000', 'qty_rejected' => '50.0000'],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $holdResolutions = [
        20 => ['id' => 20, 'inspection_report_id' => 10, 'resolution_type' => 'RELEASE_ACCEPTED', 'qty_resolved' => '50.0000'],
        21 => ['id' => 21, 'inspection_report_id' => 10, 'resolution_type' => 'CONFIRM_REJECTED', 'qty_resolved' => '30.0000'],
    ];

    /** @var array<int, list<array<string, mixed>>> */
    public array $proAllocations = [
        10 => [
            ['id' => 1, 'pro_so_allocation_id' => 1, 'sales_order_id' => 1, 'so_number' => 'SO-202612-0001', 'customer_name' => 'PT A', 'priority_order' => 1, 'qty_allocated' => '600.0000', 'qty_fulfilled' => '0.0000'],
            ['id' => 2, 'pro_so_allocation_id' => 2, 'sales_order_id' => 2, 'so_number' => 'SO-202612-0002', 'customer_name' => 'PT B', 'priority_order' => 2, 'qty_allocated' => '400.0000', 'qty_fulfilled' => '0.0000'],
        ],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $irReceipts = [];
    /** @var list<array<string, mixed>> */
    public array $irReceiptItems = [];

    /** @var array<int, array<string, mixed>> */
    public array $salesReturns = [
        30 => ['id' => 30, 'return_number' => 'RET-202612-0030', 'delivery_order_id' => 8, 'sales_order_id' => 1, 'status' => 'Approved'],
        31 => ['id' => 31, 'return_number' => 'RET-202612-0031', 'delivery_order_id' => 8, 'sales_order_id' => 1, 'status' => 'Pending QC'],
    ];

    /** @var array<int, list<array<string, mixed>>> */
    public array $salesReturnItems = [
        30 => [['id' => 301, 'delivery_order_item_id' => 8, 'sales_order_item_id' => 1, 'item_id' => 1, 'conversion_factor_snapshot' => '1.0000', 'qty_return' => '20.0000', 'qty_return_base' => '20.0000']],
        31 => [['id' => 302, 'delivery_order_item_id' => 8, 'sales_order_item_id' => 1, 'item_id' => 1, 'conversion_factor_snapshot' => '1.0000', 'qty_return' => '10.0000', 'qty_return_base' => '10.0000']],
    ];

    /** @var array<int, list<array<string, mixed>>> */
    public array $dispatchTraces = [
        8 => [['delivery_order_item_id' => 8, 'item_id' => 1, 'batch_id' => 201, 'batch_number' => 'BTH-FG-202612-001', 'expired_date' => '2027-06-04']],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $returnReceipts = [];
    /** @var list<array<string, mixed>> */
    public array $returnReceiptItems = [];
    /** @var list<array<string, mixed>> */
    public array $auditLogs = [];

    private int $batchSeq = 300;
    private int $irReceiptSeq = 1;
    private int $rrSeq = 1;

    public function __construct()
    {
    }

    public function transBegin(bool $testMode = false): bool
    {
        if ($this->transDepth === 0) {
            $this->snapshot = [
                'batches' => $this->batches, 'stockBalances' => $this->stockBalances,
                'stockLedgers' => $this->stockLedgers, 'irReceipts' => $this->irReceipts,
                'irReceiptItems' => $this->irReceiptItems, 'returnReceipts' => $this->returnReceipts,
                'returnReceiptItems' => $this->returnReceiptItems, 'auditLogs' => $this->auditLogs,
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
            $this->batches            = $this->snapshot['batches'];
            $this->stockBalances      = $this->snapshot['stockBalances'];
            $this->stockLedgers       = $this->snapshot['stockLedgers'];
            $this->irReceipts         = $this->snapshot['irReceipts'];
            $this->irReceiptItems     = $this->snapshot['irReceiptItems'];
            $this->returnReceipts     = $this->snapshot['returnReceipts'];
            $this->returnReceiptItems = $this->snapshot['returnReceiptItems'];
            $this->auditLogs          = $this->snapshot['auditLogs'];
            $this->snapshot           = [];
        }
        $this->transDepth = 0;
        $this->rollbacks++;

        return true;
    }

    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
    {
        $binds = is_array($binds) ? $binds : [];

        if (str_contains($sql, 'FROM ir_receipts WHERE idempotency_key')) {
            $key = (string) ($binds[0] ?? '');
            foreach ($this->irReceipts as $r) {
                if (($r['idempotency_key'] ?? '') === $key) {
                    return new TestDbResult([['id' => $r['id']]]);
                }
            }

            return new TestDbResult([]);
        }
        if (str_contains($sql, 'FROM return_receipts WHERE idempotency_key')) {
            $key = (string) ($binds[0] ?? '');
            foreach ($this->returnReceipts as $r) {
                if (($r['idempotency_key'] ?? '') === $key) {
                    return new TestDbResult([['id' => $r['id']]]);
                }
            }

            return new TestDbResult([]);
        }
        if (str_contains($sql, 'FROM master_log_activities') && str_contains($sql, 'idempotency_key')) {
            $domain = (string) ($binds[0] ?? '');
            $action = (string) ($binds[1] ?? '');
            $key    = (string) ($binds[2] ?? '');
            foreach ($this->auditLogs as $log) {
                if (($log['domain_code'] ?? '') === $domain && ($log['action'] ?? '') === $action && (($log['payload']['idempotency_key'] ?? null) === $key)) {
                    return new TestDbResult([['id' => $log['id']]]);
                }
            }

            return new TestDbResult([]);
        }
        if (str_contains($sql, 'FROM ir_receipts WHERE inspection_report_id = ? AND hold_resolution_id IS NULL')) {
            $irId = (int) ($binds[0] ?? 0);
            foreach ($this->irReceipts as $r) {
                if ((int) $r['inspection_report_id'] === $irId && $r['hold_resolution_id'] === null) {
                    return new TestDbResult([['id' => $r['id']]]);
                }
            }

            return new TestDbResult([]);
        }
        if (str_contains($sql, 'FROM ir_receipts WHERE hold_resolution_id = ?')) {
            $hrId = (int) ($binds[0] ?? 0);
            foreach ($this->irReceipts as $r) {
                if ($r['hold_resolution_id'] !== null && (int) $r['hold_resolution_id'] === $hrId) {
                    return new TestDbResult([['id' => $r['id']]]);
                }
            }

            return new TestDbResult([]);
        }
        if (str_contains($sql, 'FROM return_receipts WHERE sales_return_id = ?')) {
            $retId = (int) ($binds[0] ?? 0);
            foreach ($this->returnReceipts as $r) {
                if ((int) $r['sales_return_id'] === $retId) {
                    return new TestDbResult([['id' => $r['id']]]);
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
        if (str_contains($sql, 'FROM warehouse_locations WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->locations[$id]) ? [$this->locations[$id]] : []);
        }
        if (str_contains($sql, 'FROM inspection_reports ir') && str_contains($sql, 'FOR UPDATE OF ir')) {
            $irId = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->inspectionReports[$irId]) ? [$this->inspectionReports[$irId]] : []);
        }
        if (str_contains($sql, 'FROM ir_hold_resolutions') && str_contains($sql, 'FOR UPDATE')) {
            $hrId = (int) ($binds[0] ?? 0);
            $irId = (int) ($binds[1] ?? 0);
            $row  = $this->holdResolutions[$hrId] ?? null;

            return new TestDbResult(($row !== null && (int) $row['inspection_report_id'] === $irId) ? [$row] : []);
        }
        if (str_contains($sql, 'FROM sales_returns') && str_contains($sql, 'FOR UPDATE')) {
            $retId = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->salesReturns[$retId]) ? [$this->salesReturns[$retId]] : []);
        }
        if (str_contains($sql, 'FROM sales_return_items sri') && str_contains($sql, 'FOR UPDATE')) {
            $retId = (int) ($binds[0] ?? 0);

            return new TestDbResult($this->salesReturnItems[$retId] ?? []);
        }
        if (str_contains($sql, 'FROM batches WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->batches[$id]) ? [$this->batches[$id]] : []);
        }
        if (str_contains($sql, 'INSERT INTO batches')) {
            $id                 = $this->batchSeq++;
            $sourceType         = str_contains($sql, "'IR_RECEIPT'") ? 'IR_RECEIPT' : 'RETURN_RECEIPT';
            $this->batches[$id] = [
                'id' => $id, 'batch_number' => $binds[0], 'item_id' => (int) $binds[1],
                'source_type' => $sourceType, 'expired_date' => $binds[2], 'reject_disposition' => 'NONE',
            ];

            return new TestDbResult([['id' => $id]]);
        }
        if (str_contains($sql, 'INSERT INTO ir_receipts')) {
            $id                    = $this->irReceiptSeq++;
            $this->irReceipts[$id] = [
                'id' => $id, 'ir_receipt_number' => $binds[0], 'inspection_report_id' => (int) $binds[1],
                'hold_resolution_id' => $binds[2] !== null ? (int) $binds[2] : null,
                'receipt_date' => $binds[3], 'idempotency_key' => $binds[4], 'posted_by' => (int) $binds[5],
            ];

            return new TestDbResult([['id' => $id]]);
        }
        if (str_contains($sql, 'INSERT INTO ir_receipt_items')) {
            $isAccepted = str_contains($sql, "'ACCEPTED'");
            $this->irReceiptItems[] = $isAccepted
                ? ['ir_receipt_id' => (int) $binds[0], 'item_id' => (int) $binds[1], 'qc_category' => 'ACCEPTED', 'sales_order_id' => (int) $binds[2], 'warehouse_id' => (int) $binds[3], 'location_id' => (int) $binds[4], 'batch_id' => (int) $binds[5], 'qty_received' => $binds[6], 'expired_date' => $binds[7]]
                : ['ir_receipt_id' => (int) $binds[0], 'item_id' => (int) $binds[1], 'qc_category' => 'REJECTED', 'sales_order_id' => null, 'warehouse_id' => (int) $binds[2], 'location_id' => (int) $binds[3], 'batch_id' => (int) $binds[4], 'qty_received' => $binds[5], 'expired_date' => $binds[6]];

            return new TestDbResult([]);
        }
        if (str_contains($sql, 'INSERT INTO return_receipts')) {
            $id                        = $this->rrSeq++;
            $this->returnReceipts[$id] = [
                'id' => $id, 'rr_number' => $binds[0], 'sales_return_id' => (int) $binds[1],
                'receipt_date' => $binds[2], 'warehouse_id' => (int) $binds[3], 'notes' => $binds[4],
                'idempotency_key' => $binds[5], 'posted_by' => (int) $binds[6],
            ];

            return new TestDbResult([['id' => $id]]);
        }
        if (str_contains($sql, 'INSERT INTO return_receipt_items')) {
            $this->returnReceiptItems[] = [
                'return_receipt_id' => (int) $binds[0], 'sales_return_item_id' => (int) $binds[1],
                'item_id' => (int) $binds[2], 'location_id' => (int) $binds[3],
                'source_batch_id' => $binds[4] !== null ? (int) $binds[4] : null,
                'batch_id' => (int) $binds[5], 'qty_received' => $binds[6], 'expired_date' => $binds[7],
            ];

            return new TestDbResult([]);
        }

        return new TestDbResult([]);
    }
}

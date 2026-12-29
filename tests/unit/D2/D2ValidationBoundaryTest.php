<?php

declare(strict_types=1);

namespace Tests\Unit\D2;

use App\Contracts\D1\SalesOrderProgressServiceInterface;
use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\D1\SalesReturnStateServiceInterface;
use App\Contracts\D2\DispatchTraceServiceInterface;
use App\Contracts\D2\StockBalanceQueryServiceInterface;
use App\Contracts\D2\StockLedgerQueryServiceInterface;
use App\Contracts\D2\WarehouseQueryServiceInterface;
use App\Contracts\D3\ProAllocationServiceInterface;
use App\Contracts\D3\WorkOrderMaterialSyncServiceInterface;
use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\D4\DeliveryOrderDispatchServiceInterface;
use App\Contracts\D4\DeliveryOrderQueryServiceInterface;
use App\Contracts\D4\InspectionReportQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use App\Modules\D2\Services\DoDispatchService;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D2\Services\IrReceiptPostingService;
use App\Modules\D2\Services\ReceivingRmService;
use App\Modules\D2\Services\ReturnReceiptPostingService;
use App\Modules\D2\Services\SpbbPostingService;
use App\Modules\D2\Services\SpbbRequestService;
use App\Modules\D2\Services\StockBalanceQueryService;
use App\Modules\D2\Services\StockLedgerQueryService;
use App\Modules\D2\Services\StockMutationService;
use App\Modules\D2\Services\WarehouseDashboardService;
use App\Modules\D2\Services\WarehouseExportService;
use App\Modules\D2\Support\D2ValidationHelper;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Boundary & Negative Validation Test Suite for Domain D2: Warehouse & Inventory.
 *
 * Covers SRS v14 Bab 6 (VAL-001..004, VAL-077..095b, VAL-123..129, NFR-USA-02)
 * and PostgreSQL 18 column length / numeric(15,4) precision limits across:
 * - D2ValidationHelper (discrete vs continuous units)
 * - ReceivingRmService (UC-15)
 * - SpbbRequestService & SpbbPostingService (UC-16)
 * - IrReceiptPostingService & ReturnReceiptPostingService (UC-17)
 * - DoDispatchService (UC-19)
 * - StockMutationService, StockLedgerQueryService, StockBalanceQueryService, WarehouseExportService (UC-18, UC-29)
 * - IdempotencyGuard (max 80 chars)
 * - Localization parity & anti-leakage across default, id, en, ja
 */
final class D2ValidationBoundaryTest extends CIUnitTestCase
{
    // =========================================================================
    // 1. D2ValidationHelper: Discrete vs Continuous Numeric Precision
    // =========================================================================

    public function testDiscreteAndContinuousQuantityBoundaries(): void
    {
        // Discrete units: reject decimals, zero, negative, non-numeric, overflow
        foreach (['PCS', 'PACK', 'DUS', 'KARTON', 'PALLET', 'pcs'] as $unit) {
            $this->assertTrue(D2ValidationHelper::isDiscreteUnit($unit));

            $decimalRes = D2ValidationHelper::validateQuantity('10.5', $unit);
            $this->assertFalse($decimalRes['valid'], "Expected 10.5 {$unit} to be rejected");
            $this->assertSame('discrete', $decimalRes['reason']);

            $tinyFracRes = D2ValidationHelper::validateQuantity('10.0001', $unit);
            $this->assertFalse($tinyFracRes['valid'], "Expected 10.0001 {$unit} to be rejected");
            $this->assertSame('discrete', $tinyFracRes['reason']);

            $zeroRes = D2ValidationHelper::validateQuantity('0', $unit);
            $this->assertFalse($zeroRes['valid']);
            $this->assertSame('non_positive', $zeroRes['reason']);

            $negRes = D2ValidationHelper::validateQuantity('-3', $unit);
            $this->assertFalse($negRes['valid']);
            $this->assertSame('invalid', $negRes['reason']);

            $wholeOk = D2ValidationHelper::validateQuantity('10', $unit);
            $this->assertTrue($wholeOk['valid']);
            $this->assertSame('10.0000', $wholeOk['value']);

            // Canonical 4-decimal whole number strings from API contracts are valid integers
            $canonicalOk = D2ValidationHelper::validateQuantity('250.0000', $unit);
            $this->assertTrue($canonicalOk['valid']);
            $this->assertSame('250.0000', $canonicalOk['value']);
        }

        // Continuous units: allow up to 4 decimal places, reject >4 decimals, <= 0, and overflow
        foreach (['KG', 'GRAM', 'LITER'] as $unit) {
            $this->assertFalse(D2ValidationHelper::isDiscreteUnit($unit));

            $decOk = D2ValidationHelper::validateQuantity('10.25', $unit);
            $this->assertTrue($decOk['valid']);
            $this->assertSame('10.2500', $decOk['value']);

            $fourDecOk = D2ValidationHelper::validateQuantity('0.0001', $unit);
            $this->assertTrue($fourDecOk['valid']);
            $this->assertSame('0.0001', $fourDecOk['value']);

            $fiveDecFail = D2ValidationHelper::validateQuantity('1.12345', $unit);
            $this->assertFalse($fiveDecFail['valid']);
            $this->assertSame('precision', $fiveDecFail['reason']);

            $overflowFail = D2ValidationHelper::validateQuantity('100000000000.0000', $unit);
            $this->assertFalse($overflowFail['valid']);
            $this->assertSame('overflow', $overflowFail['reason']);

            $negFail = D2ValidationHelper::validateQuantity('-0.5', $unit);
            $this->assertFalse($negFail['valid']);
            $this->assertSame('invalid', $negFail['reason']);
        }
    }

    // =========================================================================
    // 2. Idempotency-Key Boundaries (empty & >80 chars)
    // =========================================================================

    public function testIdempotencyGuardRejectsEmptyAndOver80Chars(): void
    {
        $db    = new BoundaryFakeDb();
        $guard = new IdempotencyGuard($db);

        try {
            $guard->requireKey('   ');
            $this->fail('Expected VAL-002 for blank Idempotency-Key');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(400, $e->getHttpStatus());
        }

        // Exact 80 chars accepted
        $key80 = str_repeat('a', 80);
        $this->assertSame($key80, $guard->requireKey($key80));

        // 81 chars rejected cleanly
        try {
            $guard->requireKey(str_repeat('a', 81));
            $this->fail('Expected VAL-002 for 81-char Idempotency-Key');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(400, $e->getHttpStatus());
        }
    }

    // =========================================================================
    // 3. Raw Material Receiving (UC-15): Mandatory, Length, Precision, Expiry
    // =========================================================================

    public function testReceivingRmMandatoryFieldsAndMaxLengthsRejectedCleanly(): void
    {
        $db      = new BoundaryFakeDb();
        $service = $this->makeReceivingService($db);

        // Missing supplier_doc_ref for PERUSAHAAN
        try {
            $service->createReceiving([
                'supplier_type'    => 'PERUSAHAAN',
                'supplier_doc_ref' => '',
                'receipt_date'     => '2026-12-15',
                'items'            => [['item_id' => 4, 'location_id' => 1, 'qty_received' => '10', 'expired_date' => '2027-01-15']],
            ], 6, 'idem-rcv-missing-doc');
            $this->fail('Expected VAL-002 for empty supplier_doc_ref on PERUSAHAAN');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertArrayHasKey('supplier_doc_ref', $e->getErrors());
        }

        // 101-char supplier_doc_ref rejected cleanly without SQL truncation
        try {
            $service->createReceiving([
                'supplier_type'    => 'PERUSAHAAN',
                'supplier_doc_ref' => str_repeat('X', 101),
                'receipt_date'     => '2026-12-15',
                'items'            => [['item_id' => 4, 'location_id' => 1, 'qty_received' => '10', 'expired_date' => '2027-01-15']],
            ], 6, 'idem-rcv-101-doc');
            $this->fail('Expected VAL-002 for 101-char supplier_doc_ref');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertArrayHasKey('supplier_doc_ref', $e->getErrors());
            $this->assertStringNotContainsStringIgnoringCase('sql', $e->getMessage());
        }

        // 1001-char notes rejected cleanly
        try {
            $service->createReceiving([
                'supplier_type'    => 'UMKM',
                'receipt_date'     => '2026-12-15',
                'notes'            => str_repeat('N', 1001),
                'items'            => [['item_id' => 4, 'location_id' => 1, 'qty_received' => '10', 'expired_date' => '2027-01-15']],
            ], 6, 'idem-rcv-1001-notes');
            $this->fail('Expected VAL-002 for 1001-char notes');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertArrayHasKey('notes', $e->getErrors());
        }

        // Empty receipt_date and empty items
        try {
            $service->createReceiving([
                'supplier_type' => 'UMKM',
                'receipt_date'  => '',
                'items'         => [],
            ], 6, 'idem-rcv-empty');
            $this->fail('Expected VAL-002 for missing receipt_date/items');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Exact boundary 100-char supplier_doc_ref & 1000-char notes succeeds
        $ok = $service->createReceiving([
            'supplier_type'    => 'PERUSAHAAN',
            'supplier_doc_ref' => str_repeat('S', 100),
            'receipt_date'     => '2026-12-15',
            'notes'            => str_repeat('A', 1000),
            'items'            => [['item_id' => 4, 'location_id' => 1, 'qty_received' => '10.25', 'expired_date' => '2027-01-15']],
        ], 6, 'idem-rcv-exact-100');
        $this->assertSame(str_repeat('S', 100), $ok['supplier_doc_ref']);
    }

    public function testReceivingRmRejectsDiscreteDecimalZeroNegativeAndExpiredLeReceiptDate(): void
    {
        $db      = new BoundaryFakeDb();
        $service = $this->makeReceivingService($db);

        // Item 6 has unit_code = PCS (discrete) -> 10.5 must be rejected (VAL-002)
        try {
            $service->createReceiving([
                'supplier_type' => 'UMKM',
                'receipt_date'  => '2026-12-15',
                'items'         => [
                    ['item_id' => 6, 'location_id' => 1, 'qty_received' => '10.5', 'expired_date' => '2027-06-01'],
                ],
            ], 6, 'idem-rcv-pcs-dec');
            $this->fail('Expected VAL-002 when receiving 10.5 PCS');
        } catch (DomainValidationException $e) {
            $this->assertContains($e->getErrorCode(), ['VAL-002', 'VAL-079']);
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertArrayHasKey('items.0.qty_received', $e->getErrors());
        }

        // Zero & negative qty rejected
        foreach (['0', '-2'] as $badQty) {
            try {
                $service->createReceiving([
                    'supplier_type' => 'UMKM',
                    'receipt_date'  => '2026-12-15',
                    'items'         => [
                        ['item_id' => 4, 'location_id' => 1, 'qty_received' => $badQty, 'expired_date' => '2027-06-01'],
                    ],
                ], 6, 'idem-rcv-qty-' . $badQty);
                $this->fail("Expected VAL-079 for qty={$badQty}");
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-079', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
            }
        }

        // expired_date <= receipt_date rejected (VAL-080)
        foreach (['2026-12-15', '2026-12-14', ''] as $badExp) {
            try {
                $service->createReceiving([
                    'supplier_type' => 'UMKM',
                    'receipt_date'  => '2026-12-15',
                    'items'         => [
                        ['item_id' => 4, 'location_id' => 1, 'qty_received' => '5', 'expired_date' => $badExp],
                    ],
                ], 6, 'idem-rcv-exp-' . $badExp);
                $this->fail("Expected VAL-080 for expired_date={$badExp}");
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-080', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
                $this->assertArrayHasKey('items.0.expired_date', $e->getErrors());
            }
        }
    }

    // =========================================================================
    // 4. SPBB FEFO (UC-16): Request & Posting Boundaries + Expired Batch Block
    // =========================================================================

    public function testSpbbRequestRejectsDiscreteDecimalAndOver1000Notes(): void
    {
        $db = new BoundaryFakeDb();
        $woQuery = new class implements WorkOrderQueryServiceInterface {
            public function listByFilter(array $filter = []): array
            {
                return [];
            }

            public function getById(int $woId): array
            {
                return [
                    'id'          => $woId,
                    'pro_id'      => 10,
                    'wo_number'   => 'WO-L1-001',
                    'status'      => 'Released',
                    'wo_type'     => 'L1',
                    'pro_number'  => 'PRO-001',
                    'item_fg_id'  => 1,
                ];
            }
        };

        $reqService = new SpbbRequestService(
            $db,
            new BoundaryStubSequence(),
            new BoundarySpyAudit(),
            new IdempotencyGuard($db),
            $woQuery
        );

        // request_notes > 1000 chars rejected cleanly
        try {
            $reqService->createRequest([
                'spbb_type'      => 'LANJUTAN',
                'pro_id'         => 10,
                'wo_id'          => 100,
                'parent_spbb_id' => 50,
                'request_notes'  => str_repeat('R', 1001),
                'requested_by'   => 6,
                'items'          => [['item_id' => 4, 'qty_requested' => '10']],
            ]);
            $this->fail('Expected VAL-002 for 1001-char request_notes');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertArrayHasKey('request_notes', $e->getErrors());
        }

        // Decimal qty on discrete PCS item (item_id 6) rejected
        try {
            $reqService->createRequest([
                'spbb_type'    => 'AWAL',
                'pro_id'       => 10,
                'wo_id'        => 100,
                'requested_by' => 6,
                'items'        => [['item_id' => 6, 'qty_requested' => '10.5']],
            ]);
            $this->fail('Expected VAL-002 for 10.5 PCS on SPBB Request');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertArrayHasKey('items.0.qty_requested', $e->getErrors());
        }
    }

    public function testSpbbPostingRejectsNotes256ExpiredBatchAndDiscreteDecimal(): void
    {
        $db   = new BoundaryFakeDb();
        $repo = new BoundaryStockRepo();
        $repo->setBalance('4:1:1:10:0', '100.0000'); // expired batch 10
        $repo->setBalance('6:1:1:11:0', '100.0000'); // active batch 11 (PCS item)

        $woQuery = new class implements WorkOrderQueryServiceInterface {
            public function listByFilter(array $filter = []): array { return []; }
            public function getById(int $woId): array
            {
                return ['id' => $woId, 'pro_id' => 10, 'status' => 'Released', 'wo_number' => 'WO-1'];
            }
        };
        $woSync = new class implements WorkOrderMaterialSyncServiceInterface {
            public function syncPostedSpbb(int $woId, array $payload, ?string $idempotencyKey = null): array
            {
                return ['synced' => true];
            }
        };

        $posting = new SpbbPostingService(
            $db,
            new StockMutationService($repo),
            new BoundarySpyAudit(),
            new IdempotencyGuard($db),
            $woQuery,
            $woSync,
            '2026-12-15'
        );

        // posting_notes 256 chars rejected cleanly (VAL-002)
        try {
            $posting->postSpbb(70, [
                'posting_date'  => '2026-12-15',
                'posting_notes' => str_repeat('P', 256),
                'allocations'   => [
                    ['item_id' => 4, 'batch_id' => 11, 'source_location_id' => 1, 'dest_location_id' => 2, 'qty_issued' => '10'],
                ],
            ], 6, 'idem-spbb-notes256');
            $this->fail('Expected VAL-002 for 256-char posting_notes');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertArrayHasKey('posting_notes', $e->getErrors());
        }

        // Expired batch (batch 10, expired_date = 2026-12-15 <= today 2026-12-15) blocked with VAL-084
        try {
            $posting->postSpbb(70, [
                'posting_date' => '2026-12-15',
                'allocations'  => [
                    ['item_id' => 4, 'batch_id' => 10, 'source_location_id' => 1, 'dest_location_id' => 2, 'qty_issued' => '10'],
                ],
            ], 6, 'idem-spbb-exp');
            $this->fail('Expected VAL-084 for expired batch on SPBB');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-084', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Discrete PCS item (item 6 on spbb 71) with decimal 10.5 rejected
        try {
            $posting->postSpbb(71, [
                'posting_date' => '2026-12-15',
                'allocations'  => [
                    ['item_id' => 6, 'batch_id' => 11, 'source_location_id' => 1, 'dest_location_id' => 2, 'qty_issued' => '10.5'],
                ],
            ], 6, 'idem-spbb-pcs-dec');
            $this->fail('Expected VAL-002/VAL-085 for 10.5 PCS on SPBB posting');
        } catch (DomainValidationException $e) {
            $this->assertContains($e->getErrorCode(), ['VAL-002', 'VAL-085']);
            $this->assertSame(422, $e->getHttpStatus());
        }
    }

    // =========================================================================
    // 5. IR Receipt & Return Receipt (UC-17): Manipulated Expiry, Over-Return, Notes
    // =========================================================================

    public function testIrReceiptRejectsTamperedExpiredDateWithVal087(): void
    {
        $db = new BoundaryFakeDb();
        $irQuery = new class implements InspectionReportQueryServiceInterface {
            public function listOrGetEvidence(array $filter = []): array { return []; }
            public function getEvidence(int $irId): array { return []; }
        };
        $proAlloc = new class implements ProAllocationServiceInterface {
            public function getOrderedAllocations(int $proId): array { return []; }
            public function recordFulfillment(int $proId, array $payload, ?string $idempotencyKey = null): array { return []; }
        };

        $service = new IrReceiptPostingService(
            $db,
            new BoundaryStubSequence(),
            new StockMutationService(new BoundaryStockRepo()),
            new BoundarySpyAudit(),
            new IdempotencyGuard($db),
            $irQuery,
            $proAlloc,
            '2026-12-15'
        );

        // pro_results.expired_date is 2027-06-15; tampering to 2028-01-01 must fail VAL-087
        try {
            $service->postIrReceipt([
                'inspection_report_id' => 10,
                'receipt_date'         => '2026-12-15',
                'expired_date'         => '2028-01-01',
                'fg_locations'         => [1 => 6],
            ], 6, 'idem-ir-tamper');
            $this->fail('Expected VAL-087 for tampered FG expired_date');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-087', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertArrayHasKey('expired_date', $e->getErrors());
        }
    }

    public function testReturnReceiptRejectsNotes1001DiscreteDecimalOverRemainingAndDuplicateItem(): void
    {
        $db = new BoundaryFakeDb();
        $retQuery = new class implements SalesReturnQueryServiceInterface {
            public function listByStatus(array $filter = []): array { return []; }
            public function getById(int $retId): array { return []; }
        };
        $soProgress = new class implements SalesOrderProgressServiceInterface {
            public function adjustProgress(int $soId, array $payload, ?string $idempotencyKey = ''): array { return ['new_status' => 'Partially Delivered']; }
        };
        $retState = new class implements SalesReturnStateServiceInterface {
            public function updateStatus(int $retId, array $payload, ?string $idempotencyKey = null): array { return ['new_status' => 'Replacement In Progress']; }
        };
        $trace = new class implements DispatchTraceServiceInterface {
            public function getByDeliveryOrder(int $deliveryOrderId): array { return []; }
        };

        $service = new ReturnReceiptPostingService(
            $db,
            new BoundaryStubSequence(),
            new StockMutationService(new BoundaryStockRepo()),
            new BoundarySpyAudit(),
            new IdempotencyGuard($db),
            $retQuery,
            $soProgress,
            $retState,
            $trace,
            '2026-12-15'
        );

        // notes 1001 chars rejected
        try {
            $service->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => '2026-12-15',
                'notes'           => str_repeat('N', 1001),
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '10', 'location_id' => 8, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-rr-notes1001');
            $this->fail('Expected VAL-002 for 1001-char return receipt notes');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertArrayHasKey('notes', $e->getErrors());
        }

        // Decimal qty 5.5 on PCS item rejected (VAL-002)
        try {
            $service->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => '2026-12-15',
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '5.5', 'location_id' => 8, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-rr-pcs-dec');
            $this->fail('Expected VAL-002 for 5.5 PCS on Return Receipt');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Over remaining return qty (qty_return_base = 20, qty_received_defect_base = 5 -> sisa 15; sending 16 fails VAL-089)
        try {
            $service->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => '2026-12-15',
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '16', 'location_id' => 8, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-rr-over-rem');
            $this->fail('Expected VAL-089 when qty_received exceeds remaining return qty');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-089', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Duplicate sales_return_item_id rejected (VAL-089)
        try {
            $service->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => '2026-12-15',
                'items'           => [
                    ['sales_return_item_id' => 301, 'qty_received' => '5', 'location_id' => 8, 'expired_date' => '2027-06-04'],
                    ['sales_return_item_id' => 301, 'qty_received' => '5', 'location_id' => 8, 'expired_date' => '2027-06-04'],
                ],
            ], 6, 'idem-rr-dup-item');
            $this->fail('Expected VAL-089 for duplicate sales_return_item_id');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-089', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }
    }

    // =========================================================================
    // 6. DO Dispatch (UC-19): Notes 256, Discrete Decimal, Over-Pick, SO Lock
    // =========================================================================

    public function testDoDispatchRejectsNotes256DiscreteDecimalOverPickAndSoMismatch(): void
    {
        $db   = new BoundaryFakeDb();
        $repo = new BoundaryStockRepo();
        $repo->setBalance('1:3:30:40:1', '50.0000'); // only 50 PCS available

        $doQuery = new class implements DeliveryOrderQueryServiceInterface {
            public function listByStatus(array $filter = []): array { return []; }
            public function getById(int $doId): array
            {
                return [
                    'id'              => $doId,
                    'do_number'       => 'DO-202612-0001',
                    'do_type'         => 'REGULER',
                    'status'          => 'Siap Kirim',
                    'sales_order_id'  => 1,
                    'sales_return_id' => null,
                    'items'           => [
                        [
                            'id'                  => 101,
                            'sales_order_item_id' => 11,
                            'item_id'             => 1,
                            'item_code'           => 'FG-01',
                            'item_name'           => 'Keripik Kentang',
                            'qty_delivered'       => '100',
                            'qty_delivered_base'  => '100.0000',
                            'unit_code'           => 'PCS',
                        ],
                    ],
                ];
            }
        };
        $doDispatch = new class implements DeliveryOrderDispatchServiceInterface {
            public function markDispatched(int $doId, array $payload, ?string $idempotencyKey = null): array { return ['new_status' => 'Kirim']; }
        };
        $soProgress = new class implements SalesOrderProgressServiceInterface {
            public function adjustProgress(int $soId, array $payload, ?string $idempotencyKey = ''): array { return ['new_status' => 'Partially Delivered']; }
        };
        $retQuery = new class implements SalesReturnQueryServiceInterface {
            public function listByStatus(array $filter = []): array { return []; }
            public function getById(int $retId): array { return []; }
        };
        $retState = new class implements SalesReturnStateServiceInterface {
            public function updateStatus(int $retId, array $payload, ?string $idempotencyKey = null): array { return []; }
        };
        $balQuery = new class implements StockBalanceQueryServiceInterface {
            public function getAvailableBalances(array $filter = []): array { return ['details' => []]; }
        };

        $trace = new class implements DispatchTraceServiceInterface {
            public function getByDeliveryOrder(int $deliveryOrderId): array { return []; }
        };

        $service = new DoDispatchService(
            $db,
            new StockMutationService($repo),
            new BoundarySpyAudit(),
            new IdempotencyGuard($db),
            $doQuery,
            $doDispatch,
            $soProgress,
            $retQuery,
            $retState,
            $balQuery,
            $trace,
            '2026-12-15'
        );

        // 256-char notes rejected cleanly with VAL-002 (no silent truncation, no SQL error)
        try {
            $service->postDispatch(1, [
                'notes'       => str_repeat('D', 256),
                'allocations' => [
                    ['delivery_order_item_id' => 101, 'location_id' => 30, 'batch_id' => 40, 'qty_picked' => '100'],
                ],
            ], 6, 'idem-do-notes256');
            $this->fail('Expected VAL-002 for 256-char dispatch notes');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertArrayHasKey('notes', $e->getErrors());
        }

        // Decimal qty_picked 10.5 on PCS rejected (VAL-002)
        try {
            $service->postDispatch(1, [
                'allocations' => [
                    ['delivery_order_item_id' => 101, 'location_id' => 30, 'batch_id' => 40, 'qty_picked' => '10.5'],
                ],
            ], 6, 'idem-do-pcs-dec');
            $this->fail('Expected VAL-002 for 10.5 PCS on DO dispatch');
        } catch (DomainValidationException $e) {
            $this->assertContains($e->getErrorCode(), ['VAL-002', 'VAL-094']);
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Foreign sales_order_id on WH-FG rejected (VAL-095)
        try {
            $service->postDispatch(1, [
                'allocations' => [
                    ['delivery_order_item_id' => 101, 'location_id' => 30, 'batch_id' => 40, 'sales_order_id' => 999, 'qty_picked' => '100'],
                ],
            ], 6, 'idem-do-wrong-so');
            $this->fail('Expected VAL-095 for foreign sales_order_id');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-095', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Over-pick (target 100 > balance 50) rejected (VAL-094)
        try {
            $service->postDispatch(1, [
                'allocations' => [
                    ['delivery_order_item_id' => 101, 'location_id' => 30, 'batch_id' => 40, 'qty_picked' => '100'],
                ],
            ], 6, 'idem-do-overpick');
            $this->fail('Expected VAL-094 for over-pick exceeding stock_balances.qty_on_hand');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-094', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Total mismatch (picked 40 != target 100) rejected (VAL-095b)
        try {
            $service->postDispatch(1, [
                'allocations' => [
                    ['delivery_order_item_id' => 101, 'location_id' => 30, 'batch_id' => 40, 'qty_picked' => '40'],
                ],
            ], 6, 'idem-do-mismatch');
            $this->fail('Expected VAL-095b when sum(qty_picked) != qty_delivered_base');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-095b', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }
    }

    // =========================================================================
    // 7. Stock Mutation, Filters & Export Boundaries (UC-18, UC-29)
    // =========================================================================

    public function testStockMutationNotes256AndQueryFilterValidation(): void
    {
        $repo   = new BoundaryStockRepo();
        $stock  = new StockMutationService($repo);
        $db     = new BoundaryFakeDb();
        $ledger = new StockLedgerQueryService($db, $stock, '2026-12-15');
        $bal    = new StockBalanceQueryService($db, $stock, '2026-12-15');

        // StockMutationService rejects 256-char notes cleanly (VAL-002)
        try {
            $stock->stockIn([
                'reference_type'   => 'RECEIVING_RM',
                'reference_id'     => 1,
                'reference_number' => 'RCV-1',
                'item_id'          => 4,
                'warehouse_id'     => 1,
                'location_id'      => 1,
                'batch_id'         => 11,
                'qty'              => '10',
                'created_by'       => 6,
                'notes'            => str_repeat('M', 256),
            ]);
            $this->fail('Expected VAL-002 for 256-char stock_ledger notes');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertArrayHasKey('notes', $e->getErrors());
        }

        // Exact 255-char notes succeeds
        $okMut = $stock->stockIn([
            'reference_type'   => 'RECEIVING_RM',
            'reference_id'     => 1,
            'reference_number' => 'RCV-1',
            'item_id'          => 4,
            'warehouse_id'     => 1,
            'location_id'      => 1,
            'batch_id'         => 11,
            'qty'              => '10',
            'created_by'       => 6,
            'notes'            => str_repeat('M', 255),
        ]);
        $this->assertSame('10.0000', $okMut['new_balance']);

        // StockLedgerQueryService: reversed date range (VAL-091), invalid movement_type & reference_type (VAL-002)
        try {
            $ledger->getStockCard(['start_date' => '2026-12-20', 'end_date' => '2026-12-10']);
            $this->fail('Expected VAL-091 for start_date > end_date');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-091', $e->getErrorCode());
        }

        try {
            $ledger->getStockCard(['movement_type' => 'INVALID']);
            $this->fail('Expected VAL-002 for invalid movement_type');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertArrayHasKey('movement_type', $e->getErrors());
        }

        try {
            $ledger->getStockCard(['reference_type' => 'BOGUS_REF']);
            $this->fail('Expected VAL-002 for invalid reference_type');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertArrayHasKey('reference_type', $e->getErrors());
        }

        // StockBalanceQueryService: invalid item_type (VAL-002)
        try {
            $bal->getAvailableBalances(['item_type' => 'JASA']);
            $this->fail('Expected VAL-002 for invalid item_type filter');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertArrayHasKey('item_type', $e->getErrors());
        }
    }

    public function testWarehouseExportEnforcesRbacFormatDateRangeAndRowLimit(): void
    {
        $ledgerStub = new class implements StockLedgerQueryServiceInterface {
            public function getStockCard(array $filter = []): array
            {
                return [
                    'movements'  => [],
                    'pagination' => ['total' => 15000, 'page' => 1, 'per_page' => 25, 'total_pages' => 600],
                ];
            }
        };
        $balStub = new class implements StockBalanceQueryServiceInterface {
            public function getAvailableBalances(array $filter = []): array { return ['details' => [], 'pagination' => ['total' => 0]]; }
        };
        $whStub = new class implements WarehouseQueryServiceInterface {
            public function listWithLocations(array $filter = []): array { return []; }
        };
        $db        = new BoundaryFakeDb();
        $dashStub  = new WarehouseDashboardService($db);
        $spbbStub  = new SpbbPostingService($db, new StockMutationService(new BoundaryStockRepo()), new BoundarySpyAudit(), new IdempotencyGuard($db), null, null, '2026-12-15');
        $exportSvc = new WarehouseExportService($ledgerStub, $balStub, $dashStub, $whStub, $spbbStub, new BoundarySpyAudit());

        // VAL-124 unsupported format
        try {
            $exportSvc->export(WarehouseExportService::TYPE_STOCK_CARD, 'DOCX', [], ['user_id' => 6, 'role_code' => 'warehouse']);
            $this->fail('Expected VAL-124 for unsupported format');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-124', $e->getErrorCode());
        }

        // VAL-123 unauthorized role
        try {
            $exportSvc->export(WarehouseExportService::TYPE_STOCK_CARD, 'XLSX', [], ['user_id' => 9, 'role_code' => 'sales']);
            $this->fail('Expected VAL-123 for unauthorized export role');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-123', $e->getErrorCode());
            $this->assertSame(403, $e->getHttpStatus());
        }

        // VAL-125 reversed date range
        try {
            $exportSvc->export(WarehouseExportService::TYPE_STOCK_CARD, 'XLSX', [
                'start_date' => '2026-12-20',
                'end_date'   => '2026-12-10',
            ], ['user_id' => 6, 'role_code' => 'warehouse']);
            $this->fail('Expected VAL-125 for reversed export date range');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-125', $e->getErrorCode());
        }

        // VAL-127 exceeds 10,000 rows
        try {
            $exportSvc->export(WarehouseExportService::TYPE_STOCK_CARD, 'XLSX', [], ['user_id' => 6, 'role_code' => 'warehouse']);
            $this->fail('Expected VAL-127 for export exceeding 10,000 rows');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-127', $e->getErrorCode());
        }
    }

    // =========================================================================
    // 8. Localization Parity & Zero Internal Spec Code Leakage (default/id/en/ja)
    // =========================================================================

    public function testWarehouseLocalizationParityAndNoSpecCodeLeaks(): void
    {
        $locales    = ['default', 'id', 'en', 'ja'];
        $loaded     = [];
        $baseValKey = null;

        foreach ($locales as $locale) {
            $path = APPPATH . "Language/{$locale}/Warehouse.php";
            $this->assertFileExists($path, "Missing language file for locale {$locale}");
            $data = require $path;
            $this->assertIsArray($data);
            $this->assertArrayHasKey('validation', $data, "Missing 'validation' section in {$locale}/Warehouse.php");

            $valKeys = array_keys($data['validation']);
            sort($valKeys);

            if ($baseValKey === null) {
                $baseValKey = $valKeys;
            } else {
                $this->assertSame($baseValKey, $valKeys, "Validation keys mismatch in {$locale}/Warehouse.php");
            }

            // Recursively verify zero leaked internal spec codes (VAL-xxx, FR-xxx, BR-xxx, UC-xxx, API-xxx) or raw SQL strings
            $loaded[$locale] = $data;
            $this->assertNoLeakedCodesRecursive($data, "{$locale}/Warehouse.php");
        }

        $this->assertGreaterThan(60, count($baseValKey ?? []));
    }

    /**
     * @param array<mixed> $node
     */
    private function assertNoLeakedCodesRecursive(array $node, string $context): void
    {
        foreach ($node as $key => $val) {
            $path = $context . '.' . $key;
            if (is_array($val)) {
                $this->assertNoLeakedCodesRecursive($val, $path);
            } elseif (is_string($val)) {
                $this->assertDoesNotMatchRegularExpression(
                    '/\b(VAL|FR|BR|UC|API)-\d+/i',
                    $val,
                    "Internal spec code leaked in user-facing translation at {$path}: {$val}"
                );
                $this->assertStringNotContainsStringIgnoringCase('SQLSTATE', $val, "SQL keyword leaked at {$path}");
            }
        }
    }

    private function makeReceivingService(BoundaryFakeDb $db): ReceivingRmService
    {
        return new ReceivingRmService(
            $db,
            new BoundaryStubSequence(),
            new StockMutationService(new BoundaryStockRepo()),
            new BoundarySpyAudit(),
            new IdempotencyGuard($db),
            '2026-12-15'
        );
    }
}

// =============================================================================
// Lightweight In-Memory Test Doubles (Zero DB / SQLite3 Dependencies)
// =============================================================================

final class BoundaryFakeResult extends BaseResult
{
    /** @var list<array<string, mixed>> */
    private array $rows;

    /** @param list<array<string, mixed>> $rows */
    public function __construct(array $rows = [])
    {
        $this->rows = $rows;
    }

    public function getRowArray(?int $n = 0): ?array
    {
        return $this->rows[$n ?? 0] ?? null;
    }

    public function getResultArray(): array
    {
        return $this->rows;
    }

    public function getFieldCount(): int { return 0; }
    public function getFieldNames(): array { return []; }
    public function getFieldData(): array { return []; }
    public function getNumRows(): int { return count($this->rows); }
    protected function fetchAssoc() { return false; }
    protected function fetchObject(string $className = 'stdClass') { return false; }
    public function dataSeek(int $n = 0): bool { return true; }
    public function freeResult(): void {}
}

final class BoundaryFakeDb extends BaseConnection
{
    public int $commits   = 0;
    public int $rollbacks = 0;

    public function __construct() {}
    public function initialize(): bool { return true; }
    public function connect(bool $persistent = false) { return $this; }
    public function reconnect() { return true; }
    protected function _close(): void {}
    public function setDatabase(string $databaseName): bool { return true; }
    public function getVersion(): string { return '18.0'; }
    protected function execute(string $sql) { return true; }
    public function affectedRows(): int { return 1; }
    public function insertID() { return 1; }
    public function error(): array { return ['code' => 0, 'message' => '']; }
    public function transBegin(bool $testMode = false): bool { return true; }
    public function transCommit(): bool { $this->commits++; return true; }
    public function transRollback(): bool { $this->rollbacks++; return true; }
    protected function _listTables(bool $constrainByPrefix = false, ?string $tableName = null): array { return []; }
    protected function _listColumns($table = ''): array { return []; }
    protected function _fieldData(string $table): array { return []; }
    protected function _indexData(string $table): array { return []; }
    protected function _foreignKeyData(string $table): array { return []; }
    protected function _transBegin(): bool { return true; }
    protected function _transCommit(): bool { return true; }
    protected function _transRollback(): bool { return true; }

    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
    {
        $b = is_array($binds) ? $binds : ($binds === null ? [] : [$binds]);
        $n = preg_replace('/\s+/', ' ', trim($sql)) ?? $sql;

        if (str_contains($n, 'FROM idempotency_keys')) {
            return new BoundaryFakeResult([]);
        }
        if (str_contains($n, 'INSERT INTO batches')) {
            $isRet = str_contains($n, 'RETURN_RECEIPT') || in_array('RETURN_RECEIPT', $b, true);
            return new BoundaryFakeResult([['id' => $isRet ? 101 : 100]]);
        }
        if (
            str_contains($n, 'INSERT INTO idempotency_keys')
            || str_contains($n, 'INSERT INTO rm_receivings')
            || str_contains($n, 'INSERT INTO rm_receiving_items')
            || str_contains($n, 'INSERT INTO return_receipts')
            || str_contains($n, 'INSERT INTO return_receipt_items')
        ) {
            return new BoundaryFakeResult([['id' => 100]]);
        }
        if (str_contains($n, 'FROM warehouses')) {
            $map = [
                'WH-RM'     => ['id' => 1, 'code' => 'WH-RM', 'name' => 'Gudang RM', 'is_active' => true],
                'WH-PROD'   => ['id' => 2, 'code' => 'WH-PROD', 'name' => 'Gudang Prod', 'is_active' => true],
                'WH-FG'     => ['id' => 3, 'code' => 'WH-FG', 'name' => 'Gudang FG', 'is_active' => true],
                'WH-DEFECT' => ['id' => 4, 'code' => 'WH-DEFECT', 'name' => 'Gudang Defect', 'is_active' => true],
            ];
            if (preg_match("/code\s*=\s*'([^']+)'/i", $n, $m) === 1) {
                $code = strtoupper($m[1]);
                return new BoundaryFakeResult(isset($map[$code]) ? [$map[$code]] : []);
            }
            $code = strtoupper((string) ($b[0] ?? ''));
            return new BoundaryFakeResult(isset($map[$code]) ? [$map[$code]] : []);
        }
        if (str_contains($n, 'FROM items i') && str_contains($n, 'WHERE i.id = ?')) {
            $id = (int) ($b[0] ?? 0);
            if ($id === 4) {
                return new BoundaryFakeResult([['id' => 4, 'code' => 'RM-01', 'name' => 'Kentang', 'item_type' => 'RM', 'is_active' => true, 'unit_code' => 'KG']]);
            }
            if ($id === 6) {
                return new BoundaryFakeResult([['id' => 6, 'code' => 'QC-01', 'name' => 'Sarung Tangan', 'item_type' => 'QC_CONSUMABLE', 'is_active' => true, 'unit_code' => 'PCS']]);
            }
            return new BoundaryFakeResult([]);
        }
        if (str_contains($n, 'FROM items WHERE id = ?')) {
            $id = (int) ($b[0] ?? 0);
            if ($id === 4) {
                return new BoundaryFakeResult([['id' => 4, 'code' => 'RM-01', 'name' => 'Kentang', 'item_type' => 'RM', 'is_active' => true, 'standard_cost' => '14000.00', 'unit_code' => 'KG']]);
            }
            if ($id === 6) {
                return new BoundaryFakeResult([['id' => 6, 'code' => 'QC-01', 'name' => 'Sarung Tangan', 'item_type' => 'QC_CONSUMABLE', 'is_active' => true, 'standard_cost' => '5000.00', 'unit_code' => 'PCS']]);
            }
            return new BoundaryFakeResult([]);
        }
        if (str_contains($n, 'FROM warehouse_locations')) {
            $locId = (int) ($b[0] ?? 0);
            $locs  = [
                1  => ['id' => 1, 'warehouse_id' => 1, 'code' => 'RM-A1', 'name' => 'Rak RM', 'is_active' => true],
                2  => ['id' => 2, 'warehouse_id' => 2, 'code' => 'PROD-01', 'name' => 'Line 1', 'is_active' => true],
                6  => ['id' => 6, 'warehouse_id' => 3, 'code' => 'FG-A1', 'name' => 'Rak FG', 'is_active' => true],
                8  => ['id' => 8, 'warehouse_id' => 4, 'code' => 'DEF-01', 'name' => 'Rak Defect', 'is_active' => true],
                30 => ['id' => 30, 'warehouse_id' => 3, 'code' => 'FG-01', 'name' => 'Rak FG 1', 'is_active' => true],
            ];
            return new BoundaryFakeResult(isset($locs[$locId]) ? [$locs[$locId]] : []);
        }
        if (str_contains($n, 'FROM spbb_documents WHERE id = ?')) {
            $id = (int) ($b[0] ?? 0);
            if ($id === 50) {
                return new BoundaryFakeResult([['id' => 50, 'spbb_number' => 'SPBB-0050', 'spbb_type' => 'AWAL', 'pro_id' => 10, 'wo_id' => 100, 'status' => 'Posted']]);
            }
            if ($id === 70 || $id === 71) {
                return new BoundaryFakeResult([['id' => $id, 'spbb_number' => 'SPBB-00' . $id, 'spbb_type' => 'AWAL', 'pro_id' => 10, 'wo_id' => 100, 'status' => 'Requested', 'parent_spbb_id' => null]]);
            }
            return new BoundaryFakeResult([]);
        }
        if (str_contains($n, 'FROM spbb_items si') && str_contains($n, 'WHERE si.spbb_id = ?')) {
            $spbbId = (int) ($b[0] ?? 0);
            if ($spbbId === 70) {
                return new BoundaryFakeResult([['id' => 700, 'spbb_id' => 70, 'item_id' => 4, 'item_code' => 'RM-01', 'item_name' => 'Kentang', 'item_type' => 'RM', 'unit_code' => 'KG', 'qty_requested' => '10.0000', 'qty_issued' => '0.0000', 'standard_cost_snapshot' => '14000.00']]);
            }
            if ($spbbId === 71) {
                return new BoundaryFakeResult([['id' => 710, 'spbb_id' => 71, 'item_id' => 6, 'item_code' => 'QC-01', 'item_name' => 'Sarung Tangan', 'item_type' => 'QC_CONSUMABLE', 'unit_code' => 'PCS', 'qty_requested' => '10.5000', 'qty_issued' => '0.0000', 'standard_cost_snapshot' => '5000.00']]);
            }
            return new BoundaryFakeResult([]);
        }
        if (str_contains($n, 'FROM batches') && str_contains($n, 'WHERE id = ?')) {
            $bid = (int) ($b[0] ?? 0);
            if ($bid === 10) {
                return new BoundaryFakeResult([['id' => 10, 'batch_number' => 'BTH-RM-EXP', 'item_id' => 4, 'expired_date' => '2026-12-15', 'reject_disposition' => 'NONE']]);
            }
            if ($bid === 11) {
                return new BoundaryFakeResult([['id' => 11, 'batch_number' => 'BTH-RM-OK', 'item_id' => 6, 'expired_date' => '2027-06-15', 'reject_disposition' => 'NONE']]);
            }
            if ($bid === 40) {
                return new BoundaryFakeResult([['id' => 40, 'batch_number' => 'BTH-FG-01', 'item_id' => 1, 'expired_date' => '2027-06-15', 'reject_disposition' => 'NONE']]);
            }
            return new BoundaryFakeResult([]);
        }
        if (str_contains($n, 'FROM inspection_reports ir') && str_contains($n, 'WHERE ir.id = ?')) {
            return new BoundaryFakeResult([[
                'id'                         => 10,
                'ir_number'                  => 'IR-202612-0010',
                'pro_result_id'              => 5,
                'qty_accepted'               => '100.0000',
                'qty_rejected'               => '0.0000',
                'qty_hold'                   => '0.0000',
                'pro_id'                     => 10,
                'pro_number'                 => 'PRO-202612-0010',
                'item_fg_id'                 => 1,
                'expired_date'               => '2027-06-15',
                'shelf_life_months_snapshot' => 6,
                'unit_code'                  => 'PCS',
            ]]);
        }
        if (str_contains($n, 'FROM sales_returns') && str_contains($n, 'WHERE') && str_contains($n, 'id = ?')) {
            return new BoundaryFakeResult([[
                'id'                => 30,
                'return_number'     => 'RET-202612-0030',
                'sales_order_id'    => 1,
                'delivery_order_id' => 1,
                'status'            => 'Approved',
                'claim_notes'       => 'Retur rusak',
            ]]);
        }
        if (str_contains($n, 'FROM sales_return_items sri') && str_contains($n, 'WHERE sri.sales_return_id = ?')) {
            return new BoundaryFakeResult([[
                'id'                       => 301,
                'sales_return_id'          => 30,
                'sales_order_item_id'      => 11,
                'delivery_order_item_id'   => 101,
                'item_id'                  => 1,
                'item_code'                => 'FG-01',
                'item_name'                => 'Keripik',
                'base_unit_code'           => 'PCS',
                'qty_return'               => '20.0000',
                'qty_return_base'          => '20.0000',
                'qty_received_defect_base' => '5.0000',
                'conversion_factor'        => '1.0000',
                'so_unit_id'               => 1,
            ]]);
        }
        if (str_contains($n, 'FROM stock_balances')) {
            if (str_contains($n, '<>') || str_contains($n, '!=') || str_contains($n, 'DISTINCT')) {
                return new BoundaryFakeResult([]);
            }
            return new BoundaryFakeResult([['qty_on_hand' => '50.0000']]);
        }

        return new BoundaryFakeResult([]);
    }
}

final class BoundaryStockRepo implements StockMutationRepositoryInterface
{
    /** @var array<string, array{id: int, qty_on_hand: string}> */
    public array $balances = [];
    /** @var list<array<string, mixed>> */
    public array $ledger = [];
    private int $nextBalId = 1;

    public function setBalance(string $key, string $qty): void
    {
        $this->balances[$key] = ['id' => $this->nextBalId++, 'qty_on_hand' => $qty];
    }

    public function transBegin(): void {}
    public function transCommit(): void {}
    public function transRollback(): void {}

    public function findItem(int $itemId): ?array
    {
        return match ($itemId) {
            1 => ['id' => 1, 'code' => 'FG-01', 'name' => 'Keripik', 'item_type' => 'FG', 'is_active' => true],
            4 => ['id' => 4, 'code' => 'RM-01', 'name' => 'Kentang', 'item_type' => 'RM', 'is_active' => true],
            6 => ['id' => 6, 'code' => 'QC-01', 'name' => 'Sarung Tangan', 'item_type' => 'QC_CONSUMABLE', 'is_active' => true],
            default => null,
        };
    }

    public function findWarehouse(int $warehouseId): ?array
    {
        return match ($warehouseId) {
            1 => ['id' => 1, 'code' => 'WH-RM', 'name' => 'Gudang RM', 'is_active' => true],
            2 => ['id' => 2, 'code' => 'WH-PROD', 'name' => 'Gudang Prod', 'is_active' => true],
            3 => ['id' => 3, 'code' => 'WH-FG', 'name' => 'Gudang FG', 'is_active' => true],
            4 => ['id' => 4, 'code' => 'WH-DEFECT', 'name' => 'Gudang Defect', 'is_active' => true],
            default => null,
        };
    }

    public function findLocation(int $locationId): ?array
    {
        return match ($locationId) {
            1 => ['id' => 1, 'warehouse_id' => 1, 'code' => 'RM-A1', 'name' => 'Rak RM', 'is_active' => true],
            2 => ['id' => 2, 'warehouse_id' => 2, 'code' => 'PROD-01', 'name' => 'Line 1', 'is_active' => true],
            6 => ['id' => 6, 'warehouse_id' => 3, 'code' => 'FG-A1', 'name' => 'Rak FG', 'is_active' => true],
            8 => ['id' => 8, 'warehouse_id' => 4, 'code' => 'DEF-01', 'name' => 'Rak Defect', 'is_active' => true],
            30 => ['id' => 30, 'warehouse_id' => 3, 'code' => 'FG-01', 'name' => 'Rak FG 1', 'is_active' => true],
            default => null,
        };
    }

    public function findBatch(int $batchId): ?array
    {
        return match ($batchId) {
            10 => ['id' => 10, 'batch_number' => 'BTH-RM-EXP', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2026-12-15', 'reject_disposition' => 'NONE'],
            11 => ['id' => 11, 'batch_number' => 'BTH-RM-OK', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-06-15', 'reject_disposition' => 'NONE'],
            40 => ['id' => 40, 'batch_number' => 'BTH-FG-01', 'item_id' => 1, 'source_type' => 'PROD_OUTPUT', 'expired_date' => '2027-06-15', 'reject_disposition' => 'NONE'],
            100 => ['id' => 100, 'batch_number' => 'BTH-RM-100', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-01-15', 'reject_disposition' => 'NONE'],
            101 => ['id' => 101, 'batch_number' => 'BTH-RET-101', 'item_id' => 1, 'source_type' => 'RETURN_IN', 'expired_date' => '2027-06-04', 'reject_disposition' => 'NONE'],
            default => ['id' => $batchId, 'batch_number' => 'BTH-' . $batchId, 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-06-15', 'reject_disposition' => 'NONE'],
        };
    }

    public function ensureAndLockBalance(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId,
        string $updatedAt
    ): array {
        $k = "{$itemId}:{$warehouseId}:{$locationId}:{$batchId}:" . ($salesOrderId ?? 0);
        if (! isset($this->balances[$k])) {
            $this->balances[$k] = ['id' => $this->nextBalId++, 'qty_on_hand' => '0.0000'];
        }
        return $this->balances[$k];
    }

    public function lockBalanceForOut(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId
    ): ?array {
        $k = "{$itemId}:{$warehouseId}:{$locationId}:{$batchId}:" . ($salesOrderId ?? 0);
        return $this->balances[$k] ?? null;
    }

    public function updateBalance(int $balanceId, string $newQty, string $updatedAt): void
    {
        foreach ($this->balances as $k => $row) {
            if ($row['id'] === $balanceId) {
                $this->balances[$k]['qty_on_hand'] = $newQty;
            }
        }
    }

    public function insertLedger(array $row): int
    {
        $this->ledger[] = $row;
        return count($this->ledger);
    }
}

final class BoundaryStubSequence implements DocumentSequenceServiceInterface
{
    private int $n = 1;
    public function generateNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array
    {
        $num = str_pad((string) $this->n++, 4, '0', STR_PAD_LEFT);
        return ['document_number' => "{$docType}-202612-{$num}", 'sequence_no' => $this->n];
    }
}

final class BoundarySpyAudit implements AuditLogServiceInterface
{
    /** @var list<array<string, mixed>> */
    public array $records = [];
    public function record(array $dto): array
    {
        $this->records[] = $dto;
        return ['id' => count($this->records)];
    }

    public function search(array $filters = []): array
    {
        return ['items' => [], 'pagination' => ['total' => 0]];
    }
}

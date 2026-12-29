<?php

declare(strict_types=1);

use App\Contracts\D1\SalesOrderProgressServiceInterface;
use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\D1\SalesReturnStateServiceInterface;
use App\Contracts\D2\DispatchTraceServiceInterface;
use App\Contracts\D3\ProAllocationServiceInterface;
use App\Contracts\D4\InspectionReportQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use App\Modules\D2\Services\BatchDispositionService;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D2\Services\IrReceiptPostingService;
use App\Modules\D2\Services\IrReceiptQueueService;
use App\Modules\D2\Services\ReturnReceiptPostingService;
use App\Modules\D2\Services\StockMutationService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Unit tests for IR Receipt & Return Receipt services and REST API v1 contracts:
 * - API-13 (IrReceiptQueueService)
 * - API-14 (BatchDispositionService)
 * - UC-17 IR Receipt (IrReceiptPostingService)
 * - UC-17 Return Receipt (ReturnReceiptPostingService)
 */
final class ReceiptServicesTest extends CIUnitTestCase
{
    private const CLOCK_DATE = '2026-12-15';

    // -------------------------------------------------------------------------
    // API-13: IrReceiptQueueService
    // -------------------------------------------------------------------------

    public function testApi13EnqueuesInitialIrAndHoldResolution(): void
    {
        $h = $this->createHarness();

        $res1 = $h['queueService']->enqueueOrPost([
            'inspection_report_id' => 10,
            'hold_resolution_id'   => null,
            'qty_accepted'         => '900.0000',
            'qty_hold'             => '50.0000',
            'qty_rejected'         => '50.0000',
            'hold_notes'           => '50 pcs tekanan gas kurang kencang',
            'actor_id'             => 7,
        ], 'idem-api13-initial-10');

        $this->assertSame('READY_FOR_WAREHOUSE', $res1['receipt_queue_status']);
        $this->assertSame('900.0000', $res1['postable_accepted']);
        $this->assertSame('50.0000', $res1['postable_rejected']);
        $this->assertSame('50.0000', $res1['quarantined_hold']);

        $res2 = $h['queueService']->enqueueOrPost([
            'inspection_report_id' => 10,
            'hold_resolution_id'   => 20,
            'resolution_type'      => 'RELEASE_ACCEPTED',
            'qty_accepted'         => '50.0000',
            'qty_hold'             => '0.0000',
            'qty_rejected'         => '0.0000',
            'actor_id'             => 7,
        ], 'idem-api13-hold-20');

        $this->assertSame(20, $res2['hold_resolution_id']);
        $this->assertSame('50.0000', $res2['postable_accepted']);
    }

    public function testApi13RejectsMissingHoldNotesWithVal102bAndDuplicatesWithVal086(): void
    {
        $h = $this->createHarness();

        try {
            $h['queueService']->enqueueOrPost([
                'inspection_report_id' => 10,
                'qty_accepted'         => '100',
                'qty_hold'             => '10',
                'qty_rejected'         => '0',
                'hold_notes'           => '   ',
            ]);
            $this->fail('Expected VAL-102b when qty_hold > 0 without hold_notes');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-102b', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Seed existing initial ir_receipt for IR #10
        $h['db']->irReceipts[1] = [
            'id'                   => 1,
            'ir_receipt_number'    => 'IRR-RCV-202612-0001',
            'inspection_report_id' => 10,
            'hold_resolution_id'   => null,
            'idempotency_key'      => 'idem-existing-10',
        ];

        try {
            $h['queueService']->enqueueOrPost([
                'inspection_report_id' => 10,
                'hold_resolution_id'   => null,
                'qty_accepted'         => '900',
            ]);
            $this->fail('Expected VAL-086 when initial IR already posted');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-086', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }
    }

    // -------------------------------------------------------------------------
    // API-14: BatchDispositionService
    // -------------------------------------------------------------------------

    public function testApi14MarksWhDefectBatchSellableAndBlocksNonDefectBatches(): void
    {
        $h = $this->createHarness();

        // Batch 200 is in WH-DEFECT (wh=4) with 40 PCS
        $res = $h['dispositionService']->markSellableReject(200, [
            'disposition_type'  => 'DIJUAL_KEMBALI',
            'disposition_notes' => 'Grade B Pakan Ternak',
            'decided_by'        => 7,
        ], 'idem-disp-200');

        $this->assertSame('SIAP_JUAL_REJECT', $res['reject_disposition']);
        $this->assertSame('SIAP_JUAL_REJECT', $h['db']->batches[200]['reject_disposition']);
        $this->assertSame(1, $h['db']->commits);

        // Repeat with same idempotency key -> VAL-086 (409)
        try {
            $h['dispositionService']->markSellableReject(200, [
                'disposition_type' => 'DIJUAL_KEMBALI',
                'decided_by'       => 7,
            ], 'idem-disp-200');
            $this->fail('Expected VAL-086 on duplicate idempotency key');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-086', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }

        // Batch 201 is only in WH-FG (wh=3), NOT WH-DEFECT -> VAL-104 (422)
        try {
            $h['dispositionService']->markSellableReject(201, [
                'disposition_type' => 'DIJUAL_KEMBALI',
                'decided_by'       => 7,
            ], 'idem-disp-201');
            $this->fail('Expected VAL-104 for non-WH-DEFECT batch');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-104', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Invalid disposition_type -> VAL-104
        try {
            $h['dispositionService']->markSellableReject(200, [
                'disposition_type' => 'MUSNAHKAN',
                'decided_by'       => 7,
            ], 'idem-disp-200-bad');
            $this->fail('Expected VAL-104 for unsupported disposition_type');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-104', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }
    }

    // -------------------------------------------------------------------------
    // UC-17: IrReceiptPostingService
    // -------------------------------------------------------------------------

    public function testIrReceiptPostsFifoSoAcceptedAndWhDefectRejectedWithoutPostingHold(): void
    {
        $h = $this->createHarness();

        // IR #10: qty_accepted = 900, qty_hold = 50, qty_rejected = 50
        // PRO #10 has SO #1 (prio 1, open 600) and SO #2 (prio 2, open 400)
        // Expected FIFO: SO #1 gets 600, SO #2 gets 300; Rejected 50 -> WH-DEFECT; Hold 50 -> NEVER posted
        $posted = $h['irPosting']->postIrReceipt([
            'inspection_report_id' => 10,
            'receipt_date'         => '2026-12-15',
            'expired_date'         => '2027-06-15',
            'fg_locations'         => [1 => 6, 2 => 6],
            'defect_location_id'   => 8,
        ], 6, 'idem-post-ir-10');

        $this->assertSame('IRR-RCV-202612-0001', $posted['ir_receipt_number']);
        $this->assertSame('900.0000', $posted['qty_accepted_posted']);
        $this->assertSame('50.0000', $posted['qty_rejected_posted']);
        $this->assertSame(1, $h['db']->commits);

        // Verify WH-FG items locked to SO #1 (600) and SO #2 (300), and WH-DEFECT (50) with sales_order_id = NULL
        $this->assertCount(3, $h['db']->irReceiptItems);
        $this->assertSame(1, $h['db']->irReceiptItems[0]['sales_order_id']);
        $this->assertSame('600.0000', $h['db']->irReceiptItems[0]['qty_received']);
        $this->assertSame(2, $h['db']->irReceiptItems[1]['sales_order_id']);
        $this->assertSame('300.0000', $h['db']->irReceiptItems[1]['qty_received']);
        $this->assertNull($h['db']->irReceiptItems[2]['sales_order_id']);
        $this->assertSame('50.0000', $h['db']->irReceiptItems[2]['qty_received']);

        // Total stock ledger IN must equal 950 (Hold 50 NEVER posted)
        $totalLedgerIn = '0.0000';
        foreach ($h['db']->stockLedgers as $sl) {
            $totalLedgerIn = bcadd($totalLedgerIn, (string) $sl['qty_change'], 4);
        }
        $this->assertSame('950.0000', $totalLedgerIn);

        // API-25 fulfillment updated
        $this->assertCount(1, $h['proAllocFulfillCalls']);
        $this->assertSame('600.0000', $h['proAllocFulfillCalls'][0]['allocations'][0]['qty_fulfilled_delta']);
        $this->assertSame('300.0000', $h['proAllocFulfillCalls'][0]['allocations'][1]['qty_fulfilled_delta']);

        // Defect batch has source_type = IR_RECEIPT and reject_disposition = NONE
        $defBatchId = $h['db']->irReceiptItems[2]['batch_id'];
        $this->assertSame('IR_RECEIPT', $h['db']->batches[$defBatchId]['source_type']);
        $this->assertSame('NONE', $h['db']->batches[$defBatchId]['reject_disposition']);

        // KPI includes posted_total_docs & posted_month_docs
        $irKpi = $h['irPosting']->getKpiSummary();
        $this->assertSame(1, $irKpi['posted_total_docs']);
        $this->assertSame(1, $irKpi['posted_month_docs']);

        // VAL-086 duplicate initial IR rejected
        try {
            $h['irPosting']->postIrReceipt([
                'inspection_report_id' => 10,
                'receipt_date'         => '2026-12-15',
                'expired_date'         => '2027-06-15',
                'fg_locations'         => [1 => 6, 2 => 6],
                'defect_location_id'   => 8,
            ], 6, 'idem-post-ir-10-dup');
            $this->fail('Expected VAL-086 on duplicate initial IR posting');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-086', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }
    }

    public function testIrReceiptHoldResolutionPostsReleaseAcceptedAndRejectsInvalidExpiryVal087(): void
    {
        $h = $this->createHarness();

        // VAL-087: client tampering with expired_date different from locked pro_results.expired_date
        try {
            $h['irPosting']->postIrReceipt([
                'inspection_report_id' => 10,
                'hold_resolution_id'   => 20,
                'receipt_date'         => '2026-12-15',
                'expired_date'         => '2028-01-01',
                'fg_location_id'       => 6,
            ], 6, 'idem-hold-tamper-exp');
            $this->fail('Expected VAL-087 when client tampers with locked expired_date');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-087', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // VAL-087: locked pro_results.expired_date <= receipt_date (expired upon receipt)
        try {
            $h['irPosting']->postIrReceipt([
                'inspection_report_id' => 10,
                'hold_resolution_id'   => 20,
                'receipt_date'         => '2027-06-15',
                'fg_location_id'       => 6,
            ], 6, 'idem-hold-bad-exp');
            $this->fail('Expected VAL-087 when pro_results.expired_date <= receipt_date');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-087', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        // Valid Hold Resolution #20 (RELEASE_ACCEPTED 50 PCS -> inherits locked pro_results.expired_date even without client input)
        $res = $h['irPosting']->postIrReceipt([
            'inspection_report_id' => 10,
            'hold_resolution_id'   => 20,
            'receipt_date'         => '2026-12-15',
            'fg_location_id'       => 6,
        ], 6, 'idem-hold-ok-20');

        $this->assertSame('50.0000', $res['qty_accepted_posted']);
        $this->assertSame('0.0000', $res['qty_rejected_posted']);
        $this->assertSame(20, $res['hold_resolution_id']);
        $this->assertSame('2027-06-15', $res['expired_date']);
        $this->assertSame(6, $res['shelf_life_months_snapshot']);
    }

    public function testIrReceiptRollsBackAtomicallyWhenApi25Fails(): void
    {
        $h = $this->createHarness(['failApi25' => true]);

        try {
            $h['irPosting']->postIrReceipt([
                'inspection_report_id' => 10,
                'receipt_date'         => '2026-12-15',
                'expired_date'         => '2027-06-15',
                'fg_locations'         => [1 => 6, 2 => 6],
                'defect_location_id'   => 8,
            ], 6, 'idem-post-ir-rollback');
            $this->fail('Expected RuntimeException from API-25');
        } catch (\RuntimeException $e) {
            $this->assertSame('API-25 down', $e->getMessage());
        }

        $this->assertSame(1, $h['db']->rollbacks);
        $this->assertSame(0, $h['db']->commits);
        $this->assertCount(0, $h['db']->irReceipts);
        $this->assertCount(0, $h['db']->irReceiptItems);
        $this->assertCount(0, $h['db']->stockLedgers);
    }

    // -------------------------------------------------------------------------
    // UC-17: ReturnReceiptPostingService
    // -------------------------------------------------------------------------

    public function testReturnReceiptPostsToWhDefectAndTriggersApi05DecreaseAndApi07(): void
    {
        $h = $this->createHarness();

        $posted = $h['returnPosting']->postReturnReceipt([
            'sales_return_id' => 30,
            'warehouse_code'  => 'WH-DEFECT',
            'receipt_date'    => '2026-12-15',
            'notes'           => '20 pcs bocor diterima fisik',
            'items'           => [
                [
                    'sales_return_item_id' => 301,
                    'qty_received'         => '20.0000',
                    'location_id'          => 8,
                    'source_batch_id'      => 201,
                    'expired_date'         => '2027-06-04',
                ],
            ],
        ], 6, 'idem-rr-30');

        $this->assertSame('RR-202612-0001', $posted['rr_number']);
        $this->assertSame('WH-DEFECT', $posted['warehouse_code']);
        $this->assertSame('Replacement In Progress', $posted['return_status']);
        $this->assertSame(1, $h['db']->commits);

        // Verify batch created with source_type = RETURN_RECEIPT
        $newBatchId = $posted['items'][0]['batch_id'];
        $this->assertSame('RETURN_RECEIPT', $h['db']->batches[$newBatchId]['source_type']);
        $this->assertSame('2027-06-04', $h['db']->batches[$newBatchId]['expired_date']);
        $this->assertSame(201, $posted['items'][0]['source_batch_id']);

        // Verify stock ledger IN (RETURN_RECEIPT) to WH-DEFECT (wh=4), sales_order_id = NULL
        $this->assertCount(1, $h['db']->stockLedgers);
        $this->assertSame('RETURN_RECEIPT', $h['db']->stockLedgers[0]['reference_type']);
        $this->assertSame(4, $h['db']->stockLedgers[0]['warehouse_id']);
        $this->assertNull($h['db']->stockLedgers[0]['sales_order_id']);
        $this->assertSame('20.0000', $h['db']->stockLedgers[0]['qty_change']);

        // Verify API-05 called with direction = DECREASE
        $this->assertCount(1, $h['soProgressCalls']);
        $this->assertSame('DECREASE', $h['soProgressCalls'][0]['payload']['direction']);
        $this->assertSame('20.0000', $h['soProgressCalls'][0]['payload']['items'][0]['qty_delta_base']);

        // Verify API-07 called with Replacement In Progress & qty_received_defect(_base)
        $this->assertCount(1, $h['retStateCalls']);
        $this->assertSame('Replacement In Progress', $h['retStateCalls'][0]['payload']['target_status']);
        $this->assertSame('20.0000', $h['retStateCalls'][0]['payload']['items_progress'][0]['qty_received_defect_base']);

        // VAL-086 duplicate return receipt rejected
        try {
            $h['returnPosting']->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => '2026-12-15',
                'items'           => [
                    [
                        'sales_return_item_id' => 301,
                        'qty_received'         => '20.0000',
                        'location_id'          => 8,
                        'expired_date'         => '2027-06-04',
                    ],
                ],
            ], 6, 'idem-rr-30-dup');
            $this->fail('Expected VAL-086 on duplicate return receipt');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-086', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }
    }

    public function testReturnReceiptEnforcesVal088Val089Val089bVal090AndRollsBackOnApi05Failure(): void
    {
        $h = $this->createHarness();

        // VAL-090: non WH-DEFECT warehouse or location
        try {
            $h['returnPosting']->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-FG',
                'receipt_date'    => '2026-12-15',
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '10', 'location_id' => 8, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-rr-val090-wh');
            $this->fail('Expected VAL-090 for WH-FG');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-090', $e->getErrorCode());
        }

        try {
            $h['returnPosting']->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => '2026-12-15',
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '10', 'location_id' => 6, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-rr-val090-loc');
            $this->fail('Expected VAL-090 for WH-FG location');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-090', $e->getErrorCode());
        }

        // VAL-088: RET status != Approved (RET #31 is Pending QC)
        try {
            $h['returnPosting']->postReturnReceipt([
                'sales_return_id' => 31,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => '2026-12-15',
                'items'           => [['sales_return_item_id' => 302, 'qty_received' => '10', 'location_id' => 8, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-rr-val088');
            $this->fail('Expected VAL-088 for non-Approved RET');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-088', $e->getErrorCode());
        }

        // VAL-089: qty_received > qty_return_base
        try {
            $h['returnPosting']->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => '2026-12-15',
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '25', 'location_id' => 8, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-rr-val089');
            $this->fail('Expected VAL-089 when qty_received > qty_return_base');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-089', $e->getErrorCode());
        }

        // VAL-089b: missing expired_date
        try {
            $h['returnPosting']->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => '2026-12-15',
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '10', 'location_id' => 8, 'expired_date' => '']],
            ], 6, 'idem-rr-val089b');
            $this->fail('Expected VAL-089b when expired_date is empty');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-089b', $e->getErrorCode());
        }

        // Atomic rollback when API-05 fails
        $hFail = $this->createHarness(['failApi05' => true]);
        try {
            $hFail['returnPosting']->postReturnReceipt([
                'sales_return_id' => 30,
                'warehouse_code'  => 'WH-DEFECT',
                'receipt_date'    => '2026-12-15',
                'items'           => [['sales_return_item_id' => 301, 'qty_received' => '20', 'location_id' => 8, 'expired_date' => '2027-06-04']],
            ], 6, 'idem-rr-rollback');
            $this->fail('Expected RuntimeException from API-05');
        } catch (\RuntimeException $e) {
            $this->assertSame('API-05 down', $e->getMessage());
        }

        $this->assertSame(1, $hFail['db']->rollbacks);
        $this->assertSame(0, $hFail['db']->commits);
        $this->assertCount(0, $hFail['db']->returnReceipts);
        $this->assertCount(0, $hFail['db']->stockLedgers);
    }

    public function testReturnReceiptReadLayerSupportsKpiFiltersLocationsAndClaimConversion(): void
    {
        $h = $this->createHarness();

        /** @var ReturnReceiptPostingService $retService */
        $retService = $h['returnPosting'];

        // Form data claim_summary computes SO unit conversion (20 PCS = 0.5 DUS) before posting
        $form = $retService->getFormData(30);
        $this->assertIsArray($form);
        $this->assertTrue($form['claim_summary']['has_so_conversion']);
        $this->assertSame('DUS', $form['claim_summary']['so_unit_code']);
        $this->assertSame('0.5000', $form['claim_summary']['so_equiv_qty']);

        // Seed 1 posted Return Receipt
        $retService->postReturnReceipt([
            'sales_return_id' => 30,
            'warehouse_code'  => 'WH-DEFECT',
            'receipt_date'    => '2026-12-15',
            'notes'           => '20 pcs kemasan bocor',
            'items'           => [
                [
                    'sales_return_item_id' => 301,
                    'qty_received'         => '20.0000',
                    'location_id'          => 8,
                    'source_batch_id'      => 201,
                    'expired_date'         => '2027-06-04',
                ],
            ],
        ], 6, 'idem-rr-read-01');

        // KPI includes posted_total_docs
        $kpi = $retService->getKpiSummary();
        $this->assertSame(1, $kpi['posted_total_docs']);

        // Locations helper returns WH-DEFECT locations
        $locs = $retService->getWhDefectLocations();
        $this->assertCount(1, $locs);
        $this->assertSame('LOC-DEF-A1', $locs[0]['code']);

        // History with filters (in_progress matches; completed & unknown location return 0)
        $histMatch = $retService->listHistory([
            'return_status' => 'in_progress',
            'location_code' => 'LOC-DEF-A1',
        ]);
        $this->assertCount(1, $histMatch['items']);
        $this->assertSame('LOC-DEF-A1', $histMatch['items'][0]['items_detail'][0]['location_code']);
        $this->assertSame('FG-KTG-ORI', $histMatch['items'][0]['items_detail'][0]['item_code']);

        $histEmptyStatus = $retService->listHistory(['return_status' => 'completed']);
        $this->assertCount(0, $histEmptyStatus['items']);

        $histEmptyLoc = $retService->listHistory(['location_code' => 'LOC-DEF-99']);
        $this->assertCount(0, $histEmptyLoc['items']);
    }

    // -------------------------------------------------------------------------
    // Harness Builder
    // -------------------------------------------------------------------------

    /**
     * @param array<string, bool> $flags
     *
     * @return array<string, mixed>
     */
    private function createHarness(array $flags = []): array
    {
        $db = new InMemoryReceiptDb();

        $auditLog = new class ($db) implements AuditLogServiceInterface {
            public function __construct(private InMemoryReceiptDb $db)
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
                return ['items' => $this->db->auditLogs, 'pagination' => ['page' => 1, 'per_page' => 50, 'total' => count($this->db->auditLogs)]];
            }
        };

        $sequence = new class ($db) implements DocumentSequenceServiceInterface {
            /** @var array<string, int> */
            private array $seq = [];

            public function __construct(private InMemoryReceiptDb $db)
            {
            }

            public function generateNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array
            {
                $period                = $periodYm ?: '202612';
                $key                   = "{$docType}|{$period}";
                $this->seq[$key]       = ($this->seq[$key] ?? 0) + 1;
                $pad                   = str_starts_with($docType, 'BTH-') ? 3 : 4;
                $num                   = sprintf('%s-%s-%s', $docType, $period, str_pad((string) $this->seq[$key], $pad, '0', STR_PAD_LEFT));

                return ['doc_type' => $docType, 'period_ym' => $period, 'sequence_number' => $this->seq[$key], 'document_number' => $num];
            }

            public function previewNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array
            {
                $period = $periodYm ?: '202612';
                $next   = ($this->seq["{$docType}|{$period}"] ?? 0) + 1;
                $pad    = str_starts_with($docType, 'BTH-') ? 3 : 4;

                return ['doc_type' => $docType, 'period_ym' => $period, 'sequence_number' => $next, 'document_number' => sprintf('%s-%s-%s', $docType, $period, str_pad((string) $next, $pad, '0', STR_PAD_LEFT))];
            }
        };

        $stockRepo = new class ($db) implements StockMutationRepositoryInterface {
            public function __construct(private InMemoryReceiptDb $db)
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

            public function ensureAndLockBalance(
                int $itemId,
                int $warehouseId,
                int $locationId,
                int $batchId,
                ?int $salesOrderId,
                string $updatedAt
            ): array {
                $key = $this->balKey($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
                if (! isset($this->db->stockBalances[$key])) {
                    $this->db->stockBalances[$key] = [
                        'id'             => count($this->db->stockBalances) + 1,
                        'item_id'        => $itemId,
                        'warehouse_id'   => $warehouseId,
                        'location_id'    => $locationId,
                        'batch_id'       => $batchId,
                        'sales_order_id' => $salesOrderId,
                        'qty_on_hand'    => '0.0000',
                        'updated_at'     => $updatedAt,
                    ];
                }

                return [
                    'id'          => (int) $this->db->stockBalances[$key]['id'],
                    'qty_on_hand' => (string) $this->db->stockBalances[$key]['qty_on_hand'],
                ];
            }

            public function lockBalanceForOut(
                int $itemId,
                int $warehouseId,
                int $locationId,
                int $batchId,
                ?int $salesOrderId
            ): ?array {
                $key = $this->balKey($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
                if (! isset($this->db->stockBalances[$key])) {
                    return null;
                }

                return [
                    'id'          => (int) $this->db->stockBalances[$key]['id'],
                    'qty_on_hand' => (string) $this->db->stockBalances[$key]['qty_on_hand'],
                ];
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

            private function balKey(int $itemId, int $whId, int $locId, int $batchId, ?int $salesOrderId): string
            {
                return sprintf('%d|%d|%d|%d|%s', $itemId, $whId, $locId, $batchId, $salesOrderId ?? 'null');
            }
        };

        $stockMutation = new StockMutationService($stockRepo);
        $idempotency   = new IdempotencyGuard($db);

        $irQuery = new class ($db) implements InspectionReportQueryServiceInterface {
            public function __construct(private InMemoryReceiptDb $db)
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

        $proAllocFulfillCalls = new \ArrayObject();
        $proAllocation        = new class ($db, $proAllocFulfillCalls, $flags['failApi25'] ?? false) implements ProAllocationServiceInterface {
            public function __construct(
                private InMemoryReceiptDb $db,
                private \ArrayObject $calls,
                private bool $shouldFail
            ) {
            }

            public function getOrderedAllocations(int $proId): array
            {
                return [
                    'pro_id'      => $proId,
                    'pro_number'  => 'PRO-202612-0010',
                    'pro_type'    => 'KONSOLIDASI',
                    'item_fg_id'  => 1,
                    'qty_target'  => '1000.0000',
                    'allocations' => $this->db->proAllocations[$proId] ?? [],
                ];
            }

            public function recordFulfillment(int $proId, array $payload, ?string $idempotencyKey = null): array
            {
                if ($this->shouldFail) {
                    throw new \RuntimeException('API-25 down');
                }
                $this->calls->append($payload);

                return ['pro_id' => $proId, 'updated_allocations' => $payload['allocations'] ?? []];
            }
        };

        $salesReturnQuery = new class ($db) implements SalesReturnQueryServiceInterface {
            public function __construct(private InMemoryReceiptDb $db)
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
                $ret          = $this->db->salesReturns[$retId];
                $rawItems     = $this->db->salesReturnItems[$retId] ?? [];
                $retItems     = [];
                foreach ($rawItems as $ri) {
                    $item = $this->db->items[$ri['item_id']] ?? ['code' => 'FG-0001', 'name' => 'Produk'];
                    $retItems[] = array_merge($ri, [
                        'sales_return_item_id' => $ri['id'],
                        'item_code'            => $item['code'],
                        'item_name'            => $item['name'],
                        'unit_code'            => 'PCS',
                        'base_unit_code'       => 'PCS',
                        'so_unit_code'         => 'DUS',
                        'so_conversion_factor' => '40.0000',
                    ]);
                }

                return array_merge($ret, [
                    'sales_return_id' => $retId,
                    'do_number'       => 'DO-202612-0008',
                    'so_number'       => 'SO-202612-0001',
                    'customer_name'   => 'PT Sumber Makmur Jaya',
                    'items'           => $retItems,
                ]);
            }
        };

        $soProgressCalls = new \ArrayObject();
        $soProgress      = new class ($soProgressCalls, $flags['failApi05'] ?? false) implements SalesOrderProgressServiceInterface {
            public function __construct(private \ArrayObject $calls, private bool $shouldFail)
            {
            }

            public function adjustProgress(int $soId, array $payload, ?string $idempotencyKey = null): array
            {
                if ($this->shouldFail) {
                    throw new \RuntimeException('API-05 down');
                }
                $this->calls->append(['so_id' => $soId, 'payload' => $payload]);

                return ['sales_order_id' => $soId, 'new_status' => 'Partially Delivered', 'status' => 'Partially Delivered'];
            }
        };

        $retStateCalls = new \ArrayObject();
        $retState      = new class ($db, $retStateCalls) implements SalesReturnStateServiceInterface {
            public function __construct(private InMemoryReceiptDb $db, private \ArrayObject $calls)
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
            public function __construct(private InMemoryReceiptDb $db)
            {
            }

            public function getByDeliveryOrder(int $deliveryOrderId): array
            {
                return $this->db->dispatchTraces[$deliveryOrderId] ?? [];
            }
        };

        return [
            'db'                 => $db,
            'queueService'       => new IrReceiptQueueService($db, $idempotency, $auditLog),
            'dispositionService' => new BatchDispositionService($db, $auditLog, $idempotency),
            'irPosting'          => new IrReceiptPostingService($db, $sequence, $stockMutation, $auditLog, $idempotency, $irQuery, $proAllocation, self::CLOCK_DATE),
            'returnPosting'      => new ReturnReceiptPostingService($db, $sequence, $stockMutation, $auditLog, $idempotency, $salesReturnQuery, $soProgress, $retState, $dispatchTrace, self::CLOCK_DATE),
            'proAllocFulfillCalls' => $proAllocFulfillCalls,
            'soProgressCalls'    => $soProgressCalls,
            'retStateCalls'      => $retStateCalls,
        ];
    }
}

/**
 * In-memory PostgreSQL Connection mock tailored for Receipt unit tests.
 */
final class InMemoryReceiptDb extends BaseConnection
{
    public int $commits   = 0;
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
        200 => ['id' => 200, 'batch_number' => 'BTH-DEF-202612-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-01', 'reject_disposition' => 'NONE'],
        201 => ['id' => 201, 'batch_number' => 'BTH-FG-202612-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-04', 'reject_disposition' => 'NONE'],
    ];

    /** @var array<string, array<string, mixed>> */
    public array $stockBalances = [
        '1|4|8|200|null' => ['id' => 1, 'item_id' => 1, 'warehouse_id' => 4, 'location_id' => 8, 'batch_id' => 200, 'sales_order_id' => null, 'qty_on_hand' => '40.0000'],
        '1|3|6|201|1'    => ['id' => 2, 'item_id' => 1, 'warehouse_id' => 3, 'location_id' => 6, 'batch_id' => 201, 'sales_order_id' => 1, 'qty_on_hand' => '500.0000'],
    ];

    /** @var list<array<string, mixed>> */
    public array $stockLedgers = [];

    /** @var array<int, array<string, mixed>> */
    public array $inspectionReports = [
        10 => [
            'id'                         => 10,
            'ir_number'                  => 'IR-202612-0010',
            'pro_result_id'              => 10,
            'pro_id'                     => 10,
            'pro_number'                 => 'PRO-202612-0010',
            'batch_number'               => 'BTH-PRO-202612-0010',
            'item_fg_id'                 => 1,
            'pro_expired_date'           => '2027-06-15',
            'expired_date'               => '2027-06-15',
            'shelf_life_months_snapshot' => 6,
            'qty_accepted'               => '900.0000',
            'qty_hold'                   => '50.0000',
            'qty_rejected'               => '50.0000',
        ],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $holdResolutions = [
        20 => [
            'id'                   => 20,
            'inspection_report_id' => 10,
            'resolution_type'      => 'RELEASE_ACCEPTED',
            'qty_resolved'         => '50.0000',
        ],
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
        30 => [
            ['id' => 301, 'delivery_order_item_id' => 8, 'sales_order_item_id' => 1, 'item_id' => 1, 'conversion_factor_snapshot' => '1.0000', 'qty_return' => '20.0000', 'qty_return_base' => '20.0000'],
        ],
        31 => [
            ['id' => 302, 'delivery_order_item_id' => 8, 'sales_order_item_id' => 1, 'item_id' => 1, 'conversion_factor_snapshot' => '1.0000', 'qty_return' => '10.0000', 'qty_return_base' => '10.0000'],
        ],
    ];

    /** @var array<int, list<array<string, mixed>>> */
    public array $dispatchTraces = [
        8 => [
            ['delivery_order_item_id' => 8, 'item_id' => 1, 'batch_id' => 201, 'batch_number' => 'BTH-FG-202612-001', 'expired_date' => '2027-06-04'],
        ],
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
                'batches'            => $this->batches,
                'stockBalances'      => $this->stockBalances,
                'stockLedgers'       => $this->stockLedgers,
                'irReceipts'         => $this->irReceipts,
                'irReceiptItems'     => $this->irReceiptItems,
                'returnReceipts'     => $this->returnReceipts,
                'returnReceiptItems' => $this->returnReceiptItems,
                'auditLogs'          => $this->auditLogs,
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

        // IdempotencyGuard::assertUniqueKey on ir_receipts or return_receipts
        if (str_contains($sql, 'FROM ir_receipts WHERE idempotency_key')) {
            $key = (string) ($binds[0] ?? '');
            foreach ($this->irReceipts as $r) {
                if (($r['idempotency_key'] ?? '') === $key) {
                    return $this->makeResult([['id' => $r['id']]]);
                }
            }
            return $this->makeResult([]);
        }
        if (str_contains($sql, 'FROM return_receipts WHERE idempotency_key')) {
            $key = (string) ($binds[0] ?? '');
            foreach ($this->returnReceipts as $r) {
                if (($r['idempotency_key'] ?? '') === $key) {
                    return $this->makeResult([['id' => $r['id']]]);
                }
            }
            return $this->makeResult([]);
        }

        // IdempotencyGuard::assertUniqueInAuditLog
        if (str_contains($sql, 'FROM master_log_activities') && str_contains($sql, 'idempotency_key')) {
            $domain = (string) ($binds[0] ?? '');
            $action = (string) ($binds[1] ?? '');
            $key    = (string) ($binds[2] ?? '');
            foreach ($this->auditLogs as $log) {
                if (($log['domain_code'] ?? '') === $domain && ($log['action'] ?? '') === $action && (($log['payload']['idempotency_key'] ?? null) === $key)) {
                    return $this->makeResult([['id' => $log['id']]]);
                }
            }
            return $this->makeResult([]);
        }

        if ((str_contains($sql, 'FROM inspection_reports WHERE id = ?') || (str_contains($sql, 'FROM inspection_reports ir') && ! str_contains($sql, 'FOR UPDATE')))) {
            $irId = (int) ($binds[0] ?? 0);
            return isset($this->inspectionReports[$irId])
                ? $this->makeResult([$this->inspectionReports[$irId]])
                : $this->makeResult([]);
        }

        // Existing ir_receipts check
        if (str_contains($sql, 'FROM ir_receipts WHERE inspection_report_id = ? AND hold_resolution_id IS NULL')) {
            $irId = (int) ($binds[0] ?? 0);
            foreach ($this->irReceipts as $r) {
                if ((int) $r['inspection_report_id'] === $irId && $r['hold_resolution_id'] === null) {
                    return $this->makeResult([['id' => $r['id']]]);
                }
            }
            return $this->makeResult([]);
        }
        if (str_contains($sql, 'FROM ir_receipts WHERE hold_resolution_id = ?')) {
            $hrId = (int) ($binds[0] ?? 0);
            foreach ($this->irReceipts as $r) {
                if ($r['hold_resolution_id'] !== null && (int) $r['hold_resolution_id'] === $hrId) {
                    return $this->makeResult([['id' => $r['id']]]);
                }
            }
            return $this->makeResult([]);
        }

        // Existing return_receipts check
        if (str_contains($sql, 'FROM return_receipts WHERE sales_return_id = ?')) {
            $retId = (int) ($binds[0] ?? 0);
            foreach ($this->returnReceipts as $r) {
                if ((int) $r['sales_return_id'] === $retId) {
                    return $this->makeResult([['id' => $r['id']]]);
                }
            }
            return $this->makeResult([]);
        }

        // Batch lookup / lock
        if (str_contains($sql, 'FROM batches WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);
            return $this->makeResult(isset($this->batches[$id]) ? [$this->batches[$id]] : []);
        }

        // WH-DEFECT stock sum check for API-14
        if (str_contains($sql, "w.code = 'WH-DEFECT'") && str_contains($sql, 'SUM(sb.qty_on_hand)')) {
            $batchId = (int) ($binds[0] ?? 0);
            $sum     = '0.0000';
            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['batch_id'] === $batchId && (int) $sb['warehouse_id'] === 4) {
                    $sum = bcadd($sum, (string) $sb['qty_on_hand'], 4);
                }
            }
            return $this->makeResult([['qty' => $sum]]);
        }

        if (str_contains($sql, 'UPDATE batches SET reject_disposition')) {
            $batchId = (int) $binds[2];
            if (isset($this->batches[$batchId])) {
                $this->batches[$batchId]['reject_disposition'] = $binds[0];
            }
            return $this->makeResult([]);
        }

        // Warehouse lookup
        if (str_contains($sql, 'FROM warehouses WHERE code = ?')) {
            $code = (string) ($binds[0] ?? '');
            foreach ($this->warehouses as $w) {
                if ($w['code'] === $code) {
                    return $this->makeResult([$w]);
                }
            }
            return $this->makeResult([]);
        }

        // Location validation
        if (str_contains($sql, 'FROM warehouse_locations WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);
            return $this->makeResult(isset($this->locations[$id]) ? [$this->locations[$id]] : []);
        }

        // Lock inspection_reports FOR UPDATE
        if (str_contains($sql, 'FROM inspection_reports ir') && str_contains($sql, 'FOR UPDATE OF ir')) {
            $irId = (int) ($binds[0] ?? 0);
            return $this->makeResult(isset($this->inspectionReports[$irId]) ? [$this->inspectionReports[$irId]] : []);
        }

        // Lock ir_hold_resolutions FOR UPDATE
        if (str_contains($sql, 'FROM ir_hold_resolutions') && str_contains($sql, 'FOR UPDATE')) {
            $hrId = (int) ($binds[0] ?? 0);
            $irId = (int) ($binds[1] ?? 0);
            $row  = $this->holdResolutions[$hrId] ?? null;
            if ($row !== null && (int) $row['inspection_report_id'] === $irId) {
                return $this->makeResult([$row]);
            }
            return $this->makeResult([]);
        }

        // Lock sales_returns FOR UPDATE
        if (str_contains($sql, 'FROM sales_returns') && str_contains($sql, 'FOR UPDATE')) {
            $retId = (int) ($binds[0] ?? 0);
            return $this->makeResult(isset($this->salesReturns[$retId]) ? [$this->salesReturns[$retId]] : []);
        }

        // Lock sales_return_items FOR UPDATE
        if (str_contains($sql, 'FROM sales_return_items sri') && str_contains($sql, 'FOR UPDATE')) {
            $retId = (int) ($binds[0] ?? 0);
            return $this->makeResult($this->salesReturnItems[$retId] ?? []);
        }

        // INSERT batches
        if (str_contains($sql, 'INSERT INTO batches')) {
            $id = $this->batchSeq++;
            $sourceType = str_contains($sql, "'IR_RECEIPT'") ? 'IR_RECEIPT' : 'RETURN_RECEIPT';
            $this->batches[$id] = [
                'id'                 => $id,
                'batch_number'       => $binds[0],
                'item_id'            => (int) $binds[1],
                'source_type'        => $sourceType,
                'expired_date'       => $binds[2],
                'reject_disposition' => 'NONE',
            ];
            return $this->makeResult([['id' => $id]]);
        }

        // INSERT ir_receipts
        if (str_contains($sql, 'INSERT INTO ir_receipts')) {
            $id = $this->irReceiptSeq++;
            $this->irReceipts[$id] = [
                'id'                   => $id,
                'ir_receipt_number'    => $binds[0],
                'inspection_report_id' => (int) $binds[1],
                'hold_resolution_id'   => $binds[2] !== null ? (int) $binds[2] : null,
                'receipt_date'         => $binds[3],
                'idempotency_key'      => $binds[4],
                'posted_by'            => (int) $binds[5],
            ];
            return $this->makeResult([['id' => $id]]);
        }

        // INSERT ir_receipt_items
        if (str_contains($sql, 'INSERT INTO ir_receipt_items')) {
            $isAccepted = str_contains($sql, "'ACCEPTED'");
            if ($isAccepted) {
                $this->irReceiptItems[] = [
                    'ir_receipt_id'  => (int) $binds[0],
                    'item_id'        => (int) $binds[1],
                    'qc_category'    => 'ACCEPTED',
                    'sales_order_id' => (int) $binds[2],
                    'warehouse_id'   => (int) $binds[3],
                    'location_id'    => (int) $binds[4],
                    'batch_id'       => (int) $binds[5],
                    'qty_received'   => $binds[6],
                    'expired_date'   => $binds[7],
                ];
            } else {
                $this->irReceiptItems[] = [
                    'ir_receipt_id'  => (int) $binds[0],
                    'item_id'        => (int) $binds[1],
                    'qc_category'    => 'REJECTED',
                    'sales_order_id' => null,
                    'warehouse_id'   => (int) $binds[2],
                    'location_id'    => (int) $binds[3],
                    'batch_id'       => (int) $binds[4],
                    'qty_received'   => $binds[5],
                    'expired_date'   => $binds[6],
                ];
            }
            return $this->makeResult([]);
        }

        // INSERT return_receipts
        if (str_contains($sql, 'INSERT INTO return_receipts')) {
            $id = $this->rrSeq++;
            $this->returnReceipts[$id] = [
                'id'              => $id,
                'rr_number'       => $binds[0],
                'sales_return_id' => (int) $binds[1],
                'receipt_date'    => $binds[2],
                'warehouse_id'    => (int) $binds[3],
                'notes'           => $binds[4],
                'idempotency_key' => $binds[5],
                'posted_by'       => (int) $binds[6],
            ];
            return $this->makeResult([['id' => $id]]);
        }

        // Total & monthly posted count on ir_receipts (getKpiSummary)
        if (str_contains($sql, 'SELECT COUNT(*) AS docs') && str_contains($sql, 'FROM ir_receipts') && ! str_contains($sql, 'FROM ir_receipts irr')) {
            if (str_contains($sql, 'BETWEEN')) {
                $s   = (string) ($binds[0] ?? '');
                $e   = (string) ($binds[1] ?? '');
                $cnt = 0;
                foreach ($this->irReceipts as $irr) {
                    if (($irr['receipt_date'] ?? '') >= $s && ($irr['receipt_date'] ?? '') <= $e) {
                        $cnt++;
                    }
                }

                return $this->makeResult([['docs' => $cnt]]);
            }

            return $this->makeResult([['docs' => count($this->irReceipts)]]);
        }

        // Total posted count (getKpiSummary)
        if (str_contains($sql, 'SELECT COUNT(*) AS cnt FROM return_receipts') && ! str_contains($sql, 'FROM return_receipts rr')) {
            if (str_contains($sql, 'BETWEEN')) {
                $s   = (string) ($binds[0] ?? '');
                $e   = (string) ($binds[1] ?? '');
                $cnt = 0;
                foreach ($this->returnReceipts as $rr) {
                    if ($rr['receipt_date'] >= $s && $rr['receipt_date'] <= $e) {
                        $cnt++;
                    }
                }

                return $this->makeResult([['cnt' => $cnt]]);
            }

            return $this->makeResult([['cnt' => count($this->returnReceipts)]]);
        }

        // getWhDefectLocations / getLocationsByWarehouseCode
        if (str_contains($sql, 'FROM warehouse_locations wl') && str_contains($sql, 'INNER JOIN warehouses w')) {
            $whCode = (string) ($binds[0] ?? '');
            $out    = [];
            foreach ($this->locations as $loc) {
                $wh = $this->warehouses[$loc['warehouse_id']] ?? null;
                if ($wh !== null && $wh['code'] === $whCode && ! empty($loc['is_active'])) {
                    $out[] = ['id' => $loc['id'], 'code' => $loc['code'], 'name' => $loc['name']];
                }
            }

            return $this->makeResult($out);
        }

        // listHistory count/rows on return_receipts
        if (str_contains($sql, 'FROM return_receipts rr')) {
            $filterStatus = null;
            $filterLoc    = null;
            if (str_contains($sql, 'sr.status = ?') && str_contains($sql, 'wl_f.code = ?')) {
                $filterStatus = (string) ($binds[0] ?? '');
                $filterLoc    = (string) ($binds[1] ?? '');
            } elseif (str_contains($sql, 'sr.status = ?')) {
                $filterStatus = (string) ($binds[0] ?? '');
            } elseif (str_contains($sql, 'wl_f.code = ?')) {
                $filterLoc = (string) ($binds[0] ?? '');
            }

            $matched = [];
            foreach ($this->returnReceipts as $rr) {
                $sr = $this->salesReturns[$rr['sales_return_id']] ?? ['return_number' => 'RET', 'status' => 'Replacement In Progress'];
                if ($filterStatus !== null && $sr['status'] !== $filterStatus) {
                    continue;
                }
                if ($filterLoc !== null) {
                    $hasLoc = false;
                    foreach ($this->returnReceiptItems as $rri) {
                        $loc = $this->locations[$rri['location_id']] ?? null;
                        if ((int) $rri['return_receipt_id'] === (int) $rr['id'] && $loc !== null && $loc['code'] === $filterLoc) {
                            $hasLoc = true;
                        }
                    }
                    if (! $hasLoc) {
                        continue;
                    }
                }

                $matched[] = array_merge($rr, [
                    'warehouse_code'       => 'WH-DEFECT',
                    'posted_by_name'       => 'Agus Gudang',
                    'created_at'           => '2026-12-15 10:00:00+07',
                    'return_number'        => $sr['return_number'],
                    'return_status'        => $sr['status'],
                    'so_number'            => 'SO-202612-0001',
                    'do_number'            => 'DO-202612-0008',
                    'customer_name'        => 'PT Sumber Makmur Jaya',
                    'return_inspection_id' => null,
                    'ir_return_number'     => null,
                ]);
            }

            if (str_contains($sql, 'SELECT COUNT(*) AS cnt')) {
                return $this->makeResult([['cnt' => count($matched)]]);
            }

            return $this->makeResult($matched);
        }

        // listHistory enriched return_receipt_items batch query
        if (str_contains($sql, 'FROM return_receipt_items rri') && str_contains($sql, 'IN (')) {
            $out = [];
            foreach ($this->returnReceiptItems as $rri) {
                $item = $this->items[$rri['item_id']] ?? ['code' => 'FG', 'name' => 'FG'];
                $loc  = $this->locations[$rri['location_id']] ?? ['code' => 'LOC-DEF-A1'];
                $b    = $this->batches[$rri['batch_id']] ?? ['batch_number' => 'BTH-RET'];
                $sri  = null;
                foreach ($this->salesReturnItems as $srItems) {
                    foreach ($srItems as $cand) {
                        if ((int) $cand['id'] === (int) $rri['sales_return_item_id']) {
                            $sri = $cand;
                        }
                    }
                }
                $out[] = [
                    'return_receipt_id' => $rri['return_receipt_id'],
                    'qty_received'      => $rri['qty_received'],
                    'item_code'         => $item['code'],
                    'item_name'         => $item['name'],
                    'base_unit_code'    => 'PCS',
                    'location_code'     => $loc['code'],
                    'batch_number'      => $b['batch_number'],
                    'qty_return'        => $sri['qty_return'] ?? $rri['qty_received'],
                    'qty_return_base'   => $sri['qty_return_base'] ?? $rri['qty_received'],
                    'claim_unit_code'   => 'PCS',
                ];
            }

            return $this->makeResult($out);
        }

        // INSERT return_receipt_items
        if (str_contains($sql, 'INSERT INTO return_receipt_items')) {
            $this->returnReceiptItems[] = [
                'return_receipt_id'    => (int) $binds[0],
                'sales_return_item_id' => (int) $binds[1],
                'item_id'              => (int) $binds[2],
                'location_id'          => (int) $binds[3],
                'source_batch_id'      => $binds[4] !== null ? (int) $binds[4] : null,
                'batch_id'             => (int) $binds[5],
                'qty_received'         => $binds[6],
                'expired_date'         => $binds[7],
            ];
            return $this->makeResult([]);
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

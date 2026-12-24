<?php

declare(strict_types=1);

use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D2\Services\SpbbPostingService;
use App\Modules\D2\Services\SpbbQueryService;
use App\Modules\D2\Services\SpbbRequestService;
use App\Modules\D2\Services\StockMutationService;
use App\Modules\D2\Services\WhProdConsumptionService;
use App\Modules\D3\Services\WorkOrderMaterialSyncService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Unit tests for SPBB FEFO domain services and REST v1 API service contracts:
 * - API-10 (SpbbRequestService)
 * - API-11 (SpbbQueryService)
 * - API-12 (WhProdConsumptionService)
 * - API-23 (WorkOrderMaterialSyncService)
 * - SpbbPostingService (FEFO auto-recommendation, split-batch, atomic posting AWAL / LANJUTAN)
 */
final class SpbbServiceTest extends CIUnitTestCase
{
    private const CLOCK_DATE = '2026-12-15';

    // -------------------------------------------------------------------------
    // API-10: SpbbRequestService
    // -------------------------------------------------------------------------

    public function testCreateRequestAwalSucceedsForReleasedWoAndValidRmItem(): void
    {
        $h = $this->createHarness();

        $res = $h['requestService']->createRequest([
            'spbb_type'    => 'AWAL',
            'pro_id'       => 10,
            'wo_id'        => 100,
            'requested_by' => 6,
            'items'        => [
                [
                    'item_id'                => 4,
                    'qty_requested'          => '200.0000',
                    'standard_cost_snapshot' => '14000.00',
                ],
            ],
        ], 'idem-req-awal-100');

        $this->assertSame('Requested', $res['status']);
        $this->assertSame('AWAL', $res['spbb_type']);
        $this->assertSame('SPBB-202612-0001', $res['spbb_number']);
        $this->assertSame(1, $h['db']->commits);
        $this->assertCount(1, $h['db']->spbbDocuments);
        $this->assertCount(1, $h['db']->spbbItems);
        $this->assertSame('200.0000', $h['db']->spbbItems[0]['qty_requested']);
        $this->assertSame('0.0000', $h['db']->spbbItems[0]['qty_issued']);
        $this->assertCount(1, $h['db']->auditLogs);
        $this->assertSame('CREATE', $h['db']->auditLogs[0]['action']);
    }

    public function testCreateRequestRejectsJasaFgAndInactiveItemsWithVal077(): void
    {
        $h = $this->createHarness();

        foreach ([9 => 'JASA', 1 => 'FG', 30 => 'INACTIVE'] as $badItemId => $label) {
            try {
                $h['requestService']->createRequest([
                    'spbb_type'    => 'AWAL',
                    'pro_id'       => 10,
                    'wo_id'        => 100,
                    'requested_by' => 6,
                    'items'        => [
                        ['item_id' => $badItemId, 'qty_requested' => '10.0000'],
                    ],
                ]);
                $this->fail("Expected VAL-077 for {$label} item");
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-077', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
            }
        }
    }

    public function testCreateRequestRejectsSecondAwalForSameWoWithVal082(): void
    {
        $h = $this->createHarness();

        $h['requestService']->createRequest([
            'spbb_type'    => 'AWAL',
            'pro_id'       => 10,
            'wo_id'        => 100,
            'requested_by' => 6,
            'items'        => [['item_id' => 4, 'qty_requested' => '50.0000']],
        ]);

        try {
            $h['requestService']->createRequest([
                'spbb_type'    => 'AWAL',
                'pro_id'       => 10,
                'wo_id'        => 100,
                'requested_by' => 6,
                'items'        => [['item_id' => 4, 'qty_requested' => '25.0000']],
            ]);
            $this->fail('Expected VAL-082 on duplicate AWAL per WO');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-082', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }
    }

    public function testCreateRequestAwalRejectsNonReleasedWoWithVal081(): void
    {
        $h = $this->createHarness();

        try {
            $h['requestService']->createRequest([
                'spbb_type'    => 'AWAL',
                'pro_id'       => 10,
                'wo_id'        => 101, // In Progress
                'requested_by' => 6,
                'items'        => [['item_id' => 4, 'qty_requested' => '10.0000']],
            ]);
            $this->fail('Expected VAL-081 for non-Released WO');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-081', $e->getErrorCode());
        }
    }

    public function testCreateRequestLanjutanRequiresPostedParentAndNotes(): void
    {
        $h = $this->createHarness();

        // Seed an unposted AWAL doc #50 on WO 100
        $h['db']->seedSpbbDocument([
            'id'                     => 50,
            'spbb_number'            => 'SPBB-202612-0050',
            'spbb_type'              => 'AWAL',
            'pro_id'                 => 10,
            'wo_id'                  => 100,
            'parent_spbb_id'         => null,
            'status'                 => 'Requested',
            'request_notes'          => null,
            'standard_cost_snapshot' => '14000.00',
        ]);

        // Unposted parent -> VAL-083
        try {
            $h['requestService']->createRequest([
                'spbb_type'      => 'LANJUTAN',
                'pro_id'         => 10,
                'wo_id'          => 100,
                'parent_spbb_id' => 50,
                'request_notes'  => 'Tambahan karena kadar air tinggi',
                'requested_by'   => 6,
                'items'          => [['item_id' => 4, 'qty_requested' => '30.0000']],
            ]);
            $this->fail('Expected VAL-083 when parent SPBB AWAL is not Posted');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-083', $e->getErrorCode());
        }

        // Now mark parent #50 Posted, but omit request_notes -> VAL-068a
        $h['db']->spbbDocuments[50]['status'] = 'Posted';
        try {
            $h['requestService']->createRequest([
                'spbb_type'      => 'LANJUTAN',
                'pro_id'         => 10,
                'wo_id'          => 100,
                'parent_spbb_id' => 50,
                'request_notes'  => '   ',
                'requested_by'   => 6,
                'items'          => [['item_id' => 4, 'qty_requested' => '30.0000']],
            ]);
            $this->fail('Expected VAL-068a when request_notes is empty');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-068a', $e->getErrorCode());
        }

        // Valid LANJUTAN succeeds
        $res = $h['requestService']->createRequest([
            'spbb_type'      => 'LANJUTAN',
            'pro_id'         => 10,
            'wo_id'          => 100,
            'parent_spbb_id' => 50,
            'request_notes'  => 'Susut pengupasan tinggi sehingga bahan tambahan dibutuhkan',
            'requested_by'   => 6,
            'items'          => [['item_id' => 4, 'qty_requested' => '30.0000', 'standard_cost_snapshot' => '14000.00']],
        ]);

        $this->assertSame('LANJUTAN', $res['spbb_type']);
        $this->assertSame('Requested', $res['status']);
    }

    public function testCreateRequestLanjutanRejectsCompletedLulusWoWithVal067(): void
    {
        $h = $this->createHarness();

        try {
            $h['requestService']->createRequest([
                'spbb_type'      => 'LANJUTAN',
                'pro_id'         => 10,
                'wo_id'          => 103, // Completed LULUS
                'parent_spbb_id' => 50,
                'request_notes'  => 'Alasan valid',
                'requested_by'   => 6,
                'items'          => [['item_id' => 4, 'qty_requested' => '10.0000']],
            ]);
            $this->fail('Expected VAL-067 for Completed WO');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-067', $e->getErrorCode());
        }
    }

    public function testCreateRequestRejectsWoQcTypeAndQcConsumableItem(): void
    {
        $h = $this->createHarness();

        // Tipe SPBB WO_QC sudah tidak ada.
        try {
            $h['requestService']->createRequest([
                'spbb_type'    => 'WO_QC',
                'pro_id'       => 10,
                'wo_id'        => 102,
                'requested_by' => 6,
                'items'        => [['item_id' => 12, 'qty_requested' => '10.0000']],
            ]);
            $this->fail('Expected VAL-002 when requesting SPBB WO_QC');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
        }

        // Item QC_CONSUMABLE dari snapshot WO boleh masuk SPBB AWAL.
        $res = $h['requestService']->createRequest([
            'spbb_type'    => 'AWAL',
            'pro_id'       => 10,
            'wo_id'        => 100,
            'requested_by' => 6,
            'items'        => [['item_id' => 12, 'qty_requested' => '4.0000', 'standard_cost_snapshot' => '2500.00']],
        ]);
        $this->assertSame('AWAL', $res['spbb_type']);
        $this->assertSame('Requested', $res['status']);
    }

    public function testCreateRequestLanjutanQcCompletedPendingAndRejectsRm(): void
    {
        $h = $this->createHarness();
        $h['db']->seedSpbbDocument([
            'id' => 50, 'spbb_number' => 'SPBB-202612-0050', 'spbb_type' => 'AWAL',
            'pro_id' => 10, 'wo_id' => 104, 'status' => 'Posted',
        ]);

        // RM ditolak saat Completed menunggu QC.
        try {
            $h['requestService']->createRequest([
                'spbb_type' => 'LANJUTAN', 'pro_id' => 10, 'wo_id' => 104,
                'parent_spbb_id' => 50, 'request_notes' => 'Cadangan habis',
                'requested_by' => 6,
                'items' => [['item_id' => 4, 'qty_requested' => '10.0000']],
            ]);
            $this->fail('RM pada Completed menunggu QC harus ditolak.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-067', $e->getErrorCode());
        }

        // QC diterima karena cadangan dan sisa alokasi habis, ada alasan.
        $res = $h['requestService']->createRequest([
            'spbb_type' => 'LANJUTAN', 'pro_id' => 10, 'wo_id' => 104,
            'parent_spbb_id' => 50,
            'request_notes' => 'Cadangan dan sisa Perlengkapan QC habis untuk pemeriksaan ulang',
            'requested_by' => 6,
            'items' => [['item_id' => 12, 'qty_requested' => '2.0000', 'standard_cost_snapshot' => '2500.00']],
        ]);
        $this->assertSame('LANJUTAN', $res['spbb_type']);
        $this->assertSame('Requested', $res['status']);
    }

    public function testPostSpbbLanjutanQcMovesStockWithoutRaisingHpp(): void
    {
        $h = $this->createHarness();
        $h['db']->seedSpbbDocument([
            'id' => 1, 'spbb_number' => 'SPBB-202612-0001', 'spbb_type' => 'AWAL',
            'pro_id' => 10, 'wo_id' => 104, 'status' => 'Posted',
            'posted_at' => '2026-12-10 08:00:00+07',
        ]);
        $h['db']->seedSpbbDocument([
            'id' => 2, 'spbb_number' => 'SPBB-202612-0002', 'spbb_type' => 'LANJUTAN',
            'pro_id' => 10, 'wo_id' => 104, 'parent_spbb_id' => 1,
            'request_notes' => 'Cadangan dan sisa Perlengkapan QC habis',
            'status' => 'Requested',
            'items' => [['item_id' => 12, 'qty_requested' => '2.0000', 'qty_issued' => '0.0000', 'standard_cost_snapshot' => '2500.00']],
        ]);

        $res = $h['postingService']->postSpbb(2, [
            'posting_date' => self::CLOCK_DATE,
            'allocations' => [[
                'item_id' => 12, 'batch_id' => 104, 'source_location_id' => 2,
                'dest_location_id' => 3, 'qty_issued' => '2.0000',
            ]],
        ], 6, 'idem-post-lanjutan-qc');

        $this->assertSame('Posted', $res['status']);
        $this->assertSame('998.0000', $h['db']->getBalanceQty(12, 1, 2, 104));
        $this->assertSame('2.0000', $h['db']->getBalanceQty(12, 2, 3, 104));
        $this->assertSame('2.0000', $h['db']->woSnapshots[104][1]['qty_additional']);
        $this->assertSame('2.0000', $h['db']->woSnapshots[104][1]['qty_leftover']);
        $this->assertSame('0.00', $h['db']->productionOrders[10]['total_hpp_spbb_lanjutan']);
        $this->assertSame('6000000.00', $h['db']->productionOrders[10]['total_hpp']);
    }

    public function testWhProdQcInspectionOnlyQcInspector(): void
    {
        $h = $this->createHarness();
        $h['db']->woSnapshots[104][1]['qty_consumed'] = '0.0000';
        $h['db']->woSnapshots[104][1]['qty_leftover'] = '4.0000';
        $h['db']->setBalance(12, 2, 3, 104, '4.0000');
        foreach (['production', 'ppic_manager', ''] as $role) {
            try {
                $h['whProdService']->consumeNet([
                    'consumption_type' => 'QC_INSPECTION',
                    'work_order_id' => 104,
                    'wo_number' => 'WO-202612-0005',
                    'wo_qc_inspection_id' => 501,
                    'inspection_number' => 'QCI-202612-0501',
                    'batch_number' => 'BTH-PRO-202612-000010',
                    'consumed_by' => 5,
                    'actor_role_code' => $role,
                    'items' => [['item_id' => 12, 'qty_used' => '2.0000']],
                ], 'idem-qc-consume-' . ($role === '' ? 'empty' : $role));
                $this->fail('Hanya QC Inspector yang mencatat qty terpakai Perlengkapan QC.');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-003', $e->getErrorCode());
            }
        }

        $res = $h['whProdService']->consumeNet([
            'consumption_type' => 'QC_INSPECTION',
            'work_order_id' => 104,
            'wo_number' => 'WO-202612-0005',
            'wo_qc_inspection_id' => 501,
            'inspection_number' => 'QCI-202612-0501',
            'batch_number' => 'BTH-PRO-202612-000010',
            'consumed_by' => 7,
            'actor_role_code' => 'qc_inspector',
            'items' => [['item_id' => 12, 'qty_used' => '2.0000']],
        ], 'idem-qc-consume-inspector');
        $this->assertSame('2.0000', $h['db']->getBalanceQty(12, 2, 3, 104));
        $this->assertNotEmpty($res);
    }

    // -------------------------------------------------------------------------
    // API-11: SpbbQueryService
    // -------------------------------------------------------------------------

    public function testSpbbQueryServiceFiltersAndFormatsDecimalsWithBcmath(): void
    {
        $h = $this->createHarness();

        $h['db']->seedSpbbDocument([
            'id'            => 10,
            'spbb_number'   => 'SPBB-202612-0010',
            'spbb_type'     => 'AWAL',
            'pro_id'        => 10,
            'wo_id'         => 100,
            'status'        => 'Posted',
            'posted_at'     => '2026-12-10 09:00:00+07',
            'items'         => [
                [
                    'item_id'                => 4,
                    'batch_id'               => 102,
                    'source_location_id'     => 1,
                    'dest_location_id'       => 3,
                    'qty_requested'          => '120',
                    'qty_issued'             => '120.5',
                    'standard_cost_snapshot' => '14000',
                ],
            ],
        ]);
        $h['db']->seedSpbbDocument([
            'id'          => 11,
            'spbb_number' => 'SPBB-202612-0011',
            'spbb_type'   => 'LANJUTAN',
            'pro_id'      => 10,
            'wo_id'       => 101,
            'status'      => 'Requested',
            'items'       => [
                [
                    'item_id'                => 4,
                    'qty_requested'          => '100',
                    'qty_issued'             => '0',
                    'standard_cost_snapshot' => '2500',
                ],
            ],
        ]);

        $rows = $h['queryService']->listByWorkOrder([
            'pro_id'    => 10,
            'spbb_type' => 'AWAL',
            'status'    => 'Posted',
        ]);

        $this->assertCount(1, $rows);
        $this->assertSame('SPBB-202612-0010', $rows[0]['spbb_number']);
        $this->assertSame('120.0000', $rows[0]['items'][0]['qty_requested']);
        $this->assertSame('120.5000', $rows[0]['items'][0]['qty_issued']);
        $this->assertArrayNotHasKey('standard_cost_snapshot', $rows[0]['items'][0]);
    }

    // -------------------------------------------------------------------------
    // FR-D2-07 & VAL-084: FEFO Recommendation Engine + PostingService
    // -------------------------------------------------------------------------

    public function testRecommendFefoAllocationsBlocksExpiredAndAutoSplitsAcrossActiveBatches(): void
    {
        $h = $this->createHarness();

        // Item 4 in WH-RM has:
        // - Batch 101 (2026-12-05): 50 KG -> EXPIRED (must recommend 0.0000 & lock)
        // - Batch 102 (2026-12-20): 120 KG -> NEAR_EXPIRY
        // - Batch 103 (2027-02-15): 300 KG -> ACTIVE
        // Request 200 KG -> 0 from 101, 120 from 102, 80 from 103 (split batch!)
        $rec = $h['postingService']->recommendFefoAllocations(4, '200.0000', self::CLOCK_DATE);

        $this->assertTrue($rec['is_sufficient']);
        $this->assertTrue($rec['is_split_batch']);
        $this->assertSame(2, $rec['allocated_batch_count']);
        $this->assertSame('420.0000', $rec['total_available_active']);
        $this->assertSame('200.0000', $rec['total_recommended']);
        $this->assertSame('0.0000', $rec['shortage_qty']);

        $batches = $rec['batches'];
        $this->assertCount(3, $batches);
        // Row 0: Expired locked
        $this->assertSame(101, $batches[0]['batch_id']);
        $this->assertTrue($batches[0]['is_expired']);
        $this->assertSame('0.0000', $batches[0]['recommended_qty']);
        // Row 1: FEFO batch #1
        $this->assertSame(102, $batches[1]['batch_id']);
        $this->assertFalse($batches[1]['is_expired']);
        $this->assertSame('120.0000', $batches[1]['recommended_qty']);
        // Row 2: FEFO split batch #2
        $this->assertSame(103, $batches[2]['batch_id']);
        $this->assertSame('80.0000', $batches[2]['recommended_qty']);
    }

    public function testPostSpbbAwalSplitBatchExecutesDoubleMutationAndSyncsD3(): void
    {
        $h = $this->createHarness();

        $h['db']->seedSpbbDocument([
            'id'            => 1,
            'spbb_number'   => 'SPBB-202612-0001',
            'spbb_type'     => 'AWAL',
            'pro_id'        => 10,
            'wo_id'         => 100,
            'status'        => 'Requested',
            'items'         => [
                [
                    'item_id'                => 4,
                    'qty_requested'          => '200.0000',
                    'qty_issued'             => '0.0000',
                    'standard_cost_snapshot' => '14000.00',
                ],
            ],
        ]);

        $res = $h['postingService']->postSpbb(
            1,
            [
                'posting_date' => self::CLOCK_DATE,
                'allocations'  => [
                    [
                        'item_id'            => 4,
                        'batch_id'           => 102,
                        'source_location_id' => 1,
                        'dest_location_id'   => 3, // LOC-PROD-01
                        'qty_issued'         => '120.0000',
                    ],
                    [
                        'item_id'            => 4,
                        'batch_id'           => 103,
                        'source_location_id' => 2,
                        'dest_location_id'   => 3,
                        'qty_issued'         => '80.0000',
                    ],
                ],
            ],
            6,
            'idem-post-spbb-1'
        );

        $this->assertSame('Posted', $res['status']);
        $this->assertCount(2, $res['items']);
        $this->assertCount(4, $res['mutations']); // 2x (OUT WH-RM + IN WH-PROD)
        $this->assertSame('SPBB_OUT_RM', $res['mutations'][0]['reference_type']);
        $this->assertSame('SPBB_IN_PROD', $res['mutations'][1]['reference_type']);
        $this->assertSame('0.0000', $h['db']->getBalanceQty(4, 1, 1, 102));
        $this->assertSame('220.0000', $h['db']->getBalanceQty(4, 1, 2, 103));
        $this->assertSame('120.0000', $h['db']->getBalanceQty(4, 2, 3, 102));
        $this->assertSame('80.0000', $h['db']->getBalanceQty(4, 2, 3, 103));
        $this->assertSame('Posted', $h['db']->spbbDocuments[1]['status']);
        $this->assertSame('0.00', $h['db']->productionOrders[10]['total_hpp_spbb_lanjutan']);
        $this->assertSame('6000000.00', $h['db']->productionOrders[10]['total_hpp']);

        // Verify Audit Logs: SPBB_SYNC (D3) + POST_SPBB (D2)
        $actions = array_column($h['db']->auditLogs, 'action');
        $this->assertContains('SPBB_SYNC', $actions);
        $this->assertContains('POST_SPBB', $actions);
    }

    public function testPostSpbbLanjutanAccumulatesHppAndRecordsParentSpbbId(): void
    {
        $h = $this->createHarness();

        // Seed Posted parent AWAL #1
        $h['db']->seedSpbbDocument([
            'id'          => 1,
            'spbb_number' => 'SPBB-202612-0001',
            'spbb_type'   => 'AWAL',
            'pro_id'      => 10,
            'wo_id'       => 100,
            'status'      => 'Posted',
            'posted_at'   => '2026-12-10 08:00:00+07',
        ]);

        // Seed Requested LANJUTAN #2 (30 KG @ 14,000 = 420,000.00)
        $h['db']->seedSpbbDocument([
            'id'             => 2,
            'spbb_number'    => 'SPBB-202612-0002',
            'spbb_type'      => 'LANJUTAN',
            'pro_id'         => 10,
            'wo_id'          => 100,
            'parent_spbb_id' => 1,
            'request_notes'  => 'Penambahan akibat susut kupas kentang',
            'status'         => 'Requested',
            'items'          => [
                [
                    'item_id'                => 4,
                    'qty_requested'          => '30.0000',
                    'qty_issued'             => '0.0000',
                    'standard_cost_snapshot' => '14000.00',
                ],
            ],
        ]);

        $res = $h['postingService']->postSpbb(
            2,
            [
                'posting_date' => self::CLOCK_DATE,
                'allocations'  => [
                    [
                        'item_id'            => 4,
                        'batch_id'           => 102,
                        'source_location_id' => 1,
                        'dest_location_id'   => 3,
                        'qty_issued'         => '30.0000',
                    ],
                ],
            ],
            6,
            'idem-post-lanjutan-2'
        );

        $this->assertSame('Posted', $res['status']);
        // 6,000,000.00 + 420,000.00 = 6,420,000.00; qty_target = 1000 => hpp_per_unit = 6420.00
        $this->assertSame('420000.00', $h['db']->productionOrders[10]['total_hpp_spbb_lanjutan']);
        $this->assertSame('6420000.00', $h['db']->productionOrders[10]['total_hpp']);
        $this->assertSame('6420.00', $h['db']->productionOrders[10]['hpp_per_unit']);

        $postLog = null;
        foreach ($h['db']->auditLogs as $log) {
            if ($log['action'] === 'POST_SPBB') {
                $postLog = $log;
                break;
            }
        }
        $this->assertNotNull($postLog);
        $this->assertSame(1, $postLog['parent_spbb_id']);
    }

    public function testPostSpbbLanjutanBlocksWhenProResultExistsVal071AndRollsBack(): void
    {
        $h = $this->createHarness();
        $h['db']->proResults[10] = ['id' => 99, 'pro_id' => 10];

        $h['db']->seedSpbbDocument([
            'id'          => 1,
            'spbb_number' => 'SPBB-202612-0001',
            'spbb_type'   => 'AWAL',
            'pro_id'      => 10,
            'wo_id'       => 100,
            'status'      => 'Posted',
            'posted_at'   => '2026-12-10 08:00:00+07',
        ]);
        $h['db']->seedSpbbDocument([
            'id'             => 2,
            'spbb_number'    => 'SPBB-202612-0002',
            'spbb_type'      => 'LANJUTAN',
            'pro_id'         => 10,
            'wo_id'          => 100,
            'parent_spbb_id' => 1,
            'request_notes'  => 'Tambahan setelah PRO lock',
            'status'         => 'Requested',
            'items'          => [
                ['item_id' => 4, 'qty_requested' => '10.0000', 'standard_cost_snapshot' => '14000.00'],
            ],
        ]);

        try {
            $h['postingService']->postSpbb(
                2,
                [
                    'posting_date' => self::CLOCK_DATE,
                    'allocations'  => [
                        [
                            'item_id'            => 4,
                            'batch_id'           => 102,
                            'source_location_id' => 1,
                            'dest_location_id'   => 3,
                            'qty_issued'         => '10.0000',
                        ],
                    ],
                ],
                6,
                'idem-post-val071'
            );
            $this->fail('Expected VAL-071 when pro_results exists');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-071', $e->getErrorCode());
            $this->assertGreaterThanOrEqual(1, $h['db']->rollbacks);
            // Balance rolled back intact
            $this->assertSame('120.0000', $h['db']->getBalanceQty(4, 1, 1, 102));
            $this->assertSame('Requested', $h['db']->spbbDocuments[2]['status']);
        }
    }

    public function testPostSpbbRejectsWoQcDocumentType(): void
    {
        $h = $this->createHarness();

        $h['db']->seedSpbbDocument([
            'id'          => 3,
            'spbb_number' => 'SPBB-202612-0003',
            'spbb_type'   => 'WO_QC',
            'pro_id'      => 10,
            'wo_id'       => 102,
            'status'      => 'Requested',
            'items'       => [
                ['item_id' => 12, 'qty_requested' => '250.0000', 'standard_cost_snapshot' => '2500.00'],
            ],
        ]);

        try {
            $h['postingService']->postSpbb(
                3,
                [
                    'posting_date' => self::CLOCK_DATE,
                    'allocations'  => [
                        [
                            'item_id'            => 12,
                            'batch_id'           => 104,
                            'source_location_id' => 2,
                            'dest_location_id'   => 3,
                            'qty_issued'         => '250.0000',
                        ],
                    ],
                ],
                6,
                'idem-post-qc-3'
            );
            $this->fail('Expected VAL-002 when posting SPBB WO_QC');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
        }
        $this->assertSame('Requested', $h['db']->spbbDocuments[3]['status']);
    }

    public function testPostSpbbRejectsExpiredBatchVal084AndDuplicateIdempotencyVal086(): void
    {
        $h = $this->createHarness();

        $h['db']->seedSpbbDocument([
            'id'          => 4,
            'spbb_number' => 'SPBB-202612-0004',
            'spbb_type'   => 'AWAL',
            'pro_id'      => 10,
            'wo_id'       => 100,
            'status'      => 'Requested',
            'items'       => [
                ['item_id' => 4, 'qty_requested' => '10.0000', 'standard_cost_snapshot' => '14000.00'],
            ],
        ]);

        // Attempt allocating EXPIRED batch #101 -> VAL-084
        try {
            $h['postingService']->postSpbb(
                4,
                [
                    'posting_date' => self::CLOCK_DATE,
                    'allocations'  => [
                        [
                            'item_id'            => 4,
                            'batch_id'           => 101, // Expired 2026-12-05
                            'source_location_id' => 1,
                            'dest_location_id'   => 3,
                            'qty_issued'         => '10.0000',
                        ],
                    ],
                ],
                6,
                'idem-post-expired-4'
            );
            $this->fail('Expected VAL-084 for expired batch allocation');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-084', $e->getErrorCode());
        }

        // Valid post succeeds once, then duplicate Idempotency-Key -> VAL-086
        $h['postingService']->postSpbb(
            4,
            [
                'posting_date' => self::CLOCK_DATE,
                'allocations'  => [
                    [
                        'item_id'            => 4,
                        'batch_id'           => 102,
                        'source_location_id' => 1,
                        'dest_location_id'   => 3,
                        'qty_issued'         => '10.0000',
                    ],
                ],
            ],
            6,
            'idem-unique-key-4'
        );

        try {
            $h['postingService']->postSpbb(
                4,
                [
                    'posting_date' => self::CLOCK_DATE,
                    'allocations'  => [
                        [
                            'item_id'            => 4,
                            'batch_id'           => 102,
                            'source_location_id' => 1,
                            'dest_location_id'   => 3,
                            'qty_issued'         => '10.0000',
                        ],
                    ],
                ],
                6,
                'idem-unique-key-4'
            );
            $this->fail('Expected VAL-086 on duplicate Idempotency-Key');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-086', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }
    }

    // -------------------------------------------------------------------------
    // API-12: WhProdConsumptionService
    // -------------------------------------------------------------------------

    public function testWhProdConsumeNetFollowsFefoAndLeavesLeftoverWithOriginalBatch(): void
    {
        $h = $this->createHarness();

        // Seed WH-PROD (wh=2, loc=3):
        // - Expired batch 101: 15 KG
        // - FEFO batch 102 (2026-12-20): 120 KG
        // - FEFO batch 103 (2027-02-15): 80 KG
        $h['db']->setBalance(4, 2, 3, 101, '15.0000');
        $h['db']->setBalance(4, 2, 3, 102, '120.0000');
        $h['db']->setBalance(4, 2, 3, 103, '80.0000');

        $h['db']->woSnapshots[103][0]['qty_consumed'] = '145.0000';
        $h['db']->woSnapshots[103][0]['qty_leftover'] = '55.0000';
        // WO received 200 KG active, consumes 145 KG neto -> leftover 55 KG on batch 103
        $res = $h['whProdService']->consumeNet([
            'work_order_id' => 103,
            'wo_number'     => 'WO-202612-0004',
            'consumed_by'   => 7,
            'items'         => [
                [
                    'item_id'          => 4,
                    'qty_from_wh_prod' => '0.0000',
                    'qty_spbb_issued'  => '200.0000',
                    'qty_consumed'     => '145.0000',
                    'qty_leftover'     => '55.0000',
                ],
            ],
        ], 'idem-consume-100');

        $this->assertSame('WO-202612-0004', $res['wo_number']);
        $this->assertCount(2, $res['consumed_batches']);
        // Skipped expired 101, consumed all 120 from 102, then 25 from 103 leaving 55.0000 on 103
        $this->assertSame(102, $res['consumed_batches'][0]['batch_id']);
        $this->assertSame('120.0000', $res['consumed_batches'][0]['qty_consumed']);
        $this->assertSame('0.0000', $res['consumed_batches'][0]['remaining_wh_prod_qty']);
        $this->assertSame(103, $res['consumed_batches'][1]['batch_id']);
        $this->assertSame('25.0000', $res['consumed_batches'][1]['qty_consumed']);
        $this->assertSame('55.0000', $res['consumed_batches'][1]['remaining_wh_prod_qty']);
        $this->assertSame('55.0000', $res['consumed_batches'][1]['remaining_wh_prod']);
        $this->assertSame('55.0000', $h['db']->getBalanceQty(4, 2, 3, 103));
    }

    public function testWhProdConsumeNetBlocksExpiredOnlyAndInvalidLeftoverWithVal063b(): void
    {
        $h = $this->createHarness();

        // Non-Completed / non-LULUS WO -> VAL-061
        try {
            $h['whProdService']->consumeNet([
                'work_order_id' => 100,
                'wo_number'     => 'WO-202612-0001',
                'consumed_by'   => 7,
                'items'         => [
                    [
                        'item_id'      => 4,
                        'qty_consumed' => '10.0000',
                        'qty_leftover' => '0.0000',
                    ],
                ],
            ], 'idem-consume-wo-not-completed');
            $this->fail('Expected VAL-061 when WO is not Completed & LULUS QC');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-061', $e->getErrorCode());
        }

        // Only Expired batch 101 in WH-PROD
        $h['db']->woSnapshots[103][0]['qty_consumed'] = '50.0000';
        $h['db']->woSnapshots[103][0]['qty_leftover'] = '50.0000';
        $h['db']->setBalance(4, 2, 3, 101, '100.0000');

        try {
            $h['whProdService']->consumeNet([
                'work_order_id' => 103,
                'wo_number'     => 'WO-202612-0004',
                'consumed_by'   => 7,
                'items'         => [
                    [
                        'item_id'      => 4,
                        'qty_consumed' => '50.0000',
                        'qty_leftover' => '50.0000',
                    ],
                ],
            ], 'idem-consume-exp');
            $this->fail('Expected VAL-063b when WH-PROD only has Expired batch');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-063b', $e->getErrorCode());
        }

        // Invalid leftover > received -> VAL-063b
        try {
            $h['whProdService']->consumeNet([
                'work_order_id' => 103,
                'wo_number'     => 'WO-202612-0004',
                'consumed_by'   => 7,
                'items'         => [
                    [
                        'item_id'          => 4,
                        'qty_from_wh_prod' => '10.0000',
                        'qty_spbb_issued'  => '40.0000',
                        'qty_consumed'     => '10.0000',
                        'qty_leftover'     => '60.0000', // > 50.0000
                    ],
                ],
            ], 'idem-consume-leftover');
            $this->fail('Expected rejection when leftover differs from snapshot');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
        }
    }

    // -------------------------------------------------------------------------
    // Harness Builder
    // -------------------------------------------------------------------------

    /**
     * @return array{
     *     db: FakeSpbbDbConnection,
     *     requestService: SpbbRequestService,
     *     queryService: SpbbQueryService,
     *     postingService: SpbbPostingService,
     *     whProdService: WhProdConsumptionService
     * }
     */
    private function createHarness(): array
    {
        $db   = new FakeSpbbDbConnection();
        $repo = new SyncedSpbbStockMutationRepository($db);

        $stockMutation = new StockMutationService($repo);
        $idempotency   = new IdempotencyGuard($db);
        $auditLog      = new FakeSpbbAuditLogService($db);
        $sequence      = new FakeSpbbSequenceService($db);
        $woQuery       = new FakeSpbbWoQueryService($db);
        $woSync        = new WorkOrderMaterialSyncService($db, $auditLog, $idempotency);

        return [
            'db'             => $db,
            'requestService' => new SpbbRequestService($db, $sequence, $auditLog, $idempotency, $woQuery),
            'queryService'   => new SpbbQueryService($db),
            'postingService' => new SpbbPostingService(
                $db,
                $stockMutation,
                $auditLog,
                $idempotency,
                $woQuery,
                $woSync,
                self::CLOCK_DATE
            ),
            'whProdService'  => new WhProdConsumptionService(
                $db,
                $stockMutation,
                $auditLog,
                $idempotency,
                self::CLOCK_DATE,
                $woQuery
            ),
        ];
    }
}

/**
 * In-memory AuditLogServiceInterface storing records inside FakeSpbbDbConnection.
 */
final class FakeSpbbAuditLogService implements AuditLogServiceInterface
{
    public function __construct(private FakeSpbbDbConnection $db)
    {
    }

    public function record(array $dto): array
    {
        $id = count($this->db->auditLogs) + 1;
        $dto['id'] = $id;
        $this->db->auditLogs[] = $dto;

        return [
            'log_id'     => $id,
            'created_at' => '2026-12-15 20:00:00+07',
        ];
    }

    public function search(array $filter = []): array
    {
        return [
            'items'      => $this->db->auditLogs,
            'pagination' => [
                'page'     => 1,
                'per_page' => 20,
                'total'    => count($this->db->auditLogs),
            ],
        ];
    }
}

/**
 * In-memory DocumentSequenceServiceInterface generating SPBB-202612-XXXX numbers.
 */
final class FakeSpbbSequenceService implements DocumentSequenceServiceInterface
{
    private int $seq = 1;

    public function __construct(private FakeSpbbDbConnection $db)
    {
    }

    public function generateNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array
    {
        $period = $periodYm ?? '202612';
        $num    = $this->seq++;

        return [
            'doc_type'        => strtoupper($docType),
            'period_ym'       => $period,
            'sequence_number' => $num,
            'document_number' => sprintf('%s-%s-%04d', strtoupper($docType), $period, $num),
        ];
    }
}

/**
 * In-memory WorkOrderQueryServiceInterface backed by FakeSpbbDbConnection::$workOrders.
 */
final class FakeSpbbWoQueryService implements WorkOrderQueryServiceInterface
{
    public function __construct(private FakeSpbbDbConnection $db)
    {
    }

    public function listByFilter(array $filter = []): array
    {
        return array_values($this->db->workOrders);
    }

    public function getById(int $workOrderId): array
    {
        if (! isset($this->db->workOrders[$workOrderId])) {
            throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
        }

        return $this->db->workOrders[$workOrderId];
    }
}

/**
 * In-memory StockMutationRepositoryInterface directly backed by FakeSpbbDbConnection::$stockBalances.
 */
final class SyncedSpbbStockMutationRepository implements StockMutationRepositoryInterface
{
    /** @var array<string, array<string, mixed>> */
    private array $snapshotBalances = [];
    /** @var list<array<string, mixed>> */
    private array $snapshotLedger = [];
    /** @var list<array<string, mixed>> */
    public array $ledger = [];
    private int $nextLedgerId = 1;

    public function __construct(private FakeSpbbDbConnection $db)
    {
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

    public function ensureAndLockBalance(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId,
        string $updatedAt
    ): array {
        return $this->db->ensureBalanceRow($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
    }

    public function lockBalanceForOut(
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId
    ): ?array {
        return $this->db->findBalanceRow($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
    }

    public function updateBalance(int $balanceId, string $newQty, string $updatedAt): void
    {
        $this->db->updateBalanceById($balanceId, $newQty);
    }

    public function insertLedger(array $row): int
    {
        $id             = $this->nextLedgerId++;
        $row['id']      = $id;
        $this->ledger[] = $row;

        return $id;
    }
}

/**
 * Lightweight PostgreSQL BaseConnection double for SPBB FEFO services and native D3 sync.
 */
final class FakeSpbbDbConnection extends BaseConnection
{
    public int $commits = 0;
    public int $rollbacks = 0;

    /** @var array<int, array<string, mixed>> */
    public array $warehouses = [
        1 => ['id' => 1, 'code' => 'WH-RM', 'name' => 'Gudang Bahan Baku', 'is_active' => true],
        2 => ['id' => 2, 'code' => 'WH-PROD', 'name' => 'Gudang Produksi', 'is_active' => true],
        3 => ['id' => 3, 'code' => 'WH-FG', 'name' => 'Gudang Barang Jadi', 'is_active' => true],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $locations = [
        1 => ['id' => 1, 'warehouse_id' => 1, 'code' => 'LOC-RM-A1', 'name' => 'Rak Bahan Baku A1', 'is_active' => true],
        2 => ['id' => 2, 'warehouse_id' => 1, 'code' => 'LOC-RM-A2', 'name' => 'Rak Bahan Baku A2', 'is_active' => true],
        3 => ['id' => 3, 'warehouse_id' => 2, 'code' => 'LOC-PROD-01', 'name' => 'Staging Produksi Line 1', 'is_active' => true],
        4 => ['id' => 4, 'warehouse_id' => 3, 'code' => 'LOC-FG-01', 'name' => 'Rak Barang Jadi', 'is_active' => true],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $items = [
        1  => ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang Original 100g', 'item_type' => 'FG', 'unit_code' => 'PCS', 'is_active' => true, 'standard_cost' => '25000.00'],
        4  => ['id' => 4, 'code' => 'RM-KTG-01', 'name' => 'Kentang Dieng Segar', 'item_type' => 'RM', 'unit_code' => 'KG', 'is_active' => true, 'standard_cost' => '14000.00'],
        6  => ['id' => 6, 'code' => 'RM-BMB-ORI', 'name' => 'Bumbu Original', 'item_type' => 'RM', 'unit_code' => 'KG', 'is_active' => true, 'standard_cost' => '48000.00'],
        9  => ['id' => 9, 'code' => 'JSA-LST-01', 'name' => 'Listrik Produksi', 'item_type' => 'JASA', 'unit_code' => 'KWH', 'is_active' => true, 'standard_cost' => '1500.00'],
        12 => ['id' => 12, 'code' => 'QC-REAG-01', 'name' => 'Reagen Uji Kadar Air', 'item_type' => 'QC_CONSUMABLE', 'unit_code' => 'ML', 'is_active' => true, 'standard_cost' => '2500.00'],
        30 => ['id' => 30, 'code' => 'RM-NONAKTIF', 'name' => 'Bahan Nonaktif', 'item_type' => 'RM', 'unit_code' => 'KG', 'is_active' => false, 'standard_cost' => '1000.00'],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $batches = [
        101 => ['id' => 101, 'batch_number' => 'BTH-RM-EXP-001', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2026-12-05', 'reject_disposition' => 'NONE'],
        102 => ['id' => 102, 'batch_number' => 'BTH-RM-FEFO-002', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2026-12-20', 'reject_disposition' => 'NONE'],
        103 => ['id' => 103, 'batch_number' => 'BTH-RM-FEFO-003', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-02-15', 'reject_disposition' => 'NONE'],
        104 => ['id' => 104, 'batch_number' => 'BTH-QC-001', 'item_id' => 12, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-05-01', 'reject_disposition' => 'NONE'],
    ];

    /** @var array<string, array<string, mixed>> */
    public array $stockBalances = [];

    /** @var array<int, array<string, mixed>> */
    public array $productionOrders = [
        10 => [
            'id'                           => 10,
            'pro_number'                   => 'PRO-202612-0001',
            'qty_target'                   => '1000.0000',
            'total_hpp_material'           => '5000000.00',
            'total_hpp_overhead'           => '1000000.00',
            'total_hpp_spbb_lanjutan'      => '0.00',
            'total_hpp_leftover_deduction' => '0.00',
            'total_hpp'                    => '6000000.00',
            'hpp_per_unit'                 => '6000.00',
        ],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $workOrders = [
        100 => [
            'work_order_id'  => 100,
            'id'             => 100,
            'pro_id'         => 10,
            'pro_number'     => 'PRO-202612-0001',
            'pro_qty_target' => '1000.0000',
            'wo_number'      => 'WO-202612-0001',
            'wo_type'        => 'L1',
            'status'         => 'Released',
            'level_name'     => 'Penggorengan',
        ],
        101 => [
            'work_order_id'  => 101,
            'id'             => 101,
            'pro_id'         => 10,
            'pro_number'     => 'PRO-202612-0001',
            'pro_qty_target' => '1000.0000',
            'wo_number'      => 'WO-202612-0002',
            'wo_type'        => 'L2',
            'status'         => 'In Progress',
            'level_name'     => 'Pembumbuan',
        ],
        102 => [
            'work_order_id'  => 102,
            'id'             => 102,
            'pro_id'         => 10,
            'pro_number'     => 'PRO-202612-0001',
            'pro_qty_target' => '1000.0000',
            'wo_number'      => 'WO-202612-0003',
            'wo_type'        => 'L3',
            'status'         => 'Released',
            'level_name'     => 'Pengemasan',
        ],
        104 => [
            'work_order_id'  => 104,
            'id'             => 104,
            'pro_id'         => 10,
            'pro_number'     => 'PRO-202612-0001',
            'pro_qty_target' => '1000.0000',
            'wo_number'      => 'WO-202612-0005',
            'wo_type'        => 'L2',
            'status'         => 'Completed',
            'qc_status'      => 'PENDING',
            'level_name'     => 'Pembumbuan',
        ],
        103 => [
            'work_order_id'  => 103,
            'id'             => 103,
            'pro_id'         => 10,
            'pro_number'     => 'PRO-202612-0001',
            'pro_qty_target' => '1000.0000',
            'wo_number'      => 'WO-202612-0004',
            'wo_type'        => 'L3',
            'status'         => 'Completed',
            'qc_status'      => 'LULUS',
            'level_name'     => 'Selesai',
        ],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $proResults = [];
    /** @var array<int, array<string, mixed>> */
    public array $spbbDocuments = [];
    /** @var list<array<string, mixed>> */
    public array $spbbItems = [];
    /** @var list<array<string, mixed>> */
    public array $auditLogs = [];
    /** @var array<int, list<array<string, mixed>>> */
    public array $woSnapshots = [];
    public array $qcInspections = [501 => ['id' => 501, 'work_order_id' => 104, 'pro_id' => 10, 'inspection_number' => 'QCI-202612-0501', 'inspector_id' => 7]];

    private int $balanceSeq = 1;
    private int $spbbSeq = 1;
    private int $spbbItemSeq = 1;

    /** @var array<string, mixed> */
    private array $snapshot = [];

    public function __construct()
    {
        // Initial WH-RM balances
        $this->setBalance(4, 1, 1, 101, '50.0000');   // Expired
        $this->setBalance(4, 1, 1, 102, '120.0000');  // FEFO #1
        $this->setBalance(4, 1, 2, 103, '300.0000');  // FEFO #2
        $this->setBalance(12, 1, 2, 104, '1000.0000'); // QC Consumable
        foreach ([100, 101, 102, 103, 104] as $woId) {
            $this->woSnapshots[$woId] = [
                [
                    'id' => $woId * 10 + 1, 'work_order_id' => $woId, 'item_id' => 4,
                    'item_type_snapshot' => 'RM', 'qty_required' => '1000.0000',
                    'qty_additional' => '0.0000', 'qty_from_wh_prod' => '0.0000',
                    'qty_reserve' => '0.0000', 'qty_reserve_used' => '0.0000',
                    'qty_consumed' => '0.0000', 'qty_leftover' => '0.0000', 'standard_cost_snapshot' => '14000.00',
                ],
                [
                    'id' => $woId * 10 + 2, 'work_order_id' => $woId, 'item_id' => 12,
                    'item_type_snapshot' => 'QC_CONSUMABLE', 'qty_required' => '4.0000',
                    'qty_additional' => '0.0000', 'qty_from_wh_prod' => '0.0000',
                    'qty_reserve' => '2.0000', 'qty_reserve_used' => '2.0000',
                    'qty_consumed' => '4.0000', 'qty_leftover' => '0.0000', 'standard_cost_snapshot' => '2500.00',
                ],
            ];
        }
    }

    public function setBalance(int $itemId, int $whId, int $locId, int $batchId, string $qty): void
    {
        $row = $this->ensureBalanceRow($itemId, $whId, $locId, $batchId, null);
        $this->updateBalanceById((int) $row['id'], bcadd($qty, '0', 4));
    }

    public function getBalanceQty(int $itemId, int $whId, int $locId, int $batchId): string
    {
        $row = $this->findBalanceRow($itemId, $whId, $locId, $batchId, null);

        return $row['qty_on_hand'] ?? '0.0000';
    }

    /** @return array<string, mixed> */
    public function ensureBalanceRow(int $itemId, int $whId, int $locId, int $batchId, ?int $salesOrderId): array
    {
        $key = $this->balKey($itemId, $whId, $locId, $batchId, $salesOrderId);
        if (! isset($this->stockBalances[$key])) {
            $this->stockBalances[$key] = [
                'id'             => $this->balanceSeq++,
                'item_id'        => $itemId,
                'warehouse_id'   => $whId,
                'location_id'    => $locId,
                'batch_id'       => $batchId,
                'sales_order_id' => $salesOrderId,
                'qty_on_hand'    => '0.0000',
            ];
        }

        return $this->stockBalances[$key];
    }

    /** @return array<string, mixed>|null */
    public function findBalanceRow(int $itemId, int $whId, int $locId, int $batchId, ?int $salesOrderId): ?array
    {
        $key = $this->balKey($itemId, $whId, $locId, $batchId, $salesOrderId);

        return $this->stockBalances[$key] ?? null;
    }

    public function updateBalanceById(int $balanceId, string $newQty): void
    {
        foreach ($this->stockBalances as &$row) {
            if ((int) $row['id'] === $balanceId) {
                $row['qty_on_hand'] = $newQty;
                return;
            }
        }
    }

    /** @param array<string, mixed> $doc */
    public function seedSpbbDocument(array $doc): void
    {
        $id = (int) $doc['id'];
        if ($id >= $this->spbbSeq) {
            $this->spbbSeq = $id + 1;
        }
        $this->spbbDocuments[$id] = [
            'id'              => $id,
            'spbb_number'     => $doc['spbb_number'],
            'spbb_type'       => $doc['spbb_type'],
            'pro_id'          => $doc['pro_id'],
            'wo_id'           => $doc['wo_id'],
            'parent_spbb_id'  => $doc['parent_spbb_id'] ?? null,
            'status'          => $doc['status'] ?? 'Requested',
            'request_notes'   => $doc['request_notes'] ?? null,
            'idempotency_key' => $doc['idempotency_key'] ?? null,
            'requested_by'    => $doc['requested_by'] ?? 6,
            'posted_by'       => $doc['posted_by'] ?? null,
            'posted_at'       => $doc['posted_at'] ?? null,
        ];

        foreach ($doc['items'] ?? [] as $item) {
            $this->spbbItems[] = [
                'id'                     => $this->spbbItemSeq++,
                'spbb_id'                => $id,
                'item_id'                => $item['item_id'],
                'batch_id'               => $item['batch_id'] ?? null,
                'source_location_id'     => $item['source_location_id'] ?? null,
                'dest_location_id'       => $item['dest_location_id'] ?? null,
                'qty_requested'          => $item['qty_requested'],
                'qty_issued'             => $item['qty_issued'] ?? '0.0000',
                'standard_cost_snapshot' => $item['standard_cost_snapshot'] ?? '0.00',
            ];
        }
    }

    public function transBegin(bool $testMode = false): bool
    {
        if ($this->transDepth === 0) {
            $this->snapshot = [
                'stockBalances'    => $this->stockBalances,
                'productionOrders' => $this->productionOrders,
                'workOrders'       => $this->workOrders,
                'spbbDocuments'    => $this->spbbDocuments,
                'spbbItems'        => $this->spbbItems,
                'auditLogs'        => $this->auditLogs,
                'woSnapshots'      => $this->woSnapshots,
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
            $this->stockBalances    = $this->snapshot['stockBalances'];
            $this->productionOrders = $this->snapshot['productionOrders'];
            $this->workOrders       = $this->snapshot['workOrders'];
            $this->spbbDocuments    = $this->snapshot['spbbDocuments'];
            $this->spbbItems        = $this->snapshot['spbbItems'];
            $this->auditLogs        = $this->snapshot['auditLogs'];
            $this->woSnapshots      = $this->snapshot['woSnapshots'] ?? $this->woSnapshots;
            $this->snapshot         = [];
        }
        $this->transDepth = 0;
        $this->rollbacks++;

        return true;
    }

    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
    {
        $binds = is_array($binds) ? $binds : [];

        // IdempotencyGuard::assertUniqueKey on spbb_documents
        if (str_contains($sql, 'FROM spbb_documents WHERE idempotency_key')) {
            $key = (string) ($binds[0] ?? '');
            foreach ($this->spbbDocuments as $doc) {
                if ($doc['idempotency_key'] === $key) {
                    return $this->makeResult([['id' => $doc['id']]]);
                }
            }

            return $this->makeResult([]);
        }

        // IdempotencyGuard::assertUniqueInAuditLog
        if (str_contains($sql, 'FROM master_log_activities') && str_contains($sql, "idempotency_key")) {
            $domain = (string) ($binds[0] ?? '');
            $action = (string) ($binds[1] ?? '');
            $key    = (string) ($binds[2] ?? '');
            foreach ($this->auditLogs as $log) {
                if (
                    ($log['domain_code'] ?? '') === $domain
                    && ($log['action'] ?? '') === $action
                    && (($log['payload']['idempotency_key'] ?? null) === $key)
                ) {
                    return $this->makeResult([['id' => $log['id']]]);
                }
            }

            return $this->makeResult([]);
        }

        // Duplicate AWAL check
        if (str_contains($sql, "FROM spbb_documents WHERE wo_id = ? AND spbb_type = 'AWAL'")) {
            $woId = (int) ($binds[0] ?? 0);
            foreach ($this->spbbDocuments as $doc) {
                if ((int) $doc['wo_id'] === $woId && $doc['spbb_type'] === 'AWAL') {
                    return $this->makeResult([['id' => $doc['id']]]);
                }
            }

            return $this->makeResult([]);
        }

        // Parent AWAL check
        if (str_contains($sql, "FROM spbb_documents WHERE id = ? AND spbb_type = 'AWAL'")) {
            $id  = (int) ($binds[0] ?? 0);
            $doc = $this->spbbDocuments[$id] ?? null;
            if ($doc !== null && $doc['spbb_type'] === 'AWAL') {
                return $this->makeResult([$doc]);
            }

            return $this->makeResult([]);
        }

        // Lock single spbb_documents row FOR UPDATE
        if (str_contains($sql, 'SELECT * FROM spbb_documents WHERE id = ? FOR UPDATE')) {
            $id = (int) ($binds[0] ?? 0);

            return $this->makeResult(isset($this->spbbDocuments[$id]) ? [$this->spbbDocuments[$id]] : []);
        }

        // List SPBB documents (API-11)
        if (str_contains($sql, 'FROM spbb_documents') && str_contains($sql, 'ORDER BY id ASC')) {
            $rows = array_values($this->spbbDocuments);
            $idx  = 0;
            if (str_contains($sql, 'pro_id = ?')) {
                $proId = (int) $binds[$idx++];
                $rows  = array_values(array_filter($rows, static fn (array $r): bool => (int) $r['pro_id'] === $proId));
            }
            if (str_contains($sql, 'wo_id = ?')) {
                $woId = (int) $binds[$idx++];
                $rows = array_values(array_filter($rows, static fn (array $r): bool => (int) $r['wo_id'] === $woId));
            }
            if (str_contains($sql, 'spbb_type = ?')) {
                $type = (string) $binds[$idx++];
                $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['spbb_type'] === $type));
            }
            if (str_contains($sql, 'status = ?')) {
                $status = (string) $binds[$idx++];
                $rows   = array_values(array_filter($rows, static fn (array $r): bool => $r['status'] === $status));
            }
            usort($rows, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);

            return $this->makeResult($rows);
        }

        // API-11 items IN (...)
        if (str_contains($sql, 'FROM spbb_items WHERE spbb_id IN')) {
            $ids  = array_map('intval', $binds);
            $rows = array_values(array_filter(
                $this->spbbItems,
                static fn (array $i): bool => in_array((int) $i['spbb_id'], $ids, true)
            ));

            return $this->makeResult($rows);
        }

        // Post SPBB original items
        if (str_contains($sql, 'FROM spbb_items si') && str_contains($sql, 'WHERE si.spbb_id = ?')) {
            $spbbId = (int) ($binds[0] ?? 0);
            $out    = [];
            foreach ($this->spbbItems as $si) {
                if ((int) $si['spbb_id'] !== $spbbId) {
                    continue;
                }
                $item = $this->items[$si['item_id']];
                $out[] = [
                    'id'                     => $si['id'],
                    'item_id'                => $si['item_id'],
                    'qty_requested'          => $si['qty_requested'],
                    'standard_cost_snapshot' => $si['standard_cost_snapshot'],
                    'item_code'              => $item['code'],
                    'item_name'              => $item['name'],
                    'item_type'              => $item['item_type'],
                ];
            }

            return $this->makeResult($out);
        }

        // Item lookup
        if (str_contains($sql, 'FROM items WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return $this->makeResult(isset($this->items[$id]) ? [$this->items[$id]] : []);
        }

        // Warehouse lookup by code
        if (str_contains($sql, "FROM warehouses WHERE code = 'WH-RM'")) {
            return $this->makeResult([['id' => 1]]);
        }
        if (str_contains($sql, "FROM warehouses WHERE code = 'WH-PROD'")) {
            return $this->makeResult([['id' => 2]]);
        }

        // Location + warehouse lookup
        if (str_contains($sql, 'FROM warehouse_locations wl') && str_contains($sql, 'WHERE wl.id = ?')) {
            $id  = (int) ($binds[0] ?? 0);
            $loc = $this->locations[$id] ?? null;
            if ($loc === null) {
                return $this->makeResult([]);
            }
            $wh = $this->warehouses[$loc['warehouse_id']];

            return $this->makeResult([[
                'id'             => $loc['id'],
                'code'           => $loc['code'],
                'is_active'      => $loc['is_active'],
                'warehouse_code' => $wh['code'],
            ]]);
        }

        // Batch lookup
        if (str_contains($sql, 'FROM batches WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return $this->makeResult(isset($this->batches[$id]) ? [$this->batches[$id]] : []);
        }

        // FEFO balances in WH-RM
        if (str_contains($sql, 'FROM stock_balances sb') && str_contains($sql, "w.code = 'WH-RM'")) {
            $itemId = (int) ($binds[0] ?? 0);
            $rows   = [];
            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['item_id'] !== $itemId || (int) $sb['warehouse_id'] !== 1 || bccomp((string) $sb['qty_on_hand'], '0.0000', 4) <= 0) {
                    continue;
                }
                $b   = $this->batches[$sb['batch_id']];
                $loc = $this->locations[$sb['location_id']];
                $rows[] = [
                    'balance_id'    => $sb['id'],
                    'batch_id'      => $sb['batch_id'],
                    'batch_number'  => $b['batch_number'],
                    'expired_date'  => $b['expired_date'],
                    'location_id'   => $sb['location_id'],
                    'location_code' => $loc['code'],
                    'location_name' => $loc['name'],
                    'qty_on_hand'   => $sb['qty_on_hand'],
                ];
            }
            usort($rows, static fn (array $a, array $b): int => [$a['expired_date'], $a['batch_id'], $a['location_id']] <=> [$b['expired_date'], $b['batch_id'], $b['location_id']]);

            return $this->makeResult($rows);
        }

        // FEFO balances in WH-PROD (API-12)
        if (str_contains($sql, 'FROM stock_balances sb') && str_contains($sql, 'AND sb.warehouse_id = ?')) {
            $itemId = (int) ($binds[0] ?? 0);
            $whId   = (int) ($binds[1] ?? 0);
            $rows   = [];
            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['item_id'] !== $itemId || (int) $sb['warehouse_id'] !== $whId || bccomp((string) $sb['qty_on_hand'], '0.0000', 4) <= 0) {
                    continue;
                }
                $b = $this->batches[$sb['batch_id']];
                $rows[] = [
                    'id'           => $sb['id'],
                    'location_id'  => $sb['location_id'],
                    'batch_id'     => $sb['batch_id'],
                    'qty_on_hand'  => $sb['qty_on_hand'],
                    'batch_number' => $b['batch_number'],
                    'expired_date' => $b['expired_date'],
                ];
            }
            usort($rows, static fn (array $a, array $b): int => [$a['expired_date'], $a['batch_id']] <=> [$b['expired_date'], $b['batch_id']]);

            return $this->makeResult($rows);
        }

        // INSERT spbb_documents
        if (str_contains($sql, 'INSERT INTO spbb_documents')) {
            $id = $this->spbbSeq++;
            $this->spbbDocuments[$id] = [
                'id'              => $id,
                'spbb_number'     => $binds[0],
                'spbb_type'       => $binds[1],
                'pro_id'          => (int) $binds[2],
                'wo_id'           => (int) $binds[3],
                'parent_spbb_id'  => $binds[4] !== null ? (int) $binds[4] : null,
                'status'          => 'Requested',
                'request_notes'   => $binds[5],
                'idempotency_key' => $binds[6],
                'requested_by'    => (int) $binds[7],
                'posted_by'       => null,
                'posted_at'       => null,
            ];

            return $this->makeResult([['id' => $id]]);
        }

        // DELETE spbb_items before re-inserting split rows
        if (str_contains($sql, 'DELETE FROM spbb_items WHERE spbb_id = ?')) {
            $spbbId = (int) ($binds[0] ?? 0);
            $this->spbbItems = array_values(array_filter(
                $this->spbbItems,
                static fn (array $i): bool => (int) $i['spbb_id'] !== $spbbId
            ));

            return $this->makeResult([]);
        }

        // INSERT spbb_items (API-10 placeholder OR Post actual batch line)
        if (str_contains($sql, 'INSERT INTO spbb_items')) {
            $id = $this->spbbItemSeq++;
            if (count($binds) === 4) {
                $this->spbbItems[] = [
                    'id'                     => $id,
                    'spbb_id'                => (int) $binds[0],
                    'item_id'                => (int) $binds[1],
                    'batch_id'               => null,
                    'source_location_id'     => null,
                    'dest_location_id'       => null,
                    'qty_requested'          => $binds[2],
                    'qty_issued'             => '0.0000',
                    'standard_cost_snapshot' => $binds[3],
                ];
            } else {
                $this->spbbItems[] = [
                    'id'                     => $id,
                    'spbb_id'                => (int) $binds[0],
                    'item_id'                => (int) $binds[1],
                    'batch_id'               => (int) $binds[2],
                    'source_location_id'     => (int) $binds[3],
                    'dest_location_id'       => $binds[4] !== null ? (int) $binds[4] : null,
                    'qty_requested'          => $binds[5],
                    'qty_issued'             => $binds[6],
                    'standard_cost_snapshot' => $binds[7],
                ];
            }

            return $this->makeResult([['id' => $id]]);
        }

        // UPDATE spbb_documents status = 'Posted'
        if (str_contains($sql, 'UPDATE spbb_documents')) {
            $spbbId = (int) $binds[4];
            if (isset($this->spbbDocuments[$spbbId])) {
                $this->spbbDocuments[$spbbId]['idempotency_key'] = $binds[0];
                $this->spbbDocuments[$spbbId]['posted_by']       = $binds[1];
                $this->spbbDocuments[$spbbId]['posted_at']       = $binds[2];
                $this->spbbDocuments[$spbbId]['status']          = 'Posted';
            }

            return $this->makeResult([]);
        }

        if (str_contains($sql, 'wh-prod-lock') || str_contains($sql, 'qc-consume-lock')) {
            return $this->makeResult([]);
        }
        if (str_contains($sql, 'wh-prod-wo-lock')) {
            $woId = (int) ($binds[0] ?? 0);
            return $this->makeResult(isset($this->workOrders[$woId]) ? [$this->workOrders[$woId]] : []);
        }
        if (str_contains($sql, 'wh-prod-used')) {
            foreach ($this->auditLogs as $log) {
                if (($log['action'] ?? '') === 'PROD_CONSUME' && (int) ($log['entity_id'] ?? 0) === (int) ($binds[0] ?? 0)) return $this->makeResult([['id' => $log['id']]]);
            }
            return $this->makeResult([]);
        }
        if (str_contains($sql, 'wh-prod-snapshots')) {
            $woId = (int) ($binds[0] ?? 0);
            return $this->makeResult(array_values(array_filter($this->woSnapshots[$woId] ?? [], static fn (array $r): bool => ($r['item_type_snapshot'] ?? '') === 'RM')));
        }
        if (str_contains($sql, 'qc-consume-inspection')) {
            $id = (int) ($binds[0] ?? 0);
            return $this->makeResult(isset($this->qcInspections[$id]) ? [$this->qcInspections[$id]] : []);
        }
        if (str_contains($sql, 'qc-consume-used')) {
            foreach ($this->auditLogs as $log) {
                if (($log['action'] ?? '') === 'QC_CONSUME' && (int) ($log['entity_id'] ?? 0) === (int) ($binds[0] ?? 0)) return $this->makeResult([['id' => $log['id']]]);
            }
            return $this->makeResult([]);
        }
        if (str_contains($sql, 'qc-consume-snapshot')) {
            $woId = (int) ($binds[0] ?? 0); $itemId = (int) ($binds[1] ?? 0);
            foreach ($this->woSnapshots[$woId] ?? [] as $row) {
                if ((int) $row['item_id'] === $itemId && ($row['item_type_snapshot'] ?? '') === 'QC_CONSUMABLE') return $this->makeResult([$row]);
            }
            return $this->makeResult([]);
        }
        if (str_contains($sql, 'spbb-sync-lock')) {
            return $this->makeResult([]);
        }
        if (str_contains($sql, 'spbb-sync-doc')) {
            $id = (int) ($binds[0] ?? 0);
            return $this->makeResult(isset($this->spbbDocuments[$id]) ? [$this->spbbDocuments[$id]] : []);
        }
        if (str_contains($sql, 'spbb-sync-used')) {
            foreach ($this->auditLogs as $log) {
                if (($log['action'] ?? '') === 'SPBB_SYNC' && (string) ($log['payload']['spbb_id'] ?? '') === (string) ($binds[0] ?? '')) {
                    return $this->makeResult([['id' => $log['id']]]);
                }
            }
            return $this->makeResult([]);
        }
        if (str_contains($sql, 'spbb-sync-items')) {
            $agg = [];
            foreach ($this->spbbItems as $si) {
                if ((int) $si['spbb_id'] !== (int) ($binds[0] ?? 0)) continue;
                $iid = (int) $si['item_id'];
                $type = $iid === 12 ? 'QC_CONSUMABLE' : 'RM';
                if (! isset($agg[$iid])) $agg[$iid] = ['item_id' => $iid, 'item_type' => $type, 'qty_issued' => '0.0000'];
                $agg[$iid]['qty_issued'] = bcadd($agg[$iid]['qty_issued'], (string) $si['qty_issued'], 4);
            }
            return $this->makeResult(array_values($agg));
        }
        if (str_contains($sql, 'spbb-sync-snapshot-cost')) {
            $woId = (int) ($binds[0] ?? 0); $itemId = (int) ($binds[1] ?? 0);
            foreach ($this->woSnapshots[$woId] ?? [] as $row) {
                if ((int) $row['item_id'] === $itemId) return $this->makeResult([$row]);
            }
            return $this->makeResult([]);
        }
        if (str_contains($sql, 'spbb-snapshot-check')) {
            return $this->makeResult($this->woSnapshots[(int) ($binds[0] ?? 0)] ?? []);
        }
        if (str_contains($sql, 'spbb-sync-qc-snapshot')) {
            $woId = (int) ($binds[0] ?? 0);
            $itemId = (int) ($binds[1] ?? 0);
            return $this->makeResult(array_values(array_filter(
                $this->woSnapshots[$woId] ?? [],
                static fn (array $row): bool => (int) $row['item_id'] === $itemId
            )));
        }
        if (str_contains($sql, 'spbb-sync-qc-additional')) {
            foreach ($this->woSnapshots as $woId => $rows) {
                foreach ($rows as $idx => $row) {
                    if ((int) $row['id'] === (int) $binds[2]) {
                        $this->woSnapshots[$woId][$idx]['qty_additional'] = $binds[0];
                        $this->woSnapshots[$woId][$idx]['qty_leftover'] = $binds[1];
                    }
                }
            }
            return $this->makeResult([]);
        }
        if (str_contains($sql, 'spbb-sync-qc-leftover')) {
            foreach ($this->woSnapshots as $woId => $rows) {
                foreach ($rows as $idx => $row) {
                    if ((int) $row['id'] === (int) $binds[1]) {
                        $this->woSnapshots[$woId][$idx]['qty_leftover'] = $binds[0];
                    }
                }
            }
            return $this->makeResult([]);
        }
        if (str_contains($sql, 'spbb-sync-qc-hpp-basis')) {
            $proId = (int) $binds[2];
            if (isset($this->productionOrders[$proId])) {
                $this->productionOrders[$proId]['total_hpp_material'] = bcadd($this->productionOrders[$proId]['total_hpp_material'], (string) $binds[0], 2);
                $this->productionOrders[$proId]['total_hpp_leftover_deduction'] = bcadd($this->productionOrders[$proId]['total_hpp_leftover_deduction'], (string) $binds[1], 2);
            }
            return $this->makeResult([]);
        }

        // WorkOrderMaterialSyncService (API-23) queries
        if (str_contains($sql, 'FROM work_orders WHERE id = ? FOR UPDATE')) {
            $woId = (int) ($binds[0] ?? 0);

            return $this->makeResult(isset($this->workOrders[$woId]) ? [$this->workOrders[$woId]] : []);
        }

        if (str_contains($sql, 'FROM production_orders') && str_contains($sql, 'WHERE id = ?')) {
            $proId = (int) ($binds[0] ?? 0);

            return $this->makeResult(isset($this->productionOrders[$proId]) ? [$this->productionOrders[$proId]] : []);
        }

        if (str_contains($sql, 'FROM pro_results WHERE pro_id = ?')) {
            $proId = (int) ($binds[0] ?? 0);

            return $this->makeResult(isset($this->proResults[$proId]) ? [$this->proResults[$proId]] : []);
        }

        if (str_contains($sql, 'UPDATE production_orders')) {
            $proId = (int) $binds[4];
            if (isset($this->productionOrders[$proId])) {
                $this->productionOrders[$proId]['total_hpp_spbb_lanjutan'] = $binds[0];
                $this->productionOrders[$proId]['total_hpp']               = $binds[1];
                $this->productionOrders[$proId]['hpp_per_unit']            = $binds[2];
            }

            return $this->makeResult([]);
        }

        if (str_contains($sql, 'UPDATE work_orders SET updated_at')) {
            return $this->makeResult([]);
        }

        return $this->makeResult([]);
    }

    private function balKey(int $itemId, int $whId, int $locId, int $batchId, ?int $salesOrderId): string
    {
        return sprintf('%d|%d|%d|%d|%s', $itemId, $whId, $locId, $batchId, $salesOrderId ?? 'null');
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

<?php

declare(strict_types=1);

namespace Tests\Feature\D2;

use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D2\Services\InventoryAvailabilityService;
use App\Modules\D2\Services\SpbbPostingService;
use App\Modules\D2\Services\SpbbRequestService;
use App\Modules\D2\Services\StockMutationService;
use App\Modules\D2\Services\WhProdConsumptionService;
use App\Modules\D3\Services\WorkOrderMaterialSyncService;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\D2\AbstractFakeDbConnection;
use Tests\Support\D2\InMemorySequenceService;
use Tests\Support\D2\TestDbResult;

/**
 * Automated tests for SPBB FEFO & WH-PROD Availability/Consumption:
 * - TC-D2-06-1..06-3 (SPBB Awal, Lanjutan, penolakan WO-QC)
 * - TC-D2-07-1..07-3 (FEFO ordering, split batch, blokir Expired)
 * - TC-D2-08-1..08-2 (API-09 RM Availability WH-PROD+WH-RM & API-12 PROD_CONSUME netto)
 */
final class SpbbFefoTest extends CIUnitTestCase
{
    private const CLOCK_DATE = '2026-12-15';

    public function testTcD2061SpbbAwalValidatesReleasedWoRejectsJasaAndPreventsDuplicateAwal(): void
    {
        $h = $this->createHarness();

        // Reject JASA / FG with VAL-077
        foreach ([9 => 'JASA', 1 => 'FG'] as $badItemId => $label) {
            try {
                $h['requestService']->createRequest([
                    'spbb_type'    => 'AWAL',
                    'pro_id'       => 10,
                    'wo_id'        => 100,
                    'requested_by' => 5,
                    'items'        => [['item_id' => $badItemId, 'qty_requested' => '10.0000']],
                ]);
                $this->fail("Expected VAL-077 for {$label}");
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-077', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
            }
        }

        // Reject non-Released WO with VAL-081
        try {
            $h['requestService']->createRequest([
                'spbb_type'    => 'AWAL',
                'pro_id'       => 10,
                'wo_id'        => 101, // In Progress
                'requested_by' => 5,
                'items'        => [['item_id' => 4, 'qty_requested' => '10.0000']],
            ]);
            $this->fail('Expected VAL-081 for non-Released WO');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-081', $e->getErrorCode());
        }

        // First AWAL succeeds
        $res = $h['requestService']->createRequest([
            'spbb_type'    => 'AWAL',
            'pro_id'       => 10,
            'wo_id'        => 100,
            'requested_by' => 5,
            'items'        => [['item_id' => 4, 'qty_requested' => '200.0000', 'standard_cost_snapshot' => '14000.00']],
        ], 'idem-tc-06-1-awal');

        $this->assertSame('Requested', $res['status']);
        $this->assertSame('AWAL', $res['spbb_type']);

        // Second AWAL for same WO -> VAL-082 (409)
        try {
            $h['requestService']->createRequest([
                'spbb_type'    => 'AWAL',
                'pro_id'       => 10,
                'wo_id'        => 100,
                'requested_by' => 5,
                'items'        => [['item_id' => 4, 'qty_requested' => '25.0000']],
            ]);
            $this->fail('Expected VAL-082 on duplicate AWAL');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-082', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }
    }

    public function testTcD2062SpbbLanjutanRequiresPostedParentNotesAndAccumulatesHpp(): void
    {
        $h = $this->createHarness();

        $h['db']->seedSpbbDocument([
            'id'          => 1,
            'spbb_number' => 'SPBB-202612-0001',
            'spbb_type'   => 'AWAL',
            'pro_id'      => 10,
            'wo_id'       => 100,
            'status'      => 'Requested',
        ]);

        // Unposted parent -> VAL-083
        try {
            $h['requestService']->createRequest([
                'spbb_type'      => 'LANJUTAN',
                'pro_id'         => 10,
                'wo_id'          => 100,
                'parent_spbb_id' => 1,
                'request_notes'  => 'Cadangan BOM habis',
                'requested_by'   => 5,
                'items'          => [['item_id' => 4, 'qty_requested' => '25.0000']],
            ]);
            $this->fail('Expected VAL-083 when parent is not Posted');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-083', $e->getErrorCode());
        }

        // Posted parent, empty notes -> VAL-068a
        $h['db']->spbbDocuments[1]['status'] = 'Posted';
        try {
            $h['requestService']->createRequest([
                'spbb_type'      => 'LANJUTAN',
                'pro_id'         => 10,
                'wo_id'          => 100,
                'parent_spbb_id' => 1,
                'request_notes'  => '',
                'requested_by'   => 5,
                'items'          => [['item_id' => 4, 'qty_requested' => '25.0000']],
            ]);
            $this->fail('Expected VAL-068a when notes is empty');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-068a', $e->getErrorCode());
        }

        // Valid LANJUTAN request & post
        $req = $h['requestService']->createRequest([
            'spbb_type'      => 'LANJUTAN',
            'pro_id'         => 10,
            'wo_id'          => 100,
            'parent_spbb_id' => 1,
            'request_notes'  => 'Susut penggorengan melebihi cadangan BOM',
            'requested_by'   => 5,
            'items'          => [['item_id' => 4, 'qty_requested' => '25.0000', 'standard_cost_snapshot' => '14000.00']],
        ], 'idem-tc-06-2-req');

        $post = $h['postingService']->postSpbb(
            $req['spbb_id'],
            [
                'posting_date' => self::CLOCK_DATE,
                'allocations'  => [
                    [
                        'item_id'            => 4,
                        'batch_id'           => 102,
                        'source_location_id' => 1,
                        'dest_location_id'   => 3,
                        'qty_issued'         => '25.0000',
                    ],
                ],
            ],
            6,
            'idem-tc-06-2-post'
        );

        $this->assertSame('Posted', $post['status']);
        // 25 * 14,000 = 350,000 -> total_hpp = 6,000,000 + 350,000 = 6,350,000
        $this->assertSame('350000.00', $h['db']->productionOrders[10]['total_hpp_spbb_lanjutan']);
        $this->assertSame('6350000.00', $h['db']->productionOrders[10]['total_hpp']);

        $postLog = null;
        foreach ($h['db']->auditLogs as $log) {
            if (($log['action'] ?? '') === 'POST_SPBB') {
                $postLog = $log;
                break;
            }
        }
        $this->assertNotNull($postLog);
        $this->assertSame(1, $postLog['parent_spbb_id']);
    }

    public function testTcD2063SpbbWoQcTypeIsRejected(): void
    {
        $h = $this->createHarness();

        try {
            $h['requestService']->createRequest([
                'spbb_type'    => 'WO_QC',
                'pro_id'       => 10,
                'wo_id'        => 102,
                'requested_by' => 5,
                'items'        => [['item_id' => 12, 'qty_requested' => '100.0000', 'standard_cost_snapshot' => '2500.00']],
            ], 'idem-tc-06-3-req');
            $this->fail('Expected VAL-002 for SPBB WO_QC');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-002', $e->getErrorCode());
        }
        $this->assertSame([], $h['db']->spbbDocuments);
    }

    public function testTcD2071FefoRecommendsEarliestActiveExpiryFirst(): void
    {
        $h = $this->createHarness();

        // Request 80 KG -> 100% fulfilled from Batch 102 (exp 2026-12-20) skipping Expired 101 and later 103
        $rec = $h['postingService']->recommendFefoAllocations(4, '80.0000', self::CLOCK_DATE);

        $this->assertTrue($rec['is_sufficient']);
        $this->assertFalse($rec['is_split_batch']);
        $this->assertSame(1, $rec['allocated_batch_count']);
        $this->assertSame('0.0000', $rec['batches'][0]['recommended_qty']); // Batch 101 Expired
        $this->assertSame('80.0000', $rec['batches'][1]['recommended_qty']); // Batch 102 Nearest active
        $this->assertSame('0.0000', $rec['batches'][2]['recommended_qty']); // Batch 103 Untouched
    }

    public function testTcD2072FefoSplitsAcrossActiveBatchesAndPostsAtomicDoubleMutation(): void
    {
        $h = $this->createHarness();

        $h['db']->seedSpbbDocument([
            'id'          => 10,
            'spbb_number' => 'SPBB-202612-0010',
            'spbb_type'   => 'AWAL',
            'pro_id'      => 10,
            'wo_id'       => 100,
            'status'      => 'Requested',
            'items'       => [
                ['item_id' => 4, 'qty_requested' => '200.0000', 'standard_cost_snapshot' => '14000.00'],
            ],
        ]);

        // Split: 120 from Batch 102 + 80 from Batch 103
        $rec = $h['postingService']->recommendFefoAllocations(4, '200.0000', self::CLOCK_DATE);
        $this->assertTrue($rec['is_split_batch']);
        $this->assertSame(2, $rec['allocated_batch_count']);

        $res = $h['postingService']->postSpbb(
            10,
            [
                'posting_date' => self::CLOCK_DATE,
                'allocations'  => [
                    ['item_id' => 4, 'batch_id' => 102, 'source_location_id' => 1, 'dest_location_id' => 3, 'qty_issued' => '120.0000'],
                    ['item_id' => 4, 'batch_id' => 103, 'source_location_id' => 2, 'dest_location_id' => 3, 'qty_issued' => '80.0000'],
                ],
            ],
            6,
            'idem-tc-07-2-split'
        );

        $this->assertSame('Posted', $res['status']);
        $this->assertCount(2, $res['items']);
        $this->assertCount(4, $res['mutations']);
        $this->assertSame('0.0000', $h['db']->getBalanceQty(4, 1, 1, 102));
        $this->assertSame('220.0000', $h['db']->getBalanceQty(4, 1, 2, 103));
        $this->assertSame('120.0000', $h['db']->getBalanceQty(4, 2, 3, 102));
        $this->assertSame('80.0000', $h['db']->getBalanceQty(4, 2, 3, 103));
    }

    public function testTcD2073BlocksExpiredBatchAndInvalidQtyWithVal084AndVal085(): void
    {
        $h = $this->createHarness();

        $h['db']->seedSpbbDocument([
            'id'          => 11,
            'spbb_number' => 'SPBB-202612-0011',
            'spbb_type'   => 'AWAL',
            'pro_id'      => 10,
            'wo_id'       => 100,
            'status'      => 'Requested',
            'items'       => [
                ['item_id' => 4, 'qty_requested' => '30.0000', 'standard_cost_snapshot' => '14000.00'],
            ],
        ]);

        // Attempt allocating Expired batch 101 -> VAL-084
        try {
            $h['postingService']->postSpbb(
                11,
                [
                    'posting_date' => self::CLOCK_DATE,
                    'allocations'  => [
                        ['item_id' => 4, 'batch_id' => 101, 'source_location_id' => 1, 'dest_location_id' => 3, 'qty_issued' => '30.0000'],
                    ],
                ],
                6,
                'idem-tc-07-3-exp'
            );
            $this->fail('Expected VAL-084 when allocating Expired batch');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-084', $e->getErrorCode());
        }

        // Attempt qty = 0 -> VAL-085
        try {
            $h['postingService']->postSpbb(
                11,
                [
                    'posting_date' => self::CLOCK_DATE,
                    'allocations'  => [
                        ['item_id' => 4, 'batch_id' => 102, 'source_location_id' => 1, 'dest_location_id' => 3, 'qty_issued' => '0'],
                    ],
                ],
                6,
                'idem-tc-07-3-qty0'
            );
            $this->fail('Expected VAL-085 when qty_issued <= 0');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-085', $e->getErrorCode());
        }
    }

    public function testTcD2081RmAvailabilityCombinesWhProdAndWhRmExcludesExpiredAndJasa(): void
    {
        $h = $this->createHarness();

        // Seed 15 KG active (Batch 102) + 20 KG expired (Batch 101) in WH-PROD (wh=2, loc=3)
        $h['db']->setBalance(4, 2, 3, 102, '15.0000');
        $h['db']->setBalance(4, 2, 3, 101, '20.0000');

        // Need 50 KG -> 15 KG from WH-PROD, net SPBB = 35 KG from WH-RM (420 active, ignoring 50 expired)
        $avail = $h['availabilityService']->checkRmStock([
            ['item_id' => 4, 'qty_required' => '50.0000'],
        ]);

        $this->assertTrue($avail['is_sufficient']);
        $this->assertTrue($avail['has_near_expiry_warning']);
        $item0 = $avail['items'][0];
        $this->assertSame('15.0000', $item0['wh_prod_active_qty']);
        $this->assertSame('420.0000', $item0['wh_rm_active_qty']);
        $this->assertSame('70.0000', $item0['expired_qty_blocked']); // 20 WH-PROD + 50 WH-RM
        $this->assertSame('15.0000', $item0['recommended_from_wh_prod']);
        $this->assertSame('35.0000', $item0['net_spbb_qty']);
        $this->assertSame('0.0000', $item0['shortage_qty']);

        // JASA rejected with VAL-077
        try {
            $h['availabilityService']->checkRmStock([
                ['item_id' => 9, 'qty_required' => '10.0000'],
            ]);
            $this->fail('Expected VAL-077 for JASA item');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-077', $e->getErrorCode());
        }
    }

    public function testTcD2082RmAvailabilityShortageAndWhProdNetConsumptionKeepsLeftover(): void
    {
        $h = $this->createHarness();

        // Request 600 KG (> 420 active) -> shortage 180.0000
        $shortageRes = $h['availabilityService']->checkRmStock([
            ['item_id' => 4, 'qty_required' => '600.0000'],
        ]);
        $this->assertFalse($shortageRes['is_sufficient']);
        $this->assertSame('180.0000', $shortageRes['items'][0]['shortage_qty']);

        // Seed WH-PROD: Batch 101 Expired 10 KG, Batch 102 (2026-12-20) 100 KG, Batch 103 (2027-02-15) 60 KG
        $h['db']->setBalance(4, 2, 3, 101, '10.0000');
        $h['db']->setBalance(4, 2, 3, 102, '100.0000');
        $h['db']->setBalance(4, 2, 3, 103, '60.0000');

        // WO 100 becomes Completed & LULUS QC before PROD_CONSUME (FR-D3-07)
        $h['db']->workOrders[100]['status']    = 'Completed';
        $h['db']->workOrders[100]['qc_status'] = 'LULUS';

        // Consume 135 KG neto -> skips 101 Expired, consumes 100 from 102 + 35 from 103, leaving 25 KG leftover on Batch 103
        $consume = $h['whProdService']->consumeNet([
            'work_order_id' => 100,
            'wo_number'     => 'WO-202612-0001-L1',
            'consumed_by'   => 5,
            'items'         => [
                [
                    'item_id'          => 4,
                    'qty_from_wh_prod' => '0.0000',
                    'qty_spbb_issued'  => '160.0000',
                    'qty_consumed'     => '135.0000',
                    'qty_leftover'     => '25.0000',
                ],
            ],
        ], 'idem-tc-08-2-consume');

        $this->assertCount(2, $consume['consumed_batches']);
        $this->assertSame(102, $consume['consumed_batches'][0]['batch_id']);
        $this->assertSame('0.0000', $consume['consumed_batches'][0]['remaining_wh_prod_qty']);
        $this->assertSame(103, $consume['consumed_batches'][1]['batch_id']);
        $this->assertSame('25.0000', $consume['consumed_batches'][1]['remaining_wh_prod_qty']);
        $this->assertSame('25.0000', $h['db']->getBalanceQty(4, 2, 3, 103));
        $this->assertSame('10.0000', $h['db']->getBalanceQty(4, 2, 3, 101));
    }

    /**
     * @return array{
     *     db: SpbbFeatureDbConnection,
     *     requestService: SpbbRequestService,
     *     postingService: SpbbPostingService,
     *     availabilityService: InventoryAvailabilityService,
     *     whProdService: WhProdConsumptionService
     * }
     */
    private function createHarness(): array
    {
        $db   = new SpbbFeatureDbConnection();
        $repo = new SpbbFeatureStockRepo($db);

        $stockMutation = new StockMutationService($repo);
        $idempotency   = new IdempotencyGuard($db);
        $auditLog      = new SpbbFeatureAuditLog($db);
        $sequence      = new InMemorySequenceService(['SPBB' => 0]);
        $woQuery       = new SpbbFeatureWoQuery($db);
        $woSync        = new WorkOrderMaterialSyncService($db, $auditLog, $idempotency);

        return [
            'db'                  => $db,
            'requestService'      => new SpbbRequestService($db, $sequence, $auditLog, $idempotency, $woQuery),
            'postingService'      => new SpbbPostingService($db, $stockMutation, $auditLog, $idempotency, $woQuery, $woSync, self::CLOCK_DATE),
            'availabilityService' => new InventoryAvailabilityService($db, $stockMutation, self::CLOCK_DATE),
            'whProdService'       => new WhProdConsumptionService($db, $stockMutation, $auditLog, $idempotency, self::CLOCK_DATE, $woQuery),
        ];
    }
}

final class SpbbFeatureAuditLog implements AuditLogServiceInterface
{
    public function __construct(private SpbbFeatureDbConnection $db)
    {
    }

    public function record(array $dto): array
    {
        $id                    = count($this->db->auditLogs) + 1;
        $dto['id']             = $id;
        $this->db->auditLogs[] = $dto;

        return ['log_id' => $id, 'created_at' => '2026-12-15 20:00:00+07'];
    }

    public function search(array $filter = []): array
    {
        return ['items' => $this->db->auditLogs, 'pagination' => ['page' => 1, 'per_page' => 20, 'total' => count($this->db->auditLogs)]];
    }
}

final class SpbbFeatureWoQuery implements WorkOrderQueryServiceInterface
{
    public function __construct(private SpbbFeatureDbConnection $db)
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

final class SpbbFeatureStockRepo implements StockMutationRepositoryInterface
{
    /** @var array<string, array<string, mixed>> */
    private array $snapshotBalances = [];
    /** @var list<array<string, mixed>> */
    private array $snapshotLedger = [];
    /** @var list<array<string, mixed>> */
    public array $ledger = [];
    private int $nextLedgerId = 1;

    public function __construct(private SpbbFeatureDbConnection $db)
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

    public function ensureAndLockBalance(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId, string $updatedAt): array
    {
        return $this->db->ensureBalanceRow($itemId, $warehouseId, $locationId, $batchId, $salesOrderId);
    }

    public function lockBalanceForOut(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): ?array
    {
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

final class SpbbFeatureDbConnection extends AbstractFakeDbConnection
{
    public int $commits = 0;
    public int $rollbacks = 0;

    /** @var array<int, array<string, mixed>> */
    public array $warehouses = [
        1 => ['id' => 1, 'code' => 'WH-RM', 'name' => 'Gudang Bahan Baku', 'is_active' => true],
        2 => ['id' => 2, 'code' => 'WH-PROD', 'name' => 'Gudang Produksi', 'is_active' => true],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $locations = [
        1 => ['id' => 1, 'warehouse_id' => 1, 'code' => 'LOC-RM-A1', 'name' => 'Rak A1', 'is_active' => true],
        2 => ['id' => 2, 'warehouse_id' => 1, 'code' => 'LOC-RM-A2', 'name' => 'Rak A2', 'is_active' => true],
        3 => ['id' => 3, 'warehouse_id' => 2, 'code' => 'LOC-PROD-L1', 'name' => 'Produksi L1', 'is_active' => true],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $items = [
        1  => ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang Original 100g', 'item_type' => 'FG', 'unit_code' => 'PCS', 'is_active' => true],
        4  => ['id' => 4, 'code' => 'RM-KTG-01', 'name' => 'Kentang Dieng Segar', 'item_type' => 'RM', 'unit_code' => 'KG', 'is_active' => true],
        9  => ['id' => 9, 'code' => 'JSA-LST-01', 'name' => 'Listrik Produksi', 'item_type' => 'JASA', 'unit_code' => 'KWH', 'is_active' => true],
        12 => ['id' => 12, 'code' => 'QC-LBL-01', 'name' => 'Label Karantina QC', 'item_type' => 'QC_CONSUMABLE', 'unit_code' => 'PCS', 'is_active' => true],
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
        100 => ['work_order_id' => 100, 'id' => 100, 'pro_id' => 10, 'pro_number' => 'PRO-202612-0001', 'pro_qty_target' => '1000.0000', 'wo_number' => 'WO-202612-0001-L1', 'wo_type' => 'L1', 'status' => 'Released', 'qc_status' => 'PENDING', 'level_name' => 'Penggorengan'],
        101 => ['work_order_id' => 101, 'id' => 101, 'pro_id' => 10, 'pro_number' => 'PRO-202612-0001', 'pro_qty_target' => '1000.0000', 'wo_number' => 'WO-202612-0001-L2', 'wo_type' => 'L2', 'status' => 'In Progress', 'qc_status' => 'PENDING', 'level_name' => 'Pembumbuan'],
        102 => ['work_order_id' => 102, 'id' => 102, 'pro_id' => 10, 'pro_number' => 'PRO-202612-0001', 'pro_qty_target' => '1000.0000', 'wo_number' => 'WO-202612-0001-L3', 'wo_type' => 'L3', 'status' => 'Released', 'qc_status' => 'PENDING', 'level_name' => 'Pengemasan'],
    ];

    /** @var list<array<string, mixed>> */
    public array $woBomSnapshots = [
        [
            'work_order_id'      => 100,
            'item_id'            => 4,
            'item_type_snapshot' => 'RM',
            'qty_required'       => '200.0000',
            'qty_additional'     => '0.0000',
            'qty_from_wh_prod'   => '0.0000',
            'qty_recipe'         => '200.0000',
            'qty_reserve'        => '0.0000',
            'qty_reserve_used'   => '0.0000',
            'qty_consumed'           => '135.0000',
            'qty_leftover'           => '25.0000',
            'standard_cost_snapshot' => '14000.00',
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

    private int $balanceSeq = 1;
    private int $spbbSeq = 1;
    private int $spbbItemSeq = 1;

    /** @var array<string, mixed> */
    private array $snapshot = [];

    public function __construct()
    {
        $this->setBalance(4, 1, 1, 101, '50.0000');
        $this->setBalance(4, 1, 1, 102, '120.0000');
        $this->setBalance(4, 1, 2, 103, '300.0000');
        $this->setBalance(12, 1, 2, 104, '1000.0000');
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
        return $this->stockBalances[$this->balKey($itemId, $whId, $locId, $batchId, $salesOrderId)] ?? null;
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
            'requested_by'    => $doc['requested_by'] ?? 5,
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
                'spbbDocuments'    => $this->spbbDocuments,
                'spbbItems'        => $this->spbbItems,
                'auditLogs'        => $this->auditLogs,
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
            $this->spbbDocuments    = $this->snapshot['spbbDocuments'];
            $this->spbbItems        = $this->snapshot['spbbItems'];
            $this->auditLogs        = $this->snapshot['auditLogs'];
            $this->snapshot         = [];
        }
        $this->transDepth = 0;
        $this->rollbacks++;

        return true;
    }

    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
    {
        $binds = is_array($binds) ? $binds : [];

        if (str_contains($sql, 'FROM spbb_documents WHERE idempotency_key')) {
            $key = (string) ($binds[0] ?? '');
            foreach ($this->spbbDocuments as $doc) {
                if ($doc['idempotency_key'] === $key) {
                    return new TestDbResult([['id' => $doc['id']]]);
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

        if (str_contains($sql, "FROM spbb_documents WHERE wo_id = ? AND spbb_type = 'AWAL'")) {
            $woId = (int) ($binds[0] ?? 0);
            foreach ($this->spbbDocuments as $doc) {
                if ((int) $doc['wo_id'] === $woId && $doc['spbb_type'] === 'AWAL') {
                    return new TestDbResult([['id' => $doc['id']]]);
                }
            }

            return new TestDbResult([]);
        }

        if (str_contains($sql, "FROM spbb_documents WHERE id = ? AND spbb_type = 'AWAL'")) {
            $id  = (int) ($binds[0] ?? 0);
            $doc = $this->spbbDocuments[$id] ?? null;

            return new TestDbResult(($doc !== null && $doc['spbb_type'] === 'AWAL') ? [$doc] : []);
        }

        if (str_contains($sql, '/*spbb-sync-lock*/')) {
            return new TestDbResult([['pg_advisory_xact_lock' => null]]);
        }

        if (str_contains($sql, '/*spbb-sync-doc*/')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->spbbDocuments[$id]) ? [$this->spbbDocuments[$id]] : []);
        }

        if (str_contains($sql, '/*spbb-sync-used*/')) {
            $spbbId = (string) ($binds[0] ?? '');
            foreach ($this->auditLogs as $log) {
                if (($log['domain_code'] ?? '') === 'D3' && ($log['action'] ?? '') === 'SPBB_SYNC' && (string) ($log['payload']['spbb_id'] ?? '') === $spbbId) {
                    return new TestDbResult([['id' => $log['id']]]);
                }
            }

            return new TestDbResult([]);
        }

        if (str_contains($sql, '/*spbb-sync-items*/')) {
            $spbbId = (int) ($binds[0] ?? 0);
            $byItem = [];
            foreach ($this->spbbItems as $si) {
                if ((int) $si['spbb_id'] !== $spbbId) {
                    continue;
                }
                $iid = (int) $si['item_id'];
                if (! isset($byItem[$iid])) {
                    $byItem[$iid] = [
                        'item_id'    => $iid,
                        'item_type'  => $this->items[$iid]['item_type'] ?? 'RM',
                        'qty_issued' => '0.0000',
                    ];
                }
                $byItem[$iid]['qty_issued'] = bcadd($byItem[$iid]['qty_issued'], (string) $si['qty_issued'], 4);
            }
            ksort($byItem);

            return new TestDbResult(array_values($byItem));
        }

        if (str_contains($sql, '/*spbb-sync-snapshot-cost*/')) {
            $woId   = (int) ($binds[0] ?? 0);
            $itemId = (int) ($binds[1] ?? 0);
            foreach ($this->woBomSnapshots as $snap) {
                if ((int) $snap['work_order_id'] === $woId && (int) $snap['item_id'] === $itemId) {
                    return new TestDbResult([[
                        'item_type_snapshot'     => $snap['item_type_snapshot'],
                        'standard_cost_snapshot' => $snap['standard_cost_snapshot'] ?? '18000.00',
                    ]]);
                }
            }

            return new TestDbResult([]);
        }

        if (str_contains($sql, 'SELECT * FROM spbb_documents WHERE id = ? FOR UPDATE')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->spbbDocuments[$id]) ? [$this->spbbDocuments[$id]] : []);
        }

        if (str_contains($sql, 'FROM spbb_items si') && str_contains($sql, 'WHERE si.spbb_id = ?')) {
            $spbbId = (int) ($binds[0] ?? 0);
            $out    = [];
            foreach ($this->spbbItems as $si) {
                if ((int) $si['spbb_id'] !== $spbbId) {
                    continue;
                }
                $item  = $this->items[$si['item_id']];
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

            return new TestDbResult($out);
        }

        // InventoryAvailabilityService (API-09): items JOIN units
        if (str_contains($sql, 'FROM items i') && str_contains($sql, 'WHERE i.id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->items[$id]) ? [$this->items[$id]] : []);
        }

        // InventoryAvailabilityService (API-09): combined WH-PROD + WH-RM
        if (str_contains($sql, "w.code IN ('WH-PROD', 'WH-RM')")) {
            $itemId  = (int) ($binds[0] ?? 0);
            $grouped = [];
            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['item_id'] !== $itemId || bccomp((string) $sb['qty_on_hand'], '0.0000', 4) <= 0) {
                    continue;
                }
                $whCode = $this->warehouses[$sb['warehouse_id']]['code'] ?? '';
                if (! in_array($whCode, ['WH-PROD', 'WH-RM'], true)) {
                    continue;
                }
                $b   = $this->batches[$sb['batch_id']];
                $key = $whCode . '|' . $b['id'];
                if (! isset($grouped[$key])) {
                    $grouped[$key] = [
                        'warehouse_code' => $whCode,
                        'batch_id'       => $b['id'],
                        'batch_number'   => $b['batch_number'],
                        'expired_date'   => $b['expired_date'],
                        'qty_on_hand'    => '0.0000',
                    ];
                }
                $grouped[$key]['qty_on_hand'] = bcadd($grouped[$key]['qty_on_hand'], (string) $sb['qty_on_hand'], 4);
            }
            $rows = array_values($grouped);
            usort($rows, static fn (array $a, array $b): int => [$a['expired_date'], $a['batch_id']] <=> [$b['expired_date'], $b['batch_id']]);

            return new TestDbResult($rows);
        }

        if (str_contains($sql, 'FROM items WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->items[$id]) ? [$this->items[$id]] : []);
        }

        if (str_contains($sql, "FROM warehouses WHERE code = 'WH-RM'")) {
            return new TestDbResult([['id' => 1]]);
        }
        if (str_contains($sql, "FROM warehouses WHERE code = 'WH-PROD'")) {
            return new TestDbResult([['id' => 2]]);
        }

        if (str_contains($sql, 'FROM warehouse_locations wl') && str_contains($sql, 'WHERE wl.id = ?')) {
            $id  = (int) ($binds[0] ?? 0);
            $loc = $this->locations[$id] ?? null;
            if ($loc === null) {
                return new TestDbResult([]);
            }

            return new TestDbResult([[
                'id'             => $loc['id'],
                'code'           => $loc['code'],
                'is_active'      => $loc['is_active'],
                'warehouse_code' => $this->warehouses[$loc['warehouse_id']]['code'],
            ]]);
        }

        if (str_contains($sql, 'FROM batches WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->batches[$id]) ? [$this->batches[$id]] : []);
        }

        if (str_contains($sql, 'FROM stock_balances sb') && str_contains($sql, "w.code = 'WH-RM'")) {
            $itemId = (int) ($binds[0] ?? 0);
            $rows   = [];
            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['item_id'] !== $itemId || (int) $sb['warehouse_id'] !== 1 || bccomp((string) $sb['qty_on_hand'], '0.0000', 4) <= 0) {
                    continue;
                }
                $b      = $this->batches[$sb['batch_id']];
                $loc    = $this->locations[$sb['location_id']];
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

            return new TestDbResult($rows);
        }

        if (str_contains($sql, 'FROM stock_balances sb') && str_contains($sql, 'AND sb.warehouse_id = ?')) {
            $itemId = (int) ($binds[0] ?? 0);
            $whId   = (int) ($binds[1] ?? 0);
            $rows   = [];
            foreach ($this->stockBalances as $sb) {
                if ((int) $sb['item_id'] !== $itemId || (int) $sb['warehouse_id'] !== $whId || bccomp((string) $sb['qty_on_hand'], '0.0000', 4) <= 0) {
                    continue;
                }
                $b      = $this->batches[$sb['batch_id']];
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

            return new TestDbResult($rows);
        }

        if (str_contains($sql, 'INSERT INTO spbb_documents')) {
            $id                       = $this->spbbSeq++;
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

            return new TestDbResult([['id' => $id]]);
        }

        if (str_contains($sql, 'DELETE FROM spbb_items WHERE spbb_id = ?')) {
            $spbbId          = (int) ($binds[0] ?? 0);
            $this->spbbItems = array_values(array_filter($this->spbbItems, static fn (array $i): bool => (int) $i['spbb_id'] !== $spbbId));

            return new TestDbResult([]);
        }

        if (str_contains($sql, 'INSERT INTO spbb_items')) {
            $id = $this->spbbItemSeq++;
            if (count($binds) === 4) {
                $this->spbbItems[] = [
                    'id' => $id, 'spbb_id' => (int) $binds[0], 'item_id' => (int) $binds[1],
                    'batch_id' => null, 'source_location_id' => null, 'dest_location_id' => null,
                    'qty_requested' => $binds[2], 'qty_issued' => '0.0000', 'standard_cost_snapshot' => $binds[3],
                ];
            } else {
                $this->spbbItems[] = [
                    'id' => $id, 'spbb_id' => (int) $binds[0], 'item_id' => (int) $binds[1],
                    'batch_id' => (int) $binds[2], 'source_location_id' => (int) $binds[3],
                    'dest_location_id' => $binds[4] !== null ? (int) $binds[4] : null,
                    'qty_requested' => $binds[5], 'qty_issued' => $binds[6], 'standard_cost_snapshot' => $binds[7],
                ];
            }

            return new TestDbResult([['id' => $id]]);
        }

        if (str_contains($sql, '/*spbb-snapshot-check*/') || str_contains($sql, '/*wh-prod-snapshots*/')) {
            $woId = (int) ($binds[0] ?? 0);
            $rows = array_values(array_filter(
                $this->woBomSnapshots,
                static fn (array $s): bool => (int) $s['work_order_id'] === $woId
            ));

            return new TestDbResult($rows);
        }

        if (str_contains($sql, '/*wh-prod-used*/')) {
            $woId = (int) ($binds[0] ?? 0);
            foreach ($this->auditLogs as $log) {
                if (($log['action'] ?? '') === 'PROD_CONSUME' && (int) ($log['entity_id'] ?? 0) === $woId) {
                    return new TestDbResult([['id' => $log['id'] ?? 1]]);
                }
            }

            return new TestDbResult([]);
        }

        if (str_contains($sql, 'UPDATE spbb_documents')) {
            $spbbId = (int) $binds[count($binds) - 1];
            if (isset($this->spbbDocuments[$spbbId])) {
                if (count($binds) >= 6) {
                    $this->spbbDocuments[$spbbId]['request_notes']   = $binds[0];
                    $this->spbbDocuments[$spbbId]['idempotency_key'] = $binds[1];
                    $this->spbbDocuments[$spbbId]['posted_by']       = $binds[2];
                    $this->spbbDocuments[$spbbId]['posted_at']       = $binds[3];
                } else {
                    $this->spbbDocuments[$spbbId]['idempotency_key'] = $binds[0];
                    $this->spbbDocuments[$spbbId]['posted_by']       = $binds[1];
                    $this->spbbDocuments[$spbbId]['posted_at']       = $binds[2];
                }
                $this->spbbDocuments[$spbbId]['status'] = 'Posted';
            }

            return new TestDbResult([]);
        }

        if (str_contains($sql, 'FROM work_orders WHERE id = ? FOR UPDATE')) {
            $woId = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->workOrders[$woId]) ? [$this->workOrders[$woId]] : []);
        }

        if (str_contains($sql, 'FROM production_orders') && str_contains($sql, 'WHERE id = ?')) {
            $proId = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->productionOrders[$proId]) ? [$this->productionOrders[$proId]] : []);
        }

        if (str_contains($sql, 'FROM pro_results WHERE pro_id = ?')) {
            $proId = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->proResults[$proId]) ? [$this->proResults[$proId]] : []);
        }

        if (str_contains($sql, 'UPDATE production_orders')) {
            $proId = (int) $binds[4];
            if (isset($this->productionOrders[$proId])) {
                $this->productionOrders[$proId]['total_hpp_spbb_lanjutan'] = $binds[0];
                $this->productionOrders[$proId]['total_hpp']               = $binds[1];
                $this->productionOrders[$proId]['hpp_per_unit']            = $binds[2];
            }

            return new TestDbResult([]);
        }

        return new TestDbResult([]);
    }

    private function balKey(int $itemId, int $whId, int $locId, int $batchId, ?int $salesOrderId): string
    {
        return sprintf('%d|%d|%d|%d|%s', $itemId, $whId, $locId, $batchId, $salesOrderId ?? 'null');
    }
}

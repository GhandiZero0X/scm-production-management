<?php

declare(strict_types=1);

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\StockMutationRepositoryInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D2\Services\ReceivingRmService;
use App\Modules\D2\Services\StockMutationService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Unit tests for ReceivingRmService (UC-15, FR-D2-02, FR-D2-13, VAL-077..080, VAL-086, VAL-091, VAL-004).
 */
final class ReceivingRmServiceTest extends CIUnitTestCase
{
    public function testCreateReceivingSucceedsAtomicallyWithBatchesStockInAndAuditLog(): void
    {
        $db       = new FakeReceivingDbConnection();
        $repo     = new InMemoryReceivingStockRepo($db);
        $stock    = new StockMutationService($repo);
        $seq      = new StubSequenceService(['RCV' => 1, 'BTH-RM' => 6]);
        $audit    = new SpyAuditLogService();
        $idem     = new IdempotencyGuard($db);
        $service  = new ReceivingRmService($db, $seq, $stock, $audit, $idem, '2026-12-15');

        $result = $service->createReceiving([
            'warehouse_code'   => 'WH-RM',
            'supplier_doc_ref' => 'SJ-TANI-DIENG/XII/091',
            'receipt_date'     => '2026-12-15',
            'notes'            => 'Karung bersih dan utuh',
            'items'            => [
                [
                    'item_id'      => 4,
                    'location_id'  => 1,
                    'qty_received' => '500',
                    'expired_date' => '2026-12-28',
                ],
                [
                    'item_id'      => 6,
                    'location_id'  => 2,
                    'qty_received' => '50.5',
                    'expired_date' => '2027-06-01',
                ],
            ],
        ], 6, 'idem-rcv-test-001', ['actor_username' => 'wh_jfn', 'role_code' => 'warehouse']);

        $this->assertSame('RCV-202612-0002', $result['receiving_number']);
        $this->assertSame('WH-RM', $result['warehouse_code']);
        $this->assertSame('Selesai', $result['status']);
        $this->assertCount(2, $result['items']);

        $this->assertSame('BTH-RM-202612-007', $result['items'][0]['batch_number']);
        $this->assertSame('500.0000', $result['items'][0]['qty_received']);
        $this->assertSame('500.0000', $result['items'][0]['new_balance']);

        $this->assertSame('BTH-RM-202612-008', $result['items'][1]['batch_number']);
        $this->assertSame('50.5000', $result['items'][1]['qty_received']);
        $this->assertSame('50.5000', $result['items'][1]['new_balance']);

        $this->assertSame(1, $db->commits);
        $this->assertSame(0, $db->rollbacks);
        $this->assertCount(2, $db->receivings);
        $this->assertCount(3, $db->batches);
        $this->assertCount(2, $db->receivingItems);
        $this->assertCount(2, $repo->ledger);
        $this->assertSame('RECEIVING_RM', $repo->ledger[0]['reference_type']);
        $this->assertSame('IN', $repo->ledger[0]['movement_type']);

        $this->assertCount(1, $audit->records);
        $this->assertSame('POST', $audit->records[0]['action']);
        $this->assertSame('D2', $audit->records[0]['domain_code']);
        $this->assertSame('RCV-202612-0002', $audit->records[0]['document_number']);
    }

    public function testCreateReceivingRejectsJasaFgAndInactiveItemsWithVal077(): void
    {
        $db      = new FakeReceivingDbConnection();
        $service = $this->makeService($db);

        foreach ([9 => 'JASA', 1 => 'FG', 30 => 'Inactive RM'] as $badItemId => $label) {
            try {
                $service->createReceiving([
                    'supplier_doc_ref' => 'SJ-TEST-01',
                    'receipt_date'     => '2026-12-15',
                    'items'            => [
                        [
                            'item_id'      => $badItemId,
                            'location_id'  => 1,
                            'qty_received' => '10',
                            'expired_date' => '2027-01-15',
                        ],
                    ],
                ], 6, 'idem-bad-item-' . $badItemId);
                $this->fail("Expected VAL-077 for {$label}.");
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-077', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
                $this->assertArrayHasKey('items.0.item_id', $e->getErrors());
            }
        }
    }

    public function testCreateReceivingRejectsNonWhRmWarehouseAndForeignLocationWithVal078(): void
    {
        $db      = new FakeReceivingDbConnection();
        $service = $this->makeService($db);

        try {
            $service->createReceiving([
                'warehouse_code'   => 'WH-FG',
                'supplier_doc_ref' => 'SJ-TEST-02',
                'receipt_date'     => '2026-12-15',
                'items'            => [
                    ['item_id' => 4, 'location_id' => 1, 'qty_received' => '10', 'expired_date' => '2027-01-15'],
                ],
            ], 6, 'idem-bad-wh-1');
            $this->fail('Expected VAL-078 for non-WH-RM warehouse.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-078', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        try {
            $service->createReceiving([
                'supplier_doc_ref' => 'SJ-TEST-03',
                'receipt_date'     => '2026-12-15',
                'items'            => [
                    // location_id 3 belongs to WH-FG
                    ['item_id' => 4, 'location_id' => 3, 'qty_received' => '10', 'expired_date' => '2027-01-15'],
                ],
            ], 6, 'idem-bad-loc-1');
            $this->fail('Expected VAL-078 for foreign warehouse location.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-078', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertArrayHasKey('items.0.location_id', $e->getErrors());
        }
    }

    public function testCreateReceivingRejectsZeroOrNegativeQtyWithVal079(): void
    {
        $db      = new FakeReceivingDbConnection();
        $service = $this->makeService($db);

        foreach (['0', '-5', 'abc'] as $badQty) {
            try {
                $service->createReceiving([
                    'supplier_doc_ref' => 'SJ-TEST-04',
                    'receipt_date'     => '2026-12-15',
                    'items'            => [
                        ['item_id' => 4, 'location_id' => 1, 'qty_received' => $badQty, 'expired_date' => '2027-01-15'],
                    ],
                ], 6, 'idem-bad-qty-' . $badQty);
                $this->fail("Expected VAL-079 for qty={$badQty}.");
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-079', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
                $this->assertArrayHasKey('items.0.qty_received', $e->getErrors());
            }
        }
    }

    public function testCreateReceivingRejectsExpiredDateNotAfterReceiptDateWithVal080(): void
    {
        $db      = new FakeReceivingDbConnection();
        $service = $this->makeService($db);

        foreach (['2026-12-15', '2026-12-10', ''] as $badExp) {
            try {
                $service->createReceiving([
                    'supplier_doc_ref' => 'SJ-TEST-05',
                    'receipt_date'     => '2026-12-15',
                    'items'            => [
                        ['item_id' => 4, 'location_id' => 1, 'qty_received' => '15', 'expired_date' => $badExp],
                    ],
                ], 6, 'idem-bad-exp-' . ($badExp ?: 'empty'));
                $this->fail('Expected VAL-080 for expired_date <= receipt_date.');
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-080', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
                $this->assertArrayHasKey('items.0.expired_date', $e->getErrors());
            }
        }
    }

    public function testCreateReceivingRejectsDuplicateIdempotencyKeyWithHttp409(): void
    {
        $db      = new FakeReceivingDbConnection();
        $service = $this->makeService($db);

        $payload = [
            'supplier_doc_ref' => 'SJ-IDEM-01',
            'receipt_date'     => '2026-12-15',
            'items'            => [
                ['item_id' => 4, 'location_id' => 1, 'qty_received' => '100', 'expired_date' => '2027-02-01'],
            ],
        ];

        $service->createReceiving($payload, 6, 'idem-dup-key');

        try {
            $service->createReceiving($payload, 6, 'idem-dup-key');
            $this->fail('Expected 409 VAL-086 for duplicate idempotency key.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-086', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }
    }

    public function testCreateReceivingRollsBackFullyOnUnexpectedFailureWithVal004(): void
    {
        $db      = new FakeReceivingDbConnection();
        $repo    = new InMemoryReceivingStockRepo($db);
        $stock   = new StockMutationService($repo);
        $seq     = new StubSequenceService(['RCV' => 1, 'BTH-RM' => 6]);
        $audit   = new SpyAuditLogService(true);
        $idem    = new IdempotencyGuard($db);
        $service = new ReceivingRmService($db, $seq, $stock, $audit, $idem, '2026-12-15');

        try {
            $service->createReceiving([
                'supplier_doc_ref' => 'SJ-ROLLBACK-01',
                'receipt_date'     => '2026-12-15',
                'items'            => [
                    ['item_id' => 4, 'location_id' => 1, 'qty_received' => '20', 'expired_date' => '2027-02-01'],
                ],
            ], 6, 'idem-rollback-01');
            $this->fail('Expected VAL-004 when audit log throws.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-004', $e->getErrorCode());
            $this->assertSame(500, $e->getHttpStatus());
        }

        $this->assertSame(0, $db->commits);
        $this->assertSame(1, $db->rollbacks);
    }

    public function testListReceivingsRejectsReversedDateRangeWithVal091(): void
    {
        $db      = new FakeReceivingDbConnection();
        $service = $this->makeService($db);

        try {
            $service->listReceivings([
                'start_date' => '2026-12-20',
                'end_date'   => '2026-12-01',
            ]);
            $this->fail('Expected VAL-091 for reversed date range.');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-091', $e->getErrorCode());
            $this->assertSame(422, $e->getHttpStatus());
        }

        $list = $service->listReceivings(['q' => 'RCV-202612', 'page' => 1, 'per_page' => 10]);
        $this->assertArrayHasKey('items', $list);
        $this->assertArrayHasKey('kpi', $list);
        $this->assertArrayHasKey('pagination', $list);
        $this->assertSame(2, $list['kpi']['total_receivings_month']);
        $this->assertSame(5, $list['kpi']['batches_created_month']);
        $this->assertSame(1, $list['kpi']['near_expiry_wh_rm_batches']);
    }

    public function testGetCreateFormDataAndGetReceivingDetail(): void
    {
        $db      = new FakeReceivingDbConnection();
        $service = $this->makeService($db);

        $formData = $service->getCreateFormData('202612');
        $this->assertSame('WH-RM', $formData['warehouse']['code']);
        $this->assertSame('RCV-202612-0002', $formData['preview_receiving_number']);
        $this->assertSame(7, $formData['next_batch_seq']);

        $itemTypes = array_column($formData['items'], 'item_type');
        $this->assertNotContains('JASA', $itemTypes);
        $this->assertNotContains('FG', $itemTypes);
        $this->assertContains('RM', $itemTypes);

        $detail = $service->getReceivingDetail(3);
        $this->assertNotNull($detail);
        $this->assertSame('RCV-202612-0001', $detail['receiving_number']);
        $this->assertSame('NEAR_EXPIRY', $detail['items'][0]['age_status']);
        $this->assertSame(7, $detail['items'][0]['days_remaining']);
    }

    private function makeService(FakeReceivingDbConnection $db): ReceivingRmService
    {
        $repo  = new InMemoryReceivingStockRepo($db);
        $stock = new StockMutationService($repo);
        $seq   = new StubSequenceService(['RCV' => 1, 'BTH-RM' => 6]);
        $audit = new SpyAuditLogService();
        $idem  = new IdempotencyGuard($db);

        return new ReceivingRmService($db, $seq, $stock, $audit, $idem, '2026-12-15');
    }
}

final class StubSequenceService implements DocumentSequenceServiceInterface
{
    /** @var array<string, int> */
    private array $counters;

    /** @param array<string, int> $counters */
    public function __construct(array $counters = [])
    {
        $this->counters = $counters;
    }

    public function generateNext(string $docType, ?string $periodYm = null, ?string $suffix = null): array
    {
        $period = $periodYm ?: '202612';
        $next   = ($this->counters[$docType] ?? 0) + 1;
        $this->counters[$docType] = $next;

        $pad = str_starts_with($docType, 'BTH-') ? 3 : 4;

        return [
            'doc_type'        => $docType,
            'period_ym'       => $period,
            'sequence_number' => $next,
            'document_number' => $docType . '-' . $period . '-' . str_pad((string) $next, $pad, '0', STR_PAD_LEFT),
        ];
    }
}

final class SpyAuditLogService implements AuditLogServiceInterface
{
    /** @var list<array<string, mixed>> */
    public array $records = [];

    public function __construct(private bool $shouldThrow = false)
    {
    }

    public function record(array $dto): array
    {
        if ($this->shouldThrow) {
            throw new RuntimeException('Simulated DB error during audit log insert.');
        }

        $this->records[] = $dto;

        return [
            'log_id'     => count($this->records),
            'created_at' => '2026-12-15T10:00:00+07:00',
        ];
    }

    public function search(array $filter = []): array
    {
        return ['items' => [], 'pagination' => ['page' => 1, 'per_page' => 50, 'total' => 0]];
    }
}

final class InMemoryReceivingStockRepo implements StockMutationRepositoryInterface
{
    /** @var list<array<string, mixed>> */
    public array $ledger = [];

    /** @var array<string, array{id: int, qty_on_hand: string}> */
    private array $balances = [];
    private int $balSeq = 1;

    public function __construct(private FakeReceivingDbConnection $db)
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
        $key = "{$itemId}|{$warehouseId}|{$locationId}|{$batchId}|" . ($salesOrderId ?? 'NULL');
        if (! isset($this->balances[$key])) {
            $this->balances[$key] = ['id' => $this->balSeq++, 'qty_on_hand' => '0.0000'];
        }

        return $this->balances[$key];
    }

    public function lockBalanceForOut(int $itemId, int $warehouseId, int $locationId, int $batchId, ?int $salesOrderId): ?array
    {
        $key = "{$itemId}|{$warehouseId}|{$locationId}|{$batchId}|" . ($salesOrderId ?? 'NULL');

        return $this->balances[$key] ?? null;
    }

    public function updateBalance(int $balanceId, string $newQty, string $updatedAt): void
    {
        foreach ($this->balances as &$bal) {
            if ($bal['id'] === $balanceId) {
                $bal['qty_on_hand'] = $newQty;
            }
        }
    }

    public function insertLedger(array $row): int
    {
        $id             = count($this->ledger) + 1;
        $this->ledger[] = $row + ['id' => $id];

        return $id;
    }
}

final class FakeReceivingDbConnection extends BaseConnection
{
    public int $commits = 0;
    public int $rollbacks = 0;

    /** @var array<int, array<string, mixed>> */
    public array $warehouses = [
        1 => ['id' => 1, 'code' => 'WH-RM', 'name' => 'Gudang Bahan Baku', 'is_active' => true],
        3 => ['id' => 3, 'code' => 'WH-FG', 'name' => 'Gudang Barang Jadi', 'is_active' => true],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $locations = [
        1 => ['id' => 1, 'warehouse_id' => 1, 'code' => 'LOC-RM-A1', 'name' => 'Rak Bahan Baku A1', 'is_active' => true],
        2 => ['id' => 2, 'warehouse_id' => 1, 'code' => 'LOC-RM-B1', 'name' => 'Rak Bahan Baku B1', 'is_active' => true],
        3 => ['id' => 3, 'warehouse_id' => 3, 'code' => 'LOC-FG-A1', 'name' => 'Rak Barang Jadi A1', 'is_active' => true],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $items = [
        1  => ['id' => 1, 'code' => 'FG-KTG-ORI', 'name' => 'Keripik Kentang Original 100g', 'item_type' => 'FG', 'unit_code' => 'PCS', 'is_active' => true],
        4  => ['id' => 4, 'code' => 'RM-KTG-01', 'name' => 'Kentang Dieng Segar', 'item_type' => 'RM', 'unit_code' => 'KG', 'is_active' => true],
        6  => ['id' => 6, 'code' => 'RM-BMB-ORI', 'name' => 'Bumbu Original', 'item_type' => 'RM', 'unit_code' => 'KG', 'is_active' => true],
        9  => ['id' => 9, 'code' => 'JSA-LST-01', 'name' => 'Listrik Produksi', 'item_type' => 'JASA', 'unit_code' => 'KWH', 'is_active' => true],
        30 => ['id' => 30, 'code' => 'RM-BMB-LDH', 'name' => 'Bumbu Lada Hitam', 'item_type' => 'RM', 'unit_code' => 'KG', 'is_active' => false],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $batches = [
        17 => ['id' => 17, 'batch_number' => 'BTH-RM-202612-001', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2026-12-22', 'reject_disposition' => 'NONE'],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $receivings = [
        3 => [
            'id'               => 3,
            'receiving_number' => 'RCV-202612-0001',
            'supplier_doc_ref' => 'SJ-SUP-20261201',
            'receipt_date'     => '2026-12-01',
            'warehouse_id'     => 1,
            'notes'            => 'Penerimaan awal',
            'idempotency_key'  => 'idem-rcv-202612-01',
            'created_by'       => 6,
            'created_at'       => '2026-12-01 08:30:00+07',
        ],
    ];

    /** @var list<array<string, mixed>> */
    public array $receivingItems = [];

    private int $rcvSeq = 4;
    private int $batchSeq = 18;
    private int $rcvItemSeq = 1;

    public function __construct()
    {
    }

    public function transBegin(bool $testMode = false): bool
    {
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
        $this->transDepth = 0;
        $this->rollbacks++;

        return true;
    }

    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
    {
        $binds = is_array($binds) ? $binds : [];

        if (str_contains($sql, 'FROM rm_receivings WHERE idempotency_key')) {
            $key = (string) ($binds[0] ?? '');
            foreach ($this->receivings as $r) {
                if ($r['idempotency_key'] === $key) {
                    return $this->makeResult([['id' => $r['id']]]);
                }
            }

            return $this->makeResult([]);
        }

        if (str_contains($sql, "FROM warehouses WHERE code = 'WH-RM'")) {
            return $this->makeResult([$this->warehouses[1]]);
        }

        if (str_contains($sql, 'FROM document_sequences')) {
            $docType = (string) ($binds[0] ?? '');
            $last    = $docType === 'RCV' ? 1 : 0;

            return $this->makeResult([['last_number' => $last]]);
        }

        if (str_contains($sql, 'FROM batches WHERE batch_number LIKE')) {
            return $this->makeResult([['max_seq' => 6]]);
        }

        if (str_contains($sql, 'FROM rm_receivings WHERE receiving_number LIKE')) {
            return $this->makeResult([['max_seq' => 1]]);
        }

        if (str_contains($sql, 'FROM items i') && str_contains($sql, 'WHERE i.id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return $this->makeResult(isset($this->items[$id]) ? [$this->items[$id]] : []);
        }

        if (str_contains($sql, 'FROM items i') && str_contains($sql, "i.item_type IN ('RM', 'QC_CONSUMABLE')")) {
            $rows = array_values(array_filter(
                $this->items,
                static fn (array $it): bool => $it['is_active'] && in_array($it['item_type'], ['RM', 'QC_CONSUMABLE'], true)
            ));

            return $this->makeResult($rows);
        }

        if (str_contains($sql, 'FROM warehouse_locations WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return $this->makeResult(isset($this->locations[$id]) ? [$this->locations[$id]] : []);
        }

        if (str_contains($sql, 'FROM warehouse_locations wl')) {
            $rows = array_values(array_filter(
                $this->locations,
                static fn (array $l): bool => $l['warehouse_id'] === 1
            ));

            return $this->makeResult($rows);
        }

        if (str_contains($sql, 'INSERT INTO rm_receivings')) {
            $id = $this->rcvSeq++;
            $this->receivings[$id] = [
                'id'               => $id,
                'receiving_number' => $binds[0],
                'supplier_type'    => $binds[1],
                'supplier_doc_ref' => $binds[2],
                'receipt_date'     => $binds[3],
                'warehouse_id'     => $binds[4],
                'notes'            => $binds[5],
                'idempotency_key'  => $binds[6],
                'created_by'       => $binds[7],
                'created_at'       => $binds[8],
            ];

            return $this->makeResult([['id' => $id]]);
        }

        if (str_contains($sql, 'INSERT INTO batches')) {
            $id = $this->batchSeq++;
            $this->batches[$id] = [
                'id'                 => $id,
                'batch_number'       => $binds[0],
                'item_id'            => $binds[1],
                'source_type'        => 'RECEIVING_RM',
                'expired_date'       => $binds[2],
                'reject_disposition' => 'NONE',
            ];

            return $this->makeResult([['id' => $id]]);
        }

        if (str_contains($sql, 'INSERT INTO rm_receiving_items')) {
            $id = $this->rcvItemSeq++;
            $this->receivingItems[] = [
                'id'              => $id,
                'rm_receiving_id' => $binds[0],
                'item_id'         => $binds[1],
                'location_id'     => $binds[2],
                'batch_id'        => $binds[3],
                'qty_received'    => $binds[4],
                'expired_date'    => $binds[5],
            ];

            return $this->makeResult([['id' => $id]]);
        }

        if (str_contains($sql, 'SELECT COUNT(*) AS total FROM rm_receivings r')) {
            return $this->makeResult([['total' => 1]]);
        }

        if (str_contains($sql, 'FROM rm_receivings r') && str_contains($sql, 'STRING_AGG')) {
            return $this->makeResult([[
                'id'               => 3,
                'receiving_number' => 'RCV-202612-0001',
                'supplier_doc_ref' => 'SJ-SUP-20261201',
                'receipt_date'     => '2026-12-01',
                'notes'            => 'Penerimaan awal',
                'created_at'       => '2026-12-01 08:30:00+07',
                'warehouse_code'   => 'WH-RM',
                'created_by_name'  => 'Agus Gudang',
                'location_codes'   => 'LOC-RM-A1',
                'item_names'       => 'Kentang Dieng Segar',
                'batch_count'      => 1,
            ]]);
        }

        if (str_contains($sql, 'FROM rm_receivings WHERE receipt_date BETWEEN')) {
            return $this->makeResult([['total' => 2]]);
        }

        if (str_contains($sql, 'FROM rm_receiving_items rri') && str_contains($sql, 'WHERE r.receipt_date BETWEEN')) {
            return $this->makeResult([['total' => 5]]);
        }

        if (str_contains($sql, 'FROM stock_balances sb') && str_contains($sql, "w.code = 'WH-RM'")) {
            return $this->makeResult([['total' => 1]]);
        }

        if (str_contains($sql, 'FROM rm_receivings r') && str_contains($sql, 'WHERE r.id = ?')) {
            $id = (int) ($binds[0] ?? 0);
            if (! isset($this->receivings[$id])) {
                return $this->makeResult([]);
            }
            $r = $this->receivings[$id];

            return $this->makeResult([[
                'id'               => $r['id'],
                'receiving_number' => $r['receiving_number'],
                'supplier_doc_ref' => $r['supplier_doc_ref'],
                'receipt_date'     => $r['receipt_date'],
                'notes'            => $r['notes'],
                'created_at'       => $r['created_at'],
                'warehouse_id'     => 1,
                'warehouse_code'   => 'WH-RM',
                'warehouse_name'   => 'Gudang Bahan Baku',
                'created_by_name'  => 'Agus Gudang',
            ]]);
        }

        if (str_contains($sql, 'FROM rm_receiving_items rri') && str_contains($sql, 'WHERE rri.rm_receiving_id = ?')) {
            return $this->makeResult([[
                'id'            => 11,
                'item_id'       => 4,
                'item_code'     => 'RM-KTG-01',
                'item_name'     => 'Kentang Dieng Segar',
                'unit_code'     => 'KG',
                'location_id'   => 1,
                'location_code' => 'LOC-RM-A1',
                'location_name' => 'Rak Bahan Baku A1',
                'batch_id'      => 17,
                'batch_number'  => 'BTH-RM-202612-001',
                'qty_received'  => '500.0000',
                'expired_date'  => '2026-12-22',
            ]]);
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

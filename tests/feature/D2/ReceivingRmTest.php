<?php

declare(strict_types=1);

namespace Tests\Feature\D2;

use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D2\Services\ReceivingRmService;
use App\Modules\D2\Services\StockMutationService;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\D2\AbstractFakeDbConnection;
use Tests\Support\D2\InMemoryAuditLogService;
use Tests\Support\D2\InMemorySequenceService;
use Tests\Support\D2\InMemoryStockMutationRepository;
use Tests\Support\D2\TestDbResult;

/**
 * Automated tests for Receiving RM (TC-D2-02-1, TC-D2-02-2, tolak JASA, anti double-submit TC-D2-13-2).
 */
final class ReceivingRmTest extends CIUnitTestCase
{
    private const CLOCK_DATE = '2026-12-15';

    public function testTcD2021ReceivingRmCreatesUniqueBatchUpdatesBalanceLedgerAndAuditLog(): void
    {
        $h = $this->createHarness();

        $res = $h['service']->createReceiving([
            'warehouse_code'   => 'WH-RM',
            'supplier_doc_ref' => 'SJ-DIENG-20261215-01',
            'receipt_date'     => self::CLOCK_DATE,
            'notes'            => 'Kentang grade A bersih',
            'items'            => [
                [
                    'item_id'      => 2,
                    'location_id'  => 1,
                    'qty_received' => '350.0000',
                    'expired_date' => '2026-12-25',
                ],
                [
                    'item_id'      => 3,
                    'location_id'  => 2,
                    'qty_received' => '45.2500',
                    'expired_date' => '2027-06-01',
                ],
            ],
        ], 6, 'idem-tc-d2-02-1', ['actor_username' => 'wh_jfn', 'role_code' => 'warehouse']);

        $this->assertSame('RCV-202612-0002', $res['receiving_number']);
        $this->assertSame('WH-RM', $res['warehouse_code']);
        $this->assertCount(2, $res['items']);
        $this->assertSame('BTH-RM-202612-002', $res['items'][0]['batch_number']);
        $this->assertSame('350.0000', $res['items'][0]['new_balance']);
        $this->assertSame('BTH-RM-202612-003', $res['items'][1]['batch_number']);
        $this->assertSame('45.2500', $res['items'][1]['new_balance']);

        $this->assertSame(1, $h['db']->commits);
        $this->assertSame(0, $h['db']->rollbacks);
        $this->assertCount(2, $h['repo']->ledger);
        $this->assertSame('RECEIVING_RM', $h['repo']->ledger[0]['reference_type']);
        $this->assertSame('IN', $h['repo']->ledger[0]['movement_type']);
        $this->assertSame('350.0000', $h['repo']->ledger[0]['qty_change']);
        $this->assertNull($h['repo']->ledger[0]['sales_order_id']);

        $this->assertCount(1, $h['audit']->records);
        $this->assertSame('POST', $h['audit']->records[0]['action']);
        $this->assertSame('RCV-202612-0002', $h['audit']->records[0]['document_number']);
    }

    public function testTcD2022RejectsInvalidExpiredDateZeroNegativeQtyAndNonWhRm(): void
    {
        $h = $this->createHarness();

        // expired_date <= receipt_date -> VAL-080
        foreach (['2026-12-15', '2026-12-10'] as $badExp) {
            try {
                $h['service']->createReceiving([
                    'supplier_doc_ref' => 'SJ-VAL-080',
                    'receipt_date'     => self::CLOCK_DATE,
                    'items'            => [
                        ['item_id' => 2, 'location_id' => 1, 'qty_received' => '100', 'expired_date' => $badExp],
                    ],
                ], 6, 'idem-val080-' . $badExp);
                $this->fail("Expected VAL-080 for expired_date={$badExp}");
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-080', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
            }
        }

        // qty_received <= 0 -> VAL-079
        foreach (['0', '-10'] as $badQty) {
            try {
                $h['service']->createReceiving([
                    'supplier_doc_ref' => 'SJ-VAL-079',
                    'receipt_date'     => self::CLOCK_DATE,
                    'items'            => [
                        ['item_id' => 2, 'location_id' => 1, 'qty_received' => $badQty, 'expired_date' => '2027-01-20'],
                    ],
                ], 6, 'idem-val079-' . $badQty);
                $this->fail("Expected VAL-079 for qty={$badQty}");
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-079', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
            }
        }

        // Non-WH-RM warehouse & foreign location -> VAL-078
        try {
            $h['service']->createReceiving([
                'warehouse_code'   => 'WH-FG',
                'supplier_doc_ref' => 'SJ-VAL-078',
                'receipt_date'     => self::CLOCK_DATE,
                'items'            => [
                    ['item_id' => 2, 'location_id' => 1, 'qty_received' => '10', 'expired_date' => '2027-01-20'],
                ],
            ], 6, 'idem-val078-wh');
            $this->fail('Expected VAL-078 for WH-FG');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-078', $e->getErrorCode());
        }

        try {
            $h['service']->createReceiving([
                'warehouse_code'   => 'WH-RM',
                'supplier_doc_ref' => 'SJ-VAL-078-LOC',
                'receipt_date'     => self::CLOCK_DATE,
                'items'            => [
                    ['item_id' => 2, 'location_id' => 3, 'qty_received' => '10', 'expired_date' => '2027-01-20'],
                ],
            ], 6, 'idem-val078-loc');
            $this->fail('Expected VAL-078 for non-WH-RM location');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-078', $e->getErrorCode());
        }
    }

    public function testRejectsJasaFgAndInactiveItemsWithVal077(): void
    {
        $h = $this->createHarness();

        foreach ([6 => 'JASA Listrik', 1 => 'FG Keripik', 99 => 'Inactive RM'] as $badItemId => $label) {
            try {
                $h['service']->createReceiving([
                    'supplier_doc_ref' => 'SJ-JASA-01',
                    'receipt_date'     => self::CLOCK_DATE,
                    'items'            => [
                        ['item_id' => $badItemId, 'location_id' => 1, 'qty_received' => '25', 'expired_date' => '2027-02-01'],
                    ],
                ], 6, 'idem-val077-' . $badItemId);
                $this->fail("Expected VAL-077 for {$label}");
            } catch (DomainValidationException $e) {
                $this->assertSame('VAL-077', $e->getErrorCode());
                $this->assertSame(422, $e->getHttpStatus());
            }
        }

        $this->assertCount(0, $h['repo']->ledger);
    }

    public function testTcD2132AntiDoubleSubmitRejectsDuplicateIdempotencyKeyWithoutDuplicatingStock(): void
    {
        $h = $this->createHarness();

        $payload = [
            'supplier_doc_ref' => 'SJ-ANTI-DUP-01',
            'receipt_date'     => self::CLOCK_DATE,
            'items'            => [
                ['item_id' => 2, 'location_id' => 1, 'qty_received' => '125.0000', 'expired_date' => '2027-03-01'],
            ],
        ];

        $first = $h['service']->createReceiving($payload, 6, 'idem-rcv-double-001');
        $this->assertSame('125.0000', $first['items'][0]['new_balance']);
        $this->assertCount(1, $h['repo']->ledger);

        try {
            $h['service']->createReceiving($payload, 6, 'idem-rcv-double-001');
            $this->fail('Expected HTTP 409 VAL-086 on duplicate Idempotency-Key');
        } catch (DomainValidationException $e) {
            $this->assertSame('VAL-086', $e->getErrorCode());
            $this->assertSame(409, $e->getHttpStatus());
        }

        // Balance, ledger, and receiving count remain single
        $this->assertCount(1, $h['repo']->ledger);
        $this->assertCount(1, $h['db']->receivings);
        $this->assertSame('125.0000', $h['repo']->getBalanceQty(2, 1, 1, $first['items'][0]['batch_id']));
    }

    /**
     * @return array{
     *     db: ReceivingFeatureDbConnection,
     *     repo: InMemoryStockMutationRepository,
     *     audit: InMemoryAuditLogService,
     *     service: ReceivingRmService
     * }
     */
    private function createHarness(): array
    {
        $db    = new ReceivingFeatureDbConnection();
        $repo  = new InMemoryStockMutationRepository($db, $db->items, $db->warehouses, $db->locations, $db->batches);
        $stock = new StockMutationService($repo);
        $seq   = new InMemorySequenceService(['RCV' => 1, 'BTH-RM' => 1]);
        $audit = new InMemoryAuditLogService();
        $idem  = new IdempotencyGuard($db);

        return [
            'db'      => $db,
            'repo'    => $repo,
            'audit'   => $audit,
            'service' => new ReceivingRmService($db, $seq, $stock, $audit, $idem, self::CLOCK_DATE),
        ];
    }
}

final class ReceivingFeatureDbConnection extends AbstractFakeDbConnection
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
        2  => ['id' => 2, 'code' => 'RM-KTG-01', 'name' => 'Kentang Dieng Segar', 'item_type' => 'RM', 'unit_code' => 'KG', 'is_active' => true],
        3  => ['id' => 3, 'code' => 'RM-BMB-01', 'name' => 'Bumbu Original', 'item_type' => 'RM', 'unit_code' => 'KG', 'is_active' => true],
        6  => ['id' => 6, 'code' => 'JSA-LST-01', 'name' => 'Listrik Produksi', 'item_type' => 'JASA', 'unit_code' => 'KWH', 'is_active' => true],
        99 => ['id' => 99, 'code' => 'RM-INACTIVE', 'name' => 'Bahan Nonaktif', 'item_type' => 'RM', 'unit_code' => 'KG', 'is_active' => false],
    ];

    /** @var array<int, array<string, mixed>> */
    public array $batches = [];

    /** @var array<int, array<string, mixed>> */
    public array $receivings = [];

    /** @var list<array<string, mixed>> */
    public array $receivingItems = [];

    private int $rcvSeq = 1;
    private int $batchSeq = 1;
    private int $itemSeq = 1;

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
                    return new TestDbResult([['id' => $r['id']]]);
                }
            }

            return new TestDbResult([]);
        }

        if (str_contains($sql, "FROM warehouses WHERE code = 'WH-RM'")) {
            return new TestDbResult([$this->warehouses[1]]);
        }

        if (str_contains($sql, 'FROM items i') && str_contains($sql, 'WHERE i.id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->items[$id]) ? [$this->items[$id]] : []);
        }

        if (str_contains($sql, 'FROM warehouse_locations WHERE id = ?')) {
            $id = (int) ($binds[0] ?? 0);

            return new TestDbResult(isset($this->locations[$id]) ? [$this->locations[$id]] : []);
        }

        if (str_contains($sql, 'INSERT INTO rm_receivings')) {
            $id                    = $this->rcvSeq++;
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

            return new TestDbResult([['id' => $id]]);
        }

        if (str_contains($sql, 'INSERT INTO batches')) {
            $id                 = $this->batchSeq++;
            $this->batches[$id] = [
                'id'                 => $id,
                'batch_number'       => $binds[0],
                'item_id'            => $binds[1],
                'source_type'        => 'RECEIVING_RM',
                'expired_date'       => $binds[2],
                'reject_disposition' => 'NONE',
            ];

            return new TestDbResult([['id' => $id]]);
        }

        if (str_contains($sql, 'INSERT INTO rm_receiving_items')) {
            $id                     = $this->itemSeq++;
            $this->receivingItems[] = [
                'id'              => $id,
                'rm_receiving_id' => $binds[0],
                'item_id'         => $binds[1],
                'location_id'     => $binds[2],
                'batch_id'        => $binds[3],
                'qty_received'    => $binds[4],
                'expired_date'    => $binds[5],
            ];

            return new TestDbResult([['id' => $id]]);
        }

        return new TestDbResult([]);
    }
}

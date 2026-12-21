<?php

declare(strict_types=1);

namespace Tests\Unit\D2;

use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D2\Services\ReceivingRmService;
use App\Modules\D2\Services\StockMutationService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\ResultInterface;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\D2\InMemoryAuditLogService;

final class ReceivingRmSupplierTypeTest extends CIUnitTestCase
{
    /**
     * @var list<array{sql: string, binds: list<mixed>}>
     */
    private array $capturedInserts = [];

    public function testPerusahaanRequiresSupplierDocRef(): void
    {
        $audit   = new InMemoryAuditLogService();
        $service = $this->createService($audit);

        try {
            $service->createReceiving([
                'warehouse_code'   => 'WH-RM',
                'supplier_type'    => 'PERUSAHAAN',
                'supplier_doc_ref' => '   ',
                'receipt_date'     => '2026-12-20',
                'items'            => [
                    [
                        'item_id'      => 6,
                        'location_id'  => 1,
                        'qty_received' => '10',
                        'expired_date' => '2027-12-20',
                    ],
                ],
            ], 6, 'idem-test-perusahaan-empty');
            $this->fail('Expected DomainValidationException when PERUSAHAAN has blank supplier_doc_ref.');
        } catch (DomainValidationException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('VAL-002', $e->getErrorCode());
            $this->assertArrayHasKey('supplier_doc_ref', $e->getErrors());
        }
    }

    public function testPerusahaanSucceedsWhenSupplierDocRefProvided(): void
    {
        $audit   = new InMemoryAuditLogService();
        $service = $this->createService($audit);

        $result = $service->createReceiving([
            'warehouse_code'   => 'WH-RM',
            'supplier_type'    => 'PERUSAHAAN',
            'supplier_doc_ref' => 'SJ-TANI-2026/12/099',
            'receipt_date'     => '2026-12-20',
            'items'            => [
                [
                    'item_id'      => 6,
                    'location_id'  => 1,
                    'qty_received' => '25.5',
                    'expired_date' => '2027-12-20',
                ],
            ],
        ], 6, 'idem-test-perusahaan-ok');

        $this->assertSame('PERUSAHAAN', $result['supplier_type']);
        $this->assertSame('Perusahaan', $result['supplier_type_label']);
        $this->assertSame('SJ-TANI-2026/12/099', $result['supplier_doc_ref']);
        $this->assertSame('PERUSAHAAN', $audit->records[0]['new_values']['supplier_type']);
        $this->assertSame('SJ-TANI-2026/12/099', $audit->records[0]['new_values']['supplier_doc_ref']);

        $headerInsert = $this->findReceivingInsert();
        $this->assertNotNull($headerInsert);
        $this->assertSame('PERUSAHAAN', $headerInsert['binds'][1]);
        $this->assertSame('SJ-TANI-2026/12/099', $headerInsert['binds'][2]);
    }

    public function testUmkmSucceedsWithoutSupplierDocRefAndStoresNull(): void
    {
        $audit   = new InMemoryAuditLogService();
        $service = $this->createService($audit);

        $result = $service->createReceiving([
            'warehouse_code'   => 'WH-RM',
            'supplier_type'    => 'UMKM',
            'supplier_doc_ref' => 'SHOULD-BE-IGNORED',
            'receipt_date'     => '2026-12-20',
            'items'            => [
                [
                    'item_id'      => 6,
                    'location_id'  => 1,
                    'qty_received' => '10',
                    'expired_date' => '2027-12-20',
                ],
            ],
        ], 6, 'idem-test-umkm-ok');

        $this->assertSame('UMKM', $result['supplier_type']);
        $this->assertSame('UMKM / Toko Kelontong', $result['supplier_type_label']);
        $this->assertNull($result['supplier_doc_ref']);
        $this->assertSame('UMKM', $audit->records[0]['new_values']['supplier_type']);
        $this->assertNull($audit->records[0]['new_values']['supplier_doc_ref']);

        $headerInsert = $this->findReceivingInsert();
        $this->assertNotNull($headerInsert);
        $this->assertSame('UMKM', $headerInsert['binds'][1]);
        $this->assertNull($headerInsert['binds'][2]);
    }

    /**
     * @return array{sql: string, binds: list<mixed>}|null
     */
    private function findReceivingInsert(): ?array
    {
        foreach ($this->capturedInserts as $entry) {
            if (str_contains($entry['sql'], 'INSERT INTO rm_receivings')) {
                return $entry;
            }
        }

        return null;
    }

    private function createService(InMemoryAuditLogService $audit): ReceivingRmService
    {
        $this->capturedInserts = [];

        $db = $this->createStub(BaseConnection::class);
        $db->method('transBegin')->willReturn(true);
        $db->method('transCommit')->willReturn(true);
        $db->method('transRollback')->willReturn(true);

        $db->method('query')->willReturnCallback(function (string $sql, mixed $binds = null): ResultInterface {
            $result   = $this->createStub(ResultInterface::class);
            $bindList = is_array($binds) ? array_values($binds) : [];

            if (str_contains($sql, 'FROM warehouses')) {
                $result->method('getRowArray')->willReturn([
                    'id'        => 1,
                    'code'      => 'WH-RM',
                    'name'      => 'Gudang Bahan Baku',
                    'is_active' => true,
                ]);
            } elseif (str_contains($sql, 'FROM items i')) {
                $result->method('getRowArray')->willReturn([
                    'id'        => 6,
                    'code'      => 'RM-GRM-01',
                    'name'      => 'Garam Halus',
                    'item_type' => 'RM',
                    'is_active' => true,
                    'unit_code' => 'KG',
                ]);
            } elseif (str_contains($sql, 'FROM warehouse_locations')) {
                $result->method('getRowArray')->willReturn([
                    'id'           => 1,
                    'warehouse_id' => 1,
                    'code'         => 'RM-RAK-A1',
                    'name'         => 'Rak A1',
                    'is_active'    => true,
                ]);
            } elseif (str_contains($sql, 'INSERT INTO rm_receivings')) {
                $this->capturedInserts[] = ['sql' => $sql, 'binds' => $bindList];
                $result->method('getRowArray')->willReturn(['id' => 99]);
            } elseif (str_contains($sql, 'INSERT INTO batches')) {
                $result->method('getRowArray')->willReturn(['id' => 101]);
            } elseif (str_contains($sql, 'INSERT INTO rm_receiving_items')) {
                $result->method('getRowArray')->willReturn(['id' => 201]);
            } else {
                $result->method('getRowArray')->willReturn(null);
            }

            return $result;
        });

        $seq = $this->createStub(DocumentSequenceServiceInterface::class);
        $seq->method('generateNext')->willReturnCallback(static function (string $docType, string $periodYm): array {
            return [
                'doc_type'        => $docType,
                'period_ym'       => $periodYm,
                'sequence_number' => 1,
                'document_number' => $docType === 'RCV' ? "RCV-{$periodYm}-0009" : "BTH-RM-{$periodYm}-009",
            ];
        });

        $stockMutation = $this->createStub(StockMutationService::class);
        $stockMutation->method('stockIn')->willReturn([
            'ledger_id'   => 500,
            'new_balance' => '25.5000',
        ]);

        $idempotency = $this->createStub(IdempotencyGuard::class);
        $idempotency->method('requireKey')->willReturnCallback(static fn (?string $k): string => trim((string) $k));
        $idempotency->method('assertUniqueKey');

        return new ReceivingRmService(
            $db,
            $seq,
            $stockMutation,
            $audit,
            $idempotency,
            '2026-12-20'
        );
    }
}

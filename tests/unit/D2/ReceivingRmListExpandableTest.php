<?php

declare(strict_types=1);

namespace Tests\Unit\D2;

use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Services\IdempotencyGuard;
use App\Modules\D2\Services\ReceivingRmService;
use App\Modules\D2\Services\StockMutationService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\ResultInterface;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\D2\InMemoryAuditLogService;

final class ReceivingRmListExpandableTest extends CIUnitTestCase
{
    /**
     * @var list<array{sql: string, binds: list<mixed>}>
     */
    private array $executedQueries = [];

    public function testListReceivingsReturnsGroupedItemsAndSummaryWithoutStringAgg(): void
    {
        $headers = [
            [
                'id'               => 10,
                'receiving_number' => 'RCV-202612-0010',
                'supplier_type'    => 'PERUSAHAAN',
                'supplier_doc_ref' => 'SJ-SUP-2026/12/010',
                'receipt_date'     => '2026-12-20',
                'notes'            => null,
                'created_at'       => '2026-12-20 09:00:00+07',
                'warehouse_code'   => 'WH-RM',
                'created_by_name'  => 'Budi Gudang',
            ],
            [
                'id'               => 11,
                'receiving_number' => 'RCV-202612-0011',
                'supplier_type'    => 'UMKM',
                'supplier_doc_ref' => null,
                'receipt_date'     => '2026-12-19',
                'notes'            => 'Pembelian tunai',
                'created_at'       => '2026-12-19 10:30:00+07',
                'warehouse_code'   => 'WH-RM',
                'created_by_name'  => 'Siti Gudang',
            ],
        ];

        $detailRows = [
            [
                'id'              => 101,
                'rm_receiving_id' => 10,
                'item_id'         => 1,
                'item_code'       => 'RM-BMB-01',
                'item_name'       => 'Bumbu BBQ & Balado Spesial',
                'unit_code'       => 'KG',
                'location_id'     => 1,
                'location_code'   => 'LOC-RM-A1',
                'location_name'   => 'Rak A1 Kering',
                'batch_id'        => 501,
                'batch_number'    => 'BTH-RM-202612-001',
                'source_type'     => 'RECEIVING_RM',
                'qty_received'    => '50.2500',
                'expired_date'    => '2027-06-20',
            ],
            [
                'id'              => 102,
                'rm_receiving_id' => 10,
                'item_id'         => 2,
                'item_code'       => 'RM-MYK-01',
                'item_name'       => 'Minyak Goreng Kelapa Sawit',
                'unit_code'       => 'LITER',
                'location_id'     => 2,
                'location_code'   => 'LOC-RM-B2',
                'location_name'   => 'Rak B2 Cairan',
                'batch_id'        => 502,
                'batch_number'    => 'BTH-RM-202612-002',
                'source_type'     => 'RECEIVING_RM',
                'qty_received'    => '120',
                'expired_date'    => '2026-12-28',
            ],
            [
                'id'              => 103,
                'rm_receiving_id' => 11,
                'item_id'         => 3,
                'item_code'       => 'RM-GRM-01',
                'item_name'       => 'Garam Halus',
                'unit_code'       => 'KG',
                'location_id'     => 1,
                'location_code'   => 'LOC-RM-A1',
                'location_name'   => 'Rak A1 Kering',
                'batch_id'        => 503,
                'batch_number'    => 'BTH-RM-202612-003',
                'source_type'     => 'RECEIVING_RM',
                'qty_received'    => '15.5',
                'expired_date'    => '2026-12-10',
            ],
        ];

        $service = $this->createService($headers, $detailRows);
        $result  = $service->listReceivings(['page' => 1, 'per_page' => 10]);

        $this->assertCount(2, $result['items']);

        // Header query must not aggregate strings via STRING_AGG or GROUP_CONCAT
        $headerSql = '';
        $detailSql = '';
        $detailCnt = 0;
        foreach ($this->executedQueries as $query) {
            if (str_contains($query['sql'], 'FROM rm_receivings r') && str_contains($query['sql'], 'ORDER BY r.receipt_date DESC')) {
                $headerSql = $query['sql'];
            }
            if (str_contains($query['sql'], 'FROM rm_receiving_items rri') && str_contains($query['sql'], 'IN (')) {
                $detailSql = $query['sql'];
                $detailCnt++;
            }
        }

        $this->assertNotSame('', $headerSql);
        $this->assertStringNotContainsString('STRING_AGG', strtoupper($headerSql));
        $this->assertStringNotContainsString('GROUP_CONCAT', strtoupper($headerSql));

        // Exactly 1 batch query for receiving items ordered by rri.id ASC
        $this->assertSame(1, $detailCnt);
        $this->assertStringContainsString('ORDER BY rri.id ASC', $detailSql);

        // First document (2 items across 2 locations)
        $doc1 = $result['items'][0];
        $this->assertArrayNotHasKey('location_codes', $doc1);
        $this->assertArrayNotHasKey('item_names', $doc1);
        $this->assertSame(2, $doc1['item_count']);
        $this->assertSame(2, $doc1['batch_count']);
        $this->assertSame(2, $doc1['location_count']);
        $this->assertNull($doc1['single_location_code']);
        $this->assertSame('Bumbu BBQ & Balado Spesial', $doc1['first_item_name']);
        $this->assertCount(2, $doc1['items']);

        $this->assertSame('BTH-RM-202612-001', $doc1['items'][0]['batch_number']);
        $this->assertSame('RM-BMB-01', $doc1['items'][0]['item_code']);
        $this->assertSame('Bumbu BBQ & Balado Spesial', $doc1['items'][0]['item_name']);
        $this->assertSame('LOC-RM-A1', $doc1['items'][0]['location_code']);
        $this->assertSame('50.2500', $doc1['items'][0]['qty_received']);
        $this->assertSame('KG', $doc1['items'][0]['unit_code']);
        $this->assertSame(StockMutationService::AGE_AKTIF, $doc1['items'][0]['age_status']);

        $this->assertSame('BTH-RM-202612-002', $doc1['items'][1]['batch_number']);
        $this->assertSame('RM-MYK-01', $doc1['items'][1]['item_code']);
        $this->assertSame('LOC-RM-B2', $doc1['items'][1]['location_code']);
        $this->assertSame('120.0000', $doc1['items'][1]['qty_received']);
        $this->assertSame('LITER', $doc1['items'][1]['unit_code']);
        $this->assertSame(StockMutationService::AGE_NEAR_EXPIRY, $doc1['items'][1]['age_status']);

        // Second document (1 item, 1 location)
        $doc2 = $result['items'][1];
        $this->assertSame(1, $doc2['item_count']);
        $this->assertSame(1, $doc2['batch_count']);
        $this->assertSame(1, $doc2['location_count']);
        $this->assertSame('LOC-RM-A1', $doc2['single_location_code']);
        $this->assertSame('Garam Halus', $doc2['first_item_name']);
        $this->assertCount(1, $doc2['items']);
        $this->assertSame(StockMutationService::AGE_EXPIRED, $doc2['items'][0]['age_status']);
    }

    public function testListReceivingsSkipsDetailQueryWhenNoHeadersFound(): void
    {
        $service = $this->createService([], []);
        $result  = $service->listReceivings(['page' => 1, 'per_page' => 10]);

        $this->assertSame([], $result['items']);

        foreach ($this->executedQueries as $query) {
            $this->assertFalse(
                str_contains($query['sql'], 'FROM rm_receiving_items rri') && str_contains($query['sql'], 'IN ('),
                'Detail query must not run when header result is empty.'
            );
        }
    }

    /**
     * @param list<array<string, mixed>> $headers
     * @param list<array<string, mixed>> $detailRows
     */
    private function createService(array $headers, array $detailRows): ReceivingRmService
    {
        $this->executedQueries = [];

        $db = $this->createStub(BaseConnection::class);
        $db->method('query')->willReturnCallback(function (string $sql, mixed $binds = null) use ($headers, $detailRows): ResultInterface {
            $result                  = $this->createStub(ResultInterface::class);
            $bindList                = is_array($binds) ? array_values($binds) : [];
            $this->executedQueries[] = ['sql' => $sql, 'binds' => $bindList];

            if (str_contains($sql, 'SELECT COUNT(*) AS total FROM rm_receivings r')) {
                $result->method('getRowArray')->willReturn(['total' => count($headers)]);
            } elseif (str_contains($sql, 'FROM rm_receivings r') && str_contains($sql, 'ORDER BY r.receipt_date DESC')) {
                $result->method('getResultArray')->willReturn($headers);
            } elseif (str_contains($sql, 'FROM rm_receiving_items rri') && str_contains($sql, 'IN (')) {
                $result->method('getResultArray')->willReturn($detailRows);
            } elseif (str_contains($sql, 'SELECT COUNT(*) AS total')) {
                $result->method('getRowArray')->willReturn(['total' => 0]);
            } elseif (str_contains($sql, 'FROM warehouse_locations wl')) {
                $result->method('getResultArray')->willReturn([]);
            } else {
                $result->method('getRowArray')->willReturn(null);
                $result->method('getResultArray')->willReturn([]);
            }

            return $result;
        });

        $seq           = $this->createStub(DocumentSequenceServiceInterface::class);
        $stockMutation = new StockMutationService(null, $db);
        $audit         = new InMemoryAuditLogService();
        $idempotency   = $this->createStub(IdempotencyGuard::class);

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

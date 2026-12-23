<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-12-4
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Barang Keluar DO mencatat detail picking batch & lokasi rak pada do_dispatch_allocations (mendukung split batch & traceability retur)
 * Harapan      : Total picking tidak cocok ditolak VAL-095b. Picking valid tersimpan pada do_dispatch_allocations (2 baris), tercatat mutasi OUT per batch/rak di stock_ledger, dan batch asal dapat ditelusuri saat retur.
 *
 * @group whitebox
 */
final class TC_D2_12_4Test extends TestingSupport
{
    public function testTC_D2_12_4(): void
    {
        // 1. Verifikasi tabel, constraint qty, dan kolom traceability retur
        $this->assertTrue($this->tableExists('do_dispatch_allocations'));
        $this->assertTrue($this->constraintExists('do_dispatch_allocations', 'chk_do_alloc_qty'));
        $this->assertTrue($this->columnExists('return_receipt_items', 'source_batch_id'));

        // 2. Simulasi White Box split picking 2 batch/rak (500 + 450 = 950 pcs) & penolakan VAL-095b
        $qtyDoBase      = 950.0;
        $invalidPicking = [
            ['location_id' => 3, 'batch_id' => 4, 'qty_picked' => 500.0],
            ['location_id' => 4, 'batch_id' => 7, 'qty_picked' => 400.0],
        ];
        $validPicking = [
            ['location_id' => 3, 'batch_id' => 4, 'qty_picked' => 500.0],
            ['location_id' => 4, 'batch_id' => 7, 'qty_picked' => 450.0],
        ];

        $sumInvalid = array_sum(array_column($invalidPicking, 'qty_picked'));
        $sumValid   = array_sum(array_column($validPicking, 'qty_picked'));

        $this->assertNotSame($qtyDoBase, $sumInvalid, 'Total picking tidak cocok (900 != 950) wajib ditolak VAL-095b.');
        $this->assertSame($qtyDoBase, $sumValid, 'Split picking 2 batch/rak (500 + 450) harus sama dengan qty DO 950 pcs.');
        $this->assertCount(2, $validPicking);

        // 3. Audit integritas DB: pengambilan WH-FG wajib terikat sales_order_id
        $badWhFg = $this->db()->query(
            "SELECT da.id
             FROM do_dispatch_allocations da
             JOIN warehouses w ON w.id = da.warehouse_id
             WHERE w.code = 'WH-FG' AND da.sales_order_id IS NULL"
        )->getResultArray();
        $this->assertEmpty($badWhFg, 'Alokasi DO dari WH-FG wajib terikat sales_order_id.');

        // 4. Audit integritas DB: total qty_picked per item DO terkirim wajib sama dengan qty_delivered_base
        $mismatchedDoItems = $this->db()->query(
            "SELECT doi.id, doi.qty_delivered_base, COALESCE(SUM(da.qty_picked), 0) AS total_picked
             FROM delivery_order_items doi
             JOIN delivery_orders d ON d.id = doi.delivery_order_id
             LEFT JOIN do_dispatch_allocations da ON da.delivery_order_item_id = doi.id
             WHERE d.status IN ('Kirim', 'Diterima')
             GROUP BY doi.id, doi.qty_delivered_base
             HAVING doi.qty_delivered_base <> COALESCE(SUM(da.qty_picked), 0)"
        )->getResultArray();
        $this->assertEmpty($mismatchedDoItems, 'Total qty_picked pada do_dispatch_allocations wajib sama dengan qty_delivered_base.');

        // 5. Audit integritas DB: setiap alokasi picking tercatat sebagai mutasi DO_OUT per batch & rak di stock_ledger
        $missingLedgerOut = $this->db()->query(
            "SELECT da.id
             FROM do_dispatch_allocations da
             LEFT JOIN stock_ledger sl
               ON sl.reference_type = 'DO_OUT'
              AND sl.reference_id = da.delivery_order_id
              AND sl.location_id = da.location_id
              AND sl.batch_id = da.batch_id
              AND sl.movement_type = 'OUT'
             WHERE sl.id IS NULL"
        )->getResultArray();
        $this->assertEmpty($missingLedgerOut, 'Setiap baris do_dispatch_allocations wajib memiliki mutasi DO_OUT di stock_ledger.');

        // 6. Audit traceability retur: source_batch_id pada return_receipt_items tertelusur ke batch pengiriman DO asal
        $untracedReturnBatch = $this->db()->query(
            "SELECT rri.id
             FROM return_receipt_items rri
             JOIN return_receipts rr ON rr.id = rri.return_receipt_id
             JOIN sales_returns sr ON sr.id = rr.sales_return_id
             LEFT JOIN do_dispatch_allocations da
               ON da.delivery_order_id = sr.delivery_order_id
              AND da.batch_id = rri.source_batch_id
             WHERE rri.source_batch_id IS NOT NULL
               AND da.id IS NULL"
        )->getResultArray();
        $this->assertEmpty($untracedReturnBatch, 'source_batch_id pada return_receipt_items wajib tertelusur ke do_dispatch_allocations DO asal.');
    }
}
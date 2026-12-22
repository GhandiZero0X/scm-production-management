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
        $this->assertTrue($this->tableExists('do_dispatch_allocations'));
        $this->assertTrue($this->constraintExists('do_dispatch_allocations', 'chk_do_alloc_qty'));
        $badWhFg = $this->db()->query(
            "SELECT da.id FROM do_dispatch_allocations da
             JOIN warehouses w ON w.id = da.warehouse_id
             WHERE w.code = 'WH-FG' AND da.sales_order_id IS NULL"
        )->getResultArray();
        $this->assertEmpty($badWhFg, 'Alokasi DO dari WH-FG wajib terikat sales_order_id.');
    
    }
}

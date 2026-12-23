<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-03-1
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Setiap mutasi IN/OUT tercatat per item, gudang, lokasi, Batch/Lot, expired_date, dan so_id
 * Harapan      : Setiap mutasi IN/OUT tercatat per item, gudang, lokasi, Batch/Lot, expired_date, dan so_id.
 *
 * @group whitebox
 */
final class TC_D2_03_1Test extends TestingSupport
{
    public function testTC_D2_03_1(): void
    {
        $this->assertTrue($this->tableExists('stock_ledger'));
        foreach (['movement_type', 'item_id', 'warehouse_id', 'location_id', 'batch_id', 'sales_order_id', 'qty_change'] as $col) {
            $this->assertTrue($this->columnExists('stock_ledger', $col));
        }
        $badFg = $this->db()->query(
            "SELECT sl.id FROM stock_ledger sl
             JOIN warehouses w ON w.id = sl.warehouse_id
             WHERE w.code = 'WH-FG' AND sl.sales_order_id IS NULL"
        )->getResultArray();
        $this->assertEmpty($badFg, 'Seluruh mutasi pada WH-FG wajib terikat sales_order_id.');
    
    }
}

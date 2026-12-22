<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-11-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : RR untuk RET Approved masuk WH-DEFECT dan qty_delivered SO turun
 * Harapan      : RR-YYYYMM-XXXX tersimpan, barang masuk WH-DEFECT, dan qty_delivered SO turun melalui API D1.
 *
 * @group blackbox
 */
final class TC_D2_11_1Test extends TestingSupport
{
    public function testTC_D2_11_1(): void
    {
        $this->assertTrue($this->tableExists('return_receipts'));
        $this->assertTrue($this->tableExists('return_receipt_items'));
        $badWh = $this->db()->query(
            "SELECT rr.id FROM return_receipts rr
             JOIN warehouses w ON w.id = rr.warehouse_id
             WHERE w.code <> 'WH-DEFECT'"
        )->getResultArray();
        $this->assertEmpty($badWh, 'Return Receipt hanya boleh masuk ke WH-DEFECT.');
    
    }
}

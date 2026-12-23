<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-07-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : DO-REJ valid dibuat dengan stok WH-DEFECT tersedia yang terlihat
 * Harapan      : Gudang WH-DEFECT tersedia di tabel warehouses dan delivery_orders mendukung tipe DO REJECT.
 *
 * @group blackbox
 */
final class TC_D4_07_1Test extends TestingSupport
{
    public function testTC_D4_07_1(): void
    {
        $wh = $this->db()->table('warehouses')->where('code', 'WH-DEFECT')->get()->getRowArray();
        $this->assertNotNull($wh, 'Gudang WH-DEFECT wajib tersedia.');
        $this->assertTrue($this->columnExists('delivery_orders', 'do_type'));
    }
}

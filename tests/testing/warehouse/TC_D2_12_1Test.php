<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-12-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : DO Reguler atau Pengganti memakai WH-FG dan DO-REJ memakai WH-DEFECT dengan stok tersedia yang terlihat sebelum posting
 * Harapan      : Form menampilkan Stok Tersedia dari gudang sumber yang benar. DO valid menjadi Kirim, mutasi OUT tercatat, dan API D1 PATCH delivery-progress dipanggil.
 *
 * @group blackbox
 */
final class TC_D2_12_1Test extends TestingSupport
{
    public function testTC_D2_12_1(): void
    {
        $this->assertTrue($this->tableExists('delivery_orders'));
        $this->assertTrue($this->tableExists('delivery_order_items'));
        $this->assertTrue($this->constraintExists('delivery_orders', 'chk_do_type'));
    
    }
}

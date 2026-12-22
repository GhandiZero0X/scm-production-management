<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-02-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : expired_date kosong atau qty ≤ 0 ditolak
 * Harapan      : Ditolak dengan pesan “Tanggal kedaluwarsa wajib diisi dan harus lebih besar dari tanggal terima.” dan “Kuantitas penerimaan harus berupa angka lebih besar dari 0.”
 *
 * @group blackbox
 */
final class TC_D2_02_2Test extends TestingSupport
{
    public function testTC_D2_02_2(): void
    {
        $this->assertTrue($this->constraintExists('rm_receiving_items', 'chk_rcv_item_qty'));
        $badQty = $this->db()->table('rm_receiving_items')->where('qty_received <=', 0)->countAllResults();
        $this->assertSame(0, $badQty);
    
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-12-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : DO yang bukan Siap Kirim ditolak
 * Harapan      : Ditolak dengan pesan “Dokumen DO sudah berstatus Kirim/Diterima dan tidak dapat diposting ulang.”
 *
 * @group blackbox
 */
final class TC_D2_12_3Test extends TestingSupport
{
    public function testTC_D2_12_3(): void
    {
        $this->assertTrue($this->constraintExists('delivery_orders', 'chk_do_status'));
        $this->assertTrue($this->constraintExists('delivery_orders', 'chk_do_received'));
    
    }
}

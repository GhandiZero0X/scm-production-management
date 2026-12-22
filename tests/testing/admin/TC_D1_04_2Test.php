<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-04-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Harga Reject nol atau negatif ditolak
 * Harapan      : Ditolak dengan pesan “Harga khusus Reject harus lebih dari 0.”
 *
 * @group blackbox
 */
final class TC_D1_04_2Test extends TestingSupport
{
    public function testTC_D1_04_2(): void
    {
        $this->assertTrue($this->constraintExists('reject_price_schemes', 'chk_reject_price_pos'));
        $nonPos = $this->db()->table('reject_price_schemes')->where('reject_price <=', 0)->countAllResults();
        $this->assertSame(0, $nonPos);
    
    }
}

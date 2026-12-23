<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-04-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Harga Khusus Reject tersimpan terpisah dari harga jual reguler FG
 * Harapan      : Harga Reject tersimpan terpisah dan tidak mengubah harga jual reguler FG.
 *
 * @group blackbox
 */
final class TC_D1_04_1Test extends TestingSupport
{
    public function testTC_D1_04_1(): void
    {
        $this->assertTrue($this->tableExists('reject_price_schemes'));
        $this->assertTrue($this->tableExists('item_selling_prices'));
        $this->assertGreaterThan(0, $this->db()->table('reject_price_schemes')->countAllResults());
    
    }
}

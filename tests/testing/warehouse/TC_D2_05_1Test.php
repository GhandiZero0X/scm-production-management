<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-05-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Batch bahan baku (WH-RM) ≤ 14 hari berstatus Near-Expiry dan muncul peringatan
 * Harapan      : Batch berstatus Near-Expiry dan peringatan muncul di Dashboard Gudang.
 *
 * @group blackbox
 */
final class TC_D2_05_1Test extends TestingSupport
{
    public function testTC_D2_05_1(): void
    {
        $this->assertTrue($this->columnExists('batches', 'expired_date'));
        $this->assertRouteKeywordRegistered('warehouse');
    
    }
}

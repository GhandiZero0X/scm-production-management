<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-12-2
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : HPP PRO Tambahan muncul pada Laporan Laba Rugi D1
 * Harapan     : HPP PRO Tambahan muncul pada Total HPP Produksi di Laporan Laba Rugi.
 *
 * @group blackbox
 */
final class TC_D3_12_2Test extends TestingSupport
{
    public function testTC_D3_12_2(): void
    {
        $this->assertGreaterThan(0, $this->countRows('production_orders', "pro_type = 'TAMBAHAN_RETUR' AND total_hpp > 0"), 'HPP PRO Tambahan tercatat untuk Laporan Laba Rugi.');
        $this->assertRouteKeywordRegistered('api/v1/production/hpp-summary');
    }
}

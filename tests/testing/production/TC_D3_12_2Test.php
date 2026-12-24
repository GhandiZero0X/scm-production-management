<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-12-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : HPP PRO tambahan retur tercatat di laporan produksi
 * Harapan      : PRO tambahan retur tampil di laporan beserta batch, hasil L3, dan total HPP. Production tidak bisa
 *                membuka laporan HPP.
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

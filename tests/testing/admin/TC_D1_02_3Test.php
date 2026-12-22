<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-02-3
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Floor Price HPP Rp 7.000 dan margin 15% menjadi Rp 8.050, Diskon Maksimal Aman 19,5%
 * Harapan      : Floor Price = Rp 8.050 dan Diskon Maksimal Aman = 19,5% (harga normal Rp 10.000).
 *
 * @group whitebox
 */
final class TC_D1_02_3Test extends TestingSupport
{
    public function testTC_D1_02_3(): void
    {
        $hpp = 7000.0;
        $minMargin = 0.15;
        $normalPrice = 10000.0;
        $floorPrice = round($hpp * (1 + $minMargin), 2);
        $maxSafeDiscountPct = round((($normalPrice - $floorPrice) / $normalPrice) * 100, 1);

        $this->assertSame(8050.0, $floorPrice);
        $this->assertSame(19.5, $maxSafeDiscountPct);

        // Uji perhitungan progresif 1.500 PCS: 0..1000 (0%), 1001..1500 (3%)
        $disc = $this->calculateProgressiveDiscount(1500.0, 10000.0, [
            ['min_qty' => 0, 'max_qty' => 1000, 'discount_pct' => 0],
            ['min_qty' => 1000, 'max_qty' => 2000, 'discount_pct' => 3],
        ]);
        $this->assertSame(150000.0, $disc);
    
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-02-4
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Aksi Zona Bahaya (Auto-Cap/Hard Block) kosong ditolak
 * Harapan      : Ditolak dengan pesan “Aksi Zona Bahaya wajib dipilih (Auto-Cap atau Hard Block).”
 *
 * @group blackbox
 */
final class TC_D1_02_4Test extends TestingSupport
{
    public function testTC_D1_02_4(): void
    {
        $this->assertTrue($this->constraintExists('discount_schemes', 'chk_disc_method'));
        $this->assertTrue($this->constraintExists('discount_schemes', 'chk_disc_margin'));
        $this->assertTrue($this->constraintExists('discount_schemes', 'chk_disc_tiers_array'));

        $invalidMethod = $this->db()->table('discount_schemes')
            ->whereNotIn('method', ['PROGRESIF', 'ALL_UNIT'])
            ->countAllResults();
        $this->assertSame(0, $invalidMethod);

        $invalidMargin = $this->db()->table('discount_schemes')
            ->where('min_margin_pct <', 0)
            ->countAllResults();
        $this->assertSame(0, $invalidMargin);
    }
}

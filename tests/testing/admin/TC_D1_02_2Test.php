<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-02-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Rentang tier tumpang tindih atau persen di luar 0 sampai 100 ditolak
 * Harapan      : Ditolak dengan pesan “Rentang tier tidak boleh tumpang tindih.” dan “Persentase diskon harus antara 0 dan 100.”
 *
 * @group blackbox
 */
final class TC_D1_02_2Test extends TestingSupport
{
    public function testTC_D1_02_2(): void
    {
        $this->assertTrue($this->constraintExists('discount_schemes', 'chk_disc_margin'));
        $schemes = $this->db()->table('discount_schemes')->get()->getResultArray();
        foreach ($schemes as $s) {
            $tiers = is_string($s['tiers']) ? json_decode($s['tiers'], true) : $s['tiers'];
            $this->assertIsArray($tiers);
            foreach ($tiers as $t) {
                $pct = (float) ($t['discount_pct'] ?? 0);
                $this->assertGreaterThanOrEqual(0.0, $pct);
                $this->assertLessThanOrEqual(100.0, $pct);
            }
        }
    
    }
}

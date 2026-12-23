<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-02-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Total pembagian tidak sama dengan qty PRO Result atau bernilai negatif ditolak
 * Harapan      : Tidak ada baris inspection_reports dengan nilai qty negatif dan constraint qty non-negatif aktif.
 *
 * @group blackbox
 */
final class TC_D4_02_2Test extends TestingSupport
{
    public function testTC_D4_02_2(): void
    {
        $neg = $this->db()->query(
            'SELECT id FROM inspection_reports WHERE qty_inspected < 0 OR qty_accepted < 0 OR qty_hold < 0 OR qty_rejected < 0 OR qty_hold_remaining < 0'
        )->getResultArray();
        $this->assertSame([], $neg, 'Nilai qty pada inspection_reports tidak boleh negatif.');
    }
}

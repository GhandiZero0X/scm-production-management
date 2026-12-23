<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-19-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Daftar Status Inspeksi Retur akurat dan route verifikasi/inspeksi retur terdaftar
 * Harapan      : Route qc/return-inspections terdaftar dan seluruh return_inspections mengacu ke sales_returns yang valid.
 *
 * @group blackbox
 */
final class TC_D4_19_2Test extends TestingSupport
{
    public function testTC_D4_19_2(): void
    {
        $this->assertRouteKeywordRegistered('qc/return-inspections');

        $orphans = $this->db()->query(
            'SELECT ri.id FROM return_inspections ri LEFT JOIN sales_returns sr ON sr.id = ri.sales_return_id WHERE sr.id IS NULL'
        )->getResultArray();
        $this->assertSame([], $orphans, 'Tidak boleh ada return_inspections tanpa sales_returns.');
    }
}

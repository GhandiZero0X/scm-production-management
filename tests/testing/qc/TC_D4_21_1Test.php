<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-21-1
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & PostgreSQL
 * Skenario     : Master Parameter QC aktif hanya mencakup WO_L1, WO_L2, WO_L3, dan FINAL_IR (tanpa WO_QC)
 * Harapan      : Tidak ada baris qc_parameters dengan inspection_stage = 'WO_QC' dan keempat tahap resmi tersedia aktif.
 *
 * @group whitebox
 */
final class TC_D4_21_1Test extends TestingSupport
{
    public function testTC_D4_21_1(): void
    {
        $woQcCount = $this->db()->table('qc_parameters')
            ->where('inspection_stage', 'WO_QC')
            ->countAllResults();
        $this->assertSame(0, $woQcCount, 'Tidak boleh ada parameter QC bertahap WO_QC.');

        $stages = array_column(
            $this->db()->query('SELECT DISTINCT inspection_stage FROM qc_parameters WHERE is_active = true')->getResultArray(),
            'inspection_stage'
        );
        foreach (['WO_L1', 'WO_L2', 'WO_L3', 'FINAL_IR'] as $stage) {
            $this->assertContains($stage, $stages, "Parameter QC aktif untuk tahap {$stage} wajib tersedia.");
        }
    }
}

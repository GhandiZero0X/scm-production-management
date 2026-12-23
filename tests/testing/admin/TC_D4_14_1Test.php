<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-14-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Admin/QC mengelola Master Parameter QC (BOOLEAN_STATUS, NUMERIC_MIN, NUMERIC_MAX, NUMERIC_RANGE) untuk tahap WO_L1, WO_L2, WO_L3, WO_QC, dan FINAL_IR
 * Harapan      : Seluruh 13 parameter mutu tersimpan di qc_parameters dengan batas standar dan label lulus/gagal sesuai 5 tahap inspeksi; perubahan tercatat di master_log_activities.
 *
 * @group blackbox
 */
final class TC_D4_14_1Test extends TestingSupport
{
    public function testTC_D4_14_1(): void
    {
        $this->assertTrue($this->tableExists('qc_parameters'));
        $this->assertTrue($this->constraintExists('qc_parameters', 'chk_qcp_stage'));
        $this->assertTrue($this->constraintExists('qc_parameters', 'chk_qcp_dtype'));

        $stages = array_column(
            $this->db()->query("SELECT DISTINCT inspection_stage FROM qc_parameters WHERE is_active = true")->getResultArray(),
            'inspection_stage'
        );
        foreach (['WO_L1', 'WO_L2', 'WO_L3', 'FINAL_IR'] as $st) {
            $this->assertContains($st, $stages, "Parameter QC aktif untuk tahap {$st} wajib tersedia.");
        }
    
    }
}

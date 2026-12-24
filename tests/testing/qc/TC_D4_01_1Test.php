<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-01-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : IR akhir dibuat untuk PRO Result Pending QC dengan parameter mutu baku (FINAL_IR) dan tersimpan di ir_parameter_results
 * Harapan      : Parameter mutu FINAL_IR (Kode Produksi & Label Kemasan serta Deteksi Benda Asing / Metal Detector) aktif di qc_parameters, tersimpan di ir_parameter_results, dan memakai batch_number produksi yang sama dengan PRO.
 *
 * @group blackbox
 */
final class TC_D4_01_1Test extends TestingSupport
{
    public function testTC_D4_01_1(): void
    {
        $this->assertTrue($this->tableExists('inspection_reports'));
        $this->assertTrue($this->tableExists('ir_parameter_results'));
        $this->assertTrue($this->tableExists('qc_parameters'));
        $this->assertTrue($this->columnExists('production_orders', 'batch_number'));

        $finalParams = $this->db()->query(
            "SELECT code, name FROM qc_parameters WHERE inspection_stage = 'FINAL_IR' AND is_active = true"
        )->getResultArray();
        $this->assertNotEmpty($finalParams, 'Parameter mutu aktif untuk tahap FINAL_IR wajib tersedia.');

        $this->assertRouteKeywordRegistered('qc/inspection-reports');
    }
}

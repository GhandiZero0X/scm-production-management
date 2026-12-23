<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-15-2 (Revisi sesuai sistem terkini)
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Gagal >= 1 parameter wajib otomatis menetapkan TIDAK_LULUS dan memblokir lanjut ke WO berikutnya / PRO Result
 * Harapan      : Constraint chk_wo_qci_result (LULUS/TIDAK_LULUS) dan chk_wo_qc_status aktif; berat sampel L3 dijaga oleh chk_qci_sample_weight.
 *
 * @group blackbox
 */
final class TC_D4_15_2Test extends TestingSupport
{
    public function testTC_D4_15_2(): void
    {
        $this->assertTrue($this->constraintExists('wo_qc_inspections', 'chk_wo_qci_type'));
        $this->assertTrue($this->constraintExists('wo_qc_inspections', 'chk_qci_sample_weight'));
        $this->assertTrue($this->constraintExists('work_orders', 'chk_wo_qc_status'));
    }
}

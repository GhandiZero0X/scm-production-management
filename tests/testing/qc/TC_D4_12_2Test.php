<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-12-2 (Revisi sesuai sistem terkini)
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : SPBB Awal L1 sampai L3 dirilis sekaligus, eksekusi dan QC tetap berjenjang (tanpa WO-QC)
 * Harapan      : ProService hanya membuat WO untuk L1, L2, L3; constraint chk_wo_type tidak memuat QC; chk_spbb_type hanya AWAL dan LANJUTAN.
 *
 * @group blackbox
 */
final class TC_D4_12_2Test extends TestingSupport
{
    public function testTC_D4_12_2(): void
    {
        $this->assertTrue($this->constraintExists('work_orders', 'chk_wo_type'));
        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_type'));

        $qcWoCount = $this->db()->table('work_orders')->where('wo_type', 'QC')->countAllResults();
        $this->assertSame(0, $qcWoCount, 'Tidak boleh ada Work Order bertipe QC.');

        $woQcSpbbCount = $this->db()->table('spbb_documents')->where('spbb_type', 'WO_QC')->countAllResults();
        $this->assertSame(0, $woQcSpbbCount, 'Tidak boleh ada SPBB bertipe WO_QC.');
    }
}

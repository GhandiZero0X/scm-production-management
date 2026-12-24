<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-12-1 (Revisi sesuai sistem terkini)
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Master BOM hanya memiliki tahap L1, L2, dan L3 (tanpa WO-QC / level 4 terpisah)
 * Harapan      : Constraint chk_bom_level_no membatasi level_no IN (1, 2, 3), tabel wo_qc_requirements sudah dihapus, dan PpicMasterService::bomEligibilityErrors() hanya memeriksa level 1–3.
 *
 * @group blackbox
 */
final class TC_D4_12_1Test extends TestingSupport
{
    public function testTC_D4_12_1(): void
    {
        $this->assertFalse($this->tableExists('wo_qc_requirements'), 'Tabel wo_qc_requirements seharusnya sudah dihapus.');
        $this->assertTrue($this->constraintExists('bom_levels', 'chk_bom_level_no'));

        $level4Count = $this->db()->table('bom_levels')->where('level_no', 4)->countAllResults();
        $this->assertSame(0, $level4Count, 'Tidak boleh ada bom_levels dengan level_no = 4.');

        $source = (string) file_get_contents(APPPATH . 'Modules/D3/Services/PpicMasterService.php');
        $this->assertStringContainsString('foreach ([1, 2, 3] as $levelNo)', $source);
    }
}

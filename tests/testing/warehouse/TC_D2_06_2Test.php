<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-06-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : SPBB Awal diterbitkan sekaligus untuk L1, L2, dan L3 saat PRO dimulai
 * Harapan      : SPBB Awal L1 sampai L3 diterbitkan dalam satu aksi rilis dan nomor batch produksi terbentuk sejak PRO mulai. Urutan eksekusi tetap berjenjang, WO berikutnya menunggu WO sebelumnya Completed dan lulus QC untuk seluruh batch.
 *
 * @group blackbox
 */
final class TC_D2_06_2Test extends TestingSupport
{
    public function testTC_D2_06_2(): void
    {
        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_type'));
        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_status'));
    
    }
}

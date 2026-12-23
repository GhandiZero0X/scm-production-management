<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-18-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : SPBB Lanjutan hanya untuk WO L1 sampai L3 sesudah cadangan habis
 * Harapan      : Constraint chk_spbb_type hanya mengizinkan AWAL dan LANJUTAN; SPBB LANJUTAN wajib memiliki parent_spbb_id dan request_notes.
 *
 * @group blackbox
 */
final class TC_D4_18_1Test extends TestingSupport
{
    public function testTC_D4_18_1(): void
    {
        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_type'));
        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_parent'));
        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_lanjutan_notes'));

        $invalid = $this->db()->query(
            "SELECT id FROM spbb_documents WHERE spbb_type = 'LANJUTAN' AND (parent_spbb_id IS NULL OR request_notes IS NULL OR btrim(request_notes) = '')"
        )->getResultArray();
        $this->assertSame([], $invalid);
    }
}

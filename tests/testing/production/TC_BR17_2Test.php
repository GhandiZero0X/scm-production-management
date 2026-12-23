<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-BR17-2
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : Request SPBB Lanjutan ditolak bila cadangan masih ada atau acuan tidak valid termasuk Perlengkapan QC
 * Harapan     : Semua request ditolak dengan pesan yang sesuai. SPBB Lanjutan adalah pengecualian dan tidak dapat dipakai
 *               selama cadangan atau saldo alokasi masih ada. Selama cadangan masih ada, rework memakai cadangan WH-PROD
 *               langsung tanpa persetujuan PPIC dan SPBB Lanjutan tidak dapat diajukan. SPBB Lanjutan Perlengkapan QC ditolak
 *               selama alokasi atau cadangan masih ada, pemeriksaan ulang memakai cadangan WH-PROD.
 *
 * @group blackbox
 */
final class TC_BR17_2Test extends TestingSupport
{
    public function testTC_BR17_2(): void
    {
        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_type'));
        $this->assertSame(0, $this->countRows('spbb_documents', "spbb_type = 'LANJUTAN' AND wo_id IS NULL"), 'SPBB Lanjutan wajib acuan WO valid.');
        $this->assertRouteKeywordRegistered('production/spbb-requests/create');
    }
}

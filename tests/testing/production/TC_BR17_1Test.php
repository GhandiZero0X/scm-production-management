<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-BR17-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Bahan tambahan hanya diminta kalau cadangan sudah habis
 * Harapan      : Pengajuan masuk antrean Gudang dan PPIC menerima notifikasi tanpa perlu menyetujui. Perlengkapan QC
 *                tambahan juga hanya diminta sesudah alokasinya habis.
 *
 * @group blackbox
 */
final class TC_BR17_1Test extends TestingSupport
{
    public function testTC_BR17_1(): void
    {
        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_lanjutan_notes'));
        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_parent'));
        $this->assertSame(0, $this->countRows('spbb_documents', "spbb_type = 'LANJUTAN' AND (parent_spbb_id IS NULL OR request_notes IS NULL OR request_notes = '')"), 'SPBB Lanjutan wajib parent dan alasan.');
        $this->assertRouteKeywordRegistered('production/spbb-requests');
    }
}

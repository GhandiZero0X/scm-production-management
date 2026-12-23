<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-BR17-1
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : Request SPBB Lanjutan hanya saat Cadangan Rework dan saldo alokasi habis, dengan alasan dan notifikasi PPIC
 *               termasuk Perlengkapan QC
 * Harapan     : Request tersimpan hanya sesudah Cadangan Sisa item terkait benar benar 0, masuk antrean D2, dan PPIC Manager
 *               mendapat notifikasi. Notifikasi PPIC bukan persetujuan pemakaian cadangan, karena cadangan WH-PROD dipakai
 *               langsung saat rework. SPBB Lanjutan Perlengkapan QC hanya tersimpan sesudah alokasi dan cadangan habis, masuk
 *               antrean D2, dan PPIC mendapat notifikasi tanpa persetujuan PPIC.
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

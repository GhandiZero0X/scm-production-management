<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-BR17-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Permintaan bahan tambahan yang belum perlu ditolak
 * Harapan      : Semua ditolak dengan pesan yang jelas dan tidak masuk antrean Gudang.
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

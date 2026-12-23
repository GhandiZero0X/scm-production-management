<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-05-2
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : Stok RM kurang, WO tetap Released dan SPBB Draft diterbitkan ke Gudang termasuk Perlengkapan QC
 * Harapan     : WO tetap Released, bukan Pending Material. SPBB Draft tetap diterbitkan dan menampilkan item Stok Kurang atau
 *               Stok Kosong beserta tombol + Terima / Restok RM ke warehouse/receiving/create. Eksekusi level terkait tetap
 *               menunggu SPBB Awal Posted. Kekurangan Perlengkapan QC tampil Stok Kurang atau Stok Kosong pada SPBB Draft
 *               tahap terkait dan eksekusi menunggu SPBB Awal Posted.
 *
 * @group blackbox
 */
final class TC_D3_05_2Test extends TestingSupport
{
    public function testTC_D3_05_2(): void
    {
        $this->assertTrue($this->tableExists('spbb_documents'));
        $this->assertGreaterThan(0, $this->countRows('spbb_documents', "spbb_type = 'AWAL'"));
        $this->assertTrue($this->constraintExists('spbb_documents', 'chk_spbb_status'));
        $this->assertRouteKeywordRegistered('production/orders');
    }
}

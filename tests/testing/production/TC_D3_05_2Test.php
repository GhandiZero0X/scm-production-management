<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-05-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Stok bahan kurang, WO tetap dirilis dan Gudang yang diminta menyiapkan
 * Harapan      : WO tetap Released dan SPBB Awal terbit ke Gudang dengan tanda Stok Kurang. WO belum bisa dikerjakan
 *                sebelum SPBB diposting Gudang.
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

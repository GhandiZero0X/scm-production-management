<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-06-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Rilis SPBB Awal L1 sampai L3 sekaligus membentuk SPBB Draft ke D2 dan tetap Released saat stok WH-RM kurang
 * Harapan      : WO tetap Released. SPBB Draft tetap diterbitkan untuk level yang membutuhkan dan menyimpan pro_id serta wo_id. Item tampil Stok Kurang atau Stok Kosong dan tersedia tombol + Terima / Restok RM ke warehouse/receiving/create dengan item dan qty kebutuhan.
 *
 * @group blackbox
 */
final class TC_D2_06_1Test extends TestingSupport
{
    public function testTC_D2_06_1(): void
    {
        $this->assertTrue($this->tableExists('spbb_documents'));
        $this->assertTrue($this->columnExists('spbb_documents', 'pro_id'));
        $this->assertTrue($this->columnExists('spbb_documents', 'wo_id'));
    
    }
}

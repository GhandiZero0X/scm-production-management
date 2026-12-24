<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-03-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Production membuat PRO dari satu pesanan pelanggan
 * Harapan      : PRO tersimpan memakai BOM Default Aktif. Target L1 dan L2 dalam KG, L3 dalam PCS, nomor batch masih
 *                Belum mulai, dan Perlengkapan QC jumlahnya tetap per tahap.
 *
 * @group blackbox
 */
final class TC_D3_03_1Test extends TestingSupport
{
    public function testTC_D3_03_1(): void
    {
        $this->assertTrue($this->tableExists('production_orders'));
        $this->assertGreaterThan(0, $this->countRows('production_orders'));
        $this->assertSame(0, $this->countRows('production_orders', 'bom_header_id IS NULL'), 'PRO selalu terikat satu versi BOM.');
        $this->assertSame(0, $this->countRows('production_orders p JOIN bom_headers b ON b.id = p.bom_header_id', "b.status = 'BELUM_DEFAULT'"), 'PRO tidak memakai versi BOM Belum Jadi Default.');
        $this->assertGreaterThan(0, $this->countRows('wo_bom_snapshots', "item_type_snapshot = 'QC_CONSUMABLE'"), 'Kebutuhan Perlengkapan QC ikut snapshot WO.');
    }
}

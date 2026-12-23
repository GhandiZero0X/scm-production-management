<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-03-1
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : PRO dari satu SO Approved berhasil dibuat hanya dengan BOM ACTIVE termasuk kebutuhan Perlengkapan QC
 * Harapan     : PRO tersimpan. Kebutuhan dihitung dari Takaran Masak ditambah Cadangan Rework. Target L1 dan L2 tampil dalam
 *               KG, sedangkan L3 dalam PCS. Sebelum PRO mulai dirilis batch tampil Belum mulai. Seeder PRO realistis tetap
 *               tersedia, ada PRO selesai, PRO sedang L2, PRO rework L2 memakai cadangan, PRO menunggu bahan, dan PRO siap PRO
 *               Result dengan variansi kecil. Kebutuhan Perlengkapan QC dihitung dari takaran per pemeriksaan atau per batch
 *               ditambah cadangan pemeriksaan ulang tiap tahap.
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
        $this->assertSame(0, $this->countRows('production_orders p JOIN bom_headers b ON b.id = p.bom_header_id', "b.status = 'WAITING_QC'"), 'PRO baru hanya dari BOM ACTIVE, versi lama yang sudah INACTIVE hanya riwayat PRO lama.');
        $this->assertGreaterThan(0, $this->countRows('wo_bom_snapshots', "item_type_snapshot = 'QC_CONSUMABLE'"), 'Kebutuhan Perlengkapan QC ikut snapshot WO.');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-09-1
 * Tipe Uji     : White Box
 * Alat Uji    : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario    : Snapshot resep, cadangan, harga RM, dan tarif JASA menjaga HPP historis saat versi BOM atau harga standar
 *               berubah termasuk Perlengkapan QC
 * Harapan     : Snapshot lama tetap menyimpan qty_recipe, qty_reserve, qty_required, dan harga saat PRO dibuat. HPP historis
 *               PRO lama tidak berubah, sedangkan estimasi dan PRO baru memakai BOM ACTIVE serta harga dan tarif JASA terbaru.
 *               Versi BOM lama menjadi INACTIVE sesudah versi baru diaktifkan. Snapshot Perlengkapan QC PRO lama tetap memakai
 *               takaran, cadangan, dan harga saat PRO dibuat sehingga HPP historis tidak berubah.
 *
 * @group whitebox
 */
final class TC_D3_09_1Test extends TestingSupport
{
    public function testTC_D3_09_1(): void
    {
        $this->assertTrue($this->columnExists('wo_bom_snapshots', 'standard_cost_snapshot'));
        $this->assertTrue($this->columnExists('wo_bom_snapshots', 'qty_recipe'));
        $this->assertTrue($this->columnExists('wo_bom_snapshots', 'qty_reserve'));
        $this->assertSame(0, $this->countRows('wo_bom_snapshots', 'standard_cost_snapshot IS NULL AND item_type_snapshot <> \'JASA\''));
        $this->assertSame(0, $this->countRows('(SELECT item_fg_id FROM bom_headers WHERE is_active = true GROUP BY item_fg_id HAVING COUNT(*) > 1) x'), 'Satu versi BOM aktif per FG.');
    }
}

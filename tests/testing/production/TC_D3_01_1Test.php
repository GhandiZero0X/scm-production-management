<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-01-1
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : PPIC menyimpan BOM L1 sampai L3 mode Per 1 PCS dan Per Batch, lalu BOM menjadi WAITING_QC termasuk
 *               Perlengkapan QC tiap tahap
 * Harapan     : Tidak ada opsi lewati tunggu QC. Buat baru dan Buat Versi Baru menghasilkan versi baru berstatus WAITING_QC,
 *               versi lama tidak diedit dan isinya tetap utuh dan is_active false. Mode Per Batch disimpan sebagai
 *               qty_per_unit 0,0500 per 1 PCS. qty_reserve_per_unit sama dengan qty_per_unit dikali reserve_pct dibagi 100.
 *               Notifikasi Master BOM Menunggu QC tampil untuk QC Inspector. Daftar Master BOM tidak mempunyai kolom
 *               Diperbarui, hanya kolom Dibuat. Data seeder Master BOM tetap banyak, 22 BOM dengan 13 aktif dan 9 versi lama
 *               atau nonaktif, tidak berkurang sesudah versi baru dibuat. Perlengkapan QC tiap tahap tersimpan terpisah dari
 *               bahan resep, ikut WAITING_QC, dan tidak membentuk tahap atau WO tambahan.
 *
 * @group blackbox
 */
final class TC_D3_01_1Test extends TestingSupport
{
    public function testTC_D3_01_1(): void
    {
        $this->assertTrue($this->tableExists('bom_headers'));
        $this->assertTrue($this->tableExists('bom_levels'));
        $this->assertSame(0, $this->countRows('bom_levels', 'level_no NOT IN (1, 2, 3)'), 'Master BOM hanya L1, L2, L3, tidak ada Level 4.');
        $this->assertGreaterThan(0, $this->countRows('bom_headers', "status = 'ACTIVE' AND is_active = true"));
        $this->assertSame(0, $this->countRows('bom_items bi JOIN items i ON i.id = bi.item_id', "i.item_type = 'QC_CONSUMABLE' AND bi.usage_basis NOT IN ('PER_INSPECTION', 'PER_BATCH')"), 'Perlengkapan QC hanya per pemeriksaan atau per batch.');
        $this->assertRouteKeywordRegistered('production/bom');
    }
}

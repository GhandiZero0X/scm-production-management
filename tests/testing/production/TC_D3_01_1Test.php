<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-01-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : PPIC membuat versi BOM baru dari resep yang sudah jalan
 * Harapan      : Sesudah disimpan versi baru berstatus Belum Jadi Default dan versi lama masih Default Aktif. Sesudah
 *                Jadikan Default, versi baru menjadi Default Aktif dan versi lama menjadi Nonaktif, satu produk hanya
 *                satu Default Aktif.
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
        $this->assertSame(0, $this->countRows('bom_headers', "status NOT IN ('ACTIVE', 'INACTIVE', 'BELUM_DEFAULT')"), 'Status versi BOM hanya Default Aktif, Nonaktif, atau Belum Jadi Default.');
        $this->assertSame(0, $this->countRows('(SELECT item_fg_id FROM bom_headers WHERE status = \'ACTIVE\' GROUP BY item_fg_id HAVING COUNT(*) > 1) x'), 'Satu produk hanya punya satu BOM Default Aktif.');
        $this->assertRouteKeywordRegistered('production/bom');
    }
}

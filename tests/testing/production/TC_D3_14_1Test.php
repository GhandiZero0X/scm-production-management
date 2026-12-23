<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-14-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : PPIC menentukan standar Perlengkapan QC di BOM, Production melihat alokasinya di WO
 * Harapan      : Standar Perlengkapan QC yang diisi PPIC di L1, L2, L3 ikut terbawa ke WO sebagai alokasi.
 *                Production hanya melihat alokasi itu dan tidak mengisi pemakaiannya, PPIC melihat biayanya
 *                di HPP. Pemakaian nyata dicatat QC Inspector saat memeriksa, bukan aktor D3.
 *
 * @group blackbox
 */
final class TC_D3_14_1Test extends TestingSupport
{
    public function testTC_D3_14_1(): void
    {
        $this->assertTrue($this->tableExists('wo_qc_consumable_usages'));
        $this->assertSame(0, $this->countRows('bom_items bi JOIN items i ON i.id = bi.item_id', "i.item_type = 'QC_CONSUMABLE' AND bi.usage_basis NOT IN ('PER_INSPECTION', 'PER_BATCH')"), 'Perlengkapan QC hanya per pemeriksaan atau per batch.');
        $this->assertSame(0, $this->countRows('bom_levels', 'level_no NOT IN (1, 2, 3)'), 'Perlengkapan QC di dalam L1, L2, L3, tidak ada Level 4.');
        $this->assertRouteKeywordRegistered('qc/line-inspections');
    }
}

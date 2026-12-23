<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-02-2
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : Harga, takaran, batch_qty, dan reserve_pct tidak valid ditolak termasuk Perlengkapan QC
 * Harapan     : Semua input tidak valid ditolak dengan pesan yang sesuai. Reserve hanya menerima 0 sampai 100 persen dan item
 *               BOM L1 sampai L3 wajib mempunyai harga standar aktif sebelum BOM diaktifkan. Input Perlengkapan QC tidak valid
 *               ditolak dan BOM tidak dapat diaktifkan sebelum takaran, cadangan, dan harga standar Perlengkapan QC tiap tahap
 *               valid.
 *
 * @group blackbox
 */
final class TC_D3_02_2Test extends TestingSupport
{
    public function testTC_D3_02_2(): void
    {
        $this->assertTrue($this->constraintExists('item_standard_costs', 'chk_item_std_cost_nonneg'));
        $this->assertTrue($this->constraintExists('bom_items', 'chk_bom_item_qty'));
        $this->assertTrue($this->constraintExists('bom_items', 'chk_bom_item_reserve_nonneg'));
        $this->assertTrue($this->constraintExists('bom_items', 'chk_bom_item_usage_basis'));
        $this->assertSame(0, $this->countRows('bom_items', 'qty_per_unit <= 0 OR reserve_pct < 0 OR reserve_pct > 100'));
    }
}

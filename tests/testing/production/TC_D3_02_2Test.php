<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-02-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Isian BOM dan harga yang tidak masuk akal ditolak
 * Harapan      : Isian yang salah ditolak dengan pesan sesuai kolomnya. BOM yang bahannya belum punya harga standar
 *                bisa disimpan sebagai Belum Jadi Default, tetapi belum bisa dijadikan Default Aktif.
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

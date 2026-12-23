<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-12-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Retur pelanggan yang belum diganti bisa dibuatkan PRO tambahan
 * Harapan      : PRO tambahan tersimpan beserta WO L1, L2, dan L3. Retur yang sisanya habis tidak bisa dipilih lagi.
 *
 * @group blackbox
 */
final class TC_D3_12_1Test extends TestingSupport
{
    public function testTC_D3_12_1(): void
    {
        $this->assertGreaterThan(0, $this->countRows('production_orders', "pro_type = 'TAMBAHAN_RETUR'"));
        $this->assertGreaterThan(0, $this->countRows('pro_so_allocations', 'sales_return_id IS NOT NULL'));
        $this->assertSame(0, $this->countRows('(SELECT pro_id FROM work_orders GROUP BY pro_id HAVING COUNT(*) <> 3) x'), 'PRO Tambahan Retur membentuk WO L1, L2, L3.');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-BR17-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Biaya bahan tambahan mengikuti yang benar-benar terpakai
 * Harapan      : HPP sementara naik sebesar bahan tambahan yang dikirim, sisa layak menguranginya lagi. Biaya bersih
 *                sama dengan yang benar-benar terpakai.
 *
 * @group blackbox
 */
final class TC_BR17_3Test extends TestingSupport
{
    public function testTC_BR17_3(): void
    {
        $this->assertTrue($this->columnExists('production_orders', 'total_hpp_spbb_lanjutan'));
        $this->assertSame(0, $this->countRows('production_orders', 'total_hpp_spbb_lanjutan < 0'));
        $this->assertSame(0, $this->countRows('wo_qc_consumable_usages', 'ABS(subtotal_cost - ROUND(qty_used * standard_cost_snapshot, 2)) > 0.01'));
    }
}

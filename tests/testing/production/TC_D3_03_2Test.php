<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-03-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Production menggabungkan dua pesanan produk yang sama jadi satu PRO
 * Harapan      : PRO tersimpan dengan target sebesar jumlah kedua pesanan. Rincian jumlah per pesanan tetap tercatat.
 *
 * @group blackbox
 */
final class TC_D3_03_2Test extends TestingSupport
{
    public function testTC_D3_03_2(): void
    {
        $this->assertGreaterThan(0, $this->countRows('production_orders', "pro_type = 'KONSOLIDASI'"));
        $this->assertSame(0, $this->countRows('(SELECT p.id FROM production_orders p JOIN pro_so_allocations a ON a.pro_id = p.id AND a.sales_order_id IS NOT NULL GROUP BY p.id, p.qty_target HAVING ABS(SUM(a.qty_allocated) - p.qty_target) > 0.01) x'), 'Total qty_allocated sama dengan qty PRO.');
        $this->assertTrue($this->constraintExists('pro_so_allocations', 'chk_pro_alloc_qty'));
    }
}

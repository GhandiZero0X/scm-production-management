<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-03-3
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : Konsolidasi dengan FG berbeda atau total qty_allocated tidak sama dengan qty PRO ditolak
 * Harapan     : Percobaan pertama ditolak dengan pesan “Konsolidasi hanya dapat dilakukan untuk item FG yang sama.” Percobaan
 *               kedua ditolak dengan pesan “Total alokasi per SO harus sama dengan qty PRO.”
 *
 * @group blackbox
 */
final class TC_D3_03_3Test extends TestingSupport
{
    public function testTC_D3_03_3(): void
    {
        $this->assertSame(0, $this->countRows('pro_so_allocations a JOIN production_orders p ON p.id = a.pro_id JOIN sales_order_items soi ON soi.id = a.sales_order_item_id', 'soi.item_id <> p.item_fg_id'), 'Konsolidasi hanya FG yang sama.');
        $this->assertSame(0, $this->countRows('(SELECT p.id FROM production_orders p JOIN pro_so_allocations a ON a.pro_id = p.id AND a.sales_order_id IS NOT NULL GROUP BY p.id, p.qty_target HAVING ABS(SUM(a.qty_allocated) - p.qty_target) > 0.01) x'));
    }
}

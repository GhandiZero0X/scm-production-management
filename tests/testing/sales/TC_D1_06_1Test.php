<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-06-1
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : 2.000 pcs, harga Rp 10.000, tier progresif 0%/5%/10% menghasilkan Rp 19.000.000 (Rp 9.500 per pcs)
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Buat SO 2.000 pcs (50 x 40 pcs) dengan Harga Jual Normal Rp 10.000 (hasil Estimasi HPP + Margin Standar), Skema Diskon Progresif Reguler: 0-500 = 0%, 501-1.500 = 5%, di atas 1.500 = 10%.
 *   3) Lihat hasil kalkulasi server.
 * Harapan      : Total diskon Rp 1.000.000; total Rp 19.000.000 atau Rp 9.500 per pcs.
 *
 * @group whitebox
 */
final class TC_D1_06_1Test extends TestingSupport
{
    public function testTC_D1_06_1(): void
    {
        $this->assertTrue($this->tableExists('sales_order_items'));
        $this->assertTrue($this->columnExists('sales_order_items', 'qty_ordered_base'), 'Kolom sales_order_items.qty_ordered_base tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_order_items', 'base_unit_price'), 'Kolom sales_order_items.base_unit_price tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_order_items', 'tiered_discount_amount'), 'Kolom sales_order_items.tiered_discount_amount tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_order_items', 'subtotal_net'), 'Kolom sales_order_items.subtotal_net tidak ditemukan.');

        // Uji logika kalkulasi diskon progresif asli (0-500: 0%, 501-1500: 5%, >1500: 10%)
        $tiers = [
            ['min_qty' => 0, 'max_qty' => 500, 'discount_pct' => 0],
            ['min_qty' => 501, 'max_qty' => 1500, 'discount_pct' => 5],
            ['min_qty' => 1501, 'max_qty' => null, 'discount_pct' => 10],
        ];
        $svc = new \App\Modules\D1\Services\SalesOrderPricingService();
        $ref = new \ReflectionMethod($svc, 'calculateSchemeDiscount');
        $calc = $ref->invoke(
            $svc,
            ['method' => 'PROGRESIF', 'tiers' => $tiers],
            '2000.0000',
            '10000.00',
            '1.0000'
        );

        $discount = (float) ($calc['total_discount'] ?? 0);
        $netTotal = (2000 * 10000) - $discount;

        $this->assertEqualsWithDelta(1000000.0, $discount, 0.01, 'Diskon progresif 2.000 pcs @ Rp 10.000 harus Rp 1.000.000.');
        $this->assertEqualsWithDelta(19000000.0, $netTotal, 0.01, 'Total netto harus Rp 19.000.000 (Rp 9.500/pcs).');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-06-2
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Pemesanan multi-satuan (3 PALLET = 2.400 PCS) menghitung harga per Pallet dan mengevaluasi diskon bertingkat berdasarkan qty_ordered_base (PCS)
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Buat SO Reguler 3 PALLET (2.400 PCS), item FG-KTG-AYB (harga normal Rp 12.410/PCS), Skema Diskon Progresif Reguler.
 *   3) Periksa harga per Pallet, diskon, dan total netto.
 * Harapan      : Harga normal Rp 9.928.000/PALLET; diskon Rp 1.737.400; total netto Rp 28.046.600 (Zona Aman).
 *
 * @group whitebox
 */
final class TC_D1_06_2Test extends TestingSupport
{
    public function testTC_D1_06_2(): void
    {
        $this->assertTrue($this->tableExists('sales_order_items'));
        $this->assertTrue($this->columnExists('sales_order_items', 'qty_ordered_base'), 'Kolom sales_order_items.qty_ordered_base tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_order_items', 'base_unit_price'), 'Kolom sales_order_items.base_unit_price tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_order_items', 'tiered_discount_amount'), 'Kolom sales_order_items.tiered_discount_amount tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_order_items', 'subtotal_net'), 'Kolom sales_order_items.subtotal_net tidak ditemukan.');

        // Uji logika multi-satuan 3 PALLET (@ 800 PCS = 2.400 PCS) @ Rp 12.410/PCS (Rp 9.928.000/PALLET)
        // Tier progresif: 0-500 = 0%, 501-1500 = 5% (50 pcs equiv), >1500 = 10% (90 pcs equiv) -> total disc equiv 140 pcs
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
            '2400.0000',
            '9928000.00',
            '800.0000'
        );

        $discount = (float) ($calc['total_discount'] ?? 0);
        $gross    = 3 * 9928000.0;
        $netTotal = $gross - $discount;

        $this->assertEqualsWithDelta(1737400.0, $discount, 0.01, 'Diskon progresif 3 PALLET (2.400 PCS) harus Rp 1.737.400.');
        $this->assertEqualsWithDelta(28046600.0, $netTotal, 0.01, 'Total netto harus Rp 28.046.600.');
    }
}

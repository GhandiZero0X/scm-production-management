<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-08-1
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : HPP dihitung dari bahan yang benar-benar terpakai
 * Harapan      : Plafon HPP memuat takaran ditambah cadangan, HPP Resep Murni hanya takaran, Perlengkapan QC tampil
 *                terpisah. HPP akhir memakai bahan yang benar-benar terpakai.
 *
 * @group whitebox
 */
final class TC_D3_08_1Test extends TestingSupport
{
    public function testTC_D3_08_1(): void
    {
        $this->assertSame(0, $this->countRows('production_orders', 'total_hpp < 0 OR hpp_per_unit < 0 OR total_hpp_leftover_deduction < 0'));
        $this->assertGreaterThan(0, $this->countRows('production_orders', 'total_hpp_leftover_deduction > 0'), 'Nilai sisa layak mengurangi HPP.');
        $this->assertSame(0, $this->countRows('wo_qc_consumable_usages', 'ABS(subtotal_cost - ROUND(qty_used * standard_cost_snapshot, 2)) > 0.01'), 'HPP Perlengkapan QC dari qty terpakai dikali harga snapshot.');
        $this->assertRouteKeywordRegistered('reports/production-hpp');
    }
}

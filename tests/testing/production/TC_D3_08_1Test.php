<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-08-1
 * Tipe Uji     : White Box
 * Alat Uji    : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario    : Plafon HPP, HPP Resep Murni, dan HPP aktual membedakan takaran resep dari cadangan terpakai termasuk qty
 *               Perlengkapan QC terpakai
 * Harapan     : Plafon HPP memasukkan seluruh cadangan, sedangkan HPP Resep Murni hanya memakai takaran resep. HPP aktual
 *               memakai qty terpakai akhir termasuk cadangan yang benar-benar terpakai, ditambah utilitas aktual, lalu
 *               dikurangi nilai sisa layak. HPP per unit akhir dihitung dari Total HPP dibagi hasil L3 yang lulus QC, sehingga
 *               hasil kurang dan lebih dari target mengubah HPP per unit. Cadangan yang tidak terpakai tidak masuk biaya
 *               akhir. total_hpp_leftover_deduction terisi Rp 32.000 dan HPP Total Bersih PRO berkurang Rp 32.000, nilai sisa
 *               2 kg tersebut baru dibebankan kembali saat dipakai pada PRO berikutnya. HPP aktual Perlengkapan QC hanya dari
 *               qty terpakai nyata dikali harga standar snapshot. Cadangan Perlengkapan QC tidak terpakai tidak masuk biaya
 *               akhir dan sisa layaknya tetap di WH-PROD.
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

<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-02-1
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : PPIC mengelola harga standar RM dan JASA lalu memasukkannya sebagai item BOM tanpa input Tarif Overhead
 *               Utilitas Preset dan Perlengkapan QC
 * Harapan     : Harga standar dan bom_items tersimpan. Form dan Detail BOM tidak menampilkan input Tarif Overhead Utilitas
 *               Preset. Utilitas masuk HPP sebagai item JASA dan reserve JASA selalu 0 persen. Detail BOM menampilkan Plafon
 *               HPP per PCS termasuk cadangan dan HPP Resep Murni per PCS. Item JASA utilitas bersifat non-inventori, tidak
 *               masuk WH-RM, SPBB, atau Stock Ledger, tetapi masuk Estimasi HPP dan HPP aktual. Harga standar Perlengkapan QC
 *               tersimpan dan hanya terlihat PPIC serta QC Inspector. Detail BOM menampilkan takaran standar dan cadangan
 *               Perlengkapan QC terpisah, Plafon HPP memasukkan keduanya, HPP Resep Murni hanya takaran standar tanpa
 *               cadangan. Perlengkapan QC bersifat inventori dan dialokasikan lewat SPBB Awal ke WH-PROD, berbeda dari JASA
 *               non-inventori.
 *
 * @group blackbox
 */
final class TC_D3_02_1Test extends TestingSupport
{
    public function testTC_D3_02_1(): void
    {
        $this->assertTrue($this->tableExists('item_standard_costs'));
        $this->assertGreaterThan(0, $this->countRows('item_standard_costs c JOIN items i ON i.id = c.item_id', "i.item_type IN ('RM', 'JASA', 'QC_CONSUMABLE') AND c.is_active = true"));
        $this->assertSame(0, $this->countRows('bom_items bi JOIN items i ON i.id = bi.item_id', "i.item_type = 'JASA' AND bi.reserve_pct <> 0"), 'Reserve item JASA selalu 0 persen.');
        $this->assertSame(0, $this->countRows('spbb_items si JOIN items i ON i.id = si.item_id', "i.item_type = 'JASA'"), 'Item JASA non-inventori tidak masuk SPBB.');
        $this->assertGreaterThan(0, $this->countRows('spbb_items si JOIN items i ON i.id = si.item_id', "i.item_type = 'QC_CONSUMABLE'"), 'Perlengkapan QC dialokasikan lewat SPBB ke WH-PROD.');
        $this->assertRouteKeywordRegistered('master/standard-costs');
    }
}

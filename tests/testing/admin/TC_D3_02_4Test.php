<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-02-4
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Admin Master Data mengelola Master Harga Standar Item (item_standard_costs) untuk komponen RM, JASA (Listrik, Air, Gas), dan QC_CONSUMABLE
 * Harapan      : Harga standar RM, JASA, dan QC_CONSUMABLE tersimpan aktif dan tercatat di log; nilai negatif atau item FG ditolak validasi server.
 *
 * @group blackbox
 */
final class TC_D3_02_4Test extends TestingSupport
{
    public function testTC_D3_02_4(): void
    {
        $this->assertTrue($this->tableExists('item_standard_costs'));
        $this->assertTrue($this->constraintExists('item_standard_costs', 'chk_item_std_cost_nonneg'));
        $fgCost = $this->db()->table('item_standard_costs isc')
            ->join('items i', 'i.id = isc.item_id')
            ->where('i.item_type', 'FG')
            ->countAllResults();
        $this->assertSame(0, $fgCost, 'Item bertipe FG tidak boleh masuk ke item_standard_costs.');
    
    }
}

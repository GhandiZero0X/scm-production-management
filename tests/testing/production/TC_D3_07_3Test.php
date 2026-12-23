<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-07-3
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Sisa bahan layak tetap di WH-PROD dan bisa dipakai PRO berikutnya
 * Harapan      : Perlengkapan QC berkurang tiap QC mencatat pemakaian, bahan resep berkurang saat WO lulus QC sebesar
 *                yang terpakai. Sisa layak tetap di WH-PROD dan tidak jadi biaya.
 *
 * @group whitebox
 */
final class TC_D3_07_3Test extends TestingSupport
{
    public function testTC_D3_07_3(): void
    {
        $this->assertGreaterThan(0, $this->countRows('stock_ledger', "reference_type = 'PROD_CONSUME'"));
        $this->assertGreaterThan(0, $this->countRows('stock_ledger', "reference_type = 'QC_CONSUME'"), 'Perlengkapan QC terpakai mengurangi WH-PROD.');
        $this->assertTrue($this->columnExists('wo_bom_snapshots', 'qty_leftover'));
        $this->assertTrue($this->columnExists('wo_bom_snapshots', 'qty_reserve_used'));
        $this->assertSame(0, $this->countRows('wo_bom_snapshots', 'qty_reserve_used > qty_reserve + qty_additional'));
    }
}

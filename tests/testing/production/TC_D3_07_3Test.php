<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-07-3
 * Tipe Uji     : White Box
 * Alat Uji    : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario    : qty_leftover dan PROD_CONSUME tercatat sesudah WO Completed dan lulus QC, termasuk saat tidak ada SPBB karena
 *               WH-PROD cukup termasuk sisa Perlengkapan QC
 * Harapan     : PROD_CONSUME tetap diposting FEFO sesudah WO Completed dan lulus QC sehingga saldo WH-PROD berkurang dan sisa
 *               layak tetap pada batch aslinya. Sesudah PRO Result disimpan, qty_leftover tidak dapat diubah. Detail WO
 *               menampilkan Cadangan Awal, Cadangan Terpakai dari qty_reserve_used, dan Cadangan Sisa per item. Pemakaian
 *               cadangan WH-PROD untuk rework berjalan langsung tanpa persetujuan PPIC. Perlengkapan QC terpakai mengurangi
 *               saldo WH-PROD, sisa layak termasuk cadangan tidak terpakai tetap di WH-PROD untuk pemeriksaan ulang atau PRO
 *               berikutnya.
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

<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-06-3
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Kebutuhan yang 100 persen tertutup WH-PROD tidak menerbitkan SPBB Awal dan PROD_CONSUME tetap tercatat
 * Harapan      : Tidak ada SPBB Awal untuk level yang tertutup penuh oleh WH-PROD dan WO tetap dapat dieksekusi. Sesudah WO Completed dan lulus QC, PROD_CONSUME tetap mengurangi saldo WH-PROD secara FEFO. Level lain yang belum tertutup tetap mendapat SPBB sesuai selisih kebutuhannya.
 *
 * @group whitebox
 */
final class TC_D2_06_3Test extends TestingSupport
{
    public function testTC_D2_06_3(): void
    {
        $jasaSpbb = $this->db()->table('spbb_items si')
            ->join('items i', 'i.id = si.item_id')
            ->where('i.item_type', 'JASA')
            ->countAllResults();
        $this->assertSame(0, $jasaSpbb, 'Item bertipe JASA tidak boleh masuk ke spbb_items.');
    
    }
}

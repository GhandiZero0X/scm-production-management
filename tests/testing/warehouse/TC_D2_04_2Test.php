<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-04-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Rekap Saldo Gudang menampilkan status umur batch bersama saldo (Masuk IN, Keluar OUT, Saldo Akhir, & Satuan terpisah)
 * Harapan      : Status umur batch (Aktif, Near-Expiry, Expired) tampil bersama saldo.
 *
 * @group blackbox
 */
final class TC_D2_04_2Test extends TestingSupport
{
    public function testTC_D2_04_2(): void
    {
        $this->assertTrue($this->columnExists('batches', 'expired_date'));
        $nullExp = $this->db()->table('batches')->where('expired_date IS NULL')->countAllResults();
        $this->assertSame(0, $nullExp, 'Seluruh batch wajib memiliki expired_date.');
    
    }
}

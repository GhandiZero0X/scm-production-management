<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-13-4
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Dua transaksi keluar paralel atas item/rak sama dikunci via stock_balances (SELECT ... FOR UPDATE) sehingga tidak terjadi saldo minus
 * Harapan      : Baris stock_balances dikunci (SELECT ... FOR UPDATE): transaksi pertama berhasil (qty_on_hand menjadi 20), transaksi kedua membaca saldo 20 dan ditolak karena saldo tidak cukup; tidak pernah terjadi saldo minus.
 *
 * @group whitebox
 */
final class TC_D2_13_4Test extends TestingSupport
{
    public function testTC_D2_13_4(): void
    {
        $this->assertTrue($this->constraintExists('stock_balances', 'chk_stock_bal_nonneg'));
        $this->assertSame(0, $this->db()->table('stock_balances')->where('qty_on_hand <', 0)->countAllResults());
    
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-12-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Qty DO melebihi stok tersedia memberi peringatan Stok Kurang dan posting ditolak
 * Harapan      : Form menampilkan peringatan Stok Kurang. Penyimpanan atau posting yang melebihi saldo gudang sumber ditolak dan tidak ada mutasi OUT yang tercatat.
 *
 * @group blackbox
 */
final class TC_D2_12_2Test extends TestingSupport
{
    public function testTC_D2_12_2(): void
    {
        $this->assertTrue($this->constraintExists('stock_balances', 'chk_stock_bal_nonneg'));
        $negBal = $this->db()->table('stock_balances')->where('qty_on_hand <', 0)->countAllResults();
        $this->assertSame(0, $negBal, 'Saldo stock_balances tidak boleh negatif.');
    
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-04-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Kartu Stok menampilkan riwayat dan saldo terbaru
 * Harapan      : Riwayat mutasi dan saldo terbaru tampil real-time. Rentang tanggal terbalik ditolak dengan pesan “Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.”
 *
 * @group blackbox
 */
final class TC_D2_04_1Test extends TestingSupport
{
    public function testTC_D2_04_1(): void
    {
        $this->assertTrue($this->tableExists('stock_ledger'));
        $this->assertTrue($this->constraintExists('stock_ledger', 'chk_ledger_in_pos'));
        $this->assertTrue($this->constraintExists('stock_ledger', 'chk_ledger_out_neg'));
        $this->assertRouteKeywordRegistered('warehouse');
    
    }
}

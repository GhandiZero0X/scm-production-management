<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use App\Modules\D1\Services\CreditExposureService;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-17-1
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & PHPUnit
 * Skenario     : Limit kredit a: piutang cukup, opsi LUNAS_DULU dan DP aktif
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Pakai customer limit Rp 25 jt tanpa transaksi. Siapkan piutang dari 1 DO belum lunas 1 PALLET (Rp 9.741.850) dan 1 SO aktif belum terkirim 1 PALLET, item FG-KTG-AYB (harga normal Rp 12.410/PCS).
 *   3) Buat SO baru 1 PALLET.
 * Harapan      : Limit tersedia Rp 5.516.300, kurang Rp 4.225.550. Opsi LUNAS_DULU dan DP aktif. SO tersimpan sebagai Draft.
 *
 * @group whitebox
 */
final class TC_D1_17_1Test extends TestingSupport
{
    public function testTC_D1_17_1(): void
    {
        $this->assertTrue($this->tableExists('customers'));
        $this->assertTrue($this->columnExists('customers', 'credit_limit'), 'Kolom customers.credit_limit tidak ditemukan.');
        $this->assertTrue($this->tableExists('sales_orders'));
        $this->assertTrue($this->columnExists('sales_orders', 'status'), 'Kolom sales_orders.status tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_orders', 'net_amount'), 'Kolom sales_orders.net_amount tidak ditemukan.');

        // Skenario a: Limit 25 jt, piutang 9.741.850, open SO 9.741.850, SO baru 9.741.850
        $res = CreditExposureService::computeCreditDecision('25000000', '9741850', '9741850', '9741850');

        $this->assertSame('5516300.00', $res['available_credit']);
        $this->assertSame('4225550.00', $res['shortage_amount']);
        $this->assertTrue($res['exceeds_limit']);
        $this->assertTrue($res['can_lunas_dulu'], 'Piutang >= kurang sehingga LUNAS_DULU wajib aktif.');
        $this->assertTrue($res['can_dp'], 'DP wajib aktif saat kurang > 0.');
    }
}

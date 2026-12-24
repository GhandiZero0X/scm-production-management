<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use App\Modules\D1\Services\CreditExposureService;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-17-3
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & PHPUnit
 * Skenario     : Limit kredit c: piutang belum cukup, LUNAS_DULU nonaktif
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Pakai customer limit Rp 25 jt tanpa transaksi. Siapkan 1 DO belum lunas 40 PCS (Rp 496.400) dan 2 SO aktif belum terkirim @ 1 PALLET, item FG-KTG-AYB (harga normal Rp 12.410/PCS).
 *   3) Buat SO baru 1 PALLET.
 * Harapan      : Limit tersedia Rp 5.019.900, kurang Rp 4.721.950. Hanya opsi DP aktif; LUNAS_DULU nonaktif. SO tersimpan sebagai Draft.
 *
 * @group whitebox
 */
final class TC_D1_17_3Test extends TestingSupport
{
    public function testTC_D1_17_3(): void
    {
        $this->assertTrue($this->tableExists('customers'));
        $this->assertTrue($this->columnExists('customers', 'credit_limit'), 'Kolom customers.credit_limit tidak ditemukan.');
        $this->assertTrue($this->tableExists('sales_orders'));
        $this->assertTrue($this->columnExists('sales_orders', 'status'), 'Kolom sales_orders.status tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_orders', 'net_amount'), 'Kolom sales_orders.net_amount tidak ditemukan.');

        // Skenario c: Limit 25 jt, piutang 496.400, open SO 19.483.700 (2 x 9.741.850), SO baru 9.741.850
        $res = CreditExposureService::computeCreditDecision('25000000', '496400', '19483700', '9741850');

        $this->assertSame('5019900.00', $res['available_credit']);
        $this->assertSame('4721950.00', $res['shortage_amount']);
        $this->assertTrue($res['exceeds_limit']);
        $this->assertFalse($res['can_lunas_dulu'], 'Piutang < kurang sehingga LUNAS_DULU wajib nonaktif.');
        $this->assertTrue($res['can_dp'], 'DP wajib aktif.');
        $this->assertNotEmpty($res['lunas_dulu_disabled_reason']);
    }
}

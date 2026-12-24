<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use App\Modules\D1\Services\CreditExposureService;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-17-2
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & PHPUnit
 * Skenario     : Limit kredit b: tanpa piutang, hanya opsi DP aktif
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Pilih customer limit Rp 25 jt, piutang Rp 0, eksposur berjalan Rp 22.395.324.
 *   3) Buat SO baru 3 PALLET, item FG-KTG-AYB (harga normal Rp 12.410/PCS).
 * Harapan      : Limit tersedia Rp 2.604.676, kurang Rp 25.441.924, proyeksi Rp 50.441.924. Hanya opsi DP aktif. SO tersimpan sebagai Draft.
 *
 * @group whitebox
 */
final class TC_D1_17_2Test extends TestingSupport
{
    public function testTC_D1_17_2(): void
    {
        $this->assertTrue($this->tableExists('customers'));
        $this->assertTrue($this->columnExists('customers', 'credit_limit'), 'Kolom customers.credit_limit tidak ditemukan.');
        $this->assertTrue($this->tableExists('sales_orders'));
        $this->assertTrue($this->columnExists('sales_orders', 'status'), 'Kolom sales_orders.status tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_orders', 'net_amount'), 'Kolom sales_orders.net_amount tidak ditemukan.');

        // Skenario b: Limit 25 jt, piutang 0, open SO 22.395.324, SO baru 28.046.600
        $res = CreditExposureService::computeCreditDecision('25000000', '0', '22395324', '28046600');

        $this->assertSame('2604676.00', $res['available_credit']);
        $this->assertSame('25441924.00', $res['shortage_amount']);
        $this->assertSame('50441924.00', $res['projected_exposure']);
        $this->assertTrue($res['exceeds_limit']);
        $this->assertFalse($res['can_lunas_dulu'], 'Tanpa piutang, LUNAS_DULU wajib nonaktif.');
        $this->assertTrue($res['can_dp'], 'DP wajib aktif.');
    }
}

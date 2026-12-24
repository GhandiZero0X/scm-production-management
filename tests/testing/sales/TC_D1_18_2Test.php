<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use App\Modules\D1\Services\CreditExposureService;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-18-2
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Konfirmasi DP memotong limit efektif SO dan menandai Siap dilanjutkan (tidak auto-submit)
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Pada Draft SO skenario 17-2 (nilai Rp 28.046.600), klik Konfirmasi DP Rp 25.441.924, isi data wajib dan bukti transfer.
 *   3) Simpan lalu cek status SO.
 * Harapan      : DP tersimpan CONFIRMED di payment_confirmations. Nilai efektif SO menjadi Rp 2.604.676, status Draft menjadi Siap dilanjutkan, SO tidak terkirim otomatis; tombol Submit SO ke Approval muncul.
 *
 * @group whitebox
 */
final class TC_D1_18_2Test extends TestingSupport
{
    public function testTC_D1_18_2(): void
    {
        $this->assertTrue($this->tableExists('payment_confirmations'));
        $this->assertTrue($this->columnExists('payment_confirmations', 'status'), 'Kolom payment_confirmations.status tidak ditemukan.');
        $this->assertTrue($this->columnExists('payment_confirmations', 'confirmed_by'), 'Kolom payment_confirmations.confirmed_by tidak ditemukan.');
        $this->assertTrue($this->columnExists('payment_confirmations', 'confirmed_at'), 'Kolom payment_confirmations.confirmed_at tidak ditemukan.');

        // Verifikasi logika DP mengurangi nilai efektif SO pada Skenario b (TC-D1-17-2)
        $res = CreditExposureService::computeCreditDecision('25000000', '0', '22395324', '28046600', '25441924');
        $this->assertSame('2604676.00', $res['effective_order_amount'], 'Nilai efektif SO harus dikurangi DP terkonfirmasi.');
        $this->assertSame('0.00', $res['shortage_amount'], 'Kekurangan limit setelah DP harus 0.');
        $this->assertFalse($res['exceeds_limit'], 'SO setelah DP harus siap dilanjutkan (tidak melebihi limit).');

        // Jika ada data CONFIRMED DP nyata di DB, pastikan kolom auditnya lengkap
        $dp = $this->db()->table('payment_confirmations')
            ->where('payment_type', 'DP')
            ->where('status', 'CONFIRMED')
            ->get()
            ->getResultArray();
        foreach ($dp as $row) {
            $this->assertNotEmpty($row['confirmed_by']);
            $this->assertNotEmpty($row['confirmed_at']);
        }
    }
}

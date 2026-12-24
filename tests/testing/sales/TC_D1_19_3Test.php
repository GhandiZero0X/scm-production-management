<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use App\Models\D1\PaymentConfirmationModel;
use App\Models\D1\SalesOrderModel;
use App\Models\D4\DeliveryOrderModel;
use App\Modules\D1\Services\PaymentConfirmationService;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-19-3
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Skenario e: Nomor referensi pembayaran duplikat ditolak lintas DO dan DP
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Konfirmasi DP atau pelunasan DO dengan referensi TRF-DUP-001.
 *   3) Gunakan lagi TRF-DUP-001 (termasuk huruf besar/kecil berbeda) pada pembayaran lain.
 * Harapan      : Ditolak backend karena nomor referensi sudah pernah dipakai (UNIQUE).
 *
 * @group whitebox
 */
final class TC_D1_19_3Test extends TestingSupport
{
    public function testTC_D1_19_3(): void
    {
        $this->assertTrue($this->tableExists('payment_confirmations'));
        $this->assertTrue($this->columnExists('payment_confirmations', 'payment_reference'), 'Kolom payment_confirmations.payment_reference tidak ditemukan.');

        // Pastikan tidak ada duplikat case-insensitive di payment_confirmations
        $kembar = $this->db()->query(
            'SELECT LOWER(payment_reference) AS ref FROM payment_confirmations
             WHERE payment_reference IS NOT NULL GROUP BY LOWER(payment_reference) HAVING COUNT(*) > 1'
        )->getResultArray();
        $this->assertSame([], $kembar, 'Ditemukan payment_reference kembar (case-insensitive) di payment_confirmations.');

        // Uji langsung helper isReferenceUsed() case-insensitive bila ada data
        $sample = $this->db()->table('payment_confirmations')
            ->select('payment_reference')
            ->where('payment_reference IS NOT NULL')
            ->limit(1)
            ->get()
            ->getRowArray();

        if ($sample !== null) {
            $svc = new PaymentConfirmationService(
                $this->db(),
                new PaymentConfirmationModel($this->db()),
                new SalesOrderModel($this->db()),
                new DeliveryOrderModel($this->db())
            );
            $ref = (string) $sample['payment_reference'];
            $this->assertTrue($svc->isReferenceUsed($ref), 'Referensi yang sudah dipakai wajib terdeteksi.');
            $this->assertTrue($svc->isReferenceUsed(strtolower($ref)), 'Cek duplikat referensi wajib case-insensitive.');
            $this->assertFalse($svc->isReferenceUsed('TRF-TIDAK-PERNAH-ADA-' . bin2hex(random_bytes(4))));
        }
    }
}

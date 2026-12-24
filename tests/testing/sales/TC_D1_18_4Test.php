<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-18-4
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Refund DP saat Draft SO ber-DP dibatalkan
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Pada Draft SO yang sudah memiliki DP CONFIRMED, klik Refund DP.
 *   3) Periksa payment_confirmations, sales_orders, dan audit log.
 *   4) Login sebagai Manager SO, buka Log Viewer, cek catatannya.
 * Harapan      : Status pembayaran menjadi REFUNDED, refunded_by/at terisi, guarantee_status = DIKEMBALIKAN, dan event PAYMENT_DP_REFUNDED tercatat di log.
 *
 * @group whitebox
 */
final class TC_D1_18_4Test extends TestingSupport
{
    public function testTC_D1_18_4(): void
    {
        $this->assertTrue($this->tableExists('payment_confirmations'));
        $this->assertTrue($this->columnExists('payment_confirmations', 'status'), 'Kolom payment_confirmations.status tidak ditemukan.');
        $this->assertTrue($this->columnExists('payment_confirmations', 'refunded_by'), 'Kolom payment_confirmations.refunded_by tidak ditemukan.');
        $this->assertTrue($this->columnExists('payment_confirmations', 'refunded_at'), 'Kolom payment_confirmations.refunded_at tidak ditemukan.');
        $this->assertTrue($this->tableExists('sales_orders'));
        $this->assertTrue($this->columnExists('sales_orders', 'guarantee_status'), 'Kolom sales_orders.guarantee_status tidak ditemukan.');

        $refund = $this->db()->table('payment_confirmations')->where('status', 'REFUNDED')
            ->get()->getResultArray();
        if ($refund === []) {
            $this->markTestSkipped('Data uji belum ada: lakukan Refund DP.');
        }

        foreach ($refund as $row) {
            $this->assertNotEmpty($row['refunded_by']);
            $this->assertNotEmpty($row['refunded_at']);
        }

        $jumlah = $this->db()->table('sales_orders')->where('guarantee_status', 'DIKEMBALIKAN')
            ->countAllResults();
        $this->assertGreaterThan(0, $jumlah, 'guarantee_status DIKEMBALIKAN tidak ditemukan.');

        $jumlah = $this->db()->table('master_log_activities')->where('action', 'PAYMENT_DP_REFUNDED')
            ->countAllResults();
        $this->assertGreaterThan(0, $jumlah, 'Event PAYMENT_DP_REFUNDED belum tercatat di log.');
    }
}

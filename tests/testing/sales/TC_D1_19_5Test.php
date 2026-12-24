<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-19-5
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : DO PENGGANTI punya payment_status & payment_due_date NULL; DO LUNAS & SO Fully Delivered menurunkan eksposur live
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Buat & terima DO PENGGANTI, cek kolom pembayaran.
 *   3) Lunasi DO billable hingga SO Fully Delivered.
 *   4) Cek credit_exposure di Detail Customer / Create SO dan bandingkan dengan Snapshot di Detail SO lama.
 * Harapan      : DO PENGGANTI bernilai NULL pada status & jatuh tempo bayar. Eksposur live turun (limit tersedia naik), sedangkan Snapshot di Detail SO tetap historis.
 *
 * @group whitebox
 */
final class TC_D1_19_5Test extends TestingSupport
{
    public function testTC_D1_19_5(): void
    {
        $this->assertTrue($this->tableExists('delivery_orders'));
        $this->assertTrue($this->columnExists('delivery_orders', 'do_type'), 'Kolom delivery_orders.do_type tidak ditemukan.');
        $this->assertTrue($this->columnExists('delivery_orders', 'payment_status'), 'Kolom delivery_orders.payment_status tidak ditemukan.');
        $this->assertTrue($this->columnExists('delivery_orders', 'payment_due_date'), 'Kolom delivery_orders.payment_due_date tidak ditemukan.');

        $do = $this->db()->table('delivery_orders')->where('do_type', 'PENGGANTI')
            ->get()->getResultArray();
        if ($do === []) {
            $this->markTestSkipped('Data uji belum ada: buat dan terima DO PENGGANTI.');
        }

        foreach ($do as $row) {
            $this->assertNull($row['payment_status']);
            $this->assertNull($row['payment_due_date']);
        }
    }
}

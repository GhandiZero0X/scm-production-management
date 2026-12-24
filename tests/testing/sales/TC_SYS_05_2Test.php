<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-05-2
 * Tipe Uji     : White Box
 * Alat Uji     : Postman & pgAdmin (PostgreSQL)
 * Skenario     : Dua pembuatan dokumen bersamaan tidak menghasilkan nomor kembar
 * Langkah Uji  :
 *   1) Dua pengguna (atau dua request paralel) menyimpan dokumen sejenis pada waktu yang sama.
 * Harapan      : Kedua dokumen tersimpan dengan nomor berbeda; tidak ada nomor kembar.
 *
 * @group whitebox
 */
final class TC_SYS_05_2Test extends TestingSupport
{
    public function testTC_SYS_05_2(): void
    {
        $this->assertTrue($this->tableExists('sales_orders'));
        $this->assertTrue($this->columnExists('sales_orders', 'so_number'), 'Kolom sales_orders.so_number tidak ditemukan.');

        $so = $this->db()->table('sales_orders')->limit(2)
            ->get()->getResultArray();
        if ($so === []) {
            $this->markTestSkipped('Data uji belum ada: buat minimal dua SO secara paralel.');
        }

        $kembar = $this->db()->table('sales_orders')
            ->select('so_number')
            ->groupBy('so_number')
            ->having('COUNT(*) >', 1)
            ->get()->getResultArray();
        $this->assertSame([], $kembar, 'Ditemukan so_number kembar di sales_orders.');
    }
}

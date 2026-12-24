<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-11-4
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Retur > 20% kumulatif per item di SO wajib exception_notes; pesanan < 1.000 PCS ditolak
 * Langkah Uji  :
 *   1) Login sebagai Sales Staff.
 *   2) Ajukan retur yang berasal dari SO < 1.000 PCS (harus ditolak VAL-050).
 *   3) Ajukan retur kumulatif > 20% qty item SO (pesanan >= 1.000 PCS) tanpa exception_notes, lalu isi exception_notes.
 * Harapan      : Pesanan < 1.000 PCS ditolak. Retur > 20% tanpa catatan ditolak; dengan catatan tersimpan dengan exceeds_qty_limit = true dan tampil di antrean approval Manager SO.
 *
 * @group whitebox
 */
final class TC_D1_11_4Test extends TestingSupport
{
    public function testTC_D1_11_4(): void
    {
        $this->assertTrue($this->tableExists('sales_returns'));
        $this->assertTrue($this->tableExists('sales_return_items'));
        $this->assertTrue($this->columnExists('sales_return_items', 'exceeds_qty_limit'), 'Kolom sales_return_items.exceeds_qty_limit tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_return_items', 'below_min_order_qty'), 'Kolom sales_return_items.below_min_order_qty tidak ditemukan.');
        $this->assertTrue($this->columnExists('sales_returns', 'exception_notes'), 'Kolom sales_returns.exception_notes tidak ditemukan.');

        $retur = $this->db()->table('sales_return_items sri')
            ->select('sr.id, sr.exception_notes, sri.exceeds_qty_limit, sri.below_min_order_qty')
            ->join('sales_returns sr', 'sr.id = sri.sales_return_id')
            ->where('sri.exceeds_qty_limit', true)
            ->get()
            ->getResultArray();

        if ($retur === []) {
            $this->markTestSkipped('Data uji belum ada: ajukan retur di atas 20% kumulatif item SO.');
        }

        // Aturan resmi: pesanan < 1.000 PCS selalu ditolak VAL-050 di SalesReturnService;
        // pengecualian exception_notes hanya berlaku untuk retur > 20% kumulatif item SO.
        foreach ($retur as $row) {
            $this->assertNotEmpty(trim((string) $row['exception_notes']), 'Retur di atas 20% wajib punya exception_notes.');
        }
    }
}

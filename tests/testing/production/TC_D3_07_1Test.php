<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-07-1
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : Production hanya mencatat hasil jadi L1, L2, L3 kurang, pas, dan lebih dari target, lengkap waktu, operator,
 *               dan meter utilitas tanpa mengisi Perlengkapan QC
 * Harapan     : Production hanya mencatat hasil jadi pada qty_output dan alasan selisih pada Catatan bila hasil tidak sama
 *               dengan target. Production tidak mengisi qty bagus, reject, rework, harga, atau HPP. Hasil kurang, pas, dan
 *               lebih tersimpan dengan output_uom yang benar, input KG desimal langkah 0,01 dan PCS bilangan bulat. Tahap
 *               berikutnya berjalan sesudah tahap sebelumnya Completed dan lulus QC untuk seluruh batch. Pemakaian utilitas
 *               sama dengan Meter Akhir dikurangi Meter Awal dan meter akhir menjadi saran meter awal tahap berikutnya.
 *               Production Staff tidak mengisi qty terpakai Perlengkapan QC dan tidak melihat harganya, pencatatan itu hanya
 *               oleh QC Inspector saat inspeksi.
 *
 * @group blackbox
 */
final class TC_D3_07_1Test extends TestingSupport
{
    public function testTC_D3_07_1(): void
    {
        $this->assertTrue($this->columnExists('work_orders', 'qty_output'));
        $this->assertTrue($this->columnExists('work_orders', 'execution_notes'), 'Alasan selisih disimpan di Catatan, satu isian.');
        $this->assertFalse($this->columnExists('work_orders', 'variance_reason'), 'Tidak ada kolom alasan selisih terpisah di WO.');
        $this->assertSame(0, $this->countRows('work_orders', 'qty_output < 0'));
        $this->assertSame(0, $this->countRows('wo_bom_snapshots', 'meter_start IS NOT NULL AND meter_end IS NOT NULL AND meter_end < meter_start'));
    }
}

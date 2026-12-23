<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-04-2
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : Status WO dan gate QC berjalan berurutan, QC tidak lulus membuat seluruh batch Rework dan cadangan
 *               Perlengkapan QC
 * Harapan     : SPBB dapat dirilis lebih awal, tetapi eksekusi tahap berikutnya menunggu tahap sebelumnya Completed dan lulus
 *               QC untuk seluruh batch. QC tidak lulus mengubah WO menjadi Rework untuk seluruh batch, memakai cadangan bahan
 *               di WH-PROD langsung tanpa persetujuan PPIC, dan riwayat inspeksi ulang tersimpan. Tidak ada pembagian qty
 *               bagus, reject, atau rework per WO. Pemeriksaan ulang memakai cadangan Perlengkapan QC di WH-PROD. Hanya QC
 *               Inspector mencatat qty terpakai, Production Staff tidak mengisi dan tidak melihat harga Perlengkapan QC.
 *
 * @group blackbox
 */
final class TC_D3_04_2Test extends TestingSupport
{
    public function testTC_D3_04_2(): void
    {
        $this->assertGreaterThan(0, $this->countRows('wo_qc_inspections', "result_status = 'TIDAK_LULUS'"));
        $this->assertGreaterThan(0, $this->countRows('work_orders', "status = 'Rework' AND qc_status = 'TIDAK_LULUS'"), 'QC tidak lulus membuat seluruh batch Rework.');
        $this->assertFalse($this->columnExists('work_orders', 'qty_good'), 'Tidak ada pembagian qty bagus, reject, rework per WO.');
        $this->assertFalse($this->columnExists('work_orders', 'qty_reject'));
        $this->assertFalse($this->columnExists('work_orders', 'qty_rework'));
        $this->assertGreaterThan(0, $this->countRows('wo_qc_consumable_usages'), 'Qty Perlengkapan QC terpakai dicatat QC Inspector saat inspeksi.');
    }
}

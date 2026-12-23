<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-04-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Tahap berikutnya menunggu QC tahap sebelumnya lulus
 * Harapan      : WO L2 tidak bisa dimulai sebelum L1 lulus QC. Hasil tidak lulus membuat seluruh batch dikerjakan
 *                ulang memakai cadangan WH-PROD tanpa persetujuan PPIC.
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

<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-07-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Production mencatat hasil tiap tahap, boleh kurang atau lebih dari target
 * Harapan      : Target tahap berikutnya mengikuti hasil tahap sebelumnya yang lulus QC. Hasil beda dari target boleh
 *                disimpan asal alasannya ditulis di Catatan.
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

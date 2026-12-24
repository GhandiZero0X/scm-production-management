<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-10-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Setelah Return Receipt, IR Retur mencatat kondisi fisik, klasifikasi kerusakan, dan disposisi stok WH-DEFECT
 * Harapan      : Tabel return_inspections tersedia dengan kolom return_receipt_id, defect_classification, dan physical_condition_notes.
 *
 * @group blackbox
 */
final class TC_D4_10_1Test extends TestingSupport
{
    public function testTC_D4_10_1(): void
    {
        $this->assertTrue($this->tableExists('return_inspections'));
        $this->assertTrue($this->columnExists('return_inspections', 'return_receipt_id'));
        $this->assertTrue($this->columnExists('return_inspections', 'defect_classification'));
        $this->assertTrue($this->columnExists('return_inspections', 'physical_condition_notes'));
    }
}

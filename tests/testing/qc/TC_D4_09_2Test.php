<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-09-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Barang defect: QC menetapkan Verified Defect dengan hasil pemeriksaan untuk ACC Manager SO
 * Harapan      : Kolom qc_verification_notes, qc_verified_by, dan qc_verified_at tersedia pada sales_returns.
 *
 * @group blackbox
 */
final class TC_D4_09_2Test extends TestingSupport
{
    public function testTC_D4_09_2(): void
    {
        $this->assertTrue($this->columnExists('sales_returns', 'qc_verification_notes'));
        $this->assertTrue($this->columnExists('sales_returns', 'qc_verified_by'));
        $this->assertTrue($this->columnExists('sales_returns', 'qc_verified_at'));
    }
}

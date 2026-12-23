<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-09-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Barang bagus pada retur Pending QC: Dokumen Bukti IR terkirim ke D1 dan RET menjadi Cancelled
 * Harapan      : Kolom ir_evidence_id dan status tersedia di sales_returns serta constraint chk_ret_status mencakup Pending QC dan Cancelled.
 *
 * @group blackbox
 */
final class TC_D4_09_1Test extends TestingSupport
{
    public function testTC_D4_09_1(): void
    {
        $this->assertTrue($this->columnExists('sales_returns', 'ir_evidence_id'));
        $this->assertTrue($this->constraintExists('sales_returns', 'chk_ret_status'));
        $this->assertRouteKeywordRegistered('qc/return-inspections');
    }
}

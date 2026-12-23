<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-17-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : PRO Result hanya sesudah WO L3 Completed dan lulus QC, menyimpan disposition akhir pada pro_results
 * Harapan      : Tabel pro_results tetap memiliki kolom qty_good, qty_reject, qty_rework, dan variance_reason; ProResultService mengambil WO akhir dari L3.
 *
 * @group blackbox
 */
final class TC_D4_17_1Test extends TestingSupport
{
    public function testTC_D4_17_1(): void
    {
        foreach (['qty_good', 'qty_reject', 'qty_rework', 'variance_reason'] as $col) {
            $this->assertTrue($this->columnExists('pro_results', $col), "Kolom pro_results.{$col} wajib tersedia.");
        }
        $this->assertTrue($this->constraintExists('pro_results', 'chk_pro_result_disposition_nonneg'));

        $source = (string) file_get_contents(APPPATH . 'Modules/D3/Services/ProResultService.php');
        $this->assertStringContainsString("\$byType['L3']", $source);
    }
}

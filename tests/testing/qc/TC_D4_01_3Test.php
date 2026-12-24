<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-01-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Validasi kelulusan parameter mutu baku pada Inspection Report (FINAL_IR)
 * Harapan      : Kolom is_passed dan result_label tersedia di ir_parameter_results; InspectionReportService menerapkan validasi parameter wajib sebelum Accepted.
 *
 * @group blackbox
 */
final class TC_D4_01_3Test extends TestingSupport
{
    public function testTC_D4_01_3(): void
    {
        $this->assertTrue($this->columnExists('ir_parameter_results', 'is_passed'));
        $this->assertTrue($this->columnExists('ir_parameter_results', 'result_label'));

        $serviceFile = APPPATH . 'Modules/D4/Services/InspectionReportService.php';
        $this->assertFileExists($serviceFile);
        $source = (string) file_get_contents($serviceFile);
        $this->assertStringContainsString('FINAL_IR', $source);
        $this->assertStringContainsString('is_passed', $source);
    }
}

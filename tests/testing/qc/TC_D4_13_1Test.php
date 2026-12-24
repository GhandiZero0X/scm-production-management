<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-13-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web), Excel & PDF Viewer
 * Skenario     : QC Inspector ekspor Daftar IR/QCI/IRR ke PDF & Excel (.xlsx) serta cetak dokumen individual dengan QR tanda tangan resmi
 * Harapan      : Route ekspor Excel (.xlsx) dan cetak individual IR, QCI, dan IRR terdaftar; seluruh view print/PDF memanggil DocumentQrSignatureService::renderPdfSignatureHtml().
 *
 * @group blackbox
 */
final class TC_D4_13_1Test extends TestingSupport
{
    public function testTC_D4_13_1(): void
    {
        $this->assertRouteKeywordRegistered('qc/inspection-reports/export/xlsx');
        $this->assertRouteKeywordRegistered('qc/line-inspections/export/xlsx');
        $this->assertRouteKeywordRegistered('qc/return-inspections/export/xlsx');

        $views = [
            APPPATH . 'Views/qc/inspection_reports/print.php',
            APPPATH . 'Views/qc/inspection_reports/pdf_detail.php',
            APPPATH . 'Views/qc/line_inspections/print.php',
            APPPATH . 'Views/qc/line_inspections/pdf_detail.php',
            APPPATH . 'Views/qc/return_inspections/print.php',
            APPPATH . 'Views/qc/return_inspections/pdf_detail.php',
        ];
        foreach ($views as $viewPath) {
            $this->assertFileExists($viewPath);
            $content = (string) file_get_contents($viewPath);
            $this->assertStringContainsString('DocumentQrSignatureService::renderPdfSignatureHtml', $content);
        }

        // Pastikan inspector_id tersedia pada QcLineInspectionService::getHistoryList()
        $qciSvc = (string) file_get_contents(APPPATH . 'Modules/D4/Services/QcLineInspectionService.php');
        $this->assertStringContainsString("'inspector_id'      => (int) (\$row['inspector_id'] ?? 0)", $qciSvc);
    }
}

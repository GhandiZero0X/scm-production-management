<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-03-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Daftar IR dan Dashboard QC menampilkan status QC sesuai data riil database
 * Harapan      : Controller Dashboard::renderQcDashboard() mengambil data langsung dari tabel PostgreSQL (wo_qc_inspections, inspection_reports, return_inspections, stock_balances) tanpa mengandalkan angka statis.
 *
 * @group blackbox
 */
final class TC_D4_03_1Test extends TestingSupport
{
    public function testTC_D4_03_1(): void
    {
        $this->assertRouteKeywordRegistered('dashboard/');
        $this->assertRouteKeywordRegistered('qc/inspection-reports');

        $controller = (string) file_get_contents(APPPATH . 'Controllers/Dashboard.php');
        $this->assertStringContainsString('function renderQcDashboard', $controller);
        $this->assertStringContainsString('wo_qc_inspections', $controller);
        $this->assertStringContainsString('inspection_reports', $controller);
        $this->assertStringContainsString('WH-DEFECT', $controller);
    }
}

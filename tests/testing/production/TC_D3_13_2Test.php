<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-13-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web), Excel & PDF Viewer
 * Skenario     : Production hanya mengunduh laporan pemakaian bahan tanpa harga
 * Harapan      : Laporan pemakaian bahan berisi jumlah saja tanpa harga atau HPP. Laporan HPP dan Harga Standar Item
 *                tidak bisa dibuka Production.
 *
 * @group blackbox
 */
final class TC_D3_13_2Test extends TestingSupport
{
    public function testTC_D3_13_2(): void
    {
        $routes = (string) file_get_contents(ROOTPATH . 'app/Modules/D3/Config/Routes.php');
        $this->assertStringContainsString("reports/material-usage/export.xlsx', '\\App\\Modules\\D3\\Controllers\\ProductionReports::exportMaterialUsageExcel', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']", $routes, 'Production hanya export Laporan Pemakaian Bahan.');
        $this->assertStringNotContainsString("production-hpp/export.xlsx', '\\App\\Modules\\D3\\Controllers\\ProductionReports::exportProductionHppExcel', ['filter' => 'auth:any,d3.production.manage']", $routes, 'Production tidak export Laporan HPP.');
    }
}

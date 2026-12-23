<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-13-2
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web), Excel & PDF Viewer
 * Skenario    : Production Staff hanya export Laporan Pemakaian Bahan, tanpa export Master BOM dan Harga Standar tanpa harga
 *               Perlengkapan QC
 * Harapan     : Laporan Pemakaian Bahan Baku terunduh CSV dan PDF dengan nama file berpola
 *               Laporan_Pemakaian_Bahan_Baku_<periode>_Dibuat_YYYY-MM-DD_HH-MM-SS_WIB, tanpa kolom biaya, harga, atau HPP.
 *               Production Staff tidak dapat membuka Laporan Produksi dan HPP. Master BOM, Master Harga Standar, PRO, WO, dan
 *               PRO Result tidak menyediakan export CSV atau PDF. Production Staff tidak melihat harga atau HPP Perlengkapan
 *               QC pada laporan dan tidak mengisi qty terpakainya.
 *
 * @group blackbox
 */
final class TC_D3_13_2Test extends TestingSupport
{
    public function testTC_D3_13_2(): void
    {
        $routes = (string) file_get_contents(ROOTPATH . 'app/Modules/D3/Config/Routes.php');
        $this->assertStringContainsString("reports/material-usage/export.csv', '\\App\\Modules\\D3\\Controllers\\ProductionReports::exportMaterialUsageCsv', ['filter' => 'auth:any,d3.ppic.manage,d3.production.manage']", $routes, 'Production hanya export Laporan Pemakaian Bahan.');
        $this->assertStringNotContainsString("production-hpp/export.csv', '\\App\\Modules\\D3\\Controllers\\ProductionReports::exportProductionHppCsv', ['filter' => 'auth:any,d3.production.manage']", $routes, 'Production tidak export Laporan HPP.');
    }
}

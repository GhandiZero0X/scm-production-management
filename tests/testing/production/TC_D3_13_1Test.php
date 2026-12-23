<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-13-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web), Excel & PDF Viewer
 * Skenario     : Export hanya ada di halaman laporan
 * Harapan      : Kedua laporan bisa diunduh dengan nama file memuat periode dan waktu dibuat. Halaman operasional
 *                tidak punya tombol export.
 *
 * @group blackbox
 */
final class TC_D3_13_1Test extends TestingSupport
{
    public function testTC_D3_13_1(): void
    {
        $this->assertRouteKeywordRegistered('reports/production-hpp/export.csv');
        $this->assertRouteKeywordRegistered('reports/production-hpp/export.pdf');
        $this->assertRouteKeywordRegistered('reports/material-usage/export.csv');
        $routes = (string) file_get_contents(ROOTPATH . 'app/Modules/D3/Config/Routes.php');
        $this->assertSame(4, substr_count($routes, '/export.'), 'Export D3 hanya empat route Laporan, tidak di halaman operasional.');
    }
}

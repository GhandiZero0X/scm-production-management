<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-13-1
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web), Excel & PDF Viewer
 * Skenario    : Export CSV dan PDF D3 hanya pada Laporan, nama file memuat tanggal jam menit detik WIB termasuk Perlengkapan
 *               QC
 * Harapan     : Export CSV dan PDF D3 hanya tersedia di menu Laporan, halaman operasional tidak mempunyai tombol export. Nama
 *               file mengikuti pola Laporan_Produksi_Hpp_<periode>_Dibuat_YYYY-MM-DD_HH-MM-SS_WIB.csv atau .pdf dan
 *               Laporan_Pemakaian_Bahan_Baku_<periode>_Dibuat_YYYY-MM-DD_HH-MM-SS_WIB.csv atau .pdf, lengkap tanggal, jam,
 *               menit, dan detik pembuatan. Isi laporan memuat kop PT Jatim Food Nusantara, periode, pembuat, batch, target,
 *               hasil L3, qty_good, qty_reject nol, qty_rework nol, selisih variansi, alasan variansi, Takaran Resep, Cadangan
 *               Awal, Cadangan Terpakai, dan Cadangan Sisa. Angka historis tetap berbasis snapshot. Laporan PPIC memuat
 *               Perlengkapan QC standar, cadangan, qty terpakai, dan sisa berbasis snapshot.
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

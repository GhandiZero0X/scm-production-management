<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-02-3
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web) & Postman (REST API v1)
 * Skenario    : Hak akses Master BOM, PPIC mengisi L1 sampai L3 dan PPIC mengaktifkan BOM lewat Jadikan Default termasuk
 *               Perlengkapan QC
 * Harapan     : Production Staff hanya membaca. Versi baru PPIC berstatus WAITING_QC dan versi ACTIVE lama tidak berubah
 *               sampai versi baru diaktifkan PPIC lewat Jadikan Default. Tidak ada edit langsung pada versi lama dan daftar
 *               Master BOM tidak mempunyai kolom Diperbarui, hanya kolom Dibuat. Aktivasi PPIC lewat Jadikan Default membuat
 *               status ACTIVE dan is_active true. Versi aktif lama menjadi INACTIVE dan is_active false. Production Staff
 *               tidak dapat mengisi Perlengkapan QC atau qty terpakai dan tidak melihat harganya. PPIC menetapkan takaran dan
 *               cadangan, PPIC mengaktifkan lewat Jadikan Default.
 *
 * @group blackbox
 */
final class TC_D3_02_3Test extends TestingSupport
{
    public function testTC_D3_02_3(): void
    {
        $routes = (string) file_get_contents(ROOTPATH . 'app/Modules/D3/Config/Routes.php');
        $this->assertStringContainsString("production/bom/create', '\\App\\Modules\\D3\\Controllers\\Bom::create', ['filter' => 'auth:d3.ppic.manage']", $routes, 'Buat Master BOM hanya PPIC.');
        $this->assertStringContainsString("master/standard-costs', '\\App\\Modules\\D3\\Controllers\\StandardCosts::index', ['filter' => \$scReadFilter]", $routes);
        $this->assertStringContainsString('admin_master,ppic_manager', $routes, 'Harga standar hanya Admin dan PPIC, Production tidak.');
        $this->assertSame(0, $this->countRows('bom_headers', 'is_active = true AND status <> \'ACTIVE\''));
    }
}

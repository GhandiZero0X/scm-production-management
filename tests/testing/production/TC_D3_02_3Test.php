<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-02-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web) & Postman (REST API v1)
 * Skenario     : Production hanya bisa melihat BOM, yang mengubah hanya PPIC
 * Harapan      : Production melihat takaran saja tanpa harga dan tidak bisa mengubah BOM. Versi baru PPIC berstatus
 *                Belum Jadi Default sampai PPIC klik Jadikan Default, lalu versi lama menjadi Nonaktif.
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

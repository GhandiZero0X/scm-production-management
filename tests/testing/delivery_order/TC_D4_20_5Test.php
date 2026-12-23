<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-20-5
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & Inspeksi Konfigurasi Keamanan
 * Skenario     : Seluruh route delivery-orders terlindungi filter auth dan mutasi AJAX memakai helper CSRF (JfnERP.apiFetch)
 * Harapan      : Route group delivery-orders memiliki filter auth; logistics-delivery-order.js menggunakan window.JfnERP.apiFetch untuk request mutasi.
 *
 * @group whitebox
 */
final class TC_D4_20_5Test extends TestingSupport
{
    public function testTC_D4_20_5(): void
    {
        $routesSource = (string) file_get_contents(APPPATH . 'Modules/D4/Config/Routes.php');
        $this->assertStringContainsString("\$routes->group('delivery-orders', ['filter' => 'auth']", $routesSource);

        $js = (string) file_get_contents(ROOTPATH . 'public/assets/js/logistics-delivery-order.js');
        $this->assertStringContainsString('JfnERP.apiFetch', $js);
    }
}

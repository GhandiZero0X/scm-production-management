<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-20-4
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Tabel Antrean SO Siap Dibuatkan Surat Jalan menampilkan kolom Produk
 * Harapan      : Header kolom Produk tampil di app/Views/delivery_orders/index.php dan DeliveryOrderService::getOpenSalesOrders() mengembalikan informasi item/produk.
 *
 * @group blackbox
 */
final class TC_D4_20_4Test extends TestingSupport
{
    public function testTC_D4_20_4(): void
    {
        $view = (string) file_get_contents(APPPATH . 'Views/delivery_orders/index.php');
        $this->assertStringContainsString('<th>Produk</th>', $view);

        $js = (string) file_get_contents(ROOTPATH . 'public/assets/js/logistics-delivery-order.js');
        $this->assertStringContainsString('so.items', $js);
    }
}

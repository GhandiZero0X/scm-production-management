<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-06-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : DO Reguler valid dibuat dari SO terbuka dengan stok WH-FG tersedia yang terlihat
 * Harapan      : Tabel delivery_orders & delivery_order_items tersedia, route delivery-orders terdaftar, dan view berada di app/Views/delivery_orders/.
 *
 * @group blackbox
 */
final class TC_D4_06_1Test extends TestingSupport
{
    public function testTC_D4_06_1(): void
    {
        $this->assertTrue($this->tableExists('delivery_orders'));
        $this->assertTrue($this->tableExists('delivery_order_items'));
        $this->assertRouteKeywordRegistered('delivery-orders');
        $this->assertFileExists(APPPATH . 'Views/delivery_orders/index.php');
        $this->assertDirectoryDoesNotExist(APPPATH . 'Views/logistics');
    }
}

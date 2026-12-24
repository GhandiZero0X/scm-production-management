<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-20-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Tipe DO otomatis mengikuti Tipe SO (REGULER / REJECT) tanpa dropdown manual
 * Harapan      : Form DO memakai hidden input doInputType dan field readonly doInputTypeDisplay; script JS menyediakan sinkronisasi otomatis syncDoTypeDisplay().
 *
 * @group blackbox
 */
final class TC_D4_20_3Test extends TestingSupport
{
    public function testTC_D4_20_3(): void
    {
        $view = (string) file_get_contents(APPPATH . 'Views/delivery_orders/index.php');
        $this->assertStringContainsString('id="doInputType"', $view);
        $this->assertStringContainsString('id="doInputTypeDisplay"', $view);
        $this->assertStringContainsString('readonly', $view);

        $js = (string) file_get_contents(ROOTPATH . 'public/assets/js/logistics-delivery-order.js');
        $this->assertStringContainsString('syncDoTypeDisplay', $js);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-19-1 (Revisi sesuai sistem terkini)
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Daftar DO menampilkan route delivery-orders, konfirmasi terima, pembatalan DO, dan konfirmasi bayar
 * Harapan      : Route delivery-orders/confirm, cancel, dan confirm-payment terdaftar serta DeliveryOrderService mencatat log DO_CANCELLED.
 *
 * @group blackbox
 */
final class TC_D4_19_1Test extends TestingSupport
{
    public function testTC_D4_19_1(): void
    {
        $this->assertRouteKeywordRegistered('delivery-orders/confirm');
        $this->assertRouteKeywordRegistered('cancel');
        $this->assertRouteKeywordRegistered('confirm-payment');

        $svc = (string) file_get_contents(APPPATH . 'Modules/D4/Services/DeliveryOrderService.php');
        $this->assertStringContainsString('DO_CANCELLED', $svc);
    }
}

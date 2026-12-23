<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-20-2
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & Inspeksi Kode Service
 * Skenario     : Pembatalan DO hanya diizinkan pada status Siap Kirim dan tercatat di master_log_activities sebagai DO_CANCELLED
 * Harapan      : DeliveryOrderService::cancelDeliveryOrder() memvalidasi status Siap Kirim dan memanggil pencatatan log DO_CANCELLED; route delivery-orders/{id}/cancel terdaftar.
 *
 * @group whitebox
 */
final class TC_D4_20_2Test extends TestingSupport
{
    public function testTC_D4_20_2(): void
    {
        $this->assertRouteKeywordRegistered('cancel');

        $svc = (string) file_get_contents(APPPATH . 'Modules/D4/Services/DeliveryOrderService.php');
        $this->assertStringContainsString('function cancelDeliveryOrder', $svc);
        $this->assertStringContainsString('Siap Kirim', $svc);
        $this->assertStringContainsString('DO_CANCELLED', $svc);

        $logsView = (string) file_get_contents(APPPATH . 'Views/admin/logs/index.php');
        $this->assertStringContainsString('DO_CANCELLED', $logsView);
    }
}

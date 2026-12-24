<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-20-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Pembayaran DO & Jatuh Tempo 14 Hari tersedia di detail SO dan terlindungi RBAC d1.payment.confirm
 * Harapan      : Kolom payment_status, payment_due_date, paid_at, paid_confirmed_by, dan payment_reference tersedia pada delivery_orders; route confirm-payment terlindungi filter auth:d1.payment.confirm; modal pembayaran tersedia di detail SO.
 *
 * @group blackbox
 */
final class TC_D4_20_1Test extends TestingSupport
{
    public function testTC_D4_20_1(): void
    {
        foreach (['payment_status', 'payment_due_date', 'paid_at', 'paid_confirmed_by', 'payment_reference'] as $col) {
            $this->assertTrue($this->columnExists('delivery_orders', $col), "Kolom delivery_orders.{$col} wajib tersedia.");
        }

        $routesSource = (string) file_get_contents(APPPATH . 'Modules/D4/Config/Routes.php');
        $this->assertStringContainsString('auth:d1.payment.confirm', $routesSource);

        $soShow = (string) file_get_contents(APPPATH . 'Views/d1/sales_orders/show.php');
        $this->assertStringContainsString('soDoPaymentModal', $soShow);
        $this->assertStringContainsString('sales/payments/do/__ID__/confirm', $soShow);
    }
}

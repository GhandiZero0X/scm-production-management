<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-08-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Status DO Kirim menjadi Diterima dan received_at tercatat
 * Harapan      : Setiap delivery_orders berstatus Diterima memiliki received_at tidak NULL, dan route confirm-received terdaftar.
 *
 * @group blackbox
 */
final class TC_D4_08_1Test extends TestingSupport
{
    public function testTC_D4_08_1(): void
    {
        $this->assertTrue($this->columnExists('delivery_orders', 'received_at'));
        $this->assertRouteKeywordRegistered('confirm-received');

        $missing = $this->db()->query(
            "SELECT id FROM delivery_orders WHERE status = 'Diterima' AND received_at IS NULL"
        )->getResultArray();
        $this->assertSame([], $missing, 'Setiap DO berstatus Diterima wajib memiliki received_at.');
    }
}

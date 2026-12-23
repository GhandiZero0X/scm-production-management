<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-06-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Qty DO <= 0 ditolak
 * Harapan      : Tidak ada baris delivery_order_items dengan qty_delivered <= 0 atau qty_delivered_base <= 0.
 *
 * @group blackbox
 */
final class TC_D4_06_3Test extends TestingSupport
{
    public function testTC_D4_06_3(): void
    {
        $invalid = $this->db()->query(
            'SELECT id FROM delivery_order_items WHERE qty_delivered <= 0 OR qty_delivered_base <= 0'
        )->getResultArray();
        $this->assertSame([], $invalid, 'Qty pada delivery_order_items wajib lebih dari 0.');
    }
}

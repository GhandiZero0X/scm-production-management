<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-11-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : DO Pengganti (ref: sales_return_id) terbit tanpa tagihan baru (is_billable = false)
 * Harapan      : Setiap delivery_orders bertipe PENGGANTI wajib memiliki sales_return_id dan is_billable = false.
 *
 * @group blackbox
 */
final class TC_D4_11_1Test extends TestingSupport
{
    public function testTC_D4_11_1(): void
    {
        $this->assertTrue($this->columnExists('delivery_orders', 'sales_return_id'));
        $this->assertTrue($this->columnExists('delivery_orders', 'is_billable'));

        $invalid = $this->db()->query(
            "SELECT id FROM delivery_orders WHERE do_type = 'PENGGANTI' AND (sales_return_id IS NULL OR is_billable IS TRUE)"
        )->getResultArray();
        $this->assertSame([], $invalid, 'DO Pengganti wajib mengacu ke sales_return_id dan is_billable = false.');
    }
}

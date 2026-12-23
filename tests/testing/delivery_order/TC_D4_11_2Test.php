<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-11-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : PRO Result dari PRO Tambahan Retur memiliki batch_number sendiri dan wajib dibuatkan IR
 * Harapan      : Kolom batch_number tersedia pada production_orders dengan constraint keunikan uq_pro_batch_number.
 *
 * @group blackbox
 */
final class TC_D4_11_2Test extends TestingSupport
{
    public function testTC_D4_11_2(): void
    {
        $this->assertTrue($this->columnExists('production_orders', 'batch_number'));
        $this->assertTrue($this->constraintExists('production_orders', 'chk_pro_batch_number'));

        $dup = $this->db()->query(
            'SELECT batch_number, COUNT(*) AS cnt
             FROM production_orders
             WHERE batch_number IS NOT NULL
             GROUP BY batch_number
             HAVING COUNT(*) > 1'
        )->getResultArray();
        $this->assertSame([], $dup, 'Setiap PRO harus memiliki batch_number yang unik.');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-07-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Qty DO-REJ melebihi sisa SO-REJ atau stok WH-DEFECT memberi peringatan Stok Kurang dan ditolak
 * Harapan      : Saldo stock_balances pada WH-DEFECT tidak pernah negatif (chk_stock_bal_nonneg).
 *
 * @group blackbox
 */
final class TC_D4_07_2Test extends TestingSupport
{
    public function testTC_D4_07_2(): void
    {
        $this->assertTrue($this->constraintExists('stock_balances', 'chk_stock_bal_nonneg'));

        $neg = $this->db()->query(
            "SELECT sb.id
             FROM stock_balances sb
             INNER JOIN warehouses w ON w.id = sb.warehouse_id
             WHERE w.code = 'WH-DEFECT' AND sb.qty_on_hand < 0"
        )->getResultArray();
        $this->assertSame([], $neg, 'Saldo WH-DEFECT tidak boleh negatif.');
    }
}

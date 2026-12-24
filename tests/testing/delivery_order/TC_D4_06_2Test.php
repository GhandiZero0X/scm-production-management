<?php

declare(strict_types=1);

namespace Tests\Testing\DeliveryOrder;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-06-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Qty DO melebihi sisa SO atau stok WH-FG memberi peringatan Stok Kurang dan ditolak
 * Harapan      : Tidak ada sales_order_items dengan qty_delivered > qty_ordered atau qty_delivered_base > qty_ordered_base.
 *
 * @group blackbox
 */
final class TC_D4_06_2Test extends TestingSupport
{
    public function testTC_D4_06_2(): void
    {
        $this->assertTrue($this->constraintExists('sales_order_items', 'chk_soi_qty_del'));
        $this->assertTrue($this->constraintExists('sales_order_items', 'chk_soi_qty_del_base'));

        $over = $this->db()->query(
            'SELECT id FROM sales_order_items WHERE qty_delivered > qty_ordered OR qty_delivered_base > qty_ordered_base'
        )->getResultArray();
        $this->assertSame([], $over, 'Qty terkirim tidak boleh melebihi qty pesanan SO.');
    }
}

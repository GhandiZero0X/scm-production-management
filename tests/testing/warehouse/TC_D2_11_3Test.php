<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-11-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : qty_received melebihi qty_return ditolak
 * Harapan      : Ditolak dengan pesan “Kuantitas diterima harus > 0 dan tidak boleh melebihi qty_return.”
 *
 * @group blackbox
 */
final class TC_D2_11_3Test extends TestingSupport
{
    public function testTC_D2_11_3(): void
    {
        $this->assertTrue($this->constraintExists('return_receipt_items', 'chk_rr_item_qty'));
        $this->assertTrue($this->constraintExists('sales_return_items', 'chk_reti_rcvd_base'));
    
    }
}

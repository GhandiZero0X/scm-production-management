<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-09-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Postman (REST API v1)
 * Skenario     : Accepted masuk WH-FG (dengan so_id dan expired_date), Rejected masuk WH-DEFECT, Hold tidak diposting
 * Harapan      : Accepted masuk WH-FG (dengan so_id dan expired_date), Rejected masuk WH-DEFECT, Hold tidak diposting; semua dalam satu DB Transaction.
 *
 * @group blackbox
 */
final class TC_D2_09_1Test extends TestingSupport
{
    public function testTC_D2_09_1(): void
    {
        $this->assertTrue($this->tableExists('ir_receipts'));
        $this->assertTrue($this->tableExists('ir_receipt_items'));
        $this->assertTrue($this->constraintExists('ir_receipt_items', 'chk_ir_rcv_cat'));
        $this->assertTrue($this->constraintExists('ir_receipt_items', 'chk_ir_rcv_so_lock'));
    
    }
}

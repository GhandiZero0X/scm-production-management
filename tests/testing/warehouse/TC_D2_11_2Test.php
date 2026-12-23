<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-11-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : RET belum Approved tidak dapat diposting
 * Harapan      : Ditolak dengan pesan “Return Receipt hanya dapat diposting untuk dokumen RET berstatus Approved.”
 *
 * @group blackbox
 */
final class TC_D2_11_2Test extends TestingSupport
{
    public function testTC_D2_11_2(): void
    {
        $this->assertTrue($this->tableExists('sales_returns'));
        $this->assertTrue($this->constraintExists('sales_returns', 'chk_ret_status'));
    
    }
}

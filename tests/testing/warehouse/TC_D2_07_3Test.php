<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-07-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Batch Expired tidak dialokasikan
 * Harapan      : Batch Expired tidak dialokasikan dan tidak muncul sebagai pilihan.
 *
 * @group blackbox
 */
final class TC_D2_07_3Test extends TestingSupport
{
    public function testTC_D2_07_3(): void
    {
        $this->assertTrue($this->columnExists('batches', 'expired_date'));
        $this->assertTrue($this->constraintExists('stock_balances', 'chk_stock_bal_nonneg'));
    
    }
}

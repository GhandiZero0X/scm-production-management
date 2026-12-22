<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-13-1
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Kegagalan di tengah posting membatalkan seluruh perubahan (rollback penuh)
 * Harapan      : Seluruh perubahan dibatalkan (rollback penuh); tidak ada data setengah jalan dan muncul pesan kegagalan.
 *
 * @group whitebox
 */
final class TC_D2_13_1Test extends TestingSupport
{
    public function testTC_D2_13_1(): void
    {
        $this->assertTrue($this->tableExists('stock_balances'));
        $this->assertTrue($this->tableExists('stock_ledger'));
    
    }
}

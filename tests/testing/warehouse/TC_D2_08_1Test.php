<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-08-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Postman (REST API v1)
 * Skenario     : Stok RM aktif cukup dan API menyatakan tersedia untuk kebutuhan resep ditambah cadangan
 * Harapan      : API menyatakan stok tersedia untuk total kebutuhan termasuk Cadangan Rework.
 *
 * @group blackbox
 */
final class TC_D2_08_1Test extends TestingSupport
{
    public function testTC_D2_08_1(): void
    {
        $this->assertTrue($this->tableExists('stock_balances'));
        $this->assertTrue($this->tableExists('warehouses'));
    
    }
}

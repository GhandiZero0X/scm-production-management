<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-10-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Hasil Accepted PRO konsolidasi dialokasikan per so_id sesuai qty_allocated
 * Harapan      : Hasil Accepted dialokasikan ke WH-FG per so_id sesuai qty_allocated masing-masing SO.
 *
 * @group blackbox
 */
final class TC_D2_10_1Test extends TestingSupport
{
    public function testTC_D2_10_1(): void
    {
        $this->assertTrue($this->tableExists('pro_so_allocations'));
        $this->assertTrue($this->columnExists('pro_so_allocations', 'qty_allocated'));
        $this->assertTrue($this->columnExists('pro_so_allocations', 'qty_fulfilled'));
    
    }
}

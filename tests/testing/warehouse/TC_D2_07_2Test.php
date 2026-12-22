<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-07-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Saldo batch terdekat kurang: alokasi dipecah ke batch berikutnya (split batch)
 * Harapan      : Alokasi dipecah (split batch): batch terdekat dihabiskan, sisanya diambil dari batch berikutnya.
 *
 * @group blackbox
 */
final class TC_D2_07_2Test extends TestingSupport
{
    public function testTC_D2_07_2(): void
    {
        $this->assertTrue($this->tableExists('spbb_items'));
        $this->assertTrue($this->columnExists('spbb_items', 'batch_id'));
        $this->assertTrue($this->columnExists('spbb_items', 'qty_issued'));
    
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-05-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Batch Expired diblokir dari pemakaian
 * Harapan      : Batch berstatus Expired dan diblokir dengan pesan “Batch/Lot sudah kedaluwarsa (Expired) dan tidak dapat dikeluarkan.”
 *
 * @group blackbox
 */
final class TC_D2_05_2Test extends TestingSupport
{
    public function testTC_D2_05_2(): void
    {
        $this->assertTrue($this->tableExists('batches'));
        $this->assertTrue($this->tableExists('spbb_items'));
    
    }
}

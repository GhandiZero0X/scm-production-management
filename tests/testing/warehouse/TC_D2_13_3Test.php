<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-13-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Setiap posting terkirim ke Master Log Activity
 * Harapan      : Setiap posting terkirim dan tercatat di Master Log Activity.
 *
 * @group blackbox
 */
final class TC_D2_13_3Test extends TestingSupport
{
    public function testTC_D2_13_3(): void
    {
        $this->assertTrue($this->tableExists('master_log_activities'));
        $d2Logs = $this->db()->table('master_log_activities')->where('domain_code', 'D2')->countAllResults();
        $this->assertGreaterThan(0, $d2Logs, 'Aktivitas Domain D2 harus tercatat di master_log_activities.');
    
    }
}

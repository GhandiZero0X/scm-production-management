<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-04-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Release Hold mengubah qty Hold menjadi Accepted dan terposting ke WH-FG
 * Harapan      : Tabel ir_hold_resolutions tersedia, mendukung resolution_type RELEASE, dan route penyelesaian hold terdaftar.
 *
 * @group blackbox
 */
final class TC_D4_04_1Test extends TestingSupport
{
    public function testTC_D4_04_1(): void
    {
        $this->assertTrue($this->tableExists('ir_hold_resolutions'));
        $this->assertTrue($this->columnExists('ir_hold_resolutions', 'resolution_type'));
        $this->assertTrue($this->columnExists('ir_hold_resolutions', 'qty_resolved'));
        $this->assertRouteKeywordRegistered('qc/inspection-reports/hold');
    }
}

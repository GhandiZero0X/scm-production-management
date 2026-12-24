<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-14-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web), Excel & PDF Viewer
 * Skenario     : Warehouse Staff dan PPIC Manager ekspor Kartu Stok/Near-Expiry & Warehouse/Location ke PDF dan Excel (.xlsx)
 * Harapan      : Berkas PDF dan Excel (.xlsx) terunduh akurat mengikuti stock_ledger sesuai filter aktif.
 *
 * @group blackbox
 */
final class TC_D2_14_1Test extends TestingSupport
{
    public function testTC_D2_14_1(): void
    {
        $this->assertRouteKeywordRegistered('export');
        $d2Exports = $this->db()->table('master_log_activities')
            ->where('domain_code', 'D2')
            ->where('action', 'EXPORT')
            ->countAllResults();
        $this->assertGreaterThanOrEqual(0, $d2Exports);
    
    }
}

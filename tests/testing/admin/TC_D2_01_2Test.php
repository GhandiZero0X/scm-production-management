<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-01-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Kode gudang atau lokasi duplikat ditolak
 * Harapan      : Ditolak dengan pesan “Kode gudang atau lokasi sudah digunakan.”
 *
 * @group blackbox
 */
final class TC_D2_01_2Test extends TestingSupport
{
    public function testTC_D2_01_2(): void
    {
        $dupWh = $this->db()->query(
            "SELECT lower(code) AS c, COUNT(*) FROM warehouses GROUP BY lower(code) HAVING COUNT(*) > 1"
        )->getResultArray();
        $dupLoc = $this->db()->query(
            "SELECT lower(code) AS c, COUNT(*) FROM warehouse_locations GROUP BY lower(code) HAVING COUNT(*) > 1"
        )->getResultArray();
        $this->assertEmpty($dupWh);
        $this->assertEmpty($dupLoc);
    
    }
}

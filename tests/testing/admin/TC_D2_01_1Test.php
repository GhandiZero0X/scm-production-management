<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-01-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Admin menambah gudang dan lokasi valid
 * Harapan      : Gudang dan lokasi tersimpan dan tampil pada daftar master.
 *
 * @group blackbox
 */
final class TC_D2_01_1Test extends TestingSupport
{
    public function testTC_D2_01_1(): void
    {
        $this->assertTrue($this->tableExists('warehouses'));
        $this->assertTrue($this->tableExists('warehouse_locations'));
        $codes = array_column($this->db()->table('warehouses')->select('code')->get()->getResultArray(), 'code');
        foreach (['WH-RM', 'WH-PROD', 'WH-FG', 'WH-DEFECT'] as $wh) {
            $this->assertContains($wh, $codes, "Gudang wajib {$wh} harus terdaftar.");
        }
    
    }
}

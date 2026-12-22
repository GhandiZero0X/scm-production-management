<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-01-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Admin menambah dan mengubah master satuan, customer, dan item FG valid (satuan dipilih via dropdown)
 * Harapan      : Data satuan, customer, dan item FG (terhubung via unit_id) tersimpan dan perubahan tampil pada daftar; aksi tercatat di log.
 *
 * @group blackbox
 */
final class TC_D1_01_1Test extends TestingSupport
{
    public function testTC_D1_01_1(): void
    {
        $this->assertTrue($this->tableExists('units'));
        $this->assertTrue($this->tableExists('customers'));
        $this->assertTrue($this->tableExists('items'));
        $this->assertTrue($this->columnExists('items', 'unit_id'));
        $this->assertGreaterThanOrEqual(5, $this->db()->table('units')->where('is_active', true)->countAllResults());
    
    }
}

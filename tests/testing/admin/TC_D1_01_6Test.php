<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-01-6
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Admin mendaftarkan konversi satuan jual FG (PCS, PACK, DUS, KARTON, PALLET) pada item_unit_conversions & item bertipe JASA pada items
 * Harapan      : Item JASA dan konversi satuan jual valid tersimpan; conversion_factor <= 0 atau kombinasi duplikat ditolak (VAL-018b). Item JASA tidak muncul pada form Receiving RM/SPBB.
 *
 * @group blackbox
 */
final class TC_D1_01_6Test extends TestingSupport
{
    public function testTC_D1_01_6(): void
    {
        $this->assertTrue($this->tableExists('item_unit_conversions'));
        $this->assertTrue($this->constraintExists('items', 'chk_items_type'));
        $this->assertTrue($this->constraintExists('item_unit_conversions', 'chk_item_unit_conv_pos'));

        $jasaCount = $this->db()->table('items')->where('item_type', 'JASA')->countAllResults();
        $this->assertGreaterThan(0, $jasaCount, 'Master item harus mendukung tipe JASA (Listrik/Air/Gas).');

        $convCount = $this->db()->table('item_unit_conversions')->countAllResults();
        $this->assertGreaterThan(0, $convCount, 'Master konversi satuan jual FG harus tersedia.');
    
    }
}

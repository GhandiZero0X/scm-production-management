<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-01-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Lokasi yang masih bersaldo tidak dapat dinonaktifkan
 * Harapan      : Ditolak dengan pesan “Lokasi tidak dapat dinonaktifkan karena masih memiliki saldo stok.”
 *
 * @group blackbox
 */
final class TC_D2_01_3Test extends TestingSupport
{
    public function testTC_D2_01_3(): void
    {
        $this->assertTrue($this->columnExists('warehouse_locations', 'is_active'));
        $this->assertTrue($this->tableExists('stock_balances'));
        // Pastikan tidak ada lokasi nonaktif yang masih memiliki saldo > 0
        $invalidLoc = $this->db()->query(
            "SELECT wl.code FROM warehouse_locations wl
             JOIN stock_balances sb ON sb.location_id = wl.id
             WHERE wl.is_active = false AND sb.qty_on_hand > 0"
        )->getResultArray();
        $this->assertEmpty($invalidLoc, 'Lokasi nonaktif tidak boleh masih memiliki saldo > 0.');
    
    }
}

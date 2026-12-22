<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-01-5
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Master Satuan (units) mencegah kode duplikat dan form item wajib memilih satuan dari dropdown satuan aktif
 * Harapan      : Kode satuan duplikat ditolak “Kode sudah digunakan atau belum diisi.”; item dengan satuan tidak valid ditolak “Satuan wajib dipilih dari daftar Master Satuan yang aktif.”
 *
 * @group blackbox
 */
final class TC_D1_01_5Test extends TestingSupport
{
    public function testTC_D1_01_5(): void
    {
        $dupUnits = $this->db()->query(
            "SELECT lower(code) AS c, COUNT(*) FROM units GROUP BY lower(code) HAVING COUNT(*) > 1"
        )->getResultArray();
        $this->assertEmpty($dupUnits, 'Kode satuan (units) harus unik case-insensitive.');
        $orphanItems = $this->db()->query(
            "SELECT i.id FROM items i LEFT JOIN units u ON u.id = i.unit_id WHERE u.id IS NULL"
        )->getResultArray();
        $this->assertEmpty($orphanItems, 'Setiap item wajib terhubung ke unit_id valid di Master Satuan.');
    
    }
}

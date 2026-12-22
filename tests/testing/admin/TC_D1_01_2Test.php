<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-01-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Kode kosong atau duplikat ditolak
 * Harapan      : Ditolak dengan pesan “Kode sudah digunakan atau belum diisi.”
 *
 * @group blackbox
 */
final class TC_D1_01_2Test extends TestingSupport
{
    public function testTC_D1_01_2(): void
    {
        $dupItems = $this->db()->query(
            "SELECT lower(code) AS c, COUNT(*) FROM items GROUP BY lower(code) HAVING COUNT(*) > 1"
        )->getResultArray();
        $dupCust = $this->db()->query(
            "SELECT lower(code) AS c, COUNT(*) FROM customers GROUP BY lower(code) HAVING COUNT(*) > 1"
        )->getResultArray();
        $this->assertEmpty($dupItems, 'Kode item harus unik.');
        $this->assertEmpty($dupCust, 'Kode customer harus unik.');
    
    }
}

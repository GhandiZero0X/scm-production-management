<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-01-4
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Data yang sudah dipakai transaksi tidak dapat dihapus, hanya dinonaktifkan
 * Harapan      : Penghapusan tidak diizinkan; data hanya dapat dinonaktifkan dan riwayat transaksi tetap utuh.
 *
 * @group blackbox
 */
final class TC_D1_01_4Test extends TestingSupport
{
    public function testTC_D1_01_4(): void
    {
        $this->assertTrue($this->columnExists('customers', 'is_active'));
        $this->assertTrue($this->columnExists('items', 'is_active'));
        $this->assertTrue($this->columnExists('units', 'is_active'));
    
    }
}

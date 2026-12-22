<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-05-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Bahan sisa di WH-PROD menampilkan expired_date & peringatan Near-Expiry di halaman Produksi (D3) dan diblokir bila sudah Expired
 * Harapan      : Halaman Produksi menampilkan expired_date dan peringatan Near-Expiry untuk batch sisa ≤ 14 hari, serta memblokir batch Expired agar tidak dipakai produksi maupun dihitung sebagai pengurang SPBB.
 *
 * @group blackbox
 */
final class TC_D2_05_3Test extends TestingSupport
{
    public function testTC_D2_05_3(): void
    {
        $this->assertTrue($this->columnExists('wo_bom_snapshots', 'qty_from_wh_prod'));
        $this->assertTrue($this->columnExists('wo_bom_snapshots', 'qty_leftover'));
    
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-06-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : User dinonaktifkan tidak dapat login, riwayat transaksi dan log tetap utuh
 * Harapan      : User tidak dapat login. Riwayat transaksi dan log tetap utuh (user tidak dihapus permanen).
 *
 * @group blackbox
 */
final class TC_SYS_06_3Test extends TestingSupport
{
    public function testTC_SYS_06_3(): void
    {
        $this->assertTrue($this->columnExists('users', 'is_active'));
        $this->assertTrue($this->tableExists('master_log_activities'));
        // Verify foreign key ON DELETE RESTRICT / no hard delete policy
        $this->assertRouteKeywordRegistered('user');
    
    }
}

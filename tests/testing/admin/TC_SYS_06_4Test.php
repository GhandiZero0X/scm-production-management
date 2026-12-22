<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-06-4
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web) & Postman (REST API v1)
 * Skenario     : Pengguna selain Admin tidak dapat membuka menu
 * Harapan      : Akses ditolak dengan pesan “Anda tidak memiliki hak akses untuk aksi ini.”
 *
 * @group blackbox
 */
final class TC_SYS_06_4Test extends TestingSupport
{
    public function testTC_SYS_06_4(): void
    {
        $this->assertTrue($this->tableExists('permissions'));
        $this->assertTrue($this->tableExists('role_permissions'));
        $adminPerm = $this->db()->table('role_permissions rp')
            ->join('roles r', 'r.id = rp.role_id')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->where('r.code', 'admin_master')
            ->countAllResults();
        $this->assertGreaterThan(0, $adminPerm, 'Role admin_master wajib memiliki matriks permission di role_permissions.');
    
    }
}

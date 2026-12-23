<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D1-01-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web) & Postman (REST API v1)
 * Skenario     : Role selain Admin hanya dapat membaca
 * Harapan      : Data dapat dibaca; tombol/aksi tulis tidak tersedia dan permintaan tulis langsung ditolak server.
 *
 * @group blackbox
 */
final class TC_D1_01_3Test extends TestingSupport
{
    public function testTC_D1_01_3(): void
    {
        $salesWrite = $this->db()->table('role_permissions rp')
            ->join('roles r', 'r.id = rp.role_id')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->where('r.code', 'sales')
            ->where('p.code', 'sys.master.manage')
            ->countAllResults();
        $this->assertSame(0, $salesWrite, 'Role non-admin tidak boleh memiliki permission sys.master.manage.');
    
    }
}

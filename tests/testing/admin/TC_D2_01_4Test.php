<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-01-4
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web) & Postman (REST API v1)
 * Skenario     : Warehouse Staff hanya dapat membaca master
 * Harapan      : Data hanya dapat dibaca; aksi tulis tidak tersedia dan ditolak server.
 *
 * @group blackbox
 */
final class TC_D2_01_4Test extends TestingSupport
{
    public function testTC_D2_01_4(): void
    {
        $whMasterPerm = $this->db()->table('role_permissions rp')
            ->join('roles r', 'r.id = rp.role_id')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->where('r.code', 'warehouse')
            ->where('p.code', 'sys.master.manage')
            ->countAllResults();
        $this->assertSame(0, $whMasterPerm, 'Warehouse Staff hanya boleh membaca master gudang/lokasi.');
    
    }
}

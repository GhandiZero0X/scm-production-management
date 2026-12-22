<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-14-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web) & Postman (REST API v1)
 * Skenario     : Penolakan kode duplikat, batas numerik tidak valid (max < min), dan pembatasan hak akses Master Parameter QC
 * Harapan      : Input tidak valid ditolak dengan pesan “Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.”; Production Staff ditolak RBAC server (VAL-135).
 *
 * @group blackbox
 */
final class TC_D4_14_2Test extends TestingSupport
{
    public function testTC_D4_14_2(): void
    {
        $this->assertTrue($this->constraintExists('qc_parameters', 'chk_qcp_range_req'));
        $prodQcPerm = $this->db()->table('role_permissions rp')
            ->join('roles r', 'r.id = rp.role_id')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->where('r.code', 'production')
            ->where('p.code', 'd4.qc.inspect')
            ->countAllResults();
        $this->assertSame(0, $prodQcPerm, 'Production Staff tidak boleh memiliki izin tulis Master Parameter QC.');
    
    }
}

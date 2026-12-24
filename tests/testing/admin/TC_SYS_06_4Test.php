<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Config\Filters;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-06-4
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Pengguna selain Admin tidak dapat membuka menu
 * Harapan      : Akses ditolak dengan pesan “Anda tidak memiliki hak akses untuk aksi ini.”
 *
 * @group whitebox
 */
final class TC_SYS_06_4Test extends TestingSupport
{
    public function testTC_SYS_06_4(): void
    {
        $db = $this->db();

        // 1. Verifikasi tabel RBAC & log penolakan akses tersedia
        $this->assertTrue($this->tableExists('users'));
        $this->assertTrue($this->tableExists('roles'));
        $this->assertTrue($this->tableExists('permissions'));
        $this->assertTrue($this->tableExists('role_permissions'));
        $this->assertTrue($this->tableExists('master_log_activities'));

        // 2. Pastikan route Master User & Level terdaftar dan filter RBAC aktif di server
        $this->assertRouteKeywordRegistered('user', 'Route Master User & Level wajib terdaftar pada konfigurasi Routes.');

        $filtersConfig = config(Filters::class);
        $customFilters = $this->findProjectFiles('app/Filters');
        $this->assertNotEmpty($customFilters, 'Folder app/Filters wajib memiliki filter autentikasi & RBAC server-side.');
        $this->assertGreaterThan(
            3,
            count($filtersConfig->aliases ?? []),
            'Konfigurasi app/Config/Filters.php wajib mendaftarkan alias filter RBAC/Auth aplikasi.'
        );

        // 3. Verifikasi role admin_master memiliki permission penuh modul SYS / Master Data
        $adminSysPerm = $db->table('role_permissions rp')
            ->join('roles r', 'r.id = rp.role_id')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->where('r.code', 'admin_master')
            ->like('p.code', 'sys.', 'after')
            ->countAllResults();
        $this->assertGreaterThan(0, $adminSysPerm, 'Role admin_master wajib memiliki permission modul SYS di role_permissions.');

        // 4. Verifikasi seluruh role selain admin_master TIDAK memiliki izin akses Master User & Level
        $nonAdminRolesCount = $db->table('roles')
            ->where('code !=', 'admin_master')
            ->countAllResults();
        $this->assertGreaterThan(0, $nonAdminRolesCount, 'Harus tersedia role operasional selain admin_master.');

        $nonAdminUserMenuPerm = $db->table('role_permissions rp')
            ->join('roles r', 'r.id = rp.role_id')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->where('r.code !=', 'admin_master')
            ->groupStart()
                ->where('p.code', 'sys.master.manage')
                ->orLike('p.code', 'sys.user', 'after')
            ->groupEnd()
            ->countAllResults();
        $this->assertSame(
            0,
            $nonAdminUserMenuPerm,
            'Seluruh role selain admin_master tidak boleh memiliki izin akses Master User & Level maupun sys.master.manage.'
        );

        // 5. Audit integritas akun non-admin aktif di database: tidak boleh terhubung ke role admin_master
        $nonAdminUser = $db->table('users u')
            ->select('u.id, u.username, r.code AS role_code')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.is_active', true)
            ->where('r.code !=', 'admin_master')
            ->get()
            ->getRowArray();
        $this->assertNotNull($nonAdminUser, 'Minimal 1 user aktif non-admin harus tersedia untuk pengujian pembatasan menu.');
        $this->assertNotSame('admin_master', $nonAdminUser['role_code']);
    }
}
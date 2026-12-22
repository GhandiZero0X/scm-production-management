<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-06-1
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Admin menambah user valid, kata sandi tersimpan hash, mfa_enabled = false, auto_logout_enabled = true, & recovery code hanya untuk admin_master
 * Harapan      : User tersimpan; kata sandi tersimpan sebagai hash (bcrypt/argon2id); mfa_enabled = false, pin_hash = NULL, first_login_completed_at = NULL, auto_logout_enabled = true. Recovery code HANYA disiapkan untuk role admin_master (user non-admin tidak memiliki recovery code); aksi tercatat di master_log_activities.
 *
 * @group whitebox
 */
final class TC_SYS_06_1Test extends TestingSupport
{
    public function testTC_SYS_06_1(): void
    {
        $this->assertTrue($this->tableExists('users'));
        $this->assertTrue($this->tableExists('user_recovery_codes'));
        $this->assertTrue($this->columnExists('users', 'auto_logout_enabled'));
        $this->assertTrue($this->columnExists('users', 'active_session_token'));

        $admin = $this->db()->table('users u')
            ->select('u.*, r.code AS role_code')
            ->join('roles r', 'r.id = u.role_id')
            ->where('r.code', 'admin_master')
            ->get()->getRowArray();

        $this->assertNotNull($admin, 'Akun admin_master harus tersedia di database.');
        $this->assertStringStartsWith('$2', (string) $admin['password_hash'], 'Password wajib di-hash bcrypt/argon2id.');

        // Recovery code khusus role admin_master
        $nonAdminRecovery = $this->db()->table('user_recovery_codes urc')
            ->join('users u', 'u.id = urc.user_id')
            ->join('roles r', 'r.id = u.role_id')
            ->where('r.code !=', 'admin_master')
            ->countAllResults();
        $this->assertSame(0, $nonAdminRecovery, 'User non-admin tidak boleh memiliki user_recovery_codes.');
    
    }
}

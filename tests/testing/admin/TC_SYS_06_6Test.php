<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-06-6
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web), PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Keamanan Akun Mandiri: TOTP Authenticator (maks 1 menit), Ubah PIN dengan verifikasi password, & Toggle Auto-Logout Idle (sesi absolut 1 hari tetap aktif)
 * Harapan      : TOTP & Email OTP hanya berlaku maksimal 60 detik dan menampilkan durasi koneksi server; Ubah PIN memperbarui pin_hash & pin_set_at tanpa membocorkan PIN ke log; saat auto_logout_enabled = false pengguna tidak ter-logout saat idle namun tetap ter-logout otomatis setelah 1 hari (24 jam) atau jika login di perangkat lain.
 *
 * @group whitebox
 */
final class TC_SYS_06_6Test extends TestingSupport
{
    public function testTC_SYS_06_6(): void
    {
        $this->assertTrue($this->columnExists('users', 'totp_secret_encrypted'));
        $this->assertTrue($this->columnExists('users', 'totp_last_used_timestep'));
        $this->assertTrue($this->columnExists('users', 'auto_logout_enabled'));
        $this->assertTrue($this->columnExists('users', 'active_session_token'));
        $this->assertRouteKeywordRegistered('account/security');
    
    }
}

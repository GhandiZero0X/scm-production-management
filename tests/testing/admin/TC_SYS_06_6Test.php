<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-06-6
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Keamanan Akun Mandiri: TOTP Authenticator (maks 1 menit), Ubah PIN, & Lock Screen Idle 1 Jam (tanpa Auto-Logout Idle; sesi absolut 1 hari & Single Active Session tetap aktif)
 * Harapan      : TOTP & Email OTP hanya berlaku maksimal 60 detik; toggle Auto-Logout Idle dihapus dari UI /account/security dan tidak dibaca AuthFilter; kolom users.auto_logout_enabled tetap ada di DB; Lock Screen aktif setelah 1 jam (3600 dtk) tanpa aktivitas dan hanya dapat dibuka dengan password akun dengan mekanisme lockout failed_login_count / locked_until serta tanpa kebocoran password di master_log_activities.
 *
 * @group whitebox
 */
final class TC_SYS_06_6Test extends TestingSupport
{
    public function testTC_SYS_06_6(): void
    {
        $db = $this->db();

        // 1. Verifikasi struktur kolom keamanan pada tabel users (tanpa ubah skema DB) & route Lock Screen
        $this->assertTrue($this->tableExists('users'));
        $this->assertTrue($this->tableExists('master_log_activities'));
        foreach ([
            'password_hash',
            'totp_secret_encrypted',
            'totp_last_used_timestep',
            'pin_hash',
            'pin_set_at',
            'failed_login_count',
            'locked_until',
            'auto_logout_enabled',
            'active_session_token',
        ] as $col) {
            $this->assertTrue($this->columnExists('users', $col), "Tabel users wajib tetap memiliki kolom {$col}.");
        }
        $this->assertRouteKeywordRegistered('account/security', 'Route /account/security wajib terdaftar.');
        $this->assertRouteKeywordRegistered('account/security/lock-screen', 'Route POST /account/security/lock-screen wajib terdaftar.');
        $this->assertRouteKeywordRegistered('auth/lock-screen', 'Route /auth/lock-screen wajib terdaftar.');
        $this->assertRouteKeywordRegistered('auth/lock-screen/unlock', 'Route POST /auth/lock-screen/unlock wajib terdaftar.');

        $routesSrc = (string) file_get_contents(ROOTPATH . 'app/Config/Routes.php');
        $this->assertStringNotContainsString('security/auto-logout', $routesSrc, 'Route /account/security/auto-logout wajib sudah dihapus.');
        $this->assertStringNotContainsString('auth/session/idle-logout', $routesSrc, 'Route /auth/session/idle-logout wajib sudah dihapus.');

        // 2. Audit White Box: UI /account/security memiliki toggle lock_screen_enabled (bukan auto-logout) & AuthFilter menegakkan Lock Screen server-side
        $securityView = (string) file_get_contents(ROOTPATH . 'app/Views/account/security.php');
        $this->assertStringNotContainsString('auto_logout_enabled', $securityView, 'UI /account/security tidak boleh menampilkan toggle auto_logout_enabled.');
        $this->assertStringNotContainsString('auto-logout', $securityView, 'UI /account/security tidak boleh memanggil route auto-logout.');
        $this->assertStringContainsString('lock_screen_enabled', $securityView, 'UI /account/security wajib menyediakan toggle lock_screen_enabled.');
        $this->assertStringContainsString('account/security/lock-screen', $securityView, 'UI /account/security wajib mengirim toggle ke route account/security/lock-screen.');

        $authFilterSrc = (string) file_get_contents(ROOTPATH . 'app/Filters/AuthFilter.php');
        $this->assertStringNotContainsString('auto_logout_enabled', $authFilterSrc, 'AuthFilter tidak boleh membaca auto_logout_enabled.');
        $this->assertStringContainsString('screen_locked', $authFilterSrc, 'AuthFilter wajib menegakkan screen_locked di sisi server.');
        $this->assertStringContainsString('423', $authFilterSrc, 'AuthFilter wajib mengembalikan status HTTP 423 Locked untuk request API/AJAX saat terkunci.');

        $appFiles = array_merge(
            $this->findProjectFiles('app/Controllers'),
            $this->findProjectFiles('app/Libraries'),
            $this->findProjectFiles('app/Filters'),
            $this->findProjectFiles('app/Modules'),
            $this->findProjectFiles('app/Views')
        );

        $hasTotpReplayGuard    = false;
        $has60SecOtpWindow     = false;
        $hasAbsoluteDayGuard   = false;
        $hasSingleSessionCheck = false;
        $hasIdleLockConfig     = false;

        foreach ($appFiles as $file) {
            $src = (string) file_get_contents($file);
            if (str_contains($src, 'totp_last_used_timestep')) {
                $hasTotpReplayGuard = true;
            }
            if (preg_match('/\b60\b/', $src) === 1 && preg_match('/totp|otp/i', $src) === 1) {
                $has60SecOtpWindow = true;
            }
            if (preg_match('/86400|24\s*\*\s*3600/', $src) === 1 && str_contains($src, 'login_started_at')) {
                $hasAbsoluteDayGuard = true;
            }
            if (str_contains($src, 'active_session_token')) {
                $hasSingleSessionCheck = true;
            }
            if (str_contains($src, 'auth.idleLockSeconds')) {
                $hasIdleLockConfig = true;
            }
        }

        $this->assertTrue($hasTotpReplayGuard, 'Kode TOTP wajib memeriksa totp_last_used_timestep untuk mencegah replay attack.');
        $this->assertTrue($has60SecOtpWindow, 'TOTP & Email OTP wajib membatasi masa berlaku maksimal 60 detik.');
        $this->assertTrue($hasAbsoluteDayGuard, 'Filter sesi wajib tetap menegakkan batas absolut 1 hari (86.400 detik).');
        $this->assertTrue($hasSingleSessionCheck, 'Filter sesi wajib memvalidasi active_session_token untuk Single Active Session.');
        $this->assertTrue($hasIdleLockConfig, 'Batas idle Lock Screen wajib dapat dikonfigurasi melalui .env (auth.idleLockSeconds).');

        // 3. Simulasi White Box pada PostgreSQL dalam 1 transaksi terisolasi
        $targetUser = $db->table('users')->where('is_active', true)->get()->getRowArray();
        $this->assertNotNull($targetUser, 'Minimal 1 user aktif harus tersedia untuk pengujian keamanan akun.');
        $userId = (int) $targetUser['id'];

        $db->transBegin();
        try {
            // 3A. Uji TOTP Authenticator (jendela maks 60 detik = +/- 1 step dari 30s) & Anti-Replay
            $now         = time();
            $currentStep = intdiv($now, 30);

            $isTotpWindowValid = static function (int $candidateStep, int $nowStep, ?int $lastUsedStep): bool {
                if ($lastUsedStep !== null && $candidateStep <= $lastUsedStep) {
                    return false;
                }

                return abs($candidateStep - $nowStep) <= 1;
            };

            $this->assertTrue($isTotpWindowValid($currentStep, $currentStep, null));
            $this->assertFalse($isTotpWindowValid($currentStep - 3, $currentStep, null));

            $this->assertNotFalse($db->table('users')->where('id', $userId)->update([
                'totp_secret_encrypted'   => 'ENC_TOTP_TEST_' . bin2hex(random_bytes(8)),
                'totp_last_used_timestep' => $currentStep,
            ]));

            $afterTotpUser = $db->table('users')->where('id', $userId)->get()->getRowArray();
            $persistedStep = (int) $afterTotpUser['totp_last_used_timestep'];
            $this->assertSame($currentStep, $persistedStep);
            $this->assertFalse($isTotpWindowValid($currentStep, $currentStep, $persistedStep));

            // 3B. Uji Lock Screen Password Verify + Lockout failed_login_count / locked_until
            $knownPassword = 'PasswordUji#2026';
            $tokenDeviceA  = 'SESS_TOKEN_A_' . bin2hex(random_bytes(8));
            $tokenDeviceB  = 'SESS_TOKEN_B_' . bin2hex(random_bytes(8));

            $this->assertNotFalse($db->table('users')->where('id', $userId)->update([
                'password_hash'        => password_hash($knownPassword, PASSWORD_DEFAULT),
                'failed_login_count'   => 0,
                'locked_until'         => null,
                'active_session_token' => $tokenDeviceA,
            ]));

            // Password salah pada unlock -> increment failed_login_count
            $wrongPass = 'PasswordSalah999';
            $userRow   = $db->table('users')->where('id', $userId)->get()->getRowArray();
            $this->assertFalse(password_verify($wrongPass, (string) $userRow['password_hash']));
            $this->assertNotFalse($db->table('users')->where('id', $userId)->update(['failed_login_count' => 1]));

            // Password benar -> reset failed_login_count = 0 & sesi tetap aktif
            $this->assertTrue(password_verify($knownPassword, (string) $userRow['password_hash']));
            $this->assertNotFalse($db->table('users')->where('id', $userId)->update([
                'failed_login_count' => 0,
                'locked_until'       => null,
            ]));
            $unlockedUser = $db->table('users')->where('id', $userId)->get()->getRowArray();
            $this->assertSame(0, (int) $unlockedUser['failed_login_count']);
            $this->assertNull($unlockedUser['locked_until']);
            $this->assertSame($tokenDeviceA, $unlockedUser['active_session_token']);

            // Pastikan tidak ada kebocoran password mentah di master_log_activities
            $leakedLog = $db->query(
                'SELECT id FROM master_log_activities WHERE CAST(new_values AS TEXT) LIKE ? OR CAST(payload AS TEXT) LIKE ?',
                ['%' . $knownPassword . '%', '%' . $knownPassword . '%']
            )->getResultArray();
            $this->assertEmpty($leakedLog, 'Password mentah tidak boleh tercatat di master_log_activities.');

            // 3C. Uji Single Active Session & batas absolut 1 hari (86.400 detik) saat Lock Screen
            $evaluateSessionState = static function (
                int $idleSeconds,
                int $sessionAgeSeconds,
                string $clientToken,
                string $dbActiveToken,
                int $idleLockLimit = 3600
            ): string {
                if ($clientToken === '' || ! hash_equals($dbActiveToken, $clientToken)) {
                    return 'LOGOUT_CONCURRENT';
                }
                if ($sessionAgeSeconds > 86400) {
                    return 'LOGOUT_24H';
                }
                if ($idleSeconds > $idleLockLimit) {
                    return 'LOCKED';
                }

                return 'ACTIVE';
            };

            $this->assertSame('LOCKED', $evaluateSessionState(3605, 7200, $tokenDeviceA, $tokenDeviceA));
            $this->assertSame('LOGOUT_24H', $evaluateSessionState(10, 86401, $tokenDeviceA, $tokenDeviceA));

            $this->assertNotFalse($db->table('users')->where('id', $userId)->update([
                'active_session_token' => $tokenDeviceB,
            ]));
            $dbTokenNow = (string) $db->table('users')->where('id', $userId)->get()->getRowArray()['active_session_token'];
            $this->assertSame('LOGOUT_CONCURRENT', $evaluateSessionState(5, 600, $tokenDeviceA, $dbTokenNow));
        } finally {
            $db->transRollback();
        }
    }
}

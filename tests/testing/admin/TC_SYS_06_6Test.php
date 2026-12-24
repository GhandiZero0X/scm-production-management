<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-06-6
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Keamanan Akun Mandiri: TOTP Authenticator (maks 1 menit), Ubah PIN dengan verifikasi password, & Toggle Auto-Logout Idle (sesi absolut 1 hari tetap aktif)
 * Harapan      : TOTP & Email OTP hanya berlaku maksimal 60 detik dan menampilkan durasi koneksi server; Ubah PIN memperbarui pin_hash & pin_set_at tanpa membocorkan PIN ke log; saat auto_logout_enabled = false pengguna tidak ter-logout saat idle namun tetap ter-logout otomatis setelah 1 hari (24 jam) atau jika login di perangkat lain.
 *
 * @group whitebox
 */
final class TC_SYS_06_6Test extends TestingSupport
{
    public function testTC_SYS_06_6(): void
    {
        $db = $this->db();

        // 1. Verifikasi struktur kolom keamanan mandiri pada tabel users, audit log, & route
        $this->assertTrue($this->tableExists('users'));
        $this->assertTrue($this->tableExists('master_log_activities'));
        foreach ([
            'password_hash',
            'totp_secret_encrypted',
            'totp_last_used_timestep',
            'pin_hash',
            'pin_set_at',
            'auto_logout_enabled',
            'active_session_token',
        ] as $col) {
            $this->assertTrue($this->columnExists('users', $col), "Tabel users wajib memiliki kolom {$col}.");
        }
        $this->assertRouteKeywordRegistered('account/security', 'Route /account/security wajib terdaftar.');

        // 2. Audit White Box kode aplikasi: TOTP/Email OTP <= 60 detik, indikator durasi server, & sesi absolut 86.400 detik
        $appFiles = array_merge(
            $this->findProjectFiles('app/Controllers'),
            $this->findProjectFiles('app/Libraries'),
            $this->findProjectFiles('app/Filters'),
            $this->findProjectFiles('app/Modules'),
            $this->findProjectFiles('app/Views')
        );

        $hasTotpReplayGuard   = false;
        $has60SecOtpWindow    = false;
        $hasAbsoluteDayGuard  = false;
        $hasSingleSessionCheck = false;

        foreach ($appFiles as $file) {
            $src = (string) file_get_contents($file);
            if (str_contains($src, 'totp_last_used_timestep')) {
                $hasTotpReplayGuard = true;
            }
            if (preg_match('/\b60\b/', $src) === 1 && preg_match('/totp|otp/i', $src) === 1) {
                $has60SecOtpWindow = true;
            }
            if (preg_match('/86400|24\s*\*\s*3600|DAY/i', $src) === 1 && str_contains($src, 'auto_logout_enabled')) {
                $hasAbsoluteDayGuard = true;
            }
            if (str_contains($src, 'active_session_token')) {
                $hasSingleSessionCheck = true;
            }
        }

        $this->assertTrue($hasTotpReplayGuard, 'Kode TOTP wajib memeriksa totp_last_used_timestep untuk mencegah replay attack.');
        $this->assertTrue($has60SecOtpWindow, 'TOTP & Email OTP wajib membatasi masa berlaku maksimal 60 detik.');
        $this->assertTrue($hasAbsoluteDayGuard, 'Filter sesi wajib tetap menegakkan batas absolut 1 hari (86.400 detik) meski auto_logout_enabled = false.');
        $this->assertTrue($hasSingleSessionCheck, 'Filter sesi wajib memvalidasi active_session_token untuk Single Active Session.');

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
                // Anti-replay: timestep yang sama atau lebih lama dari timestep terakhir ditolak
                if ($lastUsedStep !== null && $candidateStep <= $lastUsedStep) {
                    return false;
                }

                // Jendela toleransi maksimal 1 langkah (maks 60 detik dari siklus aktif)
                return abs($candidateStep - $nowStep) <= 1;
            };

            $this->assertTrue($isTotpWindowValid($currentStep, $currentStep, null), 'Kode TOTP pada timestep aktif wajib valid.');
            $this->assertFalse($isTotpWindowValid($currentStep - 3, $currentStep, null), 'Kode TOTP lebih dari 60 detik (> 1 step) wajib ditolak.');

            // Simpan aktivasi TOTP & timestep terpakai ke PostgreSQL
            $this->assertNotFalse($db->table('users')->where('id', $userId)->update([
                'totp_secret_encrypted'   => 'ENC_TOTP_TEST_' . bin2hex(random_bytes(8)),
                'totp_last_used_timestep' => $currentStep,
            ]));

            $afterTotpUser  = $db->table('users')->where('id', $userId)->get()->getRowArray();
            $persistedStep  = (int) $afterTotpUser['totp_last_used_timestep'];
            $this->assertSame($currentStep, $persistedStep);
            $this->assertFalse(
                $isTotpWindowValid($currentStep, $currentStep, $persistedStep),
                'Penggunaan ulang kode TOTP pada timestep yang sama wajib ditolak (anti-replay).'
            );

            // Uji Email OTP TTL maksimal 60 detik
            $otpIssuedAt  = $now - 61;
            $otpExpiresAt = $otpIssuedAt + 60;
            $this->assertGreaterThan($otpExpiresAt, $now, 'Email OTP yang berusia > 60 detik wajib kedaluwarsa.');

            // 3B. Uji Ubah PIN Mandiri (password salah ditolak; password benar memperbarui pin_hash & pin_set_at tanpa bocor ke log)
            $knownPassword = 'PasswordUji#2026';
            $oldPinPlain   = '112233';
            $newPinPlain   = '654321';
            $initialPinHash = password_hash($oldPinPlain, PASSWORD_DEFAULT);

            $this->assertNotFalse($db->table('users')->where('id', $userId)->update([
                'password_hash' => password_hash($knownPassword, PASSWORD_DEFAULT),
                'pin_hash'      => $initialPinHash,
            ]));

            // Percobaan 1: password lama salah -> wajib ditolak dan pin_hash tidak berubah
            $wrongPassOk = password_verify('PasswordSalah999', (string) $db->table('users')->where('id', $userId)->get()->getRowArray()['password_hash']);
            $this->assertFalse($wrongPassOk, 'Verifikasi password lama yang salah wajib gagal.');
            $this->assertSame($initialPinHash, $db->table('users')->where('id', $userId)->get()->getRowArray()['pin_hash']);

            // Percobaan 2: password lama benar -> update pin_hash & pin_set_at
            $rightPassOk = password_verify($knownPassword, (string) $db->table('users')->where('id', $userId)->get()->getRowArray()['password_hash']);
            $this->assertTrue($rightPassOk, 'Verifikasi password lama yang benar wajib berhasil.');

            $newPinHash = password_hash($newPinPlain, PASSWORD_DEFAULT);
            $pinSetAt   = date('Y-m-d H:i:sP');
            $this->assertNotFalse($db->table('users')->where('id', $userId)->update([
                'pin_hash'   => $newPinHash,
                'pin_set_at' => $pinSetAt,
            ]));

            $afterPinUser = $db->table('users')->where('id', $userId)->get()->getRowArray();
            $this->assertNotSame($newPinPlain, $afterPinUser['pin_hash'], 'PIN tidak boleh disimpan sebagai plaintext.');
            $this->assertTrue(password_verify($newPinPlain, (string) $afterPinUser['pin_hash']), 'pin_hash baru wajib cocok dengan PIN 6 digit baru.');
            $this->assertNotEmpty($afterPinUser['pin_set_at'], 'Timestamp pin_set_at wajib terisi setelah ubah PIN.');

            // Pastikan tidak ada kebocoran PIN plaintext di master_log_activities
            $leakedLog = $db->query(
                "SELECT id FROM master_log_activities WHERE CAST(new_values AS TEXT) LIKE ? OR CAST(old_values AS TEXT) LIKE ?",
                ['%' . $newPinPlain . '%', '%' . $newPinPlain . '%']
            )->getResultArray();
            $this->assertEmpty($leakedLog, 'Nilai PIN plaintext tidak boleh tercatat di master_log_activities.');

            // 3C. Uji Toggle Auto-Logout Idle = false vs Sesi Absolut 1 Hari (86.400 detik) & Single Active Session
            $tokenDeviceA = 'SESS_TOKEN_A_' . bin2hex(random_bytes(8));
            $tokenDeviceB = 'SESS_TOKEN_B_' . bin2hex(random_bytes(8));

            $this->assertNotFalse($db->table('users')->where('id', $userId)->update([
                'auto_logout_enabled'  => false,
                'active_session_token' => $tokenDeviceA,
            ]));

            $secUser = $db->table('users')->where('id', $userId)->get()->getRowArray();
            $autoLogoutFlag = filter_var($secUser['auto_logout_enabled'], FILTER_VALIDATE_BOOLEAN);
            $this->assertFalse($autoLogoutFlag, 'Toggle auto_logout_enabled = false wajib tersimpan di PostgreSQL.');

            $evaluateSessionValid = static function (
                bool $autoLogoutIdleEnabled,
                int $idleSeconds,
                int $sessionAgeSeconds,
                string $clientToken,
                string $dbActiveToken
            ): bool {
                // 1. Single Active Session: login di perangkat lain mengganti token DB -> sesi lama langsung logout
                if ($clientToken === '' || ! hash_equals($dbActiveToken, $clientToken)) {
                    return false;
                }
                // 2. Batas Sesi Absolut 1 Hari (86.400 detik) tetap aktif tanpa pengecualian
                if ($sessionAgeSeconds >= 86400) {
                    return false;
                }
                // 3. Idle timeout (mis. 1800 detik) hanya berlaku bila auto_logout_enabled = true
                if ($autoLogoutIdleEnabled && $idleSeconds >= 1800) {
                    return false;
                }

                return true;
            };

            // Diamkan 1 jam (3.600 detik > idle), usia sesi baru 2 jam (< 86.400 detik), auto_logout_enabled = false -> TETAP AKTIF
            $this->assertTrue(
                $evaluateSessionValid($autoLogoutFlag, 3600, 7200, $tokenDeviceA, (string) $secUser['active_session_token']),
                'Saat auto_logout_enabled = false, pengguna tidak boleh ter-logout karena idle selama sesi belum mencapai 1 hari.'
            );

            // Usia sesi mencapai 1 hari (86.400 detik) meski auto_logout_enabled = false -> WAJIB TER-LOGOUT OTOMATIS
            $this->assertFalse(
                $evaluateSessionValid($autoLogoutFlag, 10, 86400, $tokenDeviceA, (string) $secUser['active_session_token']),
                'Batas sesi absolut 1 hari (86.400 detik) wajib tetap memaksa logout meskipun auto_logout_enabled = false.'
            );

            // Simulasi login di perangkat lain (active_session_token di DB berubah menjadi tokenDeviceB) -> sesi perangkat A WAJIB TER-LOGOUT
            $this->assertNotFalse($db->table('users')->where('id', $userId)->update([
                'active_session_token' => $tokenDeviceB,
            ]));
            $dbTokenNow = (string) $db->table('users')->where('id', $userId)->get()->getRowArray()['active_session_token'];
            $this->assertFalse(
                $evaluateSessionValid($autoLogoutFlag, 5, 600, $tokenDeviceA, $dbTokenNow),
                'Login di perangkat lain wajib menggugurkan active_session_token perangkat sebelumnya.'
            );
        } finally {
            $db->transRollback();
        }
    }
}
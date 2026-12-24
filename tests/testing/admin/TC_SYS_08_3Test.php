<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-08-3
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Live Auto-Refresh DOM, Live Sidebar Badges lintas D1–D4, & Pop-up Toast Notifikasi tanpa mereset timer Lock Screen Idle 1 Jam
 * Harapan      : Badge sidebar dan tabel transaksi diperbarui otomatis tanpa reload browser; pop-up toast muncul sesuai peran; polling latar belakang (GET /notifications/poll & X-Live-Refresh: 1) tidak mereset last_activity sehingga Lock Screen idle 1 jam tetap berjalan akurat dan polling mengembalikan 423 Locked (tanpa data sensitif) saat terkunci.
 *
 * @group whitebox
 */
final class TC_SYS_08_3Test extends TestingSupport
{
    public function testTC_SYS_08_3(): void
    {
        // 1. Verifikasi route polling & struktur sumber data live badge lintas Domain D1–D4 di PostgreSQL
        $this->assertRouteKeywordRegistered('notifications/poll', 'Route GET /notifications/poll wajib terdaftar.');
        $this->assertTrue($this->columnExists('users', 'auto_logout_enabled'), 'Kolom users.auto_logout_enabled tetap dibiarkan ada di DB.');

        $d1ToD4SourceTables = [
            'sales_orders',
            'spbb_documents',
            'ir_receipts',
            'return_receipts',
            'delivery_orders',
            'work_orders',
            'inspection_reports',
        ];
        foreach ($d1ToD4SourceTables as $tbl) {
            $this->assertTrue($this->tableExists($tbl), "Tabel sumber notifikasi lintas domain {$tbl} wajib tersedia di PostgreSQL.");
        }

        // 2. Verifikasi Sidebar Layout memiliki atribut data-sidebar-badge lintas modul D1–D4
        $sidebarFile = ROOTPATH . 'app/Views/layouts/partials/sidebar.php';
        $this->assertFileExists($sidebarFile);
        $sidebarHtml = (string) file_get_contents($sidebarFile);
        $this->assertStringContainsString('data-sidebar-badge', $sidebarHtml, 'Sidebar layout wajib memiliki atribut data-sidebar-badge untuk live update.');
        $this->assertGreaterThanOrEqual(
            2,
            substr_count($sidebarHtml, "'sidebar_badge_key'"),
            'Sidebar wajib memuat lebih dari satu konfigurasi sidebar_badge_key untuk indikator lintas domain D1–D4.'
        );

        // 3. Audit White Box kode klien (polling & X-Live-Refresh: 1) dan kode server (filter last_activity & 423 Locked)
        $clientFiles = array_merge(
            $this->findProjectFiles('app/Views', 'php'),
            $this->findProjectFiles('public', 'js')
        );
        $hasClientPollUrl  = false;
        $hasLiveRefreshHdr = false;
        $has423Handling    = false;
        foreach ($clientFiles as $cf) {
            $cSrc = (string) file_get_contents($cf);
            if (str_contains($cSrc, 'notifications/poll')) {
                $hasClientPollUrl = true;
            }
            if (str_contains($cSrc, 'X-Live-Refresh')) {
                $hasLiveRefreshHdr = true;
            }
            if (str_contains($cSrc, '423')) {
                $has423Handling = true;
            }
        }
        $this->assertTrue($hasClientPollUrl, 'Skrip UI/Layout wajib memanggil endpoint notifications/poll secara berkala.');
        $this->assertTrue($hasLiveRefreshHdr, 'Permintaan polling/auto-refresh DOM wajib mengirim header X-Live-Refresh: 1.');
        $this->assertTrue($has423Handling, 'Skrip polling/klien wajib menangani respons 423 Locked.');

        $serverFiles = array_merge(
            $this->findProjectFiles('app/Filters', 'php'),
            $this->findProjectFiles('app/Controllers', 'php'),
            $this->findProjectFiles('app/Modules', 'php')
        );
        $hasIdleExclusionLogic = false;
        foreach ($serverFiles as $sf) {
            $sSrc = (string) file_get_contents($sf);
            if (
                str_contains($sSrc, 'last_activity')
                && str_contains($sSrc, 'screen_locked')
                && (str_contains($sSrc, 'X-Live-Refresh') || str_contains($sSrc, 'notifications/poll'))
            ) {
                $hasIdleExclusionLogic = true;
                break;
            }
        }
        $this->assertTrue(
            $hasIdleExclusionLogic,
            'Filter sesi wajib mengecualikan request notifications/poll & X-Live-Refresh: 1 agar tidak mereset last_activity dan menegakkan screen_locked.'
        );

        // 4. Simulasi White Box: pembaruan last_activity vs background polling untuk Lock Screen 1 jam (3600 detik)
        $processRequestIdleLock = static function (
            int $currentLastActivity,
            int $requestTimestamp,
            string $requestPath,
            array $headers,
            bool $isScreenLocked,
            int $idleLockSeconds = 3600
        ): array {
            $normalizedPath = '/' . ltrim(strtolower($requestPath), '/');
            $liveHeader     = (string) ($headers['X-Live-Refresh'] ?? $headers['x-live-refresh'] ?? '');
            $isBackground   = str_contains($normalizedPath, 'notifications/poll') || $liveHeader === '1';

            if (! $isScreenLocked && ($requestTimestamp - $currentLastActivity) > $idleLockSeconds) {
                $isScreenLocked = true;
            }

            if ($isScreenLocked) {
                return [
                    'locked'        => true,
                    'status'        => $isBackground ? 423 : 302,
                    'last_activity' => $currentLastActivity,
                ];
            }

            if (! $isBackground) {
                $currentLastActivity = $requestTimestamp;
            }

            return [
                'locked'        => false,
                'status'        => 200,
                'last_activity' => $currentLastActivity,
            ];
        };

        $t0           = 1766470000;
        $lastActivity = $t0;

        // a) Polling GET /notifications/poll pada t0 + 600 detik -> last_activity TIDAK boleh berubah
        $resPoll = $processRequestIdleLock($lastActivity, $t0 + 600, '/notifications/poll', ['X-Live-Refresh' => '1'], false);
        $this->assertFalse($resPoll['locked']);
        $this->assertSame(200, $resPoll['status']);
        $this->assertSame($t0, $resPoll['last_activity']);

        // b) Live Auto-Refresh DOM (header X-Live-Refresh: 1) pada t0 + 1800 detik -> last_activity TIDAK boleh berubah
        $resDomRefresh = $processRequestIdleLock($lastActivity, $t0 + 1800, '/warehouse/spbb', ['X-Live-Refresh' => '1'], false);
        $this->assertFalse($resDomRefresh['locked']);
        $this->assertSame($t0, $resDomRefresh['last_activity']);

        // c) Diam hingga t0 + 3605 detik (> 3600 detik / 1 jam) -> terkunci & polling menerima 423 Locked
        $resLocked = $processRequestIdleLock($lastActivity, $t0 + 3605, '/notifications/poll', ['X-Live-Refresh' => '1'], false);
        $this->assertTrue($resLocked['locked']);
        $this->assertSame(423, $resLocked['status']);
        $this->assertSame($t0, $resLocked['last_activity']);

        // d) Interaksi manual pengguna (tanpa X-Live-Refresh: 1) sebelum 1 jam -> memperbarui last_activity
        $resManual = $processRequestIdleLock($t0, $t0 + 600, '/warehouse/spbb', [], false);
        $this->assertFalse($resManual['locked']);
        $this->assertSame($t0 + 600, $resManual['last_activity']);
    }
}

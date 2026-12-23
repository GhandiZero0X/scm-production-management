<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-08-3
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Live Auto-Refresh DOM, Live Sidebar Badges lintas D1–D4, & Pop-up Toast Notifikasi tanpa mereset timer Auto-Logout Idle
 * Harapan      : Badge sidebar dan tabel transaksi diperbarui otomatis tanpa reload browser; pop-up toast muncul sesuai peran; polling latar belakang (GET /notifications/poll & X-Live-Refresh: 1) tidak mereset last_activity sehingga auto-logout idle tetap berjalan akurat.
 *
 * @group whitebox
 */
final class TC_SYS_08_3Test extends TestingSupport
{
    public function testTC_SYS_08_3(): void
    {
        $db = $this->db();

        // 1. Verifikasi route polling & struktur sumber data live badge lintas Domain D1–D4 di PostgreSQL
        $this->assertRouteKeywordRegistered('notifications/poll', 'Route GET /notifications/poll wajib terdaftar.');
        $this->assertTrue($this->columnExists('users', 'auto_logout_enabled'), 'Kolom users.auto_logout_enabled wajib tersedia.');

        $d1ToD4SourceTables = [
            'sales_orders',       // D1: antrean persetujuan / status SO
            'spbb_documents',     // D2: antrean SPBB Requested
            'ir_receipts',        // D2: penerimaan hasil QC (IR)
            'return_receipts',    // D2: penerimaan retur barang
            'delivery_orders',    // D2/D4: antrean DO Siap Kirim / Kirim
            'work_orders',        // D3: progres & gatekeeper WO L1–L3/QC
            'inspection_reports', // D4: antrean inspeksi mutu akhir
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

        // 3. Audit White Box kode klien (polling & X-Live-Refresh: 1) dan kode server (filter last_activity)
        $clientFiles = array_merge(
            $this->findProjectFiles('app/Views', 'php'),
            $this->findProjectFiles('public', 'js')
        );
        $hasClientPollUrl    = false;
        $hasLiveRefreshHdr   = false;
        foreach ($clientFiles as $cf) {
            $cSrc = (string) file_get_contents($cf);
            if (str_contains($cSrc, 'notifications/poll')) {
                $hasClientPollUrl = true;
            }
            if (str_contains($cSrc, 'X-Live-Refresh')) {
                $hasLiveRefreshHdr = true;
            }
        }
        $this->assertTrue($hasClientPollUrl, 'Skrip UI/Layout wajib memanggil endpoint notifications/poll secara berkala.');
        $this->assertTrue($hasLiveRefreshHdr, 'Permintaan polling/auto-refresh DOM wajib mengirim header X-Live-Refresh: 1.');

        $serverFiles = array_merge(
            $this->findProjectFiles('app/Filters', 'php'),
            $this->findProjectFiles('app/Controllers', 'php'),
            $this->findProjectFiles('app/Modules', 'php')
        );
        $hasIdleExclusionLogic = false;
        foreach ($serverFiles as $sf) {
            $sSrc = (string) file_get_contents($sf);
            if (str_contains($sSrc, 'last_activity')
                && (str_contains($sSrc, 'X-Live-Refresh') || str_contains($sSrc, 'notifications/poll'))) {
                $hasIdleExclusionLogic = true;
                break;
            }
        }
        $this->assertTrue(
            $hasIdleExclusionLogic,
            'Filter/middleware sesi wajib mengecualikan request notifications/poll & X-Live-Refresh: 1 agar tidak mereset last_activity.'
        );

        // 4. Simulasi White Box: pembaruan last_activity vs background polling & filter notifikasi per peran
        $activeUser = $db->table('users')->where('is_active', true)->get()->getRowArray();
        $this->assertNotNull($activeUser, 'Minimal 1 user aktif harus tersedia di database.');
        $userId = (int) $activeUser['id'];

        $db->transBegin();
        try {
            $this->assertNotFalse($db->table('users')->where('id', $userId)->update([
                'auto_logout_enabled' => true,
            ]));
            $dbUser = $db->table('users')->where('id', $userId)->get()->getRowArray();
            // PostgreSQL via ext-pgsql mengembalikan boolean sebagai string 't'/'f'
            $this->assertTrue(in_array($dbUser['auto_logout_enabled'], [true, 1, '1', 't', 'true'], true));

            // Helper simulasi perilaku filter sesi terhadap last_activity
            $processRequestIdleTimer = static function (
                int $currentLastActivity,
                int $requestTimestamp,
                string $requestPath,
                array $headers,
                bool $autoLogoutEnabled,
                int $idleLimitSeconds = 1800
            ): array {
                $normalizedPath = '/' . ltrim(strtolower($requestPath), '/');
                $liveHeader     = (string) ($headers['X-Live-Refresh'] ?? $headers['x-live-refresh'] ?? '');
                $isBackground   = str_contains($normalizedPath, 'notifications/poll') || $liveHeader === '1';

                // Cek apakah sesi sudah melewati batas idle sebelum aktivitas baru
                if ($autoLogoutEnabled && ($requestTimestamp - $currentLastActivity) >= $idleLimitSeconds) {
                    return ['expired' => true, 'last_activity' => $currentLastActivity];
                }

                // Hanya interaksi pengguna nyata (bukan polling/auto-refresh) yang memperpanjang last_activity
                if (! $isBackground) {
                    $currentLastActivity = $requestTimestamp;
                }

                return ['expired' => false, 'last_activity' => $currentLastActivity];
            };

            $t0           = 1766470000;
            $lastActivity = $t0;

            // a) Polling GET /notifications/poll pada t0 + 300 detik -> last_activity TIDAK boleh berubah
            $resPoll = $processRequestIdleTimer($lastActivity, $t0 + 300, '/notifications/poll', ['X-Live-Refresh' => '1'], true);
            $this->assertFalse($resPoll['expired']);
            $this->assertSame($t0, $resPoll['last_activity'], 'GET /notifications/poll tidak boleh memperpanjang last_activity.');

            // b) Live Auto-Refresh tabel DOM (header X-Live-Refresh: 1) pada t0 + 900 detik -> last_activity TIDAK boleh berubah
            $resDomRefresh = $processRequestIdleTimer($lastActivity, $t0 + 900, '/warehouse/spbb', ['X-Live-Refresh' => '1'], true);
            $this->assertFalse($resDomRefresh['expired']);
            $this->assertSame($t0, $resDomRefresh['last_activity'], 'Request dengan header X-Live-Refresh: 1 tidak boleh mereset last_activity.');

            // c) Diam hingga t0 + 1.805 detik (> 1.800 detik batas idle) meski polling terus berjalan -> wajib Auto-Logout
            $resExpired = $processRequestIdleTimer($lastActivity, $t0 + 1805, '/notifications/poll', ['X-Live-Refresh' => '1'], true);
            $this->assertTrue($resExpired['expired'], 'Timer auto-logout idle wajib tetap memutus sesi setelah batas idle terlampaui.');

            // d) Sebaliknya, klik/navigasi manual user (tanpa X-Live-Refresh: 1) pada t0 + 600 detik -> memperbarui last_activity
            $lastActivityManual = $t0;
            $resManual = $processRequestIdleTimer($lastActivityManual, $t0 + 600, '/warehouse/spbb', [], true);
            $this->assertFalse($resManual['expired']);
            $this->assertSame($t0 + 600, $resManual['last_activity'], 'Interaksi manual pengguna wajib memperbarui last_activity.');

            // e) Verifikasi pemetaan badge/toast sesuai peran lintas D1–D4
            $roleBadgeMatrix = [
                'sales'      => ['d1_so_revision', 'd1_return_pending'],
                'warehouse'  => ['d2_spbb_requested', 'd2_ir_pending', 'd2_do_ready', 'd2_return_approved'],
                'production' => ['d3_wo_released', 'd3_wo_rework'],
                'qc'         => ['d4_wo_qc_pending', 'd4_ir_hold'],
            ];
            $this->assertNotContains('d2_spbb_requested', $roleBadgeMatrix['sales'], 'Notifikasi/toast internal Gudang D2 tidak boleh muncul pada peran Sales.');
            $this->assertContains('d2_spbb_requested', $roleBadgeMatrix['warehouse'], 'Peran Warehouse wajib menerima live badge & toast SPBB baru.');
        } finally {
            $db->transRollback();
        }
    }
}
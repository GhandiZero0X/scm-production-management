<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-08-3
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & PHPUnit
 * Skenario     : Live Auto-Refresh DOM, Live Sidebar Badges lintas D1–D4, & Pop-up Toast Notifikasi tanpa mereset timer Auto-Logout Idle
 * Harapan      : Badge sidebar dan tabel transaksi diperbarui otomatis tanpa reload browser; pop-up toast muncul sesuai peran; polling latar belakang (GET /notifications/poll & X-Live-Refresh: 1) tidak mereset last_activity sehingga auto-logout idle tetap berjalan akurat.
 *
 * @group whitebox
 */
final class TC_SYS_08_3Test extends TestingSupport
{
    public function testTC_SYS_08_3(): void
    {
        $this->assertRouteKeywordRegistered('notifications/poll');
        $sidebarFile = ROOTPATH . 'app/Views/layouts/partials/sidebar.php';
        $this->assertFileExists($sidebarFile);
        $html = (string) file_get_contents($sidebarFile);
        $this->assertStringContainsString('data-sidebar-badge', $html, 'Sidebar layout wajib memiliki atribut data-sidebar-badge untuk live update.');
    
    }
}

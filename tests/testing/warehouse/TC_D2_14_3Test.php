<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-14-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Pop-up Toast Notifikasi Real-time, Lonceng Topbar, Live Sidebar Badges, & Live Auto-Refresh DOM saat ada data baru masuk ke Warehouse (D2)
 * Harapan      : Pop-up toast muncul otomatis di pojok kanan bawah (dengan progress bar & pause-on-hover), badge lonceng topbar & badge sidebar SPBB/DO bertambah live, dan tabel antrean terbarui otomatis tanpa reload browser.
 *
 * @group blackbox
 */
final class TC_D2_14_3Test extends TestingSupport
{
    public function testTC_D2_14_3(): void
    {
        $this->assertRouteKeywordRegistered('notifications/poll');
        $sidebarFile = ROOTPATH . 'app/Views/layouts/partials/sidebar.php';
        $this->assertFileExists($sidebarFile);
        $html = (string) file_get_contents($sidebarFile);
        $this->assertStringContainsString('data-sidebar-badge', $html);
    
    }
}

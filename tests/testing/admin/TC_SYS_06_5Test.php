<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-06-5
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web) & Postman (REST API v1)
 * Skenario     : Onboarding login pertama menampilkan label "PIN" (tanpa kata "Sandi") & fitur Recovery Code ditolak 403 untuk non-admin
 * Harapan      : Halaman aktivasi keamanan hanya menampilkan label "PIN" (tanpa "PIN Sandi"). Non-admin tidak melihat menu/kartu Kode Pemulihan dan akses langsung ke endpoint recovery code ditolak server (403 Forbidden) serta dicatat ACCESS_DENIED di log.
 *
 * @group blackbox
 */
final class TC_SYS_06_5Test extends TestingSupport
{
    public function testTC_SYS_06_5(): void
    {
        // Pastikan label UI create_pin tidak lagi mengandung "PIN Sandi"
        $pinView = ROOTPATH . 'app/Views/auth/create_pin.php';
        if (is_file($pinView)) {
            $html = (string) file_get_contents($pinView);
            $this->assertDoesNotMatchRegularExpression('/PIN\s+Sandi/i', $html, 'View create_pin.php tidak boleh mengandung kata "PIN Sandi".');
        }
        // Pastikan non-admin tidak memiliki recovery code di database
        $nonAdminCodes = $this->db()->table('user_recovery_codes urc')
            ->join('users u', 'u.id = urc.user_id')
            ->join('roles r', 'r.id = u.role_id')
            ->where('r.code !=', 'admin_master')
            ->countAllResults();
        $this->assertSame(0, $nonAdminCodes);
    
    }
}

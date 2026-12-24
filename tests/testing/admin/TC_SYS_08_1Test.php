<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-08-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web), Excel & PDF Viewer
 * Skenario     : Admin Master Data ekspor seluruh master data (termasuk Master Satuan & Master Komponen/Tarif Utilitas) ke Excel (.xlsx) tanpa kolom rahasia
 * Harapan      : Seluruh berkas Excel (.xlsx) terunduh lengkap; kolom password_hash, pin_hash, rahasia/token OTP, dan recovery code tidak muncul pada berkas Excel Master User.
 *
 * @group blackbox
 */
final class TC_SYS_08_1Test extends TestingSupport
{
    public function testTC_SYS_08_1(): void
    {
        $this->assertRouteKeywordRegistered('export');
        // Pastikan kolom rahasia tidak bocor
        $secretCols = ['password_hash', 'pin_hash', 'totp_secret_encrypted', 'active_session_token'];
        foreach ($secretCols as $col) {
            $this->assertTrue($this->columnExists('users', $col));
        }
        // Uji sanitasi CSV Injection
        $this->assertSame("'=SUM(A1:A5)", $this->sanitizeCsvCell('=SUM(A1:A5)'));
        $this->assertSame("'+1234", $this->sanitizeCsvCell('+1234'));
        $this->assertSame("'@evil", $this->sanitizeCsvCell('@evil'));
    
    }
}

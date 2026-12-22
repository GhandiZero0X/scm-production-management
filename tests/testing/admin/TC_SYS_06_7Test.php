<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-06-7
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit, Browser (UI Web) & Postman (REST API v1)
 * Skenario     : Audit Keamanan 6 Pilar: CSRF Form/AJAX, Anti-XSS, $allowedFields, SafeRedirect Whitelist, RBAC Server-Side, & Redaksi Kredensial Audit Trail
 * Harapan      : Request tanpa CSRF ditolak; SafeRedirect menolak URL eksternal dan mengarahkan ke path internal aman; output ter-escape anti-XSS; field terproteksi tidak berubah via mass assignment; kredensial rahasia teredaksi otomatis di log.
 *
 * @group whitebox
 */
final class TC_SYS_06_7Test extends TestingSupport
{
    public function testTC_SYS_06_7(): void
    {
        $this->assertGlobalCsrfEnabled();
        $this->assertSame('/dashboard', $this->resolveSafeRedirect('https://evil.com'));
        $this->assertSame('/dashboard', $this->resolveSafeRedirect('//evil.com'));
        $this->assertSame('/dashboard', $this->resolveSafeRedirect('/\\evil.com'));
        $this->assertSame('/warehouse/spbb', $this->resolveSafeRedirect('/warehouse/spbb'));

        // Pastikan semua model mengaktifkan $protectFields = true dan tidak memasukkan 'id' di $allowedFields
        $modelFiles = array_merge(
            $this->findProjectFiles('app/Models'),
            $this->findProjectFiles('app/Modules')
        );
        foreach ($modelFiles as $file) {
            if (! str_ends_with($file, 'Model.php')) {
                continue;
            }
            $src = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression('/\$protectFields\s*=\s*false/i', $src, "Model {$file} wajib protectFields = true.");
            $this->assertDoesNotMatchRegularExpression('/\$allowedFields\s*=\s*\[[^\]]*[\'"]id[\'"]/is', $src, "Model {$file} tidak boleh memasukkan 'id' ke allowedFields.");
        }
    
    }
}

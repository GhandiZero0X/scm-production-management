<?php

declare(strict_types=1);

namespace Tests\Testing\Admin;

use Config\Filters;
use Config\Security;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-06-7
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Audit Keamanan 6 Pilar: CSRF Form/AJAX, Anti-XSS, $allowedFields, SafeRedirect Whitelist, RBAC Server-Side, & Redaksi Kredensial Audit Trail
 * Harapan      : Request tanpa CSRF ditolak; SafeRedirect menolak URL eksternal dan mengarahkan ke path internal aman; output ter-escape anti-XSS; field terproteksi tidak berubah via mass assignment; kredensial rahasia teredaksi otomatis di log.
 *
 * @group whitebox
 */
final class TC_SYS_06_7Test extends TestingSupport
{
    public function testTC_SYS_06_7(): void
    {
        $db = $this->db();

        // =====================================================================
        // PILAR 1: CSRF Form & AJAX Header Protection
        // =====================================================================
        $this->assertGlobalCsrfEnabled();
        $security = config(Security::class);
        $this->assertNotEmpty($security->headerName, 'Header CSRF untuk request AJAX (mis. X-CSRF-TOKEN) wajib terkonfigurasi.');

        // =====================================================================
        // PILAR 2: Anti-XSS Output Escaping
        // =====================================================================
        $xssPayload = '<script>alert(1)</script>';
        $escaped    = function_exists('esc')
            ? esc($xssPayload)
            : htmlspecialchars($xssPayload, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $this->assertStringNotContainsString('<script>', $escaped, 'Payload XSS wajib di-escape sebelum dirender ke HTML.');
        $this->assertStringContainsString('&lt;script&gt;', $escaped);

        $viewFiles = array_merge(
            $this->findProjectFiles('app/Views'),
            $this->findProjectFiles('app/Modules')
        );
        $escUsageCount = 0;
        foreach ($viewFiles as $vf) {
            if (! str_ends_with($vf, '.php')) {
                continue;
            }
            $vSrc = (string) file_get_contents($vf);
            if (preg_match('/\besc\s*\(/', $vSrc) === 1) {
                $escUsageCount++;
            }
            $this->assertDoesNotMatchRegularExpression(
                '/<\?=\s*\$_(GET|POST|REQUEST)\b/',
                $vSrc,
                "View {$vf} dilarang mencetak superglobal mentah tanpa escaping."
            );
        }
        $this->assertGreaterThan(0, $escUsageCount, 'Template view aplikasi wajib menggunakan helper esc() untuk pencegahan XSS.');

        // =====================================================================
        // PILAR 3: $allowedFields & Anti Mass Assignment
        // =====================================================================
        $modelFiles = array_merge(
            $this->findProjectFiles('app/Models'),
            $this->findProjectFiles('app/Modules')
        );
        $checkedModels = 0;
        foreach ($modelFiles as $file) {
            if (! str_ends_with($file, 'Model.php')) {
                continue;
            }
            $checkedModels++;
            $src = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression(
                '/\$protectFields\s*=\s*false/i',
                $src,
                "Model {$file} wajib mengaktifkan \$protectFields = true."
            );
            $this->assertDoesNotMatchRegularExpression(
                '/\$allowedFields\s*=\s*\[[^\]]*[\'"]id[\'"]/is',
                $src,
                "Model {$file} tidak boleh memasukkan 'id' ke \$allowedFields."
            );
        }
        $this->assertGreaterThan(0, $checkedModels, 'Minimal 1 file Model aplikasi harus teraudit.');

        // Simulasi penyaringan mass assignment terhadap field terproteksi (id, role_id, is_active)
        $allowedProfileFields = ['full_name', 'email', 'phone'];
        $untrustedPayload     = [
            'id'        => 1,
            'role_id'   => 1,
            'is_active' => true,
            'full_name' => 'Staff Gudang Uji',
        ];
        $filteredPayload = array_intersect_key($untrustedPayload, array_flip($allowedProfileFields));
        $this->assertArrayNotHasKey('id', $filteredPayload);
        $this->assertArrayNotHasKey('role_id', $filteredPayload);
        $this->assertArrayNotHasKey('is_active', $filteredPayload);
        $this->assertSame(['full_name' => 'Staff Gudang Uji'], $filteredPayload);

        // =====================================================================
        // PILAR 4: SafeRedirect Whitelist
        // =====================================================================
        $this->assertSame('/dashboard', $this->resolveSafeRedirect('https://evil.com'));
        $this->assertSame('/dashboard', $this->resolveSafeRedirect('//evil.com'));
        $this->assertSame('/dashboard', $this->resolveSafeRedirect('/\\evil.com'));
        $this->assertSame('/dashboard', $this->resolveSafeRedirect("https://evil.com\r\nSet-Cookie: evil=1"));
        $this->assertSame('/warehouse/spbb', $this->resolveSafeRedirect('/warehouse/spbb'));

        // =====================================================================
        // PILAR 5: RBAC Server-Side
        // =====================================================================
        $this->assertTrue($this->tableExists('roles'));
        $this->assertTrue($this->tableExists('permissions'));
        $this->assertTrue($this->tableExists('role_permissions'));

        $filtersConfig = config(Filters::class);
        $this->assertNotEmpty($this->findProjectFiles('app/Filters'), 'Folder app/Filters wajib memiliki filter RBAC/Auth server-side.');
        $this->assertGreaterThan(3, count($filtersConfig->aliases ?? []));

        $unauthorizedSysPerms = $db->table('role_permissions rp')
            ->join('roles r', 'r.id = rp.role_id')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->where('r.code !=', 'admin_master')
            ->groupStart()
                ->where('p.code', 'sys.master.manage')
                ->orLike('p.code', 'sys.user', 'after')
            ->groupEnd()
            ->countAllResults();
        $this->assertSame(0, $unauthorizedSysPerms, 'Role non-admin tidak boleh memiliki permission administratif modul SYS.');

        // =====================================================================
        // PILAR 6: Redaksi Kredensial pada Audit Trail (master_log_activities)
        // =====================================================================
        $this->assertTrue($this->tableExists('master_log_activities'));

        $codeFiles = array_merge(
            $this->findProjectFiles('app/Libraries'),
            $this->findProjectFiles('app/Models'),
            $this->findProjectFiles('app/Controllers'),
            $this->findProjectFiles('app/Modules')
        );
        $hasRedactionLogic = false;
        foreach ($codeFiles as $cf) {
            $cSrc = (string) file_get_contents($cf);
            if (preg_match('/REDACTED|\*\*\*|redact/i', $cSrc) === 1
                && preg_match('/password|pin_hash|totp_secret|recovery/i', $cSrc) === 1) {
                $hasRedactionLogic = true;
                break;
            }
        }
        $this->assertTrue($hasRedactionLogic, 'Layanan audit trail wajib memiliki mekanisme redaksi kredensial rahasia.');

        // Uji fungsi redaksi kredensial terhadap payload ubah password/PIN/TOTP
        $sensitiveKeys = ['password', 'password_hash', 'pin', 'pin_hash', 'totp_secret', 'totp_secret_encrypted', 'recovery_code'];
        $redactAudit   = static function (array $payload) use ($sensitiveKeys): array {
            foreach ($payload as $k => $v) {
                if (in_array(strtolower((string) $k), $sensitiveKeys, true)) {
                    $payload[$k] = '[REDACTED]';
                }
            }

            return $payload;
        };

        $redacted = $redactAudit([
            'username'              => 'admin_jfn',
            'password_hash'         => '$2y$10$secretHashValue',
            'pin_hash'              => '$2y$10$secretPinHash',
            'totp_secret_encrypted' => 'BASE32SECRETKEY',
        ]);
        $this->assertSame('admin_jfn', $redacted['username']);
        $this->assertSame('[REDACTED]', $redacted['password_hash']);
        $this->assertSame('[REDACTED]', $redacted['pin_hash']);
        $this->assertSame('[REDACTED]', $redacted['totp_secret_encrypted']);

        // Audit isi kolom payload pada master_log_activities di PostgreSQL: tidak boleh ada hash/secret mentah
        $logCols = array_column(
            $db->query(
                "SELECT column_name
                 FROM information_schema.columns
                 WHERE table_schema = 'public' AND table_name = 'master_log_activities'"
            )->getResultArray(),
            'column_name'
        );

        foreach (['old_values', 'new_values'] as $jsonCol) {
            if (! in_array($jsonCol, $logCols, true)) {
                continue;
            }
            $leakedRows = $db->query(
                "SELECT id
                 FROM master_log_activities
                 WHERE CAST({$jsonCol} AS TEXT) ~ '\\$2[aby]\\$[0-9]{2}\\$'
                    OR CAST({$jsonCol} AS TEXT) ILIKE '%\"totp_secret_encrypted\":\"JBSWY%'"
            )->getResultArray();
            $this->assertEmpty($leakedRows, "Kolom {$jsonCol} pada master_log_activities tidak boleh menyimpan hash password/PIN atau secret TOTP mentah.");
        }
    }
}
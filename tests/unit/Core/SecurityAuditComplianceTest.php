<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use CodeIgniter\Test\CIUnitTestCase;
use Config\Filters;
use Modules\Core\Security\SafeRedirect;
use Modules\Core\Services\AuditLogService;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RegexIterator;

final class SecurityAuditComplianceTest extends CIUnitTestCase
{
    public function testSafeRedirectAllowsValidInternalPaths(): void
    {
        $this->assertSame('/d2/spbb', SafeRedirect::resolve('/d2/spbb'));
        $this->assertSame('/d1/sales-orders?status=Draft', SafeRedirect::resolve('/d1/sales-orders?status=Draft'));
        $this->assertSame('/dashboard/sales', SafeRedirect::resolve('/dashboard/sales'));
        $this->assertSame('/sales/orders/12', SafeRedirect::resolve('/sales/orders/12'));
        $this->assertSame('/warehouse/spbb', SafeRedirect::resolve('/warehouse/spbb'));
        $this->assertSame('/logistics/delivery-orders?tab=history', SafeRedirect::resolve('/logistics/delivery-orders?tab=history'));
    }

    public function testSafeRedirectRejectsOpenRedirectVectors(): void
    {
        $vectors = [
            'https://evil.com',
            'http://evil.com/dashboard',
            '//evil.com',
            '/\\evil.com',
            'javascript:alert(1)',
            'data:text/html,<script>alert(1)</script>',
            '/%2f%2fevil.com',
            '/%5cevil.com',
            "/dashboard\r\nSet-Cookie: evil=1",
            '/login',
            '/auth/verify',
            '/unknown-external-prefix',
            '',
            null,
        ];

        foreach ($vectors as $vector) {
            $this->assertSame(
                '/dashboard',
                SafeRedirect::resolve($vector, '/dashboard'),
                'Failed to reject redirect vector: ' . var_export($vector, true)
            );
        }
    }

    public function testAllModelsProtectFieldsAndExcludeIdFromAllowedFields(): void
    {
        $dirs = [APPPATH . 'Models', APPPATH . 'Modules'];
        $checked = 0;

        foreach ($dirs as $dir) {
            if (! is_dir($dir)) {
                continue;
            }

            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
            $phpFiles = new RegexIterator($it, '/Model\.php$/i');

            foreach ($phpFiles as $file) {
                $path = $file->getPathname();
                $content = (string) file_get_contents($path);

                // Skip interfaces or non-Model classes.
                if (! str_contains($content, 'extends Model')) {
                    continue;
                }

                $checked++;

                $this->assertDoesNotMatchRegularExpression(
                    '/\$protectFields\s*=\s*false\b/',
                    $content,
                    "Model must keep \$protectFields = true: {$path}"
                );

                $this->assertMatchesRegularExpression(
                    '/\$allowedFields\s*=\s*\[(.*?)\]/s',
                    $content,
                    "Model must explicitly define \$allowedFields: {$path}"
                );

                preg_match('/\$allowedFields\s*=\s*\[(.*?)\]/s', $content, $matches);
                $fieldsBlock = trim($matches[1] ?? '');

                $this->assertNotSame('', $fieldsBlock, "Model \$allowedFields must not be empty: {$path}");
                $this->assertDoesNotMatchRegularExpression(
                    "/['\"]id['\"]/",
                    $fieldsBlock,
                    "Model \$allowedFields must not include 'id': {$path}"
                );
            }
        }

        $this->assertGreaterThan(0, $checked, 'Expected at least one Model file to be audited.');
    }

    public function testAuditLogServiceRedactsSensitiveFieldsRecursively(): void
    {
        $svc = new AuditLogService();
        $input = [
            'username'              => 'admin_jfn',
            'password_hash'         => '$2y$10$secret',
            'pin_hash'              => '$2y$10$pinsecret',
            'totp_secret_encrypted' => 'enc_secret',
            'otp'                   => '123456',
            'active_session_token'  => 'tok_abc',
            'nested'                => [
                'recovery_code' => 'ABCD-EFGH',
                'note'          => 'keep_this',
            ],
        ];

        $redacted = $svc->redactSensitiveData($input);

        $this->assertSame('admin_jfn', $redacted['username']);
        $this->assertSame('[REDACTED]', $redacted['password_hash']);
        $this->assertSame('[REDACTED]', $redacted['pin_hash']);
        $this->assertSame('[REDACTED]', $redacted['totp_secret_encrypted']);
        $this->assertSame('[REDACTED]', $redacted['otp']);
        $this->assertSame('[REDACTED]', $redacted['active_session_token']);
        $this->assertSame('[REDACTED]', $redacted['nested']['recovery_code']);
        $this->assertSame('keep_this', $redacted['nested']['note']);
    }

    public function testCsrfAndSecureHeadersAreGloballyEnabled(): void
    {
        $filters = new Filters();

        $before = $filters->globals['before'];
        $this->assertArrayHasKey('csrf', $before, 'CSRF filter must be enabled in globals.before.');
        $except = (array) ($before['csrf']['except'] ?? []);
        foreach ($except as $pattern) {
            $this->assertStringStartsWith(
                'api/v1/',
                (string) $pattern,
                'CSRF except list must only exclude stateless api/v1/* routes, found: ' . $pattern
            );
        }

        $after = $filters->globals['after'];
        $this->assertTrue(
            in_array('secureheaders', $after, true) || array_key_exists('secureheaders', $after),
            'secureheaders filter must be enabled in globals.after.'
        );
    }
}

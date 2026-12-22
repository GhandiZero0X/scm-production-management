<?php

declare(strict_types=1);

namespace Modules\Core\Security;

/**
 * Whitelist-based internal redirect validator to prevent Open Redirect (CWE-601).
 */
final class SafeRedirect
{
    /**
     * Allowed internal route prefixes matching the application's route table.
     *
     * @var list<string>
     */
    private const ALLOWED_PREFIXES = [
        'dashboard',
        'account',
        'admin',
        'audit',
        'master',
        'sales',
        'manager-so',
        'manajemen',
        'warehouse',
        'd2',
        'd1',
        'd3',
        'd4',
        'production',
        'ppic',
        'qc',
        'logistics',
        'delivery-orders',
        'reports',
        'notifications',
        'preview-ui',
    ];

    /**
     * Resolve a dynamic redirect target to a safe internal path, or return $fallback.
     */
    public static function resolve(?string $target, string $fallback = '/dashboard'): string
    {
        $sanitized = self::validate($target);

        return $sanitized ?? $fallback;
    }

    /**
     * Validate a dynamic redirect target. Returns null if unsafe or disallowed.
     */
    public static function validate(?string $target): ?string
    {
        if ($target === null) {
            return null;
        }

        $target = trim($target);
        if ($target === '') {
            return null;
        }

        // Reject control chars, CRLF, null bytes, and backslashes (raw or encoded).
        if (preg_match('/[\r\n\x00-\x1f\\\\]/', $target) === 1) {
            return null;
        }

        $decoded = rawurldecode($target);
        $decodedTwice = rawurldecode($decoded);
        foreach ([$decoded, $decodedTwice] as $variant) {
            if (preg_match('/[\r\n\x00-\x1f\\\\]/', $variant) === 1) {
                return null;
            }
            if (str_starts_with($variant, '//') || str_contains($variant, '://')) {
                return null;
            }
            if (preg_match('/^\s*(javascript|data|vbscript)\s*:/i', $variant) === 1) {
                return null;
            }
        }

        // Must be a single-slash relative internal path (not protocol-relative //).
        if (! str_starts_with($target, '/') || str_starts_with($target, '//')) {
            return null;
        }

        $path = parse_url($target, PHP_URL_PATH);
        if (! is_string($path) || $path === '' || str_starts_with($path, '//')) {
            return null;
        }

        $normalizedPath = preg_replace('#^index\.php/#i', '', ltrim($path, '/')) ?? ltrim($path, '/');
        $normalizedPath = ltrim($normalizedPath, '/');

        if ($normalizedPath === '' || $normalizedPath === 'login' || $normalizedPath === 'logout' || $normalizedPath === 'auth' || str_starts_with($normalizedPath, 'auth/')) {
            return null;
        }

        $firstSegment = strtolower(explode('/', $normalizedPath, 2)[0]);
        if (! in_array($firstSegment, self::ALLOWED_PREFIXES, true)) {
            return null;
        }

        return $target;
    }
}

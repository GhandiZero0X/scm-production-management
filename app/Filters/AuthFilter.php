<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\RoleDashboardService;
use CodeIgniter\Cookie\Cookie;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Cookie as CookieConfig;
use Config\Services;
use Config\Session as SessionConfig;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Services\AuthService;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = Services::session();
        $isApi   = $this->wantsJson($request);

        // 1. Anti-bypass: block pending MFA / Setup-PIN sessions immediately
        if ($this->isPendingAuthSession($session)) {
            if ($isApi) {
                return $this->jsonError(
                    401,
                    'VAL-009',
                    'Verifikasi MFA belum selesai. Silakan selesaikan autentikasi terlebih dahulu.'
                );
            }

            $stage     = (string) ($session->get('auth_pending_stage') ?? '');
            $expiresAt = (int) ($session->get('auth_pending_expires_at') ?? 0);
            if ($expiresAt > 0 && time() > $expiresAt) {
                $this->clearAuthSession($session);

                return redirect()->to(site_url('login'))
                    ->with('error', 'Sesi berakhir karena tidak aktif. Silakan login kembali.');
            }

            if ($stage === AuthService::STAGE_SETUP_PIN) {
                return redirect()->to(site_url('auth/create-pin'));
            }

            if ($stage === AuthService::STAGE_MFA_VERIFY) {
                return redirect()->to(site_url('auth/verify'));
            }

            $this->clearAuthSession($session);

            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi berakhir karena tidak aktif. Silakan login kembali.');
        }

        // 2. Development-only auto-auth fallback when no real session exists
        $userId   = (int) ($session->get('user_id') ?? 0);
        $roleCode = trim((string) ($session->get('role_code') ?? ''));
        if (($userId <= 0 || $roleCode === '') && $this->isDevAutoAuthEnabled()) {
            $this->hydrateDevSession($session);
            $userId   = (int) $session->get('user_id');
            $roleCode = trim((string) $session->get('role_code'));
        }

        // 3. Verify full authenticated session
        $isFullSession = $userId > 0 && $roleCode !== '';
        if (ENVIRONMENT !== 'testing') {
            $isFullSession = $isFullSession
                && $session->get('is_logged_in') === true
                && $session->get('mfa_verified') === true;
        } else {
            $isFullSession = $isFullSession
                && $session->get('is_logged_in') !== false
                && $session->get('mfa_verified') !== false;
        }

        if (! $isFullSession) {
            if ($isApi) {
                return $this->jsonError(
                    401,
                    'VAL-009',
                    'Sesi berakhir karena tidak aktif. Silakan login kembali.'
                );
            }

            $loginUrl = site_url('login');
            $reqPath  = '/' . ltrim((string) $request->getUri()->getPath(), '/');
            $safeRed  = Services::authService()->sanitizeRedirectPath($reqPath);
            if ($safeRed !== null) {
                $loginUrl .= '?redirect=' . rawurlencode($safeRed);
            }

            return redirect()->to($loginUrl);
        }

        // 3b. Single Active Session validation (kick out superseded sessions from old devices)
        $singleSessionResponse = $this->validateSingleActiveSession($request, $session, $userId, $roleCode, $isApi);
        if ($singleSessionResponse !== null) {
            return $singleSessionResponse;
        }

        // 4a. Absolute session lifetime check (24 hours = 86400s since login_started_at)
        $authService    = Services::authService();
        $now            = $authService->now();
        $lastActivity   = (int) ($session->get('last_activity') ?? 0);
        $loginStartedAt = (int) ($session->get('login_started_at') ?? 0);
        if ($loginStartedAt <= 0) {
            $loginStartedAt = $lastActivity > 0 ? $lastActivity : $now;
            $session->set('login_started_at', $loginStartedAt);
        }

        if (($now - $loginStartedAt) > $authService->getSessionMaxLifetimeSeconds()) {
            $this->handleSessionExpired24h($request, $session);

            $message = 'Sesi login Anda telah mencapai batas maksimal 1 hari. Silakan login kembali.';
            if ($isApi) {
                return $this->expireAuthCookies($this->jsonError(401, 'VAL-009', $message), $request);
            }

            return $this->expireAuthCookies(
                redirect()->to(site_url('login?session_notice=expired_24h'))->with('error', $message),
                $request
            );
        }

        // 4b. Server-enforced Idle Lock Screen check + refresh last_activity on real user requests only
        $lockResponse = $this->enforceScreenLockAndRefreshActivity($request, $session, $isApi);
        if ($lockResponse !== null) {
            return $lockResponse;
        }

        // 5. Permission check (if arguments supplied)
        if (! empty($arguments)) {
            $permissions = $session->get('permissions') ?? [];
            $any         = ($arguments[0] ?? '') === 'any';
            $required    = $any ? array_slice($arguments, 1) : $arguments;
            $allowed     = $any
                ? array_intersect($required, $permissions) !== []
                : array_diff($required, $permissions) === [];

            if (! $allowed) {
                if ($isApi) {
                    return $this->jsonError(
                        403,
                        'VAL-003',
                        'Anda tidak memiliki hak akses untuk aksi ini.'
                    );
                }

                return redirect()->to((new RoleDashboardService())->urlForRole($roleCode))
                    ->with('error', 'Anda tidak memiliki hak akses untuk aksi ini.');
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $path = trim($request->getUri()->getPath(), '/');
        if (
            $request->getHeaderLine('X-Live-Refresh') === '1'
            || str_starts_with($path, 'auth/session/')
            || str_starts_with($path, 'index.php/auth/session/')
        ) {
            $response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        }

        $this->syncSessionCookie($request, $response);

        return null;
    }

    /**
     * Validates that the current PHP session token matches the user's single active session token.
     */
    public function validateSingleActiveSession(
        RequestInterface $request,
        object $session,
        int $userId,
        string $roleCode,
        bool $isApi
    ): ?ResponseInterface {
        $isDevFallback = $session->get('is_dev_fallback') === true;
        if ($isDevFallback || (ENVIRONMENT === 'testing' && $session->get('session_token') === null)) {
            return null;
        }

        $sessionCheck = Services::authService()->validateActiveSession(
            $userId,
            (string) ($session->get('session_token') ?? '')
        );

        if ($sessionCheck['valid']) {
            return null;
        }

        $reason      = (string) ($sessionCheck['reason'] ?? 'SESSION_REVOKED');
        $sessionUser = [
            'user_id'   => $userId,
            'username'  => (string) ($session->get('username') ?? ''),
            'role_code' => $roleCode,
        ];

        try {
            Services::authService()->recordSessionInvalidated($sessionUser, $reason, [
                'ip_address' => $request->getIPAddress(),
                'user_agent' => method_exists($request, 'getUserAgent') ? (string) $request->getUserAgent() : null,
            ]);
        } catch (\Throwable) {
            // Do not block session invalidation if audit DB is unavailable
        }

        $this->clearAuthSession($session);

        $message = match ($reason) {
            'CONCURRENT_LOGIN' => 'Akun Anda sedang digunakan di perangkat lain. Sesi di perangkat ini telah diakhiri.',
            'ACCOUNT_INACTIVE' => 'Akun Anda telah dinonaktifkan. Silakan hubungi Admin.',
            default            => 'Sesi Anda telah berakhir. Silakan login kembali.',
        };

        if ($isApi) {
            return $this->expireAuthCookies($this->jsonError(401, 'VAL-009', $message), $request);
        }

        return $this->expireAuthCookies(
            redirect()->to(site_url('login'))->with('error', $message),
            $request
        );
    }

    private function isPendingAuthSession(object $session): bool
    {
        return (int) ($session->get('auth_pending_user_id') ?? 0) > 0
            || $session->get('is_logged_in') === false
            || $session->get('mfa_verified') === false;
    }

    private function handleSessionExpired24h(RequestInterface $request, object $session): void
    {
        $sessionUser = [
            'user_id'       => (int) ($session->get('user_id') ?? 0),
            'username'      => (string) ($session->get('username') ?? ''),
            'role_code'     => (string) ($session->get('role_code') ?? ''),
            'session_token' => (string) ($session->get('session_token') ?? ''),
        ];
        $loginStartedAt = (int) ($session->get('login_started_at') ?? 0);

        try {
            Services::authService()->checkAbsoluteSessionLifetime($loginStartedAt, $sessionUser, [
                'ip_address' => $request->getIPAddress(),
                'user_agent' => method_exists($request, 'getUserAgent') ? (string) $request->getUserAgent() : null,
            ]);
        } catch (DomainValidationException) {
            // Expected expiry exception; audit already recorded inside checkAbsoluteSessionLifetime
        } catch (\Throwable) {
            // Do not block session invalidation if audit DB is unavailable
        }

        $this->clearAuthSession($session);
    }

    /**
     * Enforces server-side Lock Screen after inactivity without destroying the session.
     * Background polling never resets last_activity and receives 423 Locked when locked.
     */
    public function enforceScreenLockAndRefreshActivity(
        RequestInterface $request,
        object $session,
        bool $isApi
    ): ?ResponseInterface {
        $authService       = Services::authService();
        $now               = $authService->now();
        $lastActivity      = (int) ($session->get('last_activity') ?? 0);
        $idleSeconds       = $authService->getIdleLockSeconds();
        $isPoll            = $this->isBackgroundPoll($request);
        $lockScreenEnabled = $session->get('lock_screen_enabled') !== false;
        $isScreenLocked    = $session->get('screen_locked') === true;

        if ($lockScreenEnabled && ! $isScreenLocked && $lastActivity > 0 && ($now - $lastActivity) > $idleSeconds) {
            $lockData = [
                'screen_locked' => true,
                'locked_at'     => $now,
            ];

            if (! $isApi && ! $isPoll && strtoupper($request->getMethod()) === 'GET') {
                $returnUrl = $this->extractSafeReturnUrl($request, $authService);
                if ($returnUrl !== null) {
                    $lockData['lock_return_url'] = $returnUrl;
                }
            }

            $session->set($lockData);

            $sessionUser = [
                'user_id'   => (int) ($session->get('user_id') ?? 0),
                'username'  => (string) ($session->get('username') ?? ''),
                'role_code' => (string) ($session->get('role_code') ?? ''),
            ];
            try {
                $authService->recordScreenLocked($sessionUser, [
                    'ip_address' => $request->getIPAddress(),
                    'user_agent' => method_exists($request, 'getUserAgent') ? (string) $request->getUserAgent() : null,
                ], 'IDLE_LOCK');
            } catch (\Throwable) {
                // Do not block lock screen enforcement if audit DB is unavailable
            }

            $isScreenLocked = true;
        }

        if ($isScreenLocked) {
            if (! $isApi && ! $isPoll && strtoupper($request->getMethod()) === 'GET' && empty($session->get('lock_return_url'))) {
                $returnUrl = $this->extractSafeReturnUrl($request, $authService);
                if ($returnUrl !== null) {
                    $session->set('lock_return_url', $returnUrl);
                }
            }

            if ($isApi || $isPoll) {
                $durationLabel = $authService->formatIdleDurationLabel($idleSeconds);

                return Services::response()
                    ->setStatusCode(423)
                    ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
                    ->setContentType('application/json', 'utf-8')
                    ->setJSON([
                        'status'     => 'error',
                        'error_code' => 'VAL-009',
                        'locked'     => true,
                        'message'    => "Layar terkunci karena tidak ada aktivitas selama {$durationLabel}. Silakan masukkan PIN 6 digit untuk membuka kunci.",
                        'lock_url'   => site_url('auth/lock-screen'),
                        'errors'     => (object) [],
                    ]);
            }

            return redirect()->to(site_url('auth/lock-screen'))
                ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        }

        if (! $isPoll) {
            $session->set([
                'last_activity'      => $now,
                'session_expires_at' => $now + $authService->getSessionSlidingExpirationSeconds(),
            ]);
        }

        return null;
    }

    private function extractSafeReturnUrl(RequestInterface $request, AuthService $authService): ?string
    {
        $uri  = $request->getUri();
        $raw  = ltrim((string) $uri->getPath(), '/');
        $raw  = preg_replace('#^index\.php/#i', '', $raw) ?? $raw;
        $path = '/' . ltrim($raw, '/');

        $query = (string) $uri->getQuery();
        if ($query !== '') {
            $path .= '?' . $query;
        }

        return $authService->sanitizeRedirectPath($path);
    }

    public function isBackgroundPoll(RequestInterface $request): bool
    {
        if (
            $request->getHeaderLine('X-Jfn-Background-Poll') === '1'
            || $request->getHeaderLine('X-Live-Refresh') === '1'
        ) {
            return true;
        }

        $path = trim($request->getUri()->getPath(), '/');

        return $path === 'api/v1/notifications'
            || $path === 'index.php/api/v1/notifications'
            || $path === 'd2/notifications/poll'
            || $path === 'index.php/d2/notifications/poll'
            || $path === 'notifications/poll'
            || $path === 'index.php/notifications/poll'
            || $path === 'production/notifications/poll'
            || $path === 'index.php/production/notifications/poll';
    }

    /**
     * Synchronizes the CI4 session cookie expiration with sliding real-user activity.
     * - Background polling requests never extend the session cookie (any queued refresh cookie is stripped).
     * - Active non-locked real user requests slide the cookie expiration forward to now + Config\Session::$expiration.
     * - Explicit deletion/expired cookies (logout / 24h expiry) are left untouched.
     */
    private function syncSessionCookie(RequestInterface $request, ResponseInterface $response): void
    {
        if (! method_exists($response, 'getCookieStore')) {
            return;
        }

        $sessionConfig = config(SessionConfig::class);
        $cookieName    = $sessionConfig->cookieName;
        $store         = $response->getCookieStore();

        if ($store->has($cookieName)) {
            $existing = $store->get($cookieName);
            if ($existing->getValue() === '' || $existing->isExpired()) {
                return;
            }
        }

        if ($this->isBackgroundPoll($request)) {
            if ($store->has($cookieName)) {
                $newStore = $store->remove($cookieName);
                $store->clear();
                foreach ($newStore as $cookie) {
                    $response->setCookie($cookie);
                }
            }

            return;
        }

        $session = Services::session();
        $userId  = (int) ($session->get('user_id') ?? 0);
        if ($userId <= 0 || $session->get('screen_locked') === true) {
            return;
        }

        if (ENVIRONMENT !== 'testing') {
            if ($session->get('is_logged_in') !== true || $session->get('mfa_verified') !== true) {
                return;
            }
        } elseif ($session->get('is_logged_in') === false || $session->get('mfa_verified') === false) {
            return;
        }

        $sid = session_id();
        if ($sid === '' && ENVIRONMENT === 'testing' && $request instanceof IncomingRequest) {
            $sid = (string) ($request->getCookie($cookieName) ?? '');
        }
        if ($sid === '') {
            return;
        }

        $cookieConfig = config(CookieConfig::class);
        $expires      = $sessionConfig->expiration === 0
            ? 0
            : (Services::authService()->now() + $sessionConfig->expiration);

        $sessionCookie = (new Cookie($cookieName, $sid, [
            'expires'  => $expires,
            'path'     => $cookieConfig->path,
            'domain'   => $cookieConfig->domain,
            'secure'   => $cookieConfig->secure,
            'httponly' => true,
            'samesite' => $cookieConfig->samesite,
            'raw'      => $cookieConfig->raw,
        ]))->withPrefix('');

        $response->setCookie($sessionCookie);
    }

    private function expireAuthCookies(ResponseInterface $response, RequestInterface $request): ResponseInterface
    {
        $isHttps           = $request instanceof IncomingRequest
            && ($request->isSecure() || strtolower((string) $request->getHeaderLine('X-Forwarded-Proto')) === 'https');
        $sessionCookieName = config('Session')->cookieName;

        $response->setCookie('jfn_remember', '', -3600, '', '/', '', $isHttps, true, 'Lax');
        $response->setCookie($sessionCookieName, '', -3600, '', '/', '', $isHttps, true, 'Lax');

        return $response;
    }

    private function clearAuthSession(object $session): void
    {
        $session->remove([
            'user_id',
            'full_name',
            'username',
            'email',
            'role_id',
            'role_code',
            'role_name',
            'domain_code',
            'permissions',
            'is_logged_in',
            'mfa_verified',
            'login_started_at',
            'last_activity',
            'session_expires_at',
            'lock_screen_enabled',
            'screen_locked',
            'locked_at',
            'lock_return_url',
            'session_token',
            'is_dev_fallback',
            'auth_pending_user_id',
            'auth_pending_stage',
            'auth_pending_remember',
            'auth_pending_expires_at',
            'auth_pending_redirect',
        ]);
        $session->regenerate(true);
    }

    private function isDevAutoAuthEnabled(): bool
    {
        if (ENVIRONMENT !== 'development') {
            return false;
        }

        return filter_var(env('APP_DEV_AUTO_AUTH', false), FILTER_VALIDATE_BOOLEAN);
    }

    private function hydrateDevSession(object $session): void
    {
        $session->set([
            'user_id'         => 1,
            'full_name'       => 'Andi Pratama',
            'username'        => 'admin_jfn',
            'email'           => 'admin@jfn.co.id',
            'role_id'         => 1,
            'role_code'       => 'admin_master',
            'role_name'       => 'Admin Master Data',
            'domain_code'     => 'SYS',
            'permissions'     => ['sys.master.manage', 'sys.export.report'],
            'is_logged_in'     => true,
            'mfa_verified'     => true,
            'login_started_at'    => time(),
            'last_activity'       => time(),
            'session_expires_at'  => time() + Services::authService()->getSessionSlidingExpirationSeconds(),
            'lock_screen_enabled' => true,
            'screen_locked'       => false,
            'is_dev_fallback'     => true,
        ]);
    }

    private function wantsJson(RequestInterface $request): bool
    {
        $path = trim($request->getUri()->getPath(), '/');
        if (
            str_starts_with($path, 'api/v1/')
            || str_starts_with($path, 'index.php/api/v1/')
            || $path === 'd2/notifications/poll'
            || $path === 'index.php/d2/notifications/poll'
            || $path === 'notifications/poll'
            || $path === 'index.php/notifications/poll'
            || $path === 'production/notifications/poll'
            || $path === 'index.php/production/notifications/poll'
            || $path === 'auth/session/keep-alive'
            || $path === 'index.php/auth/session/keep-alive'
            || $path === 'auth/session/heartbeat'
            || $path === 'index.php/auth/session/heartbeat'
        ) {
            return true;
        }

        if ($request instanceof IncomingRequest && $request->isAJAX()) {
            return true;
        }

        return str_contains((string) $request->getHeaderLine('Accept'), 'application/json');
    }

    private function jsonError(int $status, string $errorCode, string $message): ResponseInterface
    {
        return Services::response()
            ->setStatusCode($status)
            ->setContentType('application/json', 'utf-8')
            ->setJSON([
                'status'     => 'error',
                'error_code' => $errorCode,
                'message'    => $message,
                'errors'     => (object) [],
            ]);
    }
}

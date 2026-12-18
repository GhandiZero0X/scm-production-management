<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\RoleDashboardService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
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
        $isDevFallback = $session->get('is_dev_fallback') === true;
        if (! $isDevFallback && (ENVIRONMENT !== 'testing' || $session->get('session_token') !== null)) {
            $sessionCheck = Services::authService()->validateActiveSession(
                $userId,
                (string) ($session->get('session_token') ?? '')
            );

            if (! $sessionCheck['valid']) {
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
                    return $this->jsonError(401, 'VAL-009', $message);
                }

                return redirect()->to(site_url('login'))
                    ->with('error', $message);
            }
        }

        // 4. Idle timeout check (30 minutes = 1800s)
        $lastActivity = (int) ($session->get('last_activity') ?? 0);
        if ($lastActivity > 0 && (time() - $lastActivity) > AuthService::IDLE_TIMEOUT_SECONDS) {
            $this->handleIdleTimeout($request, $session);

            if ($isApi) {
                return $this->jsonError(
                    401,
                    'VAL-009',
                    'Sesi berakhir karena tidak aktif. Silakan login kembali.'
                );
            }

            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi berakhir karena tidak aktif. Silakan login kembali.');
        }

        $session->set('last_activity', time());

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
        return null;
    }

    private function isPendingAuthSession(object $session): bool
    {
        return (int) ($session->get('auth_pending_user_id') ?? 0) > 0
            || $session->get('is_logged_in') === false
            || $session->get('mfa_verified') === false;
    }

    private function handleIdleTimeout(RequestInterface $request, object $session): void
    {
        $sessionUser = [
            'user_id'       => (int) ($session->get('user_id') ?? 0),
            'username'      => (string) ($session->get('username') ?? ''),
            'role_code'     => (string) ($session->get('role_code') ?? ''),
            'session_token' => (string) ($session->get('session_token') ?? ''),
        ];
        $lastActivity = (int) ($session->get('last_activity') ?? 0);

        try {
            Services::authService()->checkIdleTimeout($lastActivity, $sessionUser, [
                'ip_address' => $request->getIPAddress(),
                'user_agent' => method_exists($request, 'getUserAgent') ? (string) $request->getUserAgent() : null,
            ]);
        } catch (DomainValidationException) {
            // Expected timeout exception; audit already recorded inside checkIdleTimeout
        } catch (\Throwable) {
            // Do not block session invalidation if audit DB is unavailable
        }

        $this->clearAuthSession($session);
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
            'last_activity',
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
            'is_logged_in'    => true,
            'mfa_verified'    => true,
            'last_activity'   => time(),
            'is_dev_fallback' => true,
        ]);
    }

    private function wantsJson(RequestInterface $request): bool
    {
        $path = trim($request->getUri()->getPath(), '/');
        if (str_starts_with($path, 'api/v1/') || str_starts_with($path, 'index.php/api/v1/')) {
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

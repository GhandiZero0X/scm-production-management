<?php

declare(strict_types=1);

namespace App\Filters;

use App\Modules\D2\Support\D2ValidationHelper;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Services\AuthService;

/**
 * RBAC & Dev-Auth Filter for Domain D2 (API v1 & Web UI).
 *
 * Reads session('user_id') and session('role_code').
 * When ENVIRONMENT === 'development' and APP_DEV_AUTO_AUTH=true, falls back to
 * seeder user `wh_jfn` (user_id = 6, role_code = 'warehouse').
 */
class WarehouseRbacFilter implements FilterInterface
{
    /**
     * @var list<string>
     */
    private const DEFAULT_READ_ROLES = [
        'admin_master',
        'sales',
        'manager_sales',
        'ppic_manager',
        'production',
        'warehouse',
        'qc_inspector',
        'logistics',
        'manajemen',
    ];

    /**
     * @param list<string>|null $arguments Allowed role codes, permission keys, or `err=VAL-XXX` directive
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = Services::session();
        $isJson  = $this->wantsJson($request);

        if (
            (int) ($session->get('auth_pending_user_id') ?? 0) > 0
            || $session->get('is_logged_in') === false
            || $session->get('mfa_verified') === false
        ) {
            if ($isJson) {
                return $this->jsonError(
                    401,
                    'VAL-009',
                    'Verifikasi MFA belum selesai. Silakan selesaikan autentikasi terlebih dahulu.'
                );
            }

            $stage = (string) ($session->get('auth_pending_stage') ?? '');
            if ($stage === AuthService::STAGE_SETUP_PIN) {
                return redirect()->to(site_url('auth/create-pin'));
            }
            if ($stage === AuthService::STAGE_MFA_VERIFY) {
                return redirect()->to(site_url('auth/verify'));
            }

            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi berakhir karena tidak aktif. Silakan masuk kembali.');
        }

        $userId   = (int) ($session->get('user_id') ?? 0);
        $roleCode = trim((string) ($session->get('role_code') ?? ''));

        if (($userId <= 0 || $roleCode === '') && $this->isDevAutoAuthEnabled()) {
            $this->hydrateDevSession();
            $userId   = (int) $session->get('user_id');
            $roleCode = trim((string) $session->get('role_code'));
        }

        $isFullSession = $userId > 0 && $roleCode !== '';
        if (ENVIRONMENT !== 'testing') {
            $isFullSession = $isFullSession
                && $session->get('is_logged_in') === true
                && $session->get('mfa_verified') === true;
        }

        if (! $isFullSession) {
            if ($isJson) {
                return $this->jsonError(
                    401,
                    'VAL-009',
                    'Sesi berakhir karena tidak aktif. Silakan masuk kembali.'
                );
            }

            return redirect()->to(site_url('login'));
        }

        $authFilter        = new AuthFilter();
        $singleSessionResp = $authFilter->validateSingleActiveSession($request, $session, $userId, $roleCode, $isJson);
        if ($singleSessionResp !== null) {
            return $singleSessionResp;
        }

        $authService    = Services::authService();
        $now            = $authService->now();
        $lastActivity   = (int) ($session->get('last_activity') ?? 0);
        $loginStartedAt = (int) ($session->get('login_started_at') ?? 0);
        if ($loginStartedAt <= 0) {
            $loginStartedAt = $lastActivity > 0 ? $lastActivity : $now;
            $session->set('login_started_at', $loginStartedAt);
        }

        $sessionUser = [
            'user_id'       => $userId,
            'username'      => (string) ($session->get('username') ?? ''),
            'role_code'     => $roleCode,
            'session_token' => (string) ($session->get('session_token') ?? ''),
        ];
        $reqCtx = [
            'ip_address' => $request->getIPAddress(),
            'user_agent' => method_exists($request, 'getUserAgent') ? (string) $request->getUserAgent() : null,
        ];

        if (($now - $loginStartedAt) > $authService->getSessionMaxLifetimeSeconds()) {
            try {
                $authService->checkAbsoluteSessionLifetime($loginStartedAt, $sessionUser, $reqCtx);
            } catch (DomainValidationException|\Throwable) {
                // ignore
            }
            $session->remove(['user_id', 'full_name', 'username', 'email', 'role_id', 'role_code', 'role_name', 'domain_code', 'permissions', 'is_logged_in', 'mfa_verified', 'login_started_at', 'last_activity', 'session_expires_at', 'screen_locked', 'locked_at', 'lock_return_url', 'session_token', 'is_dev_fallback']);
            $session->regenerate(true);
            $msg = 'Sesi masuk Anda telah mencapai batas maksimal 1 hari. Silakan masuk kembali.';
            if ($isJson) {
                return $this->jsonError(401, 'VAL-009', $msg);
            }

            return redirect()->to(site_url('login?session_notice=expired_24h'))
                ->with('error', $msg);
        }

        $lockResponse = $authFilter->enforceScreenLockAndRefreshActivity($request, $session, $isJson);
        if ($lockResponse !== null) {
            return $lockResponse;
        }

        $errCode       = 'VAL-003';
        $requiredPerms = [];
        $allowed       = [];

        if (is_array($arguments)) {
            foreach ($arguments as $arg) {
                $item = trim((string) $arg);
                if ($item === '') {
                    continue;
                }
                if (str_starts_with($item, 'err=')) {
                    $errCode = substr($item, 4) ?: 'VAL-003';
                    continue;
                }
                if (str_starts_with($item, 'perm=')) {
                    $permCode = trim(substr($item, 5));
                    if ($permCode !== '') {
                        $requiredPerms[] = $permCode;
                    }
                    continue;
                }
                $allowed[] = $item;
            }
        }

        if ($allowed === []) {
            $allowed = self::DEFAULT_READ_ROLES;
        }

        if (in_array('d2.inventory.post', $allowed, true)) {
            if (! in_array($roleCode, ['warehouse', 'admin_master'], true)) {
                return $this->forbiddenResponse(
                    $isJson,
                    'VAL-092',
                    'Anda tidak memiliki hak akses untuk melihat informasi stok ini.'
                );
            }

            return null;
        }

        if (! in_array($roleCode, $allowed, true)) {
            $message = $this->forbiddenMessage($errCode);

            return $this->forbiddenResponse($isJson, $errCode, $message);
        }

        if ($requiredPerms !== []) {
            $sessionPerms = $session->get('permissions');
            if (is_array($sessionPerms) && $sessionPerms !== []) {
                foreach ($requiredPerms as $permCode) {
                    if ($permCode === 'd2.inventory.post' && $roleCode === 'admin_master') {
                        continue;
                    }
                    if (! in_array($permCode, $sessionPerms, true)) {
                        return $this->forbiddenResponse($isJson, $errCode, $this->forbiddenMessage($errCode));
                    }
                }
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return (new AuthFilter())->after($request, $response, $arguments);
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

        $accept = (string) $request->getHeaderLine('Accept');

        return str_contains($accept, 'application/json');
    }

    private function forbiddenMessage(string $errorCode): string
    {
        return match ($errorCode) {
            'VAL-092' => D2ValidationHelper::msg('no_stock_access', [], 'Anda tidak memiliki hak akses untuk melihat informasi stok ini.'),
            default   => D2ValidationHelper::msg('no_access', [], 'Anda tidak memiliki hak akses untuk aksi ini.'),
        };
    }

    private function forbiddenResponse(bool $isJson, string $errorCode, string $message): ResponseInterface
    {
        if ($isJson) {
            return $this->jsonError(403, $errorCode, $message);
        }

        $escapedMsg = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        $html       = <<<HTML
        <!DOCTYPE html>
        <html lang="id">
        <head><meta charset="UTF-8"><title>403 Akses Ditolak</title></head>
        <body style="font-family:sans-serif;padding:40px;color:#2B2622;">
          <h1>403 — Akses Ditolak</h1>
          <p>{$escapedMsg}</p>
        </body>
        </html>
        HTML;

        return Services::response()
            ->setStatusCode(403)
            ->setContentType('text/html', 'utf-8')
            ->setBody($html);
    }

    private function isDevAutoAuthEnabled(): bool
    {
        if (ENVIRONMENT !== 'development') {
            return false;
        }

        $flag = env('APP_DEV_AUTO_AUTH', false);

        return filter_var($flag, FILTER_VALIDATE_BOOLEAN);
    }

    private function hydrateDevSession(): void
    {
        $session = Services::session();
        $session->set([
            'user_id'         => 6,
            'username'        => 'wh_jfn',
            'full_name'       => 'Agus Gudang',
            'role_id'         => 6,
            'role_code'       => 'warehouse',
            'is_logged_in'     => true,
            'mfa_verified'     => true,
            'login_started_at'   => time(),
            'last_activity'      => time(),
            'session_expires_at' => time() + Services::authService()->getSessionSlidingExpirationSeconds(),
            'is_dev_fallback'    => true,
        ]);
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

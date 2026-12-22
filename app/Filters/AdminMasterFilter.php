<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Services\AuthService;

class AdminMasterFilter implements FilterInterface
{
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
                ->with('error', 'Sesi berakhir karena tidak aktif. Silakan login kembali.');
        }

        if (! $session->get('user_id') || (ENVIRONMENT !== 'testing' && ($session->get('is_logged_in') !== true || $session->get('mfa_verified') !== true))) {
            if ($isJson) {
                return $this->jsonError(
                    401,
                    'VAL-009',
                    'Sesi berakhir karena tidak aktif. Silakan login kembali.'
                );
            }

            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi berakhir karena tidak aktif. Silakan login kembali.');
        }

        $authService    = Services::authService();
        $lastActivity   = (int) ($session->get('last_activity') ?? 0);
        $loginStartedAt = (int) ($session->get('login_started_at') ?? 0);
        if ($loginStartedAt <= 0) {
            $loginStartedAt = $lastActivity > 0 ? $lastActivity : time();
            $session->set('login_started_at', $loginStartedAt);
        }

        $sessionUser = [
            'user_id'       => (int) ($session->get('user_id') ?? 0),
            'username'      => (string) ($session->get('username') ?? ''),
            'role_code'     => (string) ($session->get('role_code') ?? ''),
            'session_token' => (string) ($session->get('session_token') ?? ''),
        ];
        $reqCtx = [
            'ip_address' => $request->getIPAddress(),
            'user_agent' => method_exists($request, 'getUserAgent') ? (string) $request->getUserAgent() : null,
        ];

        if ((time() - $loginStartedAt) > $authService->getSessionMaxLifetimeSeconds()) {
            try {
                $authService->checkAbsoluteSessionLifetime($loginStartedAt, $sessionUser, $reqCtx);
            } catch (DomainValidationException|\Throwable) {
                // ignore
            }
            $session->remove(['user_id', 'full_name', 'username', 'email', 'role_id', 'role_code', 'role_name', 'domain_code', 'permissions', 'is_logged_in', 'mfa_verified', 'login_started_at', 'last_activity', 'session_token', 'is_dev_fallback']);
            $session->regenerate(true);
            $msg = 'Sesi login Anda telah mencapai batas maksimal 1 hari. Silakan login kembali.';
            if ($isJson) {
                return $this->jsonError(401, 'VAL-009', $msg);
            }

            return redirect()->to(site_url('login?session_notice=expired_24h'))
                ->with('error', $msg);
        }

        $autoLogoutEnabled = $session->get('auto_logout_enabled') !== false;
        if ($autoLogoutEnabled && $lastActivity > 0 && (time() - $lastActivity) > $authService->getIdleTimeoutSeconds()) {
            try {
                $authService->checkIdleTimeout($lastActivity, $sessionUser, $reqCtx);
            } catch (DomainValidationException|\Throwable) {
                // ignore
            }
            $session->remove(['user_id', 'full_name', 'username', 'email', 'role_id', 'role_code', 'role_name', 'domain_code', 'permissions', 'is_logged_in', 'mfa_verified', 'login_started_at', 'last_activity', 'session_token', 'is_dev_fallback']);
            $session->regenerate(true);
            $msg = 'Sesi berakhir karena tidak ada aktivitas selama 1 jam. Silakan login kembali.';
            if ($isJson) {
                return $this->jsonError(401, 'VAL-009', $msg);
            }

            return redirect()->to(site_url('login?session_notice=idle_1h'))
                ->with('error', $msg);
        }

        $session->set('last_activity', time());

        if ((string) $session->get('role_code') !== 'admin_master') {
            $msg = 'Anda tidak memiliki hak akses untuk aksi ini.';
            if ($isJson) {
                return $this->jsonError(403, 'VAL-014', $msg);
            }

            return redirect()->to(site_url('dashboard'))
                ->with('error', $msg);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null) {}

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
        return service('response')
            ->setStatusCode($status)
            ->setJSON([
                'status'     => 'error',
                'error_code' => $errorCode,
                'message'    => $message,
                'errors'     => (object) [],
            ]);
    }
}

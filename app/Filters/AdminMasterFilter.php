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
                ->with('error', 'Sesi berakhir karena tidak aktif. Silakan masuk kembali.');
        }

        if (! $session->get('user_id') || (ENVIRONMENT !== 'testing' && ($session->get('is_logged_in') !== true || $session->get('mfa_verified') !== true))) {
            if ($isJson) {
                return $this->jsonError(
                    401,
                    'VAL-009',
                    'Sesi berakhir karena tidak aktif. Silakan masuk kembali.'
                );
            }

            return redirect()->to(site_url('login'))
                ->with('error', 'Sesi berakhir karena tidak aktif. Silakan masuk kembali.');
        }

        $authFilter     = new AuthFilter();
        $userId         = (int) ($session->get('user_id') ?? 0);
        $roleCode       = (string) ($session->get('role_code') ?? '');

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

        $sessionPerms = $session->get('permissions');
        if (is_array($sessionPerms)) {
            $hasManagePerm = in_array('sys.master.manage', $sessionPerms, true);
        } elseif ((int) ($session->get('role_id') ?? 0) > 0) {
            try {
                $permCodes     = (new \App\Models\Core\PermissionModel())->codesForRole((int) $session->get('role_id'));
                $hasManagePerm = in_array('sys.master.manage', $permCodes, true);
            } catch (\Throwable) {
                $hasManagePerm = $roleCode === 'admin_master';
            }
        } else {
            $hasManagePerm = $roleCode === 'admin_master';
        }

        if (! $hasManagePerm) {
            $msg = 'Anda tidak memiliki hak akses untuk aksi ini.';
            if ($isJson) {
                return $this->jsonError(403, 'VAL-014', $msg);
            }

            return redirect()->to((new \App\Libraries\RoleDashboardService())->urlForRole($roleCode))
                ->with('error', $msg);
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

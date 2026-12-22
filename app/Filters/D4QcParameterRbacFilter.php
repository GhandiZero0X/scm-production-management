<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * RBAC & Dev-Auth Filter for Domain D4 Master Parameter QC (UC-31, VAL-135).
 *
 * Reads session('user_id') and session('role_code').
 * When ENVIRONMENT === 'development' and APP_DEV_AUTO_AUTH=true, falls back to
 * seeder user `admin_jfn` (user_id = 1, role_code = 'admin_master').
 */
class D4QcParameterRbacFilter implements FilterInterface
{
    /**
     * @var list<string>
     */
    private const DEFAULT_READ_ROLES = [
        'admin_master',
        'qc_inspector',
        'ppic_manager',
        'production',
    ];

    /**
     * @param list<string>|null $arguments Allowed role codes or `err=VAL-XXX` directive
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = Services::session();

        $userId   = (int) ($session->get('user_id') ?? 0);
        $roleCode = trim((string) ($session->get('role_code') ?? ''));

        if (($userId <= 0 || $roleCode === '') && $this->isDevAutoAuthEnabled()) {
            $this->hydrateDevSession();
            $userId   = (int) $session->get('user_id');
            $roleCode = trim((string) $session->get('role_code'));
        }

        $isJson = $this->wantsJson($request);

        if ($userId <= 0 || $roleCode === '') {
            if ($isJson) {
                return $this->jsonError(
                    401,
                    'VAL-009',
                    'Sesi berakhir karena tidak aktif. Silakan login kembali.'
                );
            }

            return redirect()->to(site_url('login'));
        }

        $authService    = Services::authService();
        $lastActivity   = (int) ($session->get('last_activity') ?? 0);
        $loginStartedAt = (int) ($session->get('login_started_at') ?? 0);
        if ($loginStartedAt <= 0) {
            $loginStartedAt = $lastActivity > 0 ? $lastActivity : time();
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

        if ((time() - $loginStartedAt) > $authService->getSessionMaxLifetimeSeconds()) {
            try {
                $authService->checkAbsoluteSessionLifetime($loginStartedAt, $sessionUser, $reqCtx);
            } catch (\Throwable) {
                // ignore
            }
            $session->destroy();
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
            } catch (\Throwable) {
                // ignore
            }
            $session->destroy();
            $msg = 'Sesi berakhir karena tidak ada aktivitas selama 1 jam. Silakan login kembali.';
            if ($isJson) {
                return $this->jsonError(401, 'VAL-009', $msg);
            }

            return redirect()->to(site_url('login?session_notice=idle_1h'))
                ->with('error', $msg);
        }

        $session->set('last_activity', time());

        $errCode = 'VAL-135';
        $allowed = [];

        if (is_array($arguments)) {
            foreach ($arguments as $arg) {
                $item = trim((string) $arg);
                if ($item === '') {
                    continue;
                }
                if (str_starts_with($item, 'err=')) {
                    $parsed  = substr($item, 4);
                    $errCode = $parsed !== '' ? $parsed : 'VAL-135';
                    continue;
                }
                $allowed[] = $item;
            }
        }

        if ($allowed === []) {
            $allowed = self::DEFAULT_READ_ROLES;
        }

        if (! in_array($roleCode, $allowed, true)) {
            $message = 'Anda tidak memiliki hak akses untuk mengubah Master Parameter QC.';

            return $this->forbiddenResponse($isJson, $errCode, $message);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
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
            'user_id'         => 1,
            'username'        => 'admin_jfn',
            'full_name'       => 'Andi Pratama',
            'role_id'         => 1,
            'role_code'       => 'admin_master',
            'role_name'        => 'Admin Master Data',
            'login_started_at' => time(),
            'last_activity'    => time(),
            'is_dev_fallback'  => true,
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

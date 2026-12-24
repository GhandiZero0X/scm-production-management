<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * RBAC & Dev-Auth Filter for Domain D3 Master Harga Standar Item (RM & JASA).
 *
 * Menjalankan AuthFilter untuk validasi sesi aktif, lalu memeriksa
 * role_code sesi terhadap role yang diizinkan route.
 */
class D3StandardCostRbacFilter implements FilterInterface
{
    /**
     * @var list<string>
     */
    private const DEFAULT_READ_ROLES = [
        'admin_master',
        'ppic_manager',
    ];

    /**
     * @param list<string>|null $arguments Allowed role codes or `err=VAL-XXX` directive
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        // Validasi sesi aktif penuh (pending MFA, is_logged_in,
        // mfa_verified, single active session, idle, batas 1 hari)
        // dijalankan AuthFilter yang sama dengan route lain.
        $authResponse = (new AuthFilter())->before($request, null);
        if ($authResponse !== null) {
            return $authResponse;
        }

        $session  = Services::session();
        $roleCode = trim((string) ($session->get('role_code') ?? ''));
        $isJson   = $this->wantsJson($request);

        $errCode = 'VAL-133';
        $allowed = [];

        if (is_array($arguments)) {
            foreach ($arguments as $arg) {
                $item = trim((string) $arg);
                if ($item === '') {
                    continue;
                }
                if (str_starts_with($item, 'err=')) {
                    $parsed  = substr($item, 4);
                    $errCode = $parsed !== '' ? $parsed : 'VAL-133';
                    continue;
                }
                $allowed[] = $item;
            }
        }

        if ($allowed === []) {
            $allowed = self::DEFAULT_READ_ROLES;
        }

        if (! in_array($roleCode, $allowed, true)) {
            $message = 'Anda tidak memiliki hak untuk mengubah Master Harga Standar Item.';

            return $this->forbiddenResponse($isJson, $errCode, $message);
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

<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Temporary RBAC & Dev-Auth Filter for Domain D2.
 *
 * Reads session('user_id') and session('role_code').
 * When ENVIRONMENT === 'development' and APP_DEV_AUTO_AUTH=true, falls back to
 * seeder user `wh_jfn` (user_id = 6, role_code = 'warehouse').
 */
class WarehouseRbacFilter implements FilterInterface
{
    /**
     * @param list<string>|null $arguments Allowed role codes or permission keys (e.g. ['warehouse', 'admin_master'])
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

        if ($userId <= 0 || $roleCode === '') {
            return $this->jsonError(
                401,
                'VAL-023',
                'Sesi autentikasi tidak ditemukan atau sudah kedaluwarsa.'
            );
        }

        $allowed = is_array($arguments) ? array_filter(array_map('trim', $arguments)) : [];
        if ($allowed === []) {
            // Default allowed roles for D2 read access
            $allowed = ['warehouse', 'admin_master', 'super_admin', 'production', 'qc', 'sales', 'director', 'finance'];
        }

        // Special permission gate for posting stock mutations (VAL-092)
        if (in_array('d2.inventory.post', $allowed, true)) {
            if (! in_array($roleCode, ['warehouse', 'super_admin', 'admin_master'], true)) {
                return $this->jsonError(
                    403,
                    'VAL-092',
                    'Akses ditolak: hanya petugas gudang berizin (d2.inventory.post) yang dapat memposting mutasi stok.'
                );
            }

            return null;
        }

        if (! in_array($roleCode, $allowed, true)) {
            return $this->jsonError(
                403,
                'VAL-003',
                "Akses ditolak: role '{$roleCode}' tidak memiliki otorisasi untuk operasi ini."
            );
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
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
            'user_id'   => 6,
            'username'  => 'wh_jfn',
            'full_name' => 'Agus Gudang',
            'role_id'   => 6,
            'role_code' => 'warehouse',
            'is_dev_fallback' => true,
        ]);
    }

    private function jsonError(int $status, string $errorCode, string $message): ResponseInterface
    {
        $timestamp = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))
            ->format(DateTimeImmutable::ATOM);

        return Services::response()
            ->setStatusCode($status)
            ->setJSON([
                'success'    => false,
                'error_code' => $errorCode,
                'message'    => $message,
                'errors'     => [],
                'meta'       => [
                    'timestamp_wib' => $timestamp,
                ],
            ]);
    }
}

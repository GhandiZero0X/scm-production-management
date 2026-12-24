<?php

declare(strict_types=1);

namespace Modules\Core\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Core\Services\RoleNotificationService;
use Modules\Core\Traits\ApiResponseTrait;
use Throwable;

/**
 * Endpoint polling notifikasi real-time terpusat berbasis cursor untuk seluruh 8 peran:
 * warehouse, logistics, qc_inspector, sales, manager_sales, manajemen, production, dan ppic_manager.
 * Route: GET /notifications/poll (dilindungi AuthFilter).
 */
class RoleNotificationController extends BaseController
{
    use ApiResponseTrait;

    private RoleNotificationService $service;

    public function __construct(?RoleNotificationService $service = null)
    {
        $this->service = $service ?? new RoleNotificationService();
    }

    public function poll(): ResponseInterface
    {
        $session  = session();
        $roleCode = strtolower(trim((string) ($session->get('role_code') ?? '')));
        $userId   = (int) ($session->get('user_id') ?? 0);

        try {
            $mode         = strtolower(trim((string) ($this->request->getGet('mode') ?? 'poll')));
            $cursorKeys   = $this->service->cursorKeysForRole($roleCode);
            $sinceCursors = $this->extractCursors($cursorKeys);
            $payload      = $this->service->pollForRole($roleCode, $userId, $mode, $sinceCursors);

            return $this->jsonSuccess(
                $payload,
                'Notifikasi berhasil dimuat.',
                200,
                'SYS',
                ['server_time' => $payload['server_time']]
            );
        } catch (Throwable $e) {
            return $this->jsonError('SYS-500', 'Gagal memuat notifikasi: ' . $e->getMessage(), 500);
        }
    }

    /**
     * @param list<string> $keys
     *
     * @return array<string, int>
     */
    private function extractCursors(array $keys): array
    {
        $cursors = array_fill_keys($keys, 0);

        $rawJson = $this->request->getGet('since_cursors');
        if (is_string($rawJson) && trim($rawJson) !== '') {
            $decoded = json_decode($rawJson, true);
            if (is_array($decoded)) {
                foreach ($keys as $key) {
                    if (isset($decoded[$key]) && is_numeric($decoded[$key])) {
                        $cursors[$key] = max(0, (int) $decoded[$key]);
                    }
                }
            }
        } elseif (is_array($rawJson)) {
            foreach ($keys as $key) {
                if (isset($rawJson[$key]) && is_numeric($rawJson[$key])) {
                    $cursors[$key] = max(0, (int) $rawJson[$key]);
                }
            }
        }

        foreach ($keys as $key) {
            $direct = $this->request->getGet($key);
            if ($direct !== null && is_numeric($direct)) {
                $cursors[$key] = max(0, (int) $direct);
            }
        }

        return $cursors;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers;

use App\Controllers\BaseController;
use App\Modules\D2\Services\WarehouseNotificationService;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Thin JSON polling endpoint for Warehouse (D2) real-time toast notifications.
 * Route: GET /d2/notifications/poll (protected by AuthFilter).
 */
class WarehouseNotificationController extends BaseController
{
    use ApiResponseTrait;

    private WarehouseNotificationService $service;

    public function __construct(?WarehouseNotificationService $service = null)
    {
        $this->service = $service ?? new WarehouseNotificationService();
    }

    public function poll(): ResponseInterface
    {
        $roleCode = trim((string) (session()->get('role_code') ?? ''));
        if ($roleCode !== 'warehouse') {
            return $this->apiError(
                'VAL-003',
                'Anda tidak memiliki hak akses untuk notifikasi gudang.',
                403
            );
        }

        try {
            $mode         = strtolower(trim((string) ($this->request->getGet('mode') ?? 'poll')));
            $sinceCursors = $this->extractCursors();
            $payload      = $this->service->poll($mode, $sinceCursors);

            return $this->apiSuccess(
                $payload,
                'Notifikasi gudang berhasil dimuat.',
                200,
                'D2',
                ['server_time' => $payload['server_time']]
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * @return array<string, int>
     */
    private function extractCursors(): array
    {
        $cursors = [
            'spbb_last_id' => 0,
            'ir_last_id'   => 0,
            'hold_last_id' => 0,
            'do_last_id'   => 0,
            'ret_last_id'  => 0,
        ];

        $rawJson = $this->request->getGet('since_cursors');
        if (is_string($rawJson) && trim($rawJson) !== '') {
            $decoded = json_decode($rawJson, true);
            if (is_array($decoded)) {
                foreach (array_keys($cursors) as $key) {
                    if (isset($decoded[$key]) && is_numeric($decoded[$key])) {
                        $cursors[$key] = max(0, (int) $decoded[$key]);
                    }
                }
            }
        } elseif (is_array($rawJson)) {
            foreach (array_keys($cursors) as $key) {
                if (isset($rawJson[$key]) && is_numeric($rawJson[$key])) {
                    $cursors[$key] = max(0, (int) $rawJson[$key]);
                }
            }
        }

        foreach (array_keys($cursors) as $key) {
            $direct = $this->request->getGet($key);
            if ($direct !== null && is_numeric($direct)) {
                $cursors[$key] = max(0, (int) $direct);
            }
        }

        return $cursors;
    }
}

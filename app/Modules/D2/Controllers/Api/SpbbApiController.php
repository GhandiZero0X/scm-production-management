<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * Thin REST API v1 controller for SPBB write contracts (API-10 & API-12).
 */
class SpbbApiController extends BaseController
{
    use ApiResponseTrait;

    /**
     * API-10: POST /api/v1/inventory/spbb-requests
     */
    public function createRequest(): ResponseInterface
    {
        try {
            $payload = $this->request->getJSON(true);
            if (! is_array($payload)) {
                $post    = $this->request->getPost();
                $payload = is_array($post) ? $post : [];
            }

            if (empty($payload['requested_by'])) {
                $sessionUserId = (int) (session()->get('user_id') ?? 0);
                if ($sessionUserId > 0) {
                    $payload['requested_by'] = $sessionUserId;
                }
            }

            $idempotencyKey = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
            if ($idempotencyKey === '' && isset($payload['idempotency_key'])) {
                $idempotencyKey = trim((string) $payload['idempotency_key']);
            }

            $result = Services::spbbRequest()->createRequest(
                $payload,
                $idempotencyKey !== '' ? $idempotencyKey : null
            );

            return $this->apiCreated(
                $result,
                "Permintaan SPBB {$result['spbb_number']} berhasil dibuat.",
                'D2'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API-12: POST /api/v1/inventory/wh-prod/consume
     */
    public function consumeWhProd(): ResponseInterface
    {
        try {
            $payload = $this->request->getJSON(true);
            if (! is_array($payload)) {
                $post    = $this->request->getPost();
                $payload = is_array($post) ? $post : [];
            }

            if (empty($payload['consumed_by'])) {
                $sessionUserId = (int) (session()->get('user_id') ?? 0);
                if ($sessionUserId > 0) {
                    $payload['consumed_by'] = $sessionUserId;
                }
            }

            $idempotencyKey = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
            if ($idempotencyKey === '' && isset($payload['idempotency_key'])) {
                $idempotencyKey = trim((string) $payload['idempotency_key']);
            }

            $result = Services::whProdConsumption()->consumeNet(
                $payload,
                $idempotencyKey !== '' ? $idempotencyKey : null
            );

            return $this->apiSuccess(
                $result,
                "Konsumsi neto WH-PROD untuk {$result['wo_number']} berhasil dicatat.",
                200,
                'D2'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }
}

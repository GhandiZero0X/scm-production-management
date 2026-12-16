<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * Thin REST API v1 controller for IR Receipt queue & Batch Reject Disposition (API-13 & API-14).
 */
class ReceiptApiController extends BaseController
{
    use ApiResponseTrait;

    /**
     * API-13: POST /api/v1/inventory/qc-receipt
     */
    public function qcReceipt(): ResponseInterface
    {
        try {
            $payload = $this->extractPayload();
            if (empty($payload['actor_id']) && empty($payload['user_id'])) {
                $sessionUserId = (int) (session()->get('user_id') ?? 0);
                if ($sessionUserId > 0) {
                    $payload['actor_id'] = $sessionUserId;
                }
            }

            $idempotencyKey = $this->extractIdempotencyKey($payload);
            $result         = Services::irReceiptQueue()->enqueueOrPost(
                $payload,
                $idempotencyKey !== '' ? $idempotencyKey : null
            );

            return $this->apiCreated(
                $result,
                'Antrean hasil QC berhasil didaftarkan untuk penerimaan gudang.',
                'D2'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API-14: PATCH /api/v1/inventory/batches/{id}/reject-disposition
     */
    public function rejectDisposition(int $batchId): ResponseInterface
    {
        try {
            $payload = $this->extractPayload();
            if (empty($payload['decided_by']) && empty($payload['actor_id'])) {
                $sessionUserId = (int) (session()->get('user_id') ?? 0);
                if ($sessionUserId > 0) {
                    $payload['decided_by'] = $sessionUserId;
                }
            }

            $idempotencyKey = $this->extractIdempotencyKey($payload);
            $result         = Services::batchDisposition()->markSellableReject(
                $batchId,
                $payload,
                $idempotencyKey !== '' ? $idempotencyKey : null
            );

            return $this->apiSuccess(
                $result,
                "Status batch {$result['batch_number']} diperbarui menjadi SIAP_JUAL_REJECT.",
                200,
                'D2'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function extractPayload(): array
    {
        $payload = $this->request->getJSON(true);
        if (is_array($payload)) {
            return $payload;
        }

        $post = $this->request->getPost();

        return is_array($post) ? $post : [];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function extractIdempotencyKey(array $payload): string
    {
        $key = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
        if ($key === '' && isset($payload['idempotency_key'])) {
            $key = trim((string) $payload['idempotency_key']);
        }

        return $key;
    }
}

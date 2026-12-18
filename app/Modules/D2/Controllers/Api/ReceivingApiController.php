<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * API Tambahan (di luar kontrak 33): Receiving RM lewat REST API v1.
 * Memakai ReceivingRmService yang sama dengan web ReceivingRmController.
 * Actor selalu dari session, Idempotency-Key wajib pada POST.
 */
class ReceivingApiController extends BaseController
{
    use ApiResponseTrait;

    /**
     * GET /api/v1/inventory/receiving
     * Query opsional: q, location_id, start_date, end_date, page, per_page.
     */
    public function index(): ResponseInterface
    {
        try {
            $filter = $this->request->getGet();
            $result = Services::receivingRm()->listReceivings(is_array($filter) ? $filter : []);

            return $this->apiSuccess($result, 'Daftar receiving bahan baku berhasil dimuat.', 200, 'D2');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * GET /api/v1/inventory/receiving/{id}
     */
    public function show(int $id): ResponseInterface
    {
        try {
            $receiving = Services::receivingRm()->getReceivingDetail($id);
            if ($receiving === null) {
                return $this->apiError('VAL-004', "Dokumen Receiving RM #{$id} tidak ditemukan.", 404);
            }

            return $this->apiSuccess($receiving, 'Detail receiving bahan baku berhasil dimuat.', 200, 'D2');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * POST /api/v1/inventory/receiving
     *
     * Payload sama dengan web ReceivingRmController::store:
     * {
     *   "supplier_doc_ref": "SJ-001",
     *   "receipt_date": "2026-12-18",
     *   "notes": "opsional",
     *   "items": [
     *     {"item_id": 1, "location_id": 2, "qty_received": "100.0000", "expired_date": "2027-06-18"}
     *   ]
     * }
     * warehouse_id/warehouse_code opsional, bila diisi wajib WH-RM.
     * Nomor batch BTH-RM dibuat otomatis oleh service.
     */
    public function store(): ResponseInterface
    {
        try {
            $payload        = $this->extractPayload();
            $idempotencyKey = $this->requireIdempotencyKey($payload);
            $actorId        = (int) (session()->get('user_id') ?? 0);

            $created = Services::receivingRm()->createReceiving(
                $payload,
                $actorId,
                $idempotencyKey,
                $this->auditContext()
            );

            return $this->apiCreated(
                $created,
                "Receiving {$created['receiving_number']} berhasil diposting ke WH-RM.",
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
    private function requireIdempotencyKey(array $payload): string
    {
        $key = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
        if ($key === '' && isset($payload['idempotency_key'])) {
            $key = trim((string) $payload['idempotency_key']);
        }

        return Services::idempotencyGuard()->requireKey($key);
    }

    /**
     * @return array<string, mixed>
     */
    private function auditContext(): array
    {
        return [
            'actor_username' => session()->get('username'),
            'role_code'      => session()->get('role_code'),
            'ip_address'     => $this->request->getIPAddress(),
            'user_agent'     => $this->request->getUserAgent()->getAgentString(),
        ];
    }
}

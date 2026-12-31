<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D2\Services\SpbbPostingService;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * Thin REST API v1 controller for SPBB write contracts (API-10 & API-12),
 * plus API Tambahan detail dan posting SPBB di luar kontrak 33.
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

            $idempotencyKey = $this->requireIdempotencyKey($payload);
            $payload        = $this->withAuditMetadata($payload);

            $result = Services::spbbRequest()->createRequest(
                $payload,
                $idempotencyKey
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
            // Role pemakaian Perlengkapan QC selalu dari sesi, bukan payload.
            // Service menolak selain qc_inspector untuk QC_INSPECTION.
            $payload['actor_role_code'] = (string) (session()->get('role_code') ?? '');
            if (strtoupper(trim((string) ($payload['consumption_type'] ?? ''))) === 'QC_INSPECTION') {
                $payload['consumed_by'] = (int) (session()->get('user_id') ?? 0);
            }

            $idempotencyKey = $this->requireIdempotencyKey($payload);
            $payload        = $this->withAuditMetadata($payload);

            $result = Services::whProdConsumption()->consumeNet(
                $payload,
                $idempotencyKey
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

    /**
     * API Tambahan: GET /api/v1/inventory/spbb/{id}
     *
     * Belum Posted: data proses yang sama dengan web SpbbController::process
     * (item_groups berisi rekomendasi alokasi FEFO dan wh_prod_locations),
     * cukup untuk menyusun payload posting.
     * Sudah Posted: detail dokumen terposting (mode single).
     */
    public function show(int $id): ResponseInterface
    {
        try {
            $service = Services::spbbPosting();
            $data    = $service->getProcessFormData($id);
            if ($data === null) {
                return $this->apiError('VAL-004', "Dokumen SPBB #{$id} tidak ditemukan.", 404);
            }

            if (! empty($data['already_posted'])) {
                $preview = $service->getPrintPreviewData($id, 'single');
                if ($preview !== null) {
                    $data = array_merge($preview, ['already_posted' => true]);
                }
            }

            $data = SpbbPostingService::stripFinancialFields($data, (string) session()->get('role_code'));

            return $this->apiSuccess($data, 'Detail dokumen SPBB berhasil dimuat.', 200, 'D2');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API Tambahan: POST /api/v1/inventory/spbb/{id}/post
     *
     * Posting SPBB memakai SpbbPostingService yang sama dengan web
     * SpbbController::post. Actor dari session, Idempotency-Key wajib.
     * Payload:
     * {
     *   "posting_date": "2026-12-18",
     *   "posting_notes": "opsional",
     *   "allocations": [
     *     {"item_id": 1, "batch_id": 2, "source_location_id": 3,
     *      "dest_location_id": 4, "qty_issued": "10.0000"}
     *   ]
     * }
     * posting_date opsional (default hari ini). dest_location_id wajib
     * lokasi aktif WH-PROD untuk SPBB AWAL/LANJUTAN.
     * Total qty_issued per item wajib sama dengan qty_requested.
     */
    public function postSpbb(int $id): ResponseInterface
    {
        try {
            $payload = $this->request->getJSON(true);
            if (! is_array($payload)) {
                $post    = $this->request->getPost();
                $payload = is_array($post) ? $post : [];
            }

            $idempotencyKey = $this->requireIdempotencyKey($payload);
            $actorId        = (int) (session()->get('user_id') ?? 0);

            $posted = Services::spbbPosting()->postSpbb(
                $id,
                $payload,
                $actorId,
                $idempotencyKey,
                $this->auditContext()
            );

            $posted = SpbbPostingService::stripFinancialFields($posted, (string) session()->get('role_code'));

            return $this->apiSuccess(
                $posted,
                "SPBB {$posted['spbb_number']} berhasil diposting.",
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
    private function auditContext(): array
    {
        return [
            'actor_username' => session()->get('username'),
            'role_code'      => session()->get('role_code'),
            'ip_address'     => $this->request->getIPAddress(),
            'user_agent'     => $this->request->getUserAgent()->getAgentString(),
        ];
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
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function withAuditMetadata(array $payload): array
    {
        $payload['_source'] = 'api';
        $reqDomain          = trim((string) $this->request->getHeaderLine('X-Request-Domain'));
        $corrId             = trim((string) $this->request->getHeaderLine('X-Correlation-Id'));

        if ($reqDomain !== '') {
            $payload['_request_domain'] = $reqDomain;
        }
        if ($corrId !== '') {
            $payload['_correlation_id'] = $corrId;
        }

        return $payload;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * Thin REST API v1 controller for IR Receipt queue & Batch Reject Disposition (API-13 & API-14),
 * plus API Tambahan antrean, detail, dan posting IR Receipt di luar kontrak 33.
 * API-13 hanya mendaftarkan antrean hasil QC. Posting antrean itu dilakukan
 * lewat POST /api/v1/inventory/ir-receipts/{id}/post di controller ini,
 * dengan {id} adalah inspection_report_id, sama seperti web
 * ReceiptController::irPost.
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

            $idempotencyKey = $this->requireIdempotencyKey($payload);
            $payload        = $this->withAuditMetadata($payload);
            $result         = Services::irReceiptQueue()->enqueueOrPost(
                $payload,
                $idempotencyKey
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

            $idempotencyKey = $this->requireIdempotencyKey($payload);
            $payload        = $this->withAuditMetadata($payload);
            $result         = Services::batchDisposition()->markSellableReject(
                $batchId,
                $payload,
                $idempotencyKey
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
     * API Tambahan: GET /api/v1/inventory/ir-receipts
     *
     * Default antrean IR yang menunggu posting (query opsional: q,
     * queue_type IR_INITIAL|HOLD_RESOLUTION). Dengan ?status=posted
     * mengembalikan riwayat IR Receipt terposting (query opsional: q,
     * receipt_type initial|hold, qc_category, start_date, end_date,
     * page, per_page).
     */
    public function irReceipts(): ResponseInterface
    {
        try {
            $filter  = $this->request->getGet();
            $filter  = is_array($filter) ? $filter : [];
            $service = Services::irReceiptPosting();

            if (strtolower(trim((string) ($filter['status'] ?? ''))) === 'posted') {
                $data = $service->listHistory($filter);

                return $this->apiSuccess($data, 'Riwayat IR Receipt terposting berhasil dimuat.', 200, 'D2');
            }

            $data = $service->listQueue($filter);

            return $this->apiSuccess($data, 'Antrean IR Receipt berhasil dimuat.', 200, 'D2');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API Tambahan: GET /api/v1/inventory/ir-receipts/{id}
     *
     * {id} adalah inspection_report_id (id antrean), sama seperti POST
     * posting di bawah. Query opsional hold_resolution_id untuk antrean
     * penyelesaian Hold. Belum terposting: data form yang sama dengan web
     * ReceiptController::irForm (postable_accepted/rejected, so_distribution,
     * wh_fg_locations, wh_defect_locations, default tanggal). Sudah
     * terposting: already_posted=true beserta detail IR Receipt-nya.
     */
    public function irReceiptDetail(int $id): ResponseInterface
    {
        try {
            $holdResolutionId = $this->request->getGet('hold_resolution_id');
            $holdResolutionId = ($holdResolutionId !== null && $holdResolutionId !== '')
                ? (int) $holdResolutionId
                : null;

            $service = Services::irReceiptPosting();
            $data    = $service->getFormData($id, $holdResolutionId);
            if ($data === null) {
                return $this->apiError('VAL-004', "Dokumen Inspection Report #{$id} tidak ditemukan.", 404);
            }

            if (! empty($data['already_posted'])) {
                $detail = $service->getReceiptDetail((int) $data['existing_receipt_id']);
                if ($detail !== null) {
                    unset($detail['receipt']['idempotency_key']);
                    $data['detail'] = $detail;
                }
            }

            return $this->apiSuccess($data, 'Detail antrean IR Receipt berhasil dimuat.', 200, 'D2');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API Tambahan: POST /api/v1/inventory/ir-receipts/{id}/post
     *
     * Posting antrean hasil API-13 memakai IrReceiptPostingService yang
     * sama dengan web ReceiptController::irPost. {id} adalah
     * inspection_report_id. Actor dari session, Idempotency-Key wajib.
     * Payload:
     * {
     *   "hold_resolution_id": null,
     *   "receipt_date": "2026-12-18",
     *   "fg_locations": {"12": 5},
     *   "fg_location_id": 5,
     *   "defect_location_id": 9
     * }
     * receipt_date opsional (default hari ini). expired_date diambil dan
     * dikunci otomatis dari pro_results.expired_date (WO L3 Pengemasan +
     * shelf_life_months); bila klien mengirim expired_date/defect_expired_date
     * yang berbeda dari PRO Result akan ditolak (VAL-087). fg_locations memetakan
     * sales_order_id ke location_id WH-FG per SO, fg_location_id adalah lokasi
     * WH-FG default bila SO tidak ada di peta. Keduanya wajib terisi salah satu
     * bila ada qty Accepted. defect_location_id wajib lokasi WH-DEFECT bila ada
     * qty Rejected. Nomor batch produksi & sub-batch -RJ dipakai otomatis.
     */
    public function irPost(int $id): ResponseInterface
    {
        try {
            $payload                          = $this->extractPayload();
            $payload['inspection_report_id'] = $id;

            $idempotencyKey = $this->requireIdempotencyKey($payload);
            $actorId        = (int) (session()->get('user_id') ?? 0);

            $posted = Services::irReceiptPosting()->postIrReceipt(
                $payload,
                $actorId,
                $idempotencyKey,
                $this->auditContext()
            );

            return $this->apiCreated(
                $posted,
                "IR Receipt {$posted['ir_receipt_number']} berhasil diposting.",
                'D2'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }


    /**
     * API Lihat Antrean Return Receipt.
     *
     * {id} adalah sales_return_id, sama seperti web
     * ReceiptController::returnForm. Belum terposting: data form
     * ReturnReceiptPostingService::getFormData. Sudah terposting:
     * already_posted=true beserta detail Return Receipt-nya.
     */
    public function returnReceiptDetail(int $salesReturnId): ResponseInterface
    {
        try {
            $service = Services::returnReceiptPosting();
            $data    = $service->getFormData($salesReturnId);
            if ($data === null) {
                return $this->apiError('VAL-004', "Dokumen Sales Return #{$salesReturnId} tidak ditemukan.", 404);
            }

            if (! empty($data['already_posted'])) {
                $detail = $service->getReceiptDetail((int) $data['existing_receipt_id']);
                if ($detail !== null) {
                    unset($detail['receipt']['idempotency_key']);
                    $data['detail'] = $detail;
                }
            }

            return $this->apiSuccess($data, 'Detail antrean Return Receipt berhasil dimuat.', 200, 'D2');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API Posting Return Receipt ke WH-DEFECT.
     *
     * {id} adalah sales_return_id. Memakai
     * ReturnReceiptPostingService yang sama dengan web
     * ReceiptController::returnPost. Actor dari session,
     * Idempotency-Key wajib. Payload:
     * {
     *   "receipt_date": "2026-12-18",
     *   "notes": "Barang retur diterima fisik",
     *   "items": [{
     *     "sales_return_item_id": 12,
     *     "qty_received": "40.0000",
     *     "expired_date": "2027-06-18",
     *     "location_id": 8
     *   }]
     * }
     * qty_received dalam PCS dasar, location_id wajib lokasi
     * WH-DEFECT, source_batch_id opsional.
     */
    public function returnPost(int $salesReturnId): ResponseInterface
    {
        try {
            $payload                    = $this->extractPayload();
            $payload['sales_return_id'] = $salesReturnId;

            $idempotencyKey = $this->requireIdempotencyKey($payload);
            $actorId        = (int) (session()->get('user_id') ?? 0);

            $posted = Services::returnReceiptPosting()->postReturnReceipt(
                $payload,
                $actorId,
                $idempotencyKey,
                $this->auditContext()
            );
            unset($posted['idempotency_key']);

            return $this->apiCreated(
                $posted,
                "Return Receipt {$posted['rr_number']} berhasil diposting ke WH-DEFECT.",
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

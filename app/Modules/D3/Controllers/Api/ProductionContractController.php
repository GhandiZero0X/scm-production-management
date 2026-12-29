<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D3\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use App\Modules\D3\Support\FinancialVisibility;
use Config\Services;
use Throwable;

/**
 * REST API v1 kontrak D3 API-19, API-21, API-22, API-23, API-26, dan API-27,
 * ditambah API Tambahan D3: release-all PRO, detail dan eksekusi WO,
 * serta pembuatan PRO Result. Logika sama persis dengan web
 * (ProductionOrders::releaseAll, WorkOrders::execute, ProResults::store).
 */
class ProductionContractController extends BaseController
{
    use ApiResponseTrait;

    public function hppEstimate(): ResponseInterface
    {
        try {
            $itemFgId = $this->positiveQueryInt('item_fg_id');
            if ($itemFgId === null) {
                return $this->apiError('VAL-002', 'item_fg_id wajib berupa bilangan bulat positif.', 422, [
                    'item_fg_id' => ['item_fg_id wajib berupa bilangan bulat positif.'],
                ]);
            }

            return $this->apiSuccess(
                Services::hppEstimate()->getLatestUnitHpp($itemFgId),
                'Estimasi HPP berhasil diambil.',
                200,
                'D3'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function workOrders(): ResponseInterface
    {
        try {
            $filter = [];
            foreach (['status', 'wo_type', 'wo_types', 'qc_status', 'pro_id', 'limit'] as $key) {
                $value = $this->request->getGet($key);
                if ($value !== null && $value !== '') {
                    $filter[$key] = $value;
                }
            }

            return $this->apiSuccess(
                FinancialVisibility::sanitize(Services::workOrderQuery()->listByFilter($filter)),
                'Data Work Order berhasil diambil.',
                200,
                'D3'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function updateQcStatus(int $id): ResponseInterface
    {
        try {
            $key = $this->requiredIdempotencyKey();
            if ($key === null) {
                return $this->missingIdempotencyKey();
            }

            $input = $this->input();
            if (trim((string) ($input['qc_status'] ?? '')) === '') {
                return $this->apiError('VAL-002', 'qc_status wajib diisi.', 422, [
                    'qc_status' => ['qc_status wajib diisi.'],
                ]);
            }

            // Actor selalu dari sesi login, bukan dari payload pemanggil.
            $input['inspector_id']   = (int) session()->get('user_id');
            $input['actor_username'] = (string) session()->get('username');
            $input['role_code']      = (string) session()->get('role_code');
            $input['ip_address']     = $this->request->getIPAddress();
            $input['user_agent']     = $this->request->getUserAgent()->getAgentString();

            return $this->apiSuccess(
                FinancialVisibility::sanitize(Services::workOrderQcGate()->updateQcStatus($id, $input, $key)),
                'Status QC Work Order berhasil diperbarui.',
                200,
                'D3'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function syncPostedSpbb(int $id): ResponseInterface
    {
        try {
            $key = $this->requiredIdempotencyKey();
            if ($key === null) {
                return $this->missingIdempotencyKey();
            }

            $input    = $this->input();
            $spbbId   = filter_var($input['spbb_id'] ?? null, FILTER_VALIDATE_INT);
            $spbbType = strtoupper(trim((string) ($input['spbb_type'] ?? '')));
            if ($spbbId === false || $spbbId <= 0) {
                return $this->apiError('VAL-002', 'spbb_id wajib berupa bilangan bulat positif.', 422, [
                    'spbb_id' => ['spbb_id wajib berupa bilangan bulat positif.'],
                ]);
            }
            if (! in_array($spbbType, ['AWAL', 'LANJUTAN'], true)) {
                return $this->apiError('VAL-002', 'spbb_type harus AWAL atau LANJUTAN.', 422, [
                    'spbb_type' => ['spbb_type harus AWAL atau LANJUTAN.'],
                ]);
            }
            if (isset($input['items']) && ! is_array($input['items'])) {
                return $this->apiError('VAL-002', 'items harus berupa daftar item SPBB.', 422, [
                    'items' => ['items harus berupa daftar item SPBB.'],
                ]);
            }

            $input['spbb_id']   = $spbbId;
            $input['spbb_type'] = $spbbType;
            $input['actor_id']  = (int) session()->get('user_id');

            return $this->apiSuccess(
                FinancialVisibility::sanitize(Services::workOrderMaterialSync()->syncPostedSpbb($id, $input, $key)),
                'Sinkronisasi SPBB Work Order berhasil diproses.',
                200,
                'D3'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function proResults(): ResponseInterface
    {
        try {
            $filter = [];
            foreach (['status', 'limit', 'offset', 'page'] as $key) {
                $value = $this->request->getGet($key);
                if ($value !== null && $value !== '') {
                    $filter[$key] = $value;
                }
            }

            $page = Services::proResultQuery()->listPendingQcPage($filter);

            return $this->apiSuccess(
                FinancialVisibility::sanitize($page['data']),
                'Data PRO Result berhasil diambil.',
                200,
                'D3',
                $page['meta']
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function proResultDetail(int $id): ResponseInterface
    {
        try {
            return $this->apiSuccess(
                FinancialVisibility::sanitize(Services::proResultQuery()->getById($id)),
                'Detail PRO Result berhasil diambil.',
                200,
                'D3'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function updateProResultStatus(int $id): ResponseInterface
    {
        try {
            $key = $this->requiredIdempotencyKey();
            if ($key === null) {
                return $this->missingIdempotencyKey();
            }

            $input  = $this->input();
            $status = trim((string) ($input['status'] ?? ''));
            $irId   = filter_var($input['inspection_report_id'] ?? $input['ir_id'] ?? null, FILTER_VALIDATE_INT);
            if ($status !== 'Inspected') {
                return $this->apiError('VAL-002', 'status harus Inspected.', 422, [
                    'status' => ['status harus Inspected.'],
                ]);
            }
            if ($irId === false || $irId <= 0) {
                return $this->apiError('VAL-002', 'inspection_report_id wajib berupa bilangan bulat positif.', 422, [
                    'inspection_report_id' => ['inspection_report_id wajib berupa bilangan bulat positif.'],
                ]);
            }

            return $this->apiSuccess(
                FinancialVisibility::sanitize(Services::proResult()->markInspected($id, $irId, $key)),
                'Status PRO Result berhasil diperbarui.',
                200,
                'D3'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API Tambahan: POST /api/v1/production/orders/{id}/release-all
     * Merilis WO L1-L3 beserta SPBB Awal, sama seperti
     * tombol rilis semua di web. Tanpa body. Idempotency-Key wajib.
     */
    public function releaseAll(int $id): ResponseInterface
    {
        try {
            $key = $this->requiredIdempotencyKey();
            if ($key === null) {
                return $this->missingIdempotencyKey();
            }

            $result = Services::workOrderService()->releaseAllForPro($id, $this->actor(), $key);

            // Query ulang ringkas untuk verifikasi: status WO sesudah rilis
            // dan dokumen SPBB Awal yang terbentuk per WO.
            $detail     = Services::proService()->getProDetail($id);
            $workOrders = [];
            $spbbDocs   = [];
            $spbbError  = null;
            foreach (($detail['work_orders'] ?? []) as $wo) {
                $woId         = (int) ($wo['id'] ?? 0);
                $workOrders[] = [
                    'id'        => $woId,
                    'wo_number' => (string) ($wo['wo_number'] ?? ''),
                    'wo_type'   => (string) ($wo['wo_type'] ?? ''),
                    'status'    => (string) ($wo['status'] ?? ''),
                    'qc_status' => (string) ($wo['qc_status'] ?? ''),
                ];
                if ($woId <= 0) {
                    continue;
                }
                try {
                    foreach (Services::spbbQuery()->listByWorkOrder(['wo_id' => $woId]) as $doc) {
                        if (is_array($doc) && strtoupper((string) ($doc['spbb_type'] ?? '')) === 'AWAL') {
                            $spbbDocs[] = $doc;
                        }
                    }
                } catch (Throwable $e) {
                    // Rilis sudah tercommit, kegagalan query SPBB tidak
                    // boleh mengubah respons menjadi error.
                    $spbbError = $e->getMessage();
                }
            }

            $data = array_merge($result, [
                'batch_number'    => (string) ($result['batch_number'] ?? '') !== ''
                    ? (string) $result['batch_number']
                    : (string) ($detail['pro']['batch_number'] ?? ''),
                'pro_id'          => $id,
                'pro_number'      => (string) ($detail['pro']['pro_number'] ?? ''),
                'work_orders'     => $workOrders,
                'spbb_documents'  => $spbbDocs,
            ]);
            if ($spbbError !== null) {
                $data['spbb_query_error'] = $spbbError;
            }

            $message = ! empty($result['partial'])
                ? 'Sebagian Work Order dirilis. ' . (int) ($result['failed_count'] ?? 0) . ' WO gagal, periksa results.'
                : 'Seluruh Work Order berhasil dirilis.';

            return $this->apiSuccess(FinancialVisibility::sanitize($data), $message, 200, 'D3');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API Tambahan: GET /api/v1/production/work-orders/{id}
     * Detail WO untuk verifikasi, termasuk rm_items (snapshot bahan),
     * jasa_items (utilitas), dan spbb_documents.
     */
    public function workOrderDetail(int $id): ResponseInterface
    {
        try {
            $detail = FinancialVisibility::sanitize(Services::workOrderService()->getWorkOrderDetail($id));
            if ($detail === null) {
                return $this->apiError('VAL-004', 'Work Order tidak ditemukan.', 404);
            }

            return $this->apiSuccess($detail, 'Detail Work Order berhasil diambil.', 200, 'D3');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API Tambahan: POST /api/v1/production/work-orders/{id}/execute
     * Payload persis form web WorkOrders::execute. Kunci rm dan jasa
     * adalah id snapshot WO (dari detail WO). Idempotency-Key wajib.
     */
    public function executeWorkOrder(int $id): ResponseInterface
    {
        try {
            $key = $this->requiredIdempotencyKey();
            if ($key === null) {
                return $this->missingIdempotencyKey();
            }

            $input = $this->input();
            if (! FinancialVisibility::canViewCurrent() && FinancialVisibility::financialInputKeys($input) !== []) {
                return $this->apiError('VAL-003', 'Production Staff tidak boleh mengirim harga atau HPP. Harga dihitung sistem dari snapshot PPIC.', 403);
            }
            $submitAction = $input['submit_action'] ?? 'complete';
            if (! is_scalar($submitAction) || ! in_array((string) $submitAction, ['complete', 'save_progress'], true)) {
                return $this->apiError('VAL-002', 'submit_action harus complete atau save_progress.', 422, [
                    'submit_action' => ['submit_action harus complete atau save_progress.'],
                ]);
            }
            foreach (['qty_output', 'operator_name', 'execution_notes', 'variance_reason', 'started_at', 'completed_at'] as $field) {
                if (isset($input[$field]) && ! is_scalar($input[$field])) {
                    return $this->apiError('VAL-002', $field . ' tidak valid.', 422, [
                        $field => [$field . ' tidak valid.'],
                    ]);
                }
            }
            foreach (['rm', 'jasa'] as $field) {
                if (isset($input[$field]) && ! is_array($input[$field])) {
                    return $this->apiError('VAL-002', $field . ' harus berupa objek per id snapshot.', 422, [
                        $field => [$field . ' harus berupa objek per id snapshot.'],
                    ]);
                }
            }

            // Hanya field form web yang diteruskan, actor dari sesi.
            $payload = array_intersect_key($input, array_flip([
                'submit_action', 'qty_output', 'operator_name', 'execution_notes',
                'variance_reason', 'started_at', 'completed_at', 'rm', 'jasa',
            ]));

            return $this->apiSuccess(
                FinancialVisibility::sanitize(Services::workOrderService()->executeWorkOrder($id, $payload, $this->actor(), $key)),
                'Data eksekusi Work Order berhasil disimpan.',
                200,
                'D3'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API Tambahan: POST /api/v1/production/pro-results
     * Buat PRO Result dan kunci snapshot HPP, sama seperti
     * ProResults::store di web. GET (API-26) dan PATCH status (API-27)
     * tetap di method proResults dan updateProResultStatus.
     * Idempotency-Key wajib.
     */
    public function createProResult(): ResponseInterface
    {
        try {
            $key = $this->requiredIdempotencyKey();
            if ($key === null) {
                return $this->missingIdempotencyKey();
            }

            $input = $this->input();
            if (! FinancialVisibility::canViewCurrent() && FinancialVisibility::financialInputKeys($input) !== []) {
                return $this->apiError('VAL-003', 'Production Staff tidak boleh mengirim harga atau HPP. Harga dihitung sistem dari snapshot PPIC.', 403);
            }
            $proId = filter_var($input['pro_id'] ?? null, FILTER_VALIDATE_INT);
            if ($proId === false || $proId <= 0) {
                return $this->apiError('VAL-002', 'pro_id wajib berupa bilangan bulat positif.', 422, [
                    'pro_id' => ['pro_id wajib berupa bilangan bulat positif.'],
                ]);
            }
            if (! isset($input['qty_produced']) || ! is_scalar($input['qty_produced'])) {
                return $this->apiError('VAL-002', 'qty_produced wajib diisi.', 422, [
                    'qty_produced' => ['qty_produced wajib diisi.'],
                ]);
            }

            $recordPayload = [
                'pro_id'          => $proId,
                'qty_produced'    => $input['qty_produced'],
                'variance_reason' => is_scalar($input['variance_reason'] ?? null) ? (string) $input['variance_reason'] : '',
            ];
            if (array_key_exists('expired_date', $input)) {
                $recordPayload['expired_date'] = $input['expired_date'];
            }
            if (array_key_exists('shelf_life_months_snapshot', $input)) {
                $recordPayload['shelf_life_months_snapshot'] = $input['shelf_life_months_snapshot'];
            }

            return $this->apiCreated(
                FinancialVisibility::sanitize(Services::proResult()->recordResult(
                    $recordPayload,
                    $this->actor(),
                    'api',
                    $key
                )),
                FinancialVisibility::canViewCurrent() ? 'PRO Result berhasil disimpan. Snapshot HPP terkunci dan dikirim ke QC.' : 'PRO Result berhasil disimpan dan dikirim ke QC.',
                'D3'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /** @return array<string, mixed> Actor selalu dari sesi login. */
    private function actor(): array
    {
        return [
            'id'         => (int) session()->get('user_id'),
            'username'   => (string) session()->get('username'),
            'role_code'  => (string) session()->get('role_code'),
            'ip'         => $this->request->getIPAddress(),
            'user_agent' => $this->request->getUserAgent()->getAgentString(),
        ];
    }

    private function positiveQueryInt(string $key): ?int
    {
        $value = filter_var($this->request->getGet($key), FILTER_VALIDATE_INT);

        return $value !== false && $value > 0 ? $value : null;
    }

    private function requiredIdempotencyKey(): ?string
    {
        $key = trim($this->request->getHeaderLine('Idempotency-Key'));

        return $key !== '' && mb_strlen($key) <= 80 ? $key : null;
    }

    private function missingIdempotencyKey(): ResponseInterface
    {
        return $this->apiError('VAL-002', 'Header Idempotency-Key wajib diisi dan maksimal 80 karakter.', 400, [
            'idempotency_key' => ['Wajib diisi (maks 80 karakter).'],
        ]);
    }

    /** @return array<string, mixed> */
    private function input(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && $json !== []) {
            return $json;
        }

        $post = $this->request->getPost();
        if ($post !== []) {
            return $post;
        }

        $raw = $this->request->getBody();
        parse_str((string) $raw, $parsed);

        return is_array($parsed) ? $parsed : [];
    }
}

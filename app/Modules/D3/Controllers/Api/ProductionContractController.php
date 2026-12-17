<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D3\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * REST API v1 kontrak D3 API-19, API-21, API-22, API-23, API-26, dan API-27.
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
                Services::workOrderQuery()->listByFilter($filter),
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
                Services::workOrderQcGate()->updateQcStatus($id, $input, $key),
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
            if (! in_array($spbbType, ['AWAL', 'LANJUTAN', 'WO_QC'], true)) {
                return $this->apiError('VAL-002', 'spbb_type harus AWAL, LANJUTAN, atau WO_QC.', 422, [
                    'spbb_type' => ['spbb_type harus AWAL, LANJUTAN, atau WO_QC.'],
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
                Services::workOrderMaterialSync()->syncPostedSpbb($id, $input, $key),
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
            foreach (['status', 'limit'] as $key) {
                $value = $this->request->getGet($key);
                if ($value !== null && $value !== '') {
                    $filter[$key] = $value;
                }
            }

            return $this->apiSuccess(
                Services::proResultQuery()->listPendingQc($filter),
                'Data PRO Result berhasil diambil.',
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
                Services::proResult()->markInspected($id, $irId, $key),
                'Status PRO Result berhasil diperbarui.',
                200,
                'D3'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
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

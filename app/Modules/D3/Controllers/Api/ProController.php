<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D3\Services\ProService;
use App\Modules\D3\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use App\Modules\D3\Support\FinancialVisibility;
use Config\Services;
use Throwable;

class ProController extends BaseController
{
    use ApiResponseTrait;

    private ProService $service;

    public function __construct()
    {
        $this->service = Services::proService();
    }

    public function index(): ResponseInterface
    {
        try {
        $filters = [
            'q'        => trim((string) $this->request->getGet('q')),
            'pro_type' => (string) $this->request->getGet('pro_type'),
            'status'   => (string) $this->request->getGet('status'),
        ];
        $result = FinancialVisibility::sanitize($this->service->listPros($filters));

        return $this->apiSuccess($result['rows'], 'Data PRO berhasil diambil.', 200, 'D3', ['kpis' => $result['kpis']]);
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function show(int $id): ResponseInterface
    {
        try {
        $detail = FinancialVisibility::sanitize($this->service->getProDetail($id));
        if ($detail === null) {
            return $this->apiError('VAL-004', 'Production Order tidak ditemukan.', 404);
        }

        return $this->apiSuccess($detail, 'Detail PRO berhasil diambil.', 200, 'D3');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * Buat PRO. Input opsional bom_header_id memilih versi BOM ACTIVE
     * atau INACTIVE yang layak untuk PRO ini saja. Versi INACTIVE wajib
     * disertai bom_exception_reason. Kosong berarti Default Aktif.
     * Validasi sama dengan form web di ProService::createPro().
     */
    public function store(): ResponseInterface
    {
        try {
            $json  = $this->request->getJSON(true);
            $input = is_array($json) && $json !== [] ? $json : $this->request->getPost();
            $actor = [
                'id'         => (int) session()->get('user_id'),
                'username'   => (string) session()->get('username'),
                'role_code'  => (string) session()->get('role_code'),
                'ip'         => $this->request->getIPAddress(),
                'user_agent' => $this->request->getUserAgent()->getAgentString(),
            ];
            if (! FinancialVisibility::canViewCurrent() && FinancialVisibility::financialInputKeys($input) !== []) {
                return $this->apiError('VAL-003', 'Production Staff tidak boleh mengirim harga atau HPP. Harga dihitung sistem dari snapshot PPIC.', 403);
            }
            $key    = $this->request->getHeaderLine('Idempotency-Key') ?: null;
            $detail = FinancialVisibility::sanitize($this->service->createPro($input, $actor, 'api', $key));

            return $this->apiCreated($detail, 'Production Order berhasil dibuat.', 'D3');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function allocations(int $id): ResponseInterface
    {
        try {
            return $this->apiSuccess(FinancialVisibility::sanitize(Services::proAllocation()->getOrderedAllocations($id)), 'Data alokasi SO berhasil diambil.', 200, 'D3');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function recordFulfillment(int $id): ResponseInterface
    {
        try {
            $json  = $this->request->getJSON(true);
            $input = is_array($json) && $json !== [] ? $json : $this->request->getPost();
            $input['actor_id'] = (int) session()->get('user_id');
            $input['role_code'] = (string) session()->get('role_code');
            $key = trim($this->request->getHeaderLine('Idempotency-Key'));
            if ($key === '' || mb_strlen($key) > 80) {
                return $this->apiError('VAL-002', 'Header Idempotency-Key wajib diisi dan maksimal 80 karakter.', 400, [
                    'idempotency_key' => ['Wajib diisi (maks 80 karakter).'],
                ]);
            }

            return $this->apiSuccess(FinancialVisibility::sanitize(Services::proAllocation()->recordFulfillment($id, $input, $key)), 'Pemenuhan alokasi SO diperbarui.', 200, 'D3');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function hppSummary(): ResponseInterface
    {
        try {
            $today     = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));
            $startDate = (string) ($this->request->getGet('start_date') ?: $today->format('Y-m-01'));
            $endDate   = (string) ($this->request->getGet('end_date') ?: $today->format('Y-m-d'));
            $fgRaw     = trim((string) $this->request->getGet('item_fg_id'));
            if ($fgRaw !== '' && ! ctype_digit($fgRaw)) {
                return $this->apiError('VAL-002', 'Produk FG tidak valid.', 422, ['item_fg_id' => ['Produk FG tidak valid.']]);
            }
            $fgId = $fgRaw !== '' ? (int) $fgRaw : null;

            return $this->apiSuccess(
                Services::hppReport()->getPeriodSummary($startDate, $endDate, $fgId),
                'Rekap HPP periode berhasil diambil.',
                200,
                'D3'
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }
}

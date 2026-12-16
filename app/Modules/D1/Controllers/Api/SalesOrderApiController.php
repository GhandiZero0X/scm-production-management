<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D1\Services\SalesOrderProgressService;
use App\Modules\D1\Services\SalesOrderQueryService;
use App\Modules\D1\Traits\ApiResponseTrait;

class SalesOrderApiController extends BaseController
{
    use ApiResponseTrait;

    public function __construct(
        private readonly SalesOrderQueryService $queryService = new SalesOrderQueryService(),
        private readonly SalesOrderProgressService $progressService = new SalesOrderProgressService()
    ) {}

    public function index()
    {
        try {
            $data = $this->queryService->getOpenOrders((array) $this->request->getGet());
            return $this->apiSuccess($data, 'Daftar open Sales Order berhasil diambil.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    public function show(int $id)
    {
        try {
            $data = $this->queryService->getOpenOrders(['sales_order_id' => $id]);
            return $this->apiSuccess($data[0] ?? null, 'Detail Sales Order berhasil diambil.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    public function updateDeliveryProgress(int $id)
    {
        try {
            $payload = (array) ($this->request->getJSON(true) ?? []);
            $idemKey = (string) $this->request->getHeaderLine('Idempotency-Key');
            $data = $this->progressService->adjustProgress($id, $payload, $idemKey);

            return $this->apiSuccess($data, 'Progres pengiriman Sales Order berhasil diperbarui.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }
}

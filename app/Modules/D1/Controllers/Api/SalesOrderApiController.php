<?php

declare(strict_types=1);

namespace App\Modules\D1\Controllers\Api;

use App\Contracts\D1\SalesOrderProgressServiceInterface;
use App\Contracts\D1\SalesOrderQueryServiceInterface;
use App\Contracts\D1\SalesReturnQueryServiceInterface;
use App\Contracts\D1\SalesReturnStateServiceInterface;
use App\Controllers\BaseController;
use App\Modules\D1\Traits\ApiResponseTrait;
use Config\Services;

class SalesOrderApiController extends BaseController
{
    use ApiResponseTrait;

    private readonly SalesOrderQueryServiceInterface $queryService;
    private readonly SalesOrderProgressServiceInterface $progressService;
    private readonly SalesReturnQueryServiceInterface $returnQueryService;
    private readonly SalesReturnStateServiceInterface $returnStateService;

    public function __construct(
        ?SalesOrderQueryServiceInterface $queryService = null,
        ?SalesOrderProgressServiceInterface $progressService = null,
        ?SalesReturnQueryServiceInterface $returnQueryService = null,
        ?SalesReturnStateServiceInterface $returnStateService = null
    ) {
        $this->queryService       = $queryService ?? Services::salesOrderQuery();
        $this->progressService    = $progressService ?? Services::salesOrderProgress();
        $this->returnQueryService = $returnQueryService ?? Services::salesReturnQuery();
        $this->returnStateService = $returnStateService ?? Services::salesReturnState();
    }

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
            $data = $this->queryService->getOrderDetail($id);
            return $this->apiSuccess($data, 'Detail Sales Order berhasil diambil.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    public function updateDeliveryProgress(int $id)
    {
        try {
            $payload = (array) ($this->request->getJSON(true) ?? []);
            $idemKey = (string) $this->request->getHeaderLine('Idempotency-Key');
            $data    = $this->progressService->adjustProgress($id, $payload, $idemKey);

            return $this->apiSuccess($data, 'Progres pengiriman Sales Order berhasil diperbarui.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    public function returnsIndex()
    {
        try {
            $data = $this->returnQueryService->listByStatus((array) $this->request->getGet());
            return $this->apiSuccess($data, 'Daftar Retur Penjualan berhasil diambil.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    public function returnShow(int $id)
    {
        try {
            $data = $this->returnQueryService->getById($id);
            return $this->apiSuccess($data, 'Detail Retur Penjualan berhasil diambil.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }

    public function updateReturnStatus(int $id)
    {
        try {
            $payload = (array) ($this->request->getJSON(true) ?? []);
            $rawKey  = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
            $idemKey = $rawKey !== '' ? $rawKey : null;
            $data    = $this->returnStateService->updateStatus($id, $payload, $idemKey);

            return $this->apiSuccess($data, 'Status Retur Penjualan berhasil diperbarui.');
        } catch (\Throwable $e) {
            return $this->apiError($e);
        }
    }
}

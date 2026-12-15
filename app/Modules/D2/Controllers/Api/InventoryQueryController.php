<?php

declare(strict_types=1);

namespace App\Modules\D2\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D2\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * Thin read-only API v1 controller for Domain D2 inventory queries.
 * Exposes GET endpoints wired to D2 contract services via Config\Services.
 */
class InventoryQueryController extends BaseController
{
    use ApiResponseTrait;

    public function warehouses(): ResponseInterface
    {
        try {
            $data = Services::warehouseQuery()->listActive();

            return $this->apiSuccess($data, 'Daftar gudang dan lokasi rak berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function balances(): ResponseInterface
    {
        try {
            $filter = $this->request->getGet();
            $result = Services::stockBalanceQuery()->getAvailableBalances(is_array($filter) ? $filter : []);

            return $this->apiSuccess(
                $result['items'] ?? [],
                'Saldo stok gudang berhasil dimuat.',
                200,
                $result['meta'] ?? []
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function stockLedger(): ResponseInterface
    {
        try {
            $filter = $this->request->getGet();
            $result = Services::stockLedgerQuery()->getStockCard(is_array($filter) ? $filter : []);

            return $this->apiSuccess(
                $result['items'] ?? [],
                'Kartu stok (stock ledger) berhasil dimuat.',
                200,
                $result['meta'] ?? []
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function spbbList(): ResponseInterface
    {
        try {
            $filter = $this->request->getGet();
            $data   = Services::spbbQuery()->listByFilter(is_array($filter) ? $filter : []);

            return $this->apiSuccess($data, 'Daftar dokumen SPBB berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function irReceiptQueue(): ResponseInterface
    {
        try {
            $filter = $this->request->getGet();
            $data   = Services::irReceiptQueue()->listPendingAndPosted(is_array($filter) ? $filter : []);

            return $this->apiSuccess($data, 'Antrean penerimaan hasil produksi (IR) berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function returnReceipts(): ResponseInterface
    {
        try {
            $filter = $this->request->getGet();
            $data   = Services::returnReceiptQuery()->listPosted(is_array($filter) ? $filter : []);

            return $this->apiSuccess($data, 'Daftar penerimaan barang retur (RR) berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    public function dispatchAllocations(): ResponseInterface
    {
        try {
            $doId = (int) ($this->request->getGet('delivery_order_id') ?? 0);
            $data = Services::dispatchTrace()->getByDeliveryOrder($doId);

            return $this->apiSuccess($data, 'Jejak alokasi batch pengiriman DO berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }
}

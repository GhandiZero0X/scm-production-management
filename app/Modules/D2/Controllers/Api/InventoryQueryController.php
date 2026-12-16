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

    /**
     * API-08: GET /api/v1/inventory/warehouses
     */
    public function warehouses(): ResponseInterface
    {
        try {
            $filter = $this->request->getGet();
            $data   = Services::warehouseQuery()->listWithLocations(is_array($filter) ? $filter : []);

            return $this->apiSuccess($data, 'Daftar gudang dan lokasi rak berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * VAL-023: Explicit 403 guard for unauthorized write attempts on Master Warehouse.
     */
    public function warehousesWriteForbidden(): ResponseInterface
    {
        return $this->apiError(
            'VAL-023',
            'Anda tidak memiliki hak akses untuk aksi ini.',
            403
        );
    }

    /**
     * API-09: GET /api/v1/inventory/rm-availability
     */
    public function rmAvailability(): ResponseInterface
    {
        try {
            $rawItems = $this->request->getGet('items');
            $items    = [];

            if (is_array($rawItems)) {
                foreach ($rawItems as $entry) {
                    if (! is_array($entry)) {
                        continue;
                    }
                    $items[] = [
                        'item_id'      => (int) ($entry['item_id'] ?? 0),
                        'qty_required' => $entry['qty_required'] ?? '0',
                    ];
                }
            } elseif ($this->request->getGet('item_id') !== null) {
                $items[] = [
                    'item_id'      => (int) $this->request->getGet('item_id'),
                    'qty_required' => $this->request->getGet('qty_required') ?? '0',
                ];
            }

            $data = Services::inventoryAvailability()->checkRmStock($items);

            return $this->apiSuccess($data, 'Ketersediaan stok bahan baku berhasil diperiksa.');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API-15: GET /api/v1/inventory/balances
     */
    public function balances(): ResponseInterface
    {
        try {
            $filter     = $this->request->getGet();
            $result     = Services::stockBalanceQuery()->getAvailableBalances(is_array($filter) ? $filter : []);
            $pagination = $result['pagination'] ?? [];
            unset($result['pagination']);

            return $this->apiSuccess(
                $result,
                'Saldo stok gudang berhasil dimuat.',
                200,
                'D2',
                ['pagination' => $pagination]
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * GET /api/v1/inventory/batch-recap
     */
    public function batchRecap(): ResponseInterface
    {
        try {
            $filter     = $this->request->getGet();
            $result     = Services::batchBalanceRecap()->getBatchRecap(is_array($filter) ? $filter : []);
            $pagination = $result['pagination'] ?? [];
            unset($result['pagination']);

            return $this->apiSuccess(
                $result,
                'Rekap saldo batch berhasil dimuat.',
                200,
                'D2',
                ['pagination' => $pagination]
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API-16: GET /api/v1/inventory/stock-ledger
     */
    public function stockLedger(): ResponseInterface
    {
        try {
            $filter     = $this->request->getGet();
            $result     = Services::stockLedgerQuery()->getStockCard(is_array($filter) ? $filter : []);
            $pagination = $result['pagination'] ?? [];
            unset($result['pagination']);

            return $this->apiSuccess(
                $result,
                'Kartu stok berhasil dimuat.',
                200,
                'D2',
                ['pagination' => $pagination]
            );
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API-11: GET /api/v1/inventory/spbb & /api/v1/inventory/spbb-documents
     */
    public function spbbList(): ResponseInterface
    {
        try {
            $filter = $this->request->getGet();
            $data   = Services::spbbQuery()->listByWorkOrder(is_array($filter) ? $filter : []);

            return $this->apiSuccess($data, 'Daftar dokumen SPBB berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API-17: GET /api/v1/inventory/return-receipts
     */
    public function returnReceipts(): ResponseInterface
    {
        try {
            $filter = $this->request->getGet();
            $data   = Services::returnReceiptQuery()->listPosted(is_array($filter) ? $filter : []);

            return $this->apiSuccess($data, 'Daftar penerimaan barang retur berhasil dimuat.');
        } catch (Throwable $e) {
            return $this->apiFromException($e);
        }
    }

    /**
     * API-18: GET /api/v1/inventory/do-dispatch-allocations
     */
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

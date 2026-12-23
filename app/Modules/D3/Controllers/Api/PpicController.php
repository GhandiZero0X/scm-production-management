<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D3\Services\ItemStandardCostService;
use App\Modules\D3\Services\PpicMasterService;
use App\Modules\D3\Traits\ApiResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;
use App\Modules\D3\Support\FinancialVisibility;
use Config\Services;
use Throwable;

class PpicController extends BaseController
{
    use ApiResponseTrait;

    private PpicMasterService $service;
    private ItemStandardCostService $standardCostService;

    public function __construct()
    {
        $this->service             = Services::ppicMaster();
        $this->standardCostService = Services::itemStandardCost();
    }

    public function standardCosts(): ResponseInterface
    {
        try {
            $filters = [
                'q'         => trim((string) $this->request->getGet('q')),
                'item_type' => (string) $this->request->getGet('item_type'),
                'status'    => (string) $this->request->getGet('status'),
                'date_from' => (string) $this->request->getGet('date_from'),
                'date_to'   => (string) $this->request->getGet('date_to'),
            ];
            if ($this->request->getGet('active') !== null) {
                $filters['status'] = PpicMasterService::boolValue($this->request->getGet('active')) ? 'active' : 'inactive';
            }
            $allRows = $this->standardCostService->list($filters, $this->actor());
            $page    = max(1, (int) $this->request->getGet('page'));
            $perPage = min(100, max(1, (int) ($this->request->getGet('per_page') ?: 20)));
            $total   = count($allRows);
            $pages   = max(1, (int) ceil($total / $perPage));
            $rows    = array_slice($allRows, ($page - 1) * $perPage, $perPage);

            return $this->apiSuccess(
                $rows,
                'Data berhasil diambil.',
                200,
                'D3',
                ['total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => $pages]
            );
        } catch (Throwable $e) {
            return $this->invalid($e);
        }
    }

    public function standardCostItem(int $itemId): ResponseInterface
    {
        try {
            $data = $this->standardCostService->historyByItem($itemId, $this->actor());
            if ($data['history'] === []) {
                return $this->notFound('Harga standar item tidak ditemukan.');
            }

            return $this->apiSuccess([
                'item_id' => $itemId,
                'item'    => $data['item'],
                'active'  => $data['active'],
                'history' => $data['history'],
            ], 'Data berhasil diambil.', 200, 'D3');
        } catch (Throwable $e) {
            return $this->invalid($e);
        }
    }

    public function createStandardCost(): ResponseInterface
    {
        try {
            $actor           = $this->actor();
            $actor['source'] = 'api';
            $detail          = $this->standardCostService->create($this->input(), $actor, $this->idempotencyKey());

            return $this->apiCreated($detail, 'Harga standar berhasil ditambah.', 'D3');
        } catch (Throwable $e) {
            return $this->invalid($e);
        }
    }

    public function updateStandardCost(int $id): ResponseInterface
    {
        try {
            $actor           = $this->actor();
            $actor['source'] = 'api';
            $detail          = $this->standardCostService->update($id, $this->input(), $actor, $this->idempotencyKey());

            return $this->apiSuccess($detail, 'Harga standar berhasil diubah.', 200, 'D3');
        } catch (Throwable $e) {
            return $this->invalid($e);
        }
    }

    public function toggleStandardCostStatus(int $id): ResponseInterface
    {
        try {
            $actor           = $this->actor();
            $actor['source'] = 'api';
            $detail          = $this->standardCostService->toggleStatus($id, $actor, $this->idempotencyKey());

            return $this->apiSuccess($detail, 'Status harga standar berhasil diperbarui.', 200, 'D3');
        } catch (Throwable $e) {
            return $this->invalid($e);
        }
    }

    public function deactivateStandardCost(int $id): ResponseInterface
    {
        try {
            $actor           = $this->actor();
            $actor['source'] = 'api';
            $result          = $this->standardCostService->deactivate($id, $actor, $this->idempotencyKey());

            return $this->apiSuccess($result, 'Harga standar berhasil dinonaktifkan.', 200, 'D3');
        } catch (Throwable $e) {
            return $this->invalid($e);
        }
    }

    public function bom(): ResponseInterface
    {
        try {
        $filters = [
            'q' => trim((string) $this->request->getGet('q')),
            'status' => (string) $this->request->getGet('status'),
            'version' => (string) $this->request->getGet('version'),
        ];
        if ($this->request->getGet('active') !== null) {
            $filters['status'] = PpicMasterService::boolValue($this->request->getGet('active')) ? 'active' : 'inactive';
        }
        $page = max(1, (int) $this->request->getGet('page'));
        $perPage = min(100, max(1, (int) ($this->request->getGet('per_page') ?: 20)));
        $result = $this->service->listBom($filters, $page, $perPage);
        return $this->apiSuccess(FinancialVisibility::sanitize($result['rows']), 'Data berhasil diambil.', 200, 'D3', ['total' => $result['total'], 'page' => $result['page'], 'per_page' => $result['per_page'], 'pages' => $result['pages']]);
        } catch (Throwable $e) {
        return $this->invalid($e);
      }
    }

    public function bomDetail(int $id): ResponseInterface
    {
          try {
            $detail = $this->service->bomDetail($id, (string) ($this->request->getGet('qty') ?: '1.0000'));
            return $detail === null ? $this->notFound('Master BOM tidak ditemukan.') : $this->apiSuccess(FinancialVisibility::sanitize($detail), 'Data berhasil diambil.', 200, 'D3');
          } catch (Throwable $e) {
            return $this->invalid($e);
        }
    }

    public function bomEstimate(int $itemFgId): ResponseInterface
    {
        try {
        $qty = PpicMasterService::decimal($this->request->getGet('qty') ?: '1.0000', 4);
        $detail = $this->service->activeBomForProduct($itemFgId, $qty);
        if ($detail === null) {
            return $this->notFound('BOM aktif produk tidak ditemukan.');
        }
        return $this->apiSuccess([
            'bom_id' => $detail['id'], 'item_fg_id' => $detail['item_fg_id'],
            'item_code' => $detail['item_code'], 'item_name' => $detail['item_name'],
            'version' => $detail['version'], 'qty' => $qty,
            'estimated_hpp_per_unit' => $detail['estimated_hpp_per_unit'],
            'estimated_hpp_total' => $detail['estimated_hpp_total'],
            'requirements' => $detail['requirements'], 'levels' => $detail['levels'],
        ], 'Data berhasil diambil.', 200, 'D3');
        } catch (Throwable $e) {
        return $this->invalid($e);
      }
    }

    public function createBom(): ResponseInterface
    {
          try {
            $detail = $this->service->createBom($this->input(), $this->actor(), 'api', $this->idempotencyKey());
            return $this->apiCreated($detail, 'Master BOM berhasil dibuat.', 'D3');
          } catch (Throwable $e) {
            return $this->invalid($e);
        }
    }

    public function updateBom(int $id): ResponseInterface
    {
          try {
            $detail = $this->service->updateBom($id, $this->input(), $this->actor(), 'api', $this->idempotencyKey());
            return $this->apiSuccess($detail, 'Master BOM disimpan sebagai versi baru dan menunggu QC.', 200, 'D3');
          } catch (Throwable $e) {
            return $this->invalid($e);
        }
    }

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

    private function actor(): array
    {
        return ['id' => (int) session()->get('user_id'), 'username' => session()->get('username'), 'role_code' => session()->get('role_code'), 'ip' => $this->request->getIPAddress(), 'user_agent' => $this->request->getUserAgent()->getAgentString()];
    }

    private function idempotencyKey(): ?string
    {
        $key = $this->request->getHeaderLine('Idempotency-Key');
        return $key !== '' ? $key : null;
    }

    private function invalid(Throwable $e): ResponseInterface
    {
        return $this->apiFromException($e);
    }

    private function notFound(string $message): ResponseInterface
    {
        return $this->apiError('VAL-004', $message, 404, ['validation' => [$message]]);
    }
}

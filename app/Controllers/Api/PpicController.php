<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\PpicMasterService;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

class PpicController extends BaseController
{
    private PpicMasterService $service;

    public function __construct()
    {
        $this->service = new PpicMasterService();
    }

    public function standardCosts(): ResponseInterface
    {
        $filters = [
            'q' => trim((string) $this->request->getGet('q')),
            'item_type' => (string) $this->request->getGet('item_type'),
            'status' => (string) $this->request->getGet('status'),
            'date_from' => (string) $this->request->getGet('date_from'),
            'date_to' => (string) $this->request->getGet('date_to'),
        ];
        if ($this->request->getGet('active') !== null) {
            $filters['status'] = PpicMasterService::boolValue($this->request->getGet('active')) ? 'active' : 'inactive';
        }
        $page = max(1, (int) $this->request->getGet('page'));
        $perPage = min(100, max(1, (int) ($this->request->getGet('per_page') ?: 20)));
        $result = $this->service->listStandardCosts($filters, $page, $perPage);
        return $this->response->setJSON(['data' => $result['rows'], 'meta' => ['total' => $result['total'], 'page' => $result['page'], 'per_page' => $result['per_page'], 'pages' => $result['pages']]]);
    }

    public function standardCostItem(int $itemId): ResponseInterface
    {
        $history = $this->service->itemCostHistory($itemId);
        if ($history === []) {
            return $this->notFound('Harga standar item tidak ditemukan.');
        }
        $active = null;
        foreach ($history as $row) {
            if ($row['is_active']) {
                $active = $row;
                break;
            }
        }
        return $this->response->setJSON(['data' => ['item_id' => $itemId, 'active' => $active, 'history' => $history]]);
    }

    public function createStandardCost(): ResponseInterface
    {
        try {
            $detail = $this->service->createStandardCost($this->input(), $this->actor(), 'api');
            return $this->response->setStatusCode(201)->setJSON(['data' => $detail, 'message' => 'Harga standar berhasil ditambah.']);
        } catch (InvalidArgumentException $e) {
            return $this->invalid($e);
        }
    }

    public function updateStandardCost(int $id): ResponseInterface
    {
        try {
            $detail = $this->service->updateStandardCost($id, $this->input(), $this->actor(), 'api');
            return $this->response->setJSON(['data' => $detail, 'message' => 'Harga standar berhasil diubah.']);
        } catch (InvalidArgumentException $e) {
            return $this->invalid($e);
        }
    }

    public function bom(): ResponseInterface
    {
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
        return $this->response->setJSON(['data' => $result['rows'], 'meta' => ['total' => $result['total'], 'page' => $result['page'], 'per_page' => $result['per_page'], 'pages' => $result['pages']]]);
    }

    public function bomDetail(int $id): ResponseInterface
    {
        $detail = $this->service->bomDetail($id, max(0.0001, (float) ($this->request->getGet('qty') ?: 1)));
        return $detail === null ? $this->notFound('Master BOM tidak ditemukan.') : $this->response->setJSON(['data' => $detail]);
    }

    public function bomEstimate(int $itemFgId): ResponseInterface
    {
        $qty = max(0.0001, (float) ($this->request->getGet('qty') ?: 1));
        $detail = $this->service->activeBomForProduct($itemFgId, $qty);
        if ($detail === null) {
            return $this->notFound('BOM aktif produk tidak ditemukan.');
        }
        return $this->response->setJSON(['data' => [
            'bom_id' => $detail['id'], 'item_fg_id' => $detail['item_fg_id'],
            'item_code' => $detail['item_code'], 'item_name' => $detail['item_name'],
            'version' => $detail['version'], 'qty' => $qty,
            'estimated_hpp_per_unit' => $detail['estimated_hpp_per_unit'],
            'estimated_hpp_total' => $detail['estimated_hpp_total'],
            'requirements' => $detail['requirements'], 'levels' => $detail['levels'],
        ]]);
    }

    public function createBom(): ResponseInterface
    {
        try {
            $detail = $this->service->createBom($this->input(), $this->actor(), 'api');
            return $this->response->setStatusCode(201)->setJSON(['data' => $detail, 'message' => 'Master BOM berhasil dibuat.']);
        } catch (InvalidArgumentException $e) {
            return $this->invalid($e);
        }
    }

    public function updateBom(int $id): ResponseInterface
    {
        try {
            $detail = $this->service->updateBom($id, $this->input(), $this->actor(), 'api');
            return $this->response->setJSON(['data' => $detail, 'message' => ! empty($detail['created_new_version']) ? 'Master BOM disimpan sebagai versi baru.' : 'Master BOM berhasil diubah.']);
        } catch (InvalidArgumentException $e) {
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

    private function invalid(InvalidArgumentException $e): ResponseInterface
    {
        $decoded = json_decode($e->getMessage(), true);
        $errors = is_array($decoded) ? $decoded : [$e->getMessage()];
        $status = str_contains(implode(' ', $errors), 'tidak ditemukan') ? 404 : 422;
        return $this->response->setStatusCode($status)->setJSON(['message' => 'Data tidak valid.', 'errors' => $errors]);
    }

    private function notFound(string $message): ResponseInterface
    {
        return $this->response->setStatusCode(404)->setJSON(['message' => $message, 'errors' => [$message]]);
    }
}

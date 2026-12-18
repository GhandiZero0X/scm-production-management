<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Api\V1;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\CoreMasterDataRepository;
use Modules\Core\Services\CoreMasterDataService;
use Modules\Core\Services\IdempotencyGuard;
use Modules\Core\Traits\ApiResponseTrait;

/**
 * API Tambahan master data baca dan buat customer.
 *
 * Bukan nomor kontrak API baru. Endpoint ini melengkapi alur Postman
 * customer -> Sales Order -> approval yang sebelumnya hanya tersedia
 * lewat halaman web master customer, item FG, dan konversi satuan.
 * Penulisan customer memakai CoreMasterDataService yang sama dengan
 * CustomerMasterController web, pembacaan memakai
 * CoreMasterDataRepository yang sama dengan controller web master.
 */
class MasterDataApiController extends BaseController
{
    use ApiResponseTrait;

    private CoreMasterDataRepository $repo;
    private CoreMasterDataService $service;
    private IdempotencyGuard $idempotencyGuard;

    public function __construct(
        ?CoreMasterDataRepository $repo = null,
        ?CoreMasterDataService $service = null,
        ?IdempotencyGuard $idempotencyGuard = null
    ) {
        $this->repo             = $repo ?? new CoreMasterDataRepository();
        $this->service          = $service ?? Services::coreMasterData();
        $this->idempotencyGuard = $idempotencyGuard ?? Services::coreIdempotencyGuard();
    }

    /**
     * GET /api/v1/customers
     * Query opsional sama dengan web master customer: q, status=active|inactive.
     */
    public function customersIndex(): ResponseInterface
    {
        try {
            $customers = $this->repo->searchCustomers([
                'q'      => trim((string) $this->request->getGet('q')),
                'status' => trim((string) $this->request->getGet('status')),
            ]);

            return $this->jsonSuccess($customers, 'Daftar customer berhasil diambil.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    /**
     * GET /api/v1/customers/{id}
     */
    public function customerShow(int $id): ResponseInterface
    {
        try {
            $customer = $this->repo->findCustomer($id);
            if ($customer === null) {
                return $this->jsonError('Data customer tidak ditemukan.', 'VAL-004', 404);
            }

            return $this->jsonSuccess($customer, 'Detail customer berhasil diambil.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    /**
     * POST /api/v1/customers
     *
     * Payload sama dengan form web master customer:
     * code (opsional, kosong dibuat otomatis CUST-xxx), name,
     * contact_info, shipping_address, is_active (opsional).
     * Header Idempotency-Key wajib. Actor diambil dari session,
     * field user_id pada body tidak dipakai.
     */
    public function customerStore(): ResponseInterface
    {
        try {
            $actorId = (int) (session()->get('user_id') ?? 0);
            if ($actorId <= 0) {
                throw DomainValidationException::unauthorized(
                    'VAL-009',
                    'Sesi berakhir karena tidak aktif. Silakan login kembali.'
                );
            }

            $payload = $this->jsonOrPostPayload();
            $input   = [
                'code'             => $this->stringField($payload, 'code'),
                'name'             => $this->stringField($payload, 'name'),
                'contact_info'     => $this->stringField($payload, 'contact_info'),
                'shipping_address' => $this->stringField($payload, 'shipping_address'),
            ];
            if (array_key_exists('is_active', $payload)) {
                $input['is_active'] = $payload['is_active'];
            }

            $this->validateCustomerInput($input);

            $this->idempotencyGuard->ensureUnique(
                'customer_create_' . $actorId,
                (string) $this->request->getHeaderLine('Idempotency-Key')
            );

            $customerId = $this->service->createCustomer($input, [
                'user_id'        => $actorId,
                'actor_username' => (string) (session()->get('username') ?? ''),
                'role_code'      => (string) (session()->get('role_code') ?? ''),
            ]);

            $customer = $this->repo->findCustomer($customerId) ?? ['id' => $customerId];

            return $this->jsonSuccess($customer, 'Data customer baru berhasil ditambahkan.', 201, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    /**
     * GET /api/v1/master/items-fg
     * Item FG aktif saja. Query opsional: q.
     */
    public function itemsFgIndex(): ResponseInterface
    {
        try {
            $items = $this->repo->searchItems([
                'q'         => trim((string) $this->request->getGet('q')),
                'item_type' => 'FG',
                'status'    => 'active',
            ]);

            return $this->jsonSuccess($items, 'Daftar item FG aktif berhasil diambil.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    /**
     * GET /api/v1/master/unit-conversions
     * Konversi satuan jual aktif secara bawaan.
     * Query opsional: q, item_id, unit_id, status=active|inactive|all.
     */
    public function unitConversionsIndex(): ResponseInterface
    {
        try {
            $status = trim((string) $this->request->getGet('status'));
            if ($status === '') {
                $status = 'active';
            } elseif ($status === 'all') {
                $status = '';
            }

            $conversions = $this->repo->searchConversions([
                'q'       => trim((string) $this->request->getGet('q')),
                'item_id' => trim((string) $this->request->getGet('item_id')),
                'unit_id' => trim((string) $this->request->getGet('unit_id')),
                'status'  => $status,
            ]);

            return $this->jsonSuccess($conversions, 'Daftar konversi satuan jual berhasil diambil.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    /**
     * Aturan sama dengan CustomerMasterController::store() web.
     *
     * @param array<string, mixed> $input
     */
    private function validateCustomerInput(array $input): void
    {
        $errors = [];

        if (mb_strlen((string) $input['code']) > 30) {
            $errors['code'] = ['Kode customer maksimal 30 karakter.'];
        }
        if ((string) $input['name'] === '') {
            $errors['name'] = ['Nama wajib diisi.'];
        } elseif (mb_strlen((string) $input['name']) > 150) {
            $errors['name'] = ['Nama maksimal 150 karakter.'];
        }
        if ((string) $input['contact_info'] === '') {
            $errors['contact_info'] = ['Alamat pengiriman dan kontak wajib diisi.'];
        } elseif (mb_strlen((string) $input['contact_info']) > 100) {
            $errors['contact_info'] = ['Kontak maksimal 100 karakter.'];
        }
        if ((string) $input['shipping_address'] === '') {
            $errors['shipping_address'] = ['Alamat pengiriman dan kontak wajib diisi.'];
        }

        if ($errors !== []) {
            $code = isset($errors['name'])
                ? 'VAL-016'
                : (isset($errors['code']) && count($errors) === 1 ? 'VAL-015' : 'VAL-017');

            throw DomainValidationException::unprocessable(
                $code,
                'Data customer belum lengkap atau tidak valid.',
                $errors
            );
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function stringField(array $payload, string $key): string
    {
        $value = $payload[$key] ?? '';

        return is_scalar($value) && ! is_bool($value) ? trim((string) $value) : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonOrPostPayload(): array
    {
        $json = $this->request->getJSON(true);

        return is_array($json) && $json !== [] ? $json : (array) $this->request->getPost();
    }
}

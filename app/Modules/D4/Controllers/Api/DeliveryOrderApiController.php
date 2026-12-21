<?php

declare(strict_types=1);

namespace App\Modules\D4\Controllers\Api;

use App\Controllers\BaseController;
use App\Modules\D1\Exceptions\DomainValidationException as D1DomainValidationException;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D4\Exceptions\QcValidationException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

/**
 * REST API v1 Controller untuk Delivery Order / Surat Jalan (Domain D4):
 * - API-32: GET /api/v1/delivery-orders & GET /api/v1/delivery-orders/{id}
 * - Create: POST /api/v1/delivery-orders
 * - API-33: PATCH /api/v1/delivery-orders/{id}/status
 * - Confirm Received: POST /api/v1/delivery-orders/{id}/confirm-received
 */
class DeliveryOrderApiController extends BaseController
{
    /**
     * API-32: GET /api/v1/delivery-orders
     */
    public function index(): ResponseInterface
    {
        $filter = [
            'status'         => (string) ($this->request->getGet('status') ?? ''),
            'within_24h'     => $this->request->getGet('within_24h'),
            'sales_order_id' => (int) ($this->request->getGet('sales_order_id') ?? 0),
            'do_type'        => (string) ($this->request->getGet('do_type') ?? ''),
            'warehouse_code' => (string) ($this->request->getGet('warehouse_code') ?? ''),
            'start_date'     => (string) ($this->request->getGet('start_date') ?? ''),
            'end_date'       => (string) ($this->request->getGet('end_date') ?? ''),
            'q'              => (string) ($this->request->getGet('q') ?? ''),
            'limit'          => (int) ($this->request->getGet('limit') ?? 50),
        ];

        try {
            $rows = Services::deliveryOrderQuery()->listByStatus($filter);

            return $this->response->setJSON([
                'status' => 'ok',
                'data'   => $rows,
                'meta'   => $this->metaWib(),
            ]);
        } catch (DomainValidationException|D1DomainValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        } catch (Throwable $e) {
            return $this->errorJson(500, 'SYS-500', $e->getMessage());
        }
    }

    /**
     * API-32: GET /api/v1/delivery-orders/{id}
     */
    public function show(int $id): ResponseInterface
    {
        try {
            $do = Services::deliveryOrderQuery()->getById($id);

            return $this->response->setJSON([
                'status' => 'ok',
                'data'   => $do,
                'meta'   => $this->metaWib(),
            ]);
        } catch (DomainValidationException|D1DomainValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        } catch (Throwable $e) {
            return $this->errorJson(500, 'SYS-500', $e->getMessage());
        }
    }

    /**
     * POST /api/v1/delivery-orders
     */
    public function store(): ResponseInterface
    {
        $actor   = $this->resolveActor();
        $payload = $this->readPayload();

        try {
            $created = Services::deliveryOrder()->createDeliveryOrder($payload, $actor, [
                'ip_address' => (string) $this->request->getIPAddress(),
                'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
            ]);

            return $this->response->setStatusCode(201)->setJSON([
                'status' => 'ok',
                'data'   => $created,
                'meta'   => $this->metaWib(),
            ]);
        } catch (QcValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage(), $e->getErrors());
        } catch (DomainValidationException|D1DomainValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        } catch (Throwable $e) {
            return $this->errorJson(500, 'SYS-500', $e->getMessage());
        }
    }

    /**
     * API-33: PATCH /api/v1/delivery-orders/{id}/status
     */
    public function updateStatus(int $id): ResponseInterface
    {
        $actor   = $this->resolveActor();
        $payload = $this->readPayload();
        $idemKey = $this->request->getHeaderLine('Idempotency-Key') ?: null;

        // Actor selalu dari sesi login, bukan payload pemanggil.
        $payload['actor_id']      = $actor['user_id'];
        $payload['dispatched_by'] = $actor['user_id'];

        try {
            $updated = Services::deliveryOrderDispatch()->markDispatched($id, $payload, $idemKey);

            return $this->response->setJSON([
                'status' => 'ok',
                'data'   => $updated,
                'meta'   => $this->metaWib(),
            ]);
        } catch (DomainValidationException|D1DomainValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        } catch (Throwable $e) {
            return $this->errorJson(500, 'SYS-500', $e->getMessage());
        }
    }

    /**
     * POST /api/v1/delivery-orders/{id}/confirm-received
     */
    public function confirmReceived(int $id): ResponseInterface
    {
        $actor   = $this->resolveActor();
        $payload = $this->readPayload();

        try {
            $updated = Services::deliveryOrder()->confirmReceived($id, $payload, $actor, [
                'ip_address' => (string) $this->request->getIPAddress(),
                'user_agent' => (string) $this->request->getUserAgent()->getAgentString(),
            ]);

            return $this->response->setJSON([
                'status' => 'ok',
                'data'   => $updated,
                'meta'   => $this->metaWib(),
            ]);
        } catch (DomainValidationException|D1DomainValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        } catch (Throwable $e) {
            return $this->errorJson(500, 'SYS-500', $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readPayload(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && $json !== []) {
            return $json;
        }

        $post = $this->request->getPost();
        return is_array($post) ? $post : [];
    }

    /**
     * @return array{user_id: int, full_name: string, role_code: string}
     */
    private function resolveActor(): array
    {
        $session = session();

        $userId   = (int) ($session->get('user_id') ?? 1);
        $fullName = trim((string) ($session->get('full_name') ?? ''));
        $roleCode = trim((string) ($session->get('role_code') ?? ''));

        return [
            'user_id'   => $userId > 0 ? $userId : 1,
            'full_name' => $fullName !== '' ? $fullName : 'Admin Logistik',
            'role_code' => $roleCode !== '' ? $roleCode : 'logistics',
        ];
    }

    /**
     * @return array{timestamp: string, domain: string}
     */
    private function metaWib(): array
    {
        return [
            'timestamp' => \App\Libraries\AppClock::isoNowWib(),
            'domain'    => 'D4',
        ];
    }

    /**
     * @param array<string, mixed> $errors
     */
    private function errorJson(int $status, string $code, string $message, array $errors = []): ResponseInterface
    {
        $body = [
            'status'     => 'error',
            'error_code' => $code,
            'message'    => $message,
        ];
        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return $this->response->setStatusCode($status)->setJSON($body);
    }
}

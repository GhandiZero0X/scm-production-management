<?php

declare(strict_types=1);

namespace App\Modules\D4\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\D4\RejectDispositionModel;
use App\Models\D4\ReturnInspectionModel;
use App\Models\D4\WoQcRequirementModel;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D4\Exceptions\QcValidationException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use InvalidArgumentException;
use Throwable;

/**
 * REST API v1 Controller untuk seluruh menu QC (Domain D4):
 * - Dashboard QC (/api/v1/qc/dashboard)
 * - API-28: POST /api/v1/qc/pro-results
 * - API-29: GET /api/v1/qc/wo-requirements
 * - API-30: GET /api/v1/qc/wo-inspections (+ POST /api/v1/qc/wo-inspections)
 * - API-31: GET /api/v1/qc/inspection-reports & /{id} (+ POST create & resolve-hold)
 * - IRR:    GET /api/v1/qc/return-inspections & /{id}
 */
class QcApiController extends BaseController
{
    /**
     * GET /api/v1/qc/dashboard
     */
    public function dashboard(): ResponseInterface
    {
        $qcLine = Services::qcLineInspection();
        $irSvc  = Services::inspectionReport();
        $irrMdl = new ReturnInspectionModel();

        $recheckQueue      = $qcLine->getRecheckQueue();
        $pendingWos        = $qcLine->getPendingWorkOrders();
        $irKpis            = $irSvc->getDashboardKpis();
        $holdPendingIrs    = $irSvc->getHoldPendingIrs();
        $pendingProResults = $irSvc->getPendingProResults();
        $irrCount          = $irrMdl->countAllResults();

        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => [
                'pending_wo_count'         => count($pendingWos),
                'recheck_wo_count'         => count($recheckQueue),
                'pending_pro_result_count' => count($pendingProResults),
                'hold_pending_ir_count'    => count($holdPendingIrs),
                'return_inspection_count'  => (int) $irrCount,
                'ir_kpis'                  => $irKpis,
                'queues'                   => [
                    'recheck_wo'          => $recheckQueue,
                    'hold_pending_ir'     => $holdPendingIrs,
                    'pending_pro_results' => $pendingProResults,
                ],
            ],
            'meta'   => $this->metaWib(),
        ]);
    }

    /**
     * API-28: POST /api/v1/qc/pro-results
     */
    public function registerProResult(): ResponseInterface
    {
        $payload = $this->readPayload();
        $actor   = $this->resolveActor();
        // Actor selalu dari sesi, bukan payload klien.
        $payload['created_by'] = (int) $actor['user_id'];
        $idemKey = $this->request->getHeaderLine('Idempotency-Key') ?: null;

        try {
            $result = Services::qcQueue()->registerProResult($payload, $idemKey);

            return $this->response->setStatusCode(201)->setJSON([
                'status' => 'ok',
                'data'   => $result,
                'meta'   => $this->metaWib(),
            ]);
        } catch (DomainValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', '[QcApiController::registerProResult] ' . $e->getMessage());

            return $this->errorJson(500, 'SYS-500', 'PRO Result gagal didaftarkan ke antrean QC.');
        }
    }

    /**
     * API-29: GET /api/v1/qc/wo-requirements
     */
    public function woRequirements(): ResponseInterface
    {
        $workOrderId = (int) ($this->request->getGet('work_order_id') ?? 0);

        if ($workOrderId > 0) {
            try {
                $data = Services::woQcRequirement()->getByWorkOrder($workOrderId);

                return $this->response->setJSON([
                    'status' => 'ok',
                    'data'   => $data,
                    'meta'   => $this->metaWib(),
                ]);
            } catch (DomainValidationException $e) {
                return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
            } catch (Throwable $e) {
                return $this->errorJson(500, 'SYS-500', $e->getMessage());
            }
        }

        $model = new WoQcRequirementModel();
        $rows  = array_map(fn (array $row): array => $this->normalizeRowTimestamps($row), $model->orderBy('id', 'DESC')->findAll(100));

        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => $rows,
            'meta'   => $this->metaWib(),
        ]);
    }

    /**
     * POST /api/v1/qc/wo-requirements
     */
    public function saveWoRequirements(): ResponseInterface
    {
        try {
            $actor = $this->resolveActor();
            $result = Services::qcLineInspection()->saveWoQcRequirements($this->readPayload(), [
                'id'        => (int) $actor['user_id'],
                'username'  => (string) (session()->get('username') ?? ''),
                'full_name' => (string) $actor['full_name'],
                'role_code' => (string) $actor['role_code'],
            ]);

            return $this->response->setJSON([
                'status'  => 'success',
                'message' => 'Kebutuhan inspeksi WO-QC berhasil disimpan.',
                'data'    => $result,
                'meta'    => $this->metaWib(),
            ]);
        } catch (QcValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage(), $e->getErrors());
        } catch (DomainValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', '[QcApiController::saveWoRequirements] ' . $e->getMessage());

            return $this->errorJson(500, 'SYS-500', 'Kebutuhan inspeksi WO-QC gagal disimpan.');
        }
    }

    /**
     * API-30: GET /api/v1/qc/wo-inspections
     */
    public function woInspections(): ResponseInterface
    {
        $sessionRole = trim((string) (session()->get('role_code') ?? ''));
        if ($sessionRole !== '' && ! in_array($sessionRole, ['qc_inspector', 'ppic_manager', 'production', 'admin_master', 'admin', 'superadmin'], true)) {
            return $this->errorJson(403, 'VAL-003', 'Akses ditolak. Hanya QC Inspector, PPIC Manager, dan Production Staff yang berwenang membaca riwayat QCI.');
        }

        $filter = [
            'work_order_id' => (int) ($this->request->getGet('work_order_id') ?? 0),
            'pro_id'        => (int) ($this->request->getGet('pro_id') ?? 0),
            'wo_type'       => (string) ($this->request->getGet('wo_type') ?? ''),
            'limit'         => (int) ($this->request->getGet('limit') ?? 100),
        ];

        $rows = Services::woQcInspectionQuery()->listByWorkOrder($filter);

        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => $rows,
            'meta'   => $this->metaWib(),
        ]);
    }

    /**
     * POST /api/v1/qc/wo-inspections
     */
    public function createWoInspection(): ResponseInterface
    {
        $sessionActor = $this->resolveActor();
        // postInspection membaca actor['id'] dan actor['username'],
        // sama seperti actor web QcLineInspectionController.
        $actor = [
            'id'        => (int) $sessionActor['user_id'],
            'username'  => (string) (session()->get('username') ?? ''),
            'full_name' => (string) $sessionActor['full_name'],
            'role_code' => (string) $sessionActor['role_code'],
        ];
        $payload = $this->readPayload();

        try {
            // Payload: work_order_id, notes, parameters berisi
            // qc_parameter_id dan value per parameter aktif tahap WO.
            $created = Services::qcLineInspection()->postInspection($payload, $actor, [
                'ip_address'      => (string) $this->request->getIPAddress(),
                'user_agent'      => (string) $this->request->getUserAgent()->getAgentString(),
                'idempotency_key' => $this->request->getHeaderLine('Idempotency-Key') ?: null,
            ]);

            return $this->response->setStatusCode(201)->setJSON([
                'status' => 'ok',
                'data'   => $created,
                'meta'   => $this->metaWib(),
            ]);
        } catch (QcValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage(), $e->getErrors());
        } catch (DomainValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->errorJson(422, 'VAL-002', $e->getMessage());
        } catch (Throwable $e) {
            return $this->errorJson(500, 'SYS-500', $e->getMessage());
        }
    }

    /**
     * API-31: GET /api/v1/qc/inspection-reports
     */
    public function inspectionReports(): ResponseInterface
    {
        $filter = [
            'pending_receipt' => filter_var($this->request->getGet('pending_receipt'), FILTER_VALIDATE_BOOLEAN),
            'status'          => (string) ($this->request->getGet('status') ?? ''),
            'limit'           => (int) ($this->request->getGet('limit') ?? 100),
        ];

        try {
            $rows = Services::inspectionReportQuery()->listOrGetEvidence($filter);

            return $this->response->setJSON([
                'status' => 'ok',
                'data'   => $rows,
                'meta'   => $this->metaWib(),
            ]);
        } catch (Throwable $e) {
            return $this->errorJson(500, 'SYS-500', $e->getMessage());
        }
    }

    /**
     * API-31: GET /api/v1/qc/inspection-reports/{id}
     */
    public function inspectionReportDetail(int $id): ResponseInterface
    {
        try {
            $data = Services::inspectionReportQuery()->getEvidence($id);

            return $this->response->setJSON([
                'status' => 'ok',
                'data'   => $data,
                'meta'   => $this->metaWib(),
            ]);
        } catch (DomainValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        } catch (Throwable $e) {
            return $this->errorJson(500, 'SYS-500', $e->getMessage());
        }
    }

    /**
     * POST /api/v1/qc/inspection-reports
     */
    public function createInspectionReport(): ResponseInterface
    {
        $actor   = $this->resolveActor();
        $payload = $this->readPayload();

        try {
            $created = Services::inspectionReport()->createIr($payload, $actor, [
                'ip_address'      => (string) $this->request->getIPAddress(),
                'user_agent'      => (string) $this->request->getUserAgent()->getAgentString(),
                'idempotency_key' => $this->request->getHeaderLine('Idempotency-Key') ?: null,
            ]);

            return $this->response->setStatusCode(201)->setJSON([
                'status' => 'ok',
                'data'   => $created,
                'meta'   => $this->metaWib(),
            ]);
        } catch (QcValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage(), $e->getErrors());
        } catch (DomainValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        } catch (Throwable $e) {
            return $this->errorJson(500, 'SYS-500', $e->getMessage());
        }
    }

    /**
     * POST /api/v1/qc/inspection-reports/{id}/resolve-hold
     */
    public function resolveInspectionReportHold(int $id): ResponseInterface
    {
        $actor   = $this->resolveActor();
        $payload = $this->readPayload();

        try {
            $updated = Services::inspectionReport()->resolveHold($id, $payload, $actor, [
                'ip_address'      => (string) $this->request->getIPAddress(),
                'user_agent'      => (string) $this->request->getUserAgent()->getAgentString(),
                'idempotency_key' => $this->request->getHeaderLine('Idempotency-Key') ?: null,
            ]);

            return $this->response->setJSON([
                'status' => 'ok',
                'data'   => $updated,
                'meta'   => $this->metaWib(),
            ]);
        } catch (QcValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage(), $e->getErrors());
        } catch (DomainValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        } catch (Throwable $e) {
            return $this->errorJson(500, 'SYS-500', $e->getMessage());
        }
    }

    /**
     * GET /api/v1/qc/return-inspections
     */
    public function returnInspections(): ResponseInterface
    {
        $model = new ReturnInspectionModel();
        $rows  = array_map(fn (array $row): array => $this->normalizeRowTimestamps($row), $model->orderBy('id', 'DESC')->findAll(100));

        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => $rows,
            'meta'   => $this->metaWib(),
        ]);
    }

    /**
     * GET /api/v1/qc/return-inspections/{id}
     */
    public function returnInspectionDetail(int $id): ResponseInterface
    {
        $model = new ReturnInspectionModel();
        $row   = $model->find($id);

        if ($row === null) {
            return $this->errorJson(404, 'VAL-004', 'Dokumen Inspeksi Retur (IRR) tidak ditemukan.');
        }

        $dispModel    = new RejectDispositionModel();
        $dispositions = array_map(
            fn (array $d): array => $this->normalizeRowTimestamps($d),
            $dispModel->where('return_inspection_id', $id)->findAll()
        );

        return $this->response->setJSON([
            'status' => 'ok',
            'data'   => [
                'return_inspection' => $this->normalizeRowTimestamps($row),
                'dispositions'      => $dispositions,
            ],
            'meta'   => $this->metaWib(),
        ]);
    }

    /**
     * POST /api/v1/qc/return-inspections/stage-1/{salesReturnId}
     */
    public function verifyReturnStage1(int $salesReturnId): ResponseInterface
    {
        $actor   = $this->resolveActor();
        $payload = $this->readPayload();

        try {
            $updated = Services::returnInspection()->verifyStage1($salesReturnId, $payload, $actor, [
                'ip_address'      => (string) $this->request->getIPAddress(),
                'user_agent'      => (string) $this->request->getUserAgent()->getAgentString(),
                'idempotency_key' => $this->request->getHeaderLine('Idempotency-Key') ?: null,
            ]);

            return $this->response->setJSON([
                'status' => 'ok',
                'data'   => $updated,
                'meta'   => $this->metaWib(),
            ]);
        } catch (QcValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage(), $e->getErrors());
        } catch (DomainValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage());
        } catch (Throwable $e) {
            return $this->errorJson(500, 'SYS-500', $e->getMessage());
        }
    }

    /**
     * POST /api/v1/qc/return-inspections
     */
    public function createReturnInspection(): ResponseInterface
    {
        $actor   = $this->resolveActor();
        $payload = $this->readPayload();

        try {
            $created = Services::returnInspection()->createReturnInspection($payload, $actor, [
                'ip_address'      => (string) $this->request->getIPAddress(),
                'user_agent'      => (string) $this->request->getUserAgent()->getAgentString(),
                'idempotency_key' => $this->request->getHeaderLine('Idempotency-Key') ?: null,
            ]);

            return $this->response->setStatusCode(201)->setJSON([
                'status' => 'ok',
                'data'   => $created,
                'meta'   => $this->metaWib(),
            ]);
        } catch (QcValidationException $e) {
            return $this->errorJson($e->getHttpStatus(), $e->getErrorCode(), $e->getMessage(), $e->getErrors());
        } catch (DomainValidationException $e) {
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

        $userId   = (int) ($session->get('user_id') ?? 0);
        $fullName = trim((string) ($session->get('full_name') ?? ''));
        $roleCode = trim((string) ($session->get('role_code') ?? ''));

        return [
            'user_id'   => $userId,
            'full_name' => $fullName,
            'role_code' => $roleCode,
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
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function normalizeRowTimestamps(array $row): array
    {
        foreach (['created_at', 'updated_at', 'inspected_at', 'decided_at', 'resolved_at'] as $col) {
            if (isset($row[$col]) && is_string($row[$col]) && trim($row[$col]) !== '') {
                $row[$col] = \App\Libraries\AppClock::toIsoWib($row[$col]) ?? $row[$col];
            }
        }

        return $row;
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

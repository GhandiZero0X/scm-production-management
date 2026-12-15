<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Modules\D2\Exceptions\DomainValidationException as D2DomainValidationException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException as CoreDomainValidationException;
use Modules\Core\Repositories\AuditLogRepository;
use Modules\Core\Traits\ApiResponseTrait;

class AuditLogApiController extends BaseController
{
    use ApiResponseTrait;

    /**
     * @var list<string>
     */
    private const VIEWER_ROLES = ['admin_master', 'manager_so', 'manajemen'];

    public function __construct(
        private readonly AuditLogRepository $repo = new AuditLogRepository()
    ) {}

    /**
     * API-02: GET /api/v1/logs/activities
     */
    public function index(): ResponseInterface
    {
        if (! $this->canViewLogs()) {
            return $this->jsonError(
                'Anda tidak memiliki hak akses untuk melihat Master Log Activity.',
                'VAL-121',
                403
            );
        }

        $startDate = trim((string) $this->request->getGet('start_date'));
        $endDate   = trim((string) $this->request->getGet('end_date'));

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            return $this->jsonError(
                'Tanggal awal filter tidak boleh lebih besar dari tanggal akhir.',
                'VAL-120',
                422,
                ['start_date' => ['Rentang tanggal filter tidak valid.']]
            );
        }

        try {
            $filter = [
                'start_date'      => $startDate,
                'end_date'        => $endDate,
                'domain_code'     => trim((string) $this->request->getGet('domain_code')),
                'event_category'  => trim((string) $this->request->getGet('event_category')),
                'status'          => trim((string) $this->request->getGet('status')),
                'user_id'         => trim((string) $this->request->getGet('user_id')),
                'role_code'       => trim((string) $this->request->getGet('role_code')),
                'document_number' => trim((string) $this->request->getGet('document_number')),
                'parent_spbb_id'  => trim((string) $this->request->getGet('parent_spbb_id')),
                'q'               => trim((string) $this->request->getGet('q')),
                'page'            => (int) ($this->request->getGet('page') ?? 1),
                'per_page'        => (int) ($this->request->getGet('per_page') ?? 15),
            ];

            $result = $this->repo->searchWithActors($filter);

            return $this->jsonSuccess($result, 'Data Master Log Activity berhasil dimuat.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * GET /api/v1/logs/activities/(:num)
     */
    public function show(int $id): ResponseInterface
    {
        if (! $this->canViewLogs()) {
            return $this->jsonError(
                'Anda tidak memiliki hak akses untuk melihat detail Master Log Activity.',
                'VAL-121',
                403
            );
        }

        $item = $this->repo->findById($id);
        if ($item === null) {
            return $this->jsonError('Data log aktivitas tidak ditemukan.', 'VAL-004', 404);
        }

        return $this->jsonSuccess($item, 'Detail log aktivitas berhasil dimuat.', 200, 'SYS');
    }

    /**
     * API-01: POST /api/v1/logs/activities
     */
    public function store(): ResponseInterface
    {
        try {
            $payload = $this->request->getJSON(true);
            if (! is_array($payload)) {
                $payload = $this->request->getPost();
            }
            if (! is_array($payload)) {
                return $this->jsonError('Format payload JSON tidak valid.', 'VAL-002', 400);
            }

            $result = Services::auditLog()->record($payload);

            return $this->jsonSuccess($result, 'Log aktivitas berhasil dicatat.', 201, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    private function canViewLogs(): bool
    {
        $roleCode = (string) session()->get('role_code');

        return in_array($roleCode, self::VIEWER_ROLES, true);
    }

    private function handleException(\Throwable $e): ResponseInterface
    {
        if ($e instanceof D2DomainValidationException || $e instanceof CoreDomainValidationException) {
            return $this->jsonError($e->getMessage(), $e->errorCode, $e->httpStatus, $e->errors);
        }

        return $this->handleApiException($e);
    }
}

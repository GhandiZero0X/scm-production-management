<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Api\V1;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Modules\Core\Services\AuditLogService;
use Modules\Core\Traits\ApiResponseTrait;

class AuditLogApiController extends BaseController
{
    use ApiResponseTrait;

    /**
     * @var list<string>
     */
    private const VIEWER_ROLES = ['admin_master', 'manager_sales', 'manajemen'];

    private AuditLogServiceInterface $auditLog;

    public function __construct(?AuditLogServiceInterface $auditLog = null)
    {
        $this->auditLog = $auditLog ?? Services::auditLog();
    }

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
                'Tanggal mulai tidak boleh lebih besar dari tanggal selesai.',
                'VAL-120',
                422,
                ['start_date' => ['Rentang tanggal filter tidak valid.']]
            );
        }

        try {
            $search = trim((string) ($this->request->getGet('q') ?? $this->request->getGet('search') ?? ''));
            $filter = [
                'start_date'      => $startDate,
                'end_date'        => $endDate,
                'domain_code'     => trim((string) $this->request->getGet('domain_code')),
                'event_category'  => trim((string) $this->request->getGet('event_category')),
                'action'          => trim((string) $this->request->getGet('action')),
                'status'          => trim((string) $this->request->getGet('status')),
                'user_id'         => trim((string) $this->request->getGet('user_id')),
                'role_code'       => trim((string) $this->request->getGet('role_code')),
                'actor_username'  => trim((string) $this->request->getGet('actor_username')),
                'document_number' => trim((string) $this->request->getGet('document_number')),
                'parent_spbb_id'  => trim((string) $this->request->getGet('parent_spbb_id')),
                'q'               => $search,
                'search'          => $search,
                'page'            => (int) ($this->request->getGet('page') ?? 1),
                'per_page'        => (int) ($this->request->getGet('per_page') ?? 50),
            ];

            $result = $this->auditLog->search($filter);

            return $this->jsonSuccess($result, 'Data Master Log Activity berhasil dimuat.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    /**
     * GET /api/v1/logs/activities/(:num)
     */
    public function show(int $id): ResponseInterface
    {
        if (! $this->canViewLogs()) {
            return $this->jsonError(
                'Anda tidak memiliki hak akses untuk melihat Master Log Activity.',
                'VAL-121',
                403
            );
        }

        try {
            $item = $this->auditLog instanceof AuditLogService
                ? $this->auditLog->findById($id)
                : null;

            if ($item === null) {
                return $this->jsonError('Data log aktivitas tidak ditemukan.', 'VAL-004', 404);
            }

            return $this->jsonSuccess($item, 'Detail log aktivitas berhasil dimuat.', 200, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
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
            if (! is_array($payload) || $payload === []) {
                return $this->jsonError('Format payload JSON tidak valid.', 'VAL-002', 400);
            }

            $result = $this->auditLog->record($payload);

            return $this->jsonSuccess($result, 'Log aktivitas berhasil dicatat.', 201, 'SYS');
        } catch (\Throwable $e) {
            return $this->handleApiException($e);
        }
    }

    /**
     * VAL-122: Master Log Activity bersifat append-only (tolak PUT/PATCH/DELETE).
     */
    public function mutationForbidden(?int $id = null): ResponseInterface
    {
        return $this->jsonError(
            'Operasi ditolak: Master Log Activity bersifat append-only dan tidak dapat diubah atau dihapus.',
            'VAL-122',
            403
        );
    }

    private function canViewLogs(): bool
    {
        $roleCode = (string) session()->get('role_code');

        return in_array($roleCode, self::VIEWER_ROLES, true);
    }
}

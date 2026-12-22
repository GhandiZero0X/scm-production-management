<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\IncomingRequest;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\AuditLogRepository;

/**
 * API-01 & API-02: Append-only Master Log Activity writer and reader.
 */
class AuditLogService implements AuditLogServiceInterface
{
    /**
     * @var list<string>
     */
    private const VALID_CATEGORIES = ['AUTH', 'SECURITY', 'MASTER', 'TRANSACTION', 'API', 'EXPORT'];

    /**
     * @var list<string>
     */
    private const VALID_DOMAINS = ['SYS', 'D1', 'D2', 'D3', 'D4'];

    /**
     * @var list<string>
     */
    private const VALID_STATUSES = ['SUCCESS', 'FAILED'];

    /**
     * @var list<string>
     */
    private const VALID_SOURCES = ['app', 'api', 'seeder', 'system'];

    /**
     * Sensitive field names redacted recursively before persisting audit logs.
     *
     * @var list<string>
     */
    private const REDACTED_KEYS = [
        'password',
        'password_hash',
        'current_password',
        'new_password',
        'confirm_password',
        'pin',
        'pin_hash',
        'new_pin',
        'confirm_pin',
        'totp_secret',
        'totp_secret_encrypted',
        'otp',
        'otp_hash',
        'recovery_code',
        'code_hash',
        'active_session_token',
        'session_token',
        'token',
        'token_hash',
        'remember_token',
    ];

    private BaseConnection $db;
    private AuditLogRepository $repo;

    public function __construct(
        ?BaseConnection $db = null,
        ?AuditLogRepository $repo = null
    ) {
        $this->db   = $db ?? $repo?->connection() ?? Database::connect();
        $this->repo = $repo ?? new AuditLogRepository($this->db);
    }

    /**
     * @param array<string, mixed> $dto
     *
     * @return array{log_id: int, created_at: string}
     */
    public function record(array $dto): array
    {
        $category    = strtoupper(trim((string) ($dto['event_category'] ?? '')));
        $domainCode  = strtoupper(trim((string) ($dto['domain_code'] ?? '')));
        $action      = strtoupper(trim((string) ($dto['action'] ?? '')));
        $status      = strtoupper(trim((string) ($dto['status'] ?? 'SUCCESS')));
        $entityType  = trim((string) ($dto['entity_type'] ?? ''));
        $entityLabel = trim((string) ($dto['entity_label'] ?? ''));
        $hasSource   = array_key_exists('source', $dto) && trim((string) $dto['source']) !== '';
        $source      = $hasSource ? strtolower(trim((string) $dto['source'])) : 'app';

        $reqDomain = '';
        $corrId    = '';
        try {
            $req = Services::request();
            if ($req instanceof IncomingRequest) {
                $reqDomain = trim($req->getHeaderLine('X-Request-Domain'));
                $corrId    = trim($req->getHeaderLine('X-Correlation-Id'));
                $path      = trim($req->getUri()->getPath(), '/');
                if (! $hasSource && (str_starts_with($path, 'api/v1/') || str_starts_with($path, 'index.php/api/v1/'))) {
                    $source = 'api';
                }
            }
        } catch (\Throwable) {
            // CLI or isolated test context without HTTP request
        }

        if (! in_array($category, self::VALID_CATEGORIES, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'event_category tidak valid.',
                ['event_category' => ['Nilai harus salah satu dari: ' . implode(', ', self::VALID_CATEGORIES)]]
            );
        }

        if (! in_array($domainCode, self::VALID_DOMAINS, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'domain_code tidak valid.',
                ['domain_code' => ['Nilai harus salah satu dari: ' . implode(', ', self::VALID_DOMAINS)]]
            );
        }

        if (! in_array($status, self::VALID_STATUSES, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'status log tidak valid.',
                ['status' => ['Nilai harus SUCCESS atau FAILED.']]
            );
        }

        if (! in_array($source, self::VALID_SOURCES, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'source log tidak valid.',
                ['source' => ['Nilai harus app, api, seeder, atau system.']]
            );
        }

        if ($action === '' || $entityType === '' || $entityLabel === '') {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Field action, entity_type, dan entity_label wajib diisi untuk Master Log Activity.'
            );
        }

        $hasExplicitUser = array_key_exists('user_id', $dto);
        $userId          = isset($dto['user_id']) && $dto['user_id'] !== '' ? (int) $dto['user_id'] : null;
        $roleCode        = isset($dto['role_code']) && trim((string) $dto['role_code']) !== '' ? trim((string) $dto['role_code']) : null;
        $actorUsername   = isset($dto['actor_username']) && trim((string) $dto['actor_username']) !== '' ? trim((string) $dto['actor_username']) : null;

        if (! $hasExplicitUser && $source === 'app') {
            try {
                $session = session();
                if ($session->get('user_id')) {
                    $userId          = (int) $session->get('user_id');
                    $actorUsername ??= $session->get('username') !== null ? (string) $session->get('username') : null;
                    $roleCode      ??= $session->get('role_code') !== null ? (string) $session->get('role_code') : null;
                }
            } catch (\Throwable) {
                // CLI or isolated test context without session
            }
        }

        if ($userId !== null && ($roleCode === null || $actorUsername === null)) {
            $userRow = $this->db->query(
                'SELECT u.username, r.code AS role_code FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1',
                [$userId]
            )->getRowArray();

            if ($userRow !== null) {
                $roleCode      ??= (string) $userRow['role_code'];
                $actorUsername ??= (string) $userRow['username'];
            }
        }

        if ($userId !== null && $roleCode === null) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'role_code wajib terisi apabila user_id diisi.'
            );
        }

        $isAllowedAnonymous = ($status === 'FAILED' && in_array($category, ['AUTH', 'SECURITY', 'API'], true))
            || in_array($source, ['seeder', 'system'], true);

        if (! $isAllowedAnonymous && $userId === null) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'user_id wajib diisi untuk aktivitas aplikasi yang berhasil.'
            );
        }

        $entityId       = isset($dto['entity_id']) && $dto['entity_id'] !== '' ? (int) $dto['entity_id'] : null;
        $documentNumber = isset($dto['document_number']) && trim((string) $dto['document_number']) !== '' ? trim((string) $dto['document_number']) : null;
        $parentSpbbId   = isset($dto['parent_spbb_id']) && $dto['parent_spbb_id'] !== '' ? (int) $dto['parent_spbb_id'] : null;

        $oldValues = array_key_exists('old_values', $dto) && $dto['old_values'] !== null
            ? $this->redactSensitiveData($dto['old_values'])
            : null;
        $newValues = array_key_exists('new_values', $dto) && $dto['new_values'] !== null
            ? $this->redactSensitiveData($dto['new_values'])
            : null;

        $oldValuesJson = $oldValues !== null
            ? json_encode($oldValues, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            : null;
        $newValuesJson = $newValues !== null
            ? json_encode($newValues, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            : null;
        $payloadData = is_array($dto['payload'] ?? null) ? $dto['payload'] : [];
        if ($reqDomain !== '' && ! array_key_exists('request_domain', $payloadData)) {
            $payloadData['request_domain'] = $reqDomain;
        }
        if ($corrId !== '' && ! array_key_exists('correlation_id', $payloadData)) {
            $payloadData['correlation_id'] = $corrId;
        }
        $payloadData = $this->redactSensitiveData($payloadData);
        $payloadJson = json_encode($payloadData, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $ipAddress = isset($dto['ip_address']) && trim((string) $dto['ip_address']) !== ''
            ? substr(trim((string) $dto['ip_address']), 0, 45)
            : $this->resolveRealIp();
        $userAgent = isset($dto['user_agent']) && trim((string) $dto['user_agent']) !== ''
            ? substr(trim((string) $dto['user_agent']), 0, 255)
            : (function_exists('service') ? substr((string) service('request')->getUserAgent(), 0, 255) : null);

        $row = $this->db->query(
            <<<'SQL'
            INSERT INTO master_log_activities (
                event_category, domain_code, action, status,
                entity_type, entity_id, entity_label, document_number, parent_spbb_id,
                old_values, new_values, payload, source,
                user_id, actor_username, role_code, ip_address, user_agent
            ) VALUES (
                ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?::jsonb, ?::jsonb, ?::jsonb, ?,
                ?, ?, ?, ?, ?
            )
            RETURNING id, created_at
            SQL,
            [
                $category,
                $domainCode,
                $action,
                $status,
                $entityType,
                $entityId,
                mb_substr($entityLabel, 0, 150),
                $documentNumber,
                $parentSpbbId,
                $oldValuesJson,
                $newValuesJson,
                $payloadJson,
                $source,
                $userId,
                $actorUsername,
                $roleCode,
                $ipAddress,
                $userAgent,
            ]
        )->getRowArray();

        $createdAtIso = \App\Libraries\AppClock::toIsoWib((string) ($row['created_at'] ?? '')) ?? \App\Libraries\AppClock::isoNowWib();

        return [
            'log_id'     => (int) $row['id'],
            'created_at' => $createdAtIso,
        ];
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return array{
     *     items: list<array<string, mixed>>,
     *     pagination: array{page: int, per_page: int, total: int},
     *     summary: array{total_logs: int, today_total: int, master_changes: int, auth_total: int, auth_success: int, auth_failed: int, failed_total: int}
     * }
     */
    public function search(array $filter = []): array
    {
        return $this->repo->searchWithActors($filter);
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function searchForExport(array $filter = []): array
    {
        return $this->repo->searchForExport($filter);
    }

    public function findById(int $id): ?array
    {
        return $this->repo->findById($id);
    }

    /**
     * @return list<array{id: int, full_name: string, username: string, role_code: string, role_name: string}>
     */
    public function getActorOptions(): array
    {
        return $this->repo->getActorOptions();
    }

    private function resolveRealIp(): ?string
    {
        $candidates = [];
        if (function_exists('service')) {
            $request = service('request');
            if (method_exists($request, 'getServer')) {
                foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $header) {
                    $val = (string) $request->getServer($header);
                    if ($val !== '') {
                        foreach (explode(',', $val) as $part) {
                            $candidates[] = trim($part);
                        }
                    }
                }
            }
            if (method_exists($request, 'getIPAddress')) {
                $candidates[] = (string) $request->getIPAddress();
            }
        }

        foreach ($candidates as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP) && ! in_array($ip, ['127.0.0.1', '::1', '0.0.0.0'], true)) {
                return substr($ip, 0, 45);
            }
        }

        $hostIp = gethostbyname((string) gethostname());
        if (filter_var($hostIp, FILTER_VALIDATE_IP) && $hostIp !== '127.0.0.1') {
            return substr($hostIp, 0, 45);
        }

        return isset($candidates[0]) && $candidates[0] !== '' ? substr($candidates[0], 0, 45) : null;
    }

    /**
     * Recursively redact sensitive credential/token keys from audit log data.
     */
    public function redactSensitiveData(mixed $data): mixed
    {
        if (! is_array($data)) {
            return $data;
        }

        $sanitized = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::REDACTED_KEYS, true)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            $sanitized[$key] = is_array($value) ? $this->redactSensitiveData($value) : $value;
        }

        return $sanitized;
    }
}

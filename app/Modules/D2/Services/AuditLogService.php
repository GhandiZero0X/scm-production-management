<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\IncomingRequest;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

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

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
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

        $userId        = isset($dto['user_id']) && $dto['user_id'] !== '' ? (int) $dto['user_id'] : null;
        $roleCode      = isset($dto['role_code']) && trim((string) $dto['role_code']) !== '' ? trim((string) $dto['role_code']) : null;
        $actorUsername = isset($dto['actor_username']) && trim((string) $dto['actor_username']) !== '' ? trim((string) $dto['actor_username']) : null;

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

        // Enforce chk_log_user_role & chk_log_actor_required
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

        $oldValuesJson = array_key_exists('old_values', $dto) && $dto['old_values'] !== null
            ? json_encode($dto['old_values'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            : null;
        $newValuesJson = array_key_exists('new_values', $dto) && $dto['new_values'] !== null
            ? json_encode($dto['new_values'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            : null;
        $payloadData = is_array($dto['payload'] ?? null) ? $dto['payload'] : [];
        if ($reqDomain !== '' && ! array_key_exists('request_domain', $payloadData)) {
            $payloadData['request_domain'] = $reqDomain;
        }
        if ($corrId !== '' && ! array_key_exists('correlation_id', $payloadData)) {
            $payloadData['correlation_id'] = $corrId;
        }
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

        $createdAtIso = (new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), new DateTimeZone('Asia/Jakarta')))
            ->setTimezone(new DateTimeZone('Asia/Jakarta'))
            ->format(DateTimeInterface::ATOM);

        return [
            'log_id'     => (int) $row['id'],
            'created_at' => $createdAtIso,
        ];
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return array{items: list<array<string, mixed>>, pagination: array{page: int, per_page: int, total: int}}
     */
    public function search(array $filter = []): array
    {
        $startDate = isset($filter['start_date']) && trim((string) $filter['start_date']) !== '' ? trim((string) $filter['start_date']) : null;
        $endDate   = isset($filter['end_date']) && trim((string) $filter['end_date']) !== '' ? trim((string) $filter['end_date']) : null;

        if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
            throw DomainValidationException::unprocessable(
                'VAL-120',
                'Tanggal mulai tidak boleh lebih besar dari tanggal selesai.',
                ['start_date' => ['Rentang tanggal filter tidak valid.']]
            );
        }

        $where  = [];
        $params = [];

        if ($startDate !== null) {
            $where[]  = "created_at >= (? || ' 00:00:00+07')::timestamptz";
            $params[] = $startDate;
        }
        if ($endDate !== null) {
            $where[]  = "created_at <= (? || ' 23:59:59+07')::timestamptz";
            $params[] = $endDate;
        }
        if (! empty($filter['domain_code'])) {
            $where[]  = 'domain_code = ?';
            $params[] = strtoupper(trim((string) $filter['domain_code']));
        }
        if (! empty($filter['event_category'])) {
            $where[]  = 'event_category = ?';
            $params[] = strtoupper(trim((string) $filter['event_category']));
        }
        if (! empty($filter['status'])) {
            $where[]  = 'status = ?';
            $params[] = strtoupper(trim((string) $filter['status']));
        }
        if (! empty($filter['user_id'])) {
            $where[]  = 'user_id = ?';
            $params[] = (int) $filter['user_id'];
        }
        if (! empty($filter['role_code'])) {
            $where[]  = 'role_code = ?';
            $params[] = trim((string) $filter['role_code']);
        }
        if (! empty($filter['document_number'])) {
            $where[]  = 'document_number = ?';
            $params[] = trim((string) $filter['document_number']);
        }
        if (! empty($filter['parent_spbb_id'])) {
            $where[]  = 'parent_spbb_id = ?';
            $params[] = (int) $filter['parent_spbb_id'];
        }

        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

        $countRow = $this->db->query(
            "SELECT COUNT(*) AS cnt FROM master_log_activities {$whereSql}",
            $params
        )->getRowArray();
        $total = (int) ($countRow['cnt'] ?? 0);

        $page    = max(1, (int) ($filter['page'] ?? 1));
        $perPage = min(200, max(1, (int) ($filter['per_page'] ?? 50)));
        $offset  = ($page - 1) * $perPage;

        $rows = $this->db->query(
            "SELECT id, event_category, domain_code, action, status, entity_type, entity_id, entity_label, document_number, parent_spbb_id, old_values, new_values, payload, source, user_id, actor_username, role_code, ip_address, created_at FROM master_log_activities {$whereSql} ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        )->getResultArray();

        $items = array_map(function (array $row): array {
            return [
                'id'              => (int) $row['id'],
                'event_category'  => (string) $row['event_category'],
                'domain_code'     => (string) $row['domain_code'],
                'action'          => (string) $row['action'],
                'status'          => (string) $row['status'],
                'entity_type'     => (string) $row['entity_type'],
                'entity_id'       => $row['entity_id'] !== null ? (int) $row['entity_id'] : null,
                'entity_label'    => (string) $row['entity_label'],
                'document_number' => $row['document_number'],
                'parent_spbb_id'  => $row['parent_spbb_id'] !== null ? (int) $row['parent_spbb_id'] : null,
                'old_values'      => is_string($row['old_values']) ? json_decode($row['old_values'], true) : $row['old_values'],
                'new_values'      => is_string($row['new_values']) ? json_decode($row['new_values'], true) : $row['new_values'],
                'payload'         => is_string($row['payload']) ? json_decode($row['payload'], true) : ($row['payload'] ?? []),
                'source'          => (string) $row['source'],
                'user_id'         => $row['user_id'] !== null ? (int) $row['user_id'] : null,
                'actor_username'  => $row['actor_username'],
                'role_code'       => $row['role_code'],
                'ip_address'      => $row['ip_address'],
                'created_at'      => $this->formatIsoWib((string) $row['created_at']),
            ];
        }, $rows);

        return [
            'items'      => $items,
            'pagination' => [
                'page'     => $page,
                'per_page' => $perPage,
                'total'    => $total,
            ],
        ];
    }

    private function formatIsoWib(string $timestamp): string
    {
        try {
            return (new DateTimeImmutable($timestamp, new DateTimeZone('Asia/Jakarta')))
                ->setTimezone(new DateTimeZone('Asia/Jakarta'))
                ->format(DateTimeInterface::ATOM);
        } catch (\Throwable) {
            return $timestamp;
        }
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
}

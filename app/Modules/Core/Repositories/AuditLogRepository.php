<?php

declare(strict_types=1);

namespace Modules\Core\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Modules\Core\Exceptions\DomainValidationException;

class AuditLogRepository implements MasterLogExportRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function connection(): BaseConnection
    {
        return $this->db;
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
    public function searchWithActors(array $filter = [], int $maxPerPage = 200): array
    {
        $startDate = trim((string) ($filter['start_date'] ?? ''));
        $endDate   = trim((string) ($filter['end_date'] ?? ''));

        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            throw DomainValidationException::unprocessable(
                'VAL-120',
                'Tanggal mulai tidak boleh lebih besar dari tanggal selesai.',
                ['start_date' => ['Rentang tanggal filter tidak valid.']]
            );
        }

        [$conditions, $params] = $this->buildWhere($filter);
        $whereSql              = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
        $baseJoin              = 'FROM master_log_activities l LEFT JOIN users u ON u.id = l.user_id LEFT JOIN roles r ON r.code = l.role_code';

        $countRow = $this->db->query("SELECT COUNT(*) AS cnt {$baseJoin} {$whereSql}", $params)->getRowArray();
        $total    = (int) ($countRow['cnt'] ?? 0);

        $page    = max(1, (int) ($filter['page'] ?? 1));
        $perPage = min($maxPerPage, max(1, (int) ($filter['per_page'] ?? 50)));
        $offset  = ($page - 1) * $perPage;

        $sql = <<<SQL
            SELECT
                l.id, l.event_category, l.domain_code, l.action, l.status,
                l.entity_type, l.entity_id, l.entity_label, l.document_number,
                l.parent_spbb_id, l.old_values, l.new_values, l.payload,
                l.source, l.user_id, l.actor_username, l.role_code,
                l.ip_address, l.user_agent, l.created_at,
                u.full_name AS actor_full_name,
                r.name AS role_name
            {$baseJoin}
            {$whereSql}
            ORDER BY l.created_at DESC, l.id DESC
            LIMIT ? OFFSET ?
            SQL;

        $rows  = $this->db->query($sql, array_merge($params, [$perPage, $offset]))->getResultArray();
        $items = array_map([$this, 'formatRow'], $rows);

        return [
            'items'      => $items,
            'pagination' => [
                'page'     => $page,
                'per_page' => $perPage,
                'total'    => $total,
            ],
            'summary'    => $this->getSummary($conditions, $params, $baseJoin),
        ];
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function searchForExport(array $filter = []): array
    {
        $result = $this->searchWithActors(array_merge($filter, [
            'page'     => 1,
            'per_page' => 10001,
        ]), 10001);

        if ($result['pagination']['total'] > 10000 || count($result['items']) > 10000) {
            throw DomainValidationException::unprocessable(
                'VAL-127',
                'Jumlah data melebihi batas maksimum ekspor. Persempit rentang tanggal atau filter terlebih dahulu.'
            );
        }

        return $result['items'];
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function fetchForExport(array $filters, int $limit): array
    {
        [$conditions, $params] = $this->buildWhere($filters);
        $whereSql              = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
        $baseJoin              = 'FROM master_log_activities l LEFT JOIN users u ON u.id = l.user_id LEFT JOIN roles r ON r.code = l.role_code';

        $countRow = $this->db->query("SELECT COUNT(*) AS cnt {$baseJoin} {$whereSql}", $params)->getRowArray();
        $total    = (int) ($countRow['cnt'] ?? 0);

        if ($total === 0 || $total > $limit) {
            return [
                'items' => [],
                'total' => $total,
            ];
        }

        $sql = <<<SQL
            SELECT
                l.id, l.event_category, l.domain_code, l.action, l.status,
                l.entity_type, l.entity_id, l.entity_label, l.document_number,
                l.parent_spbb_id, l.old_values, l.new_values, l.payload,
                l.source, l.user_id, l.actor_username, l.role_code,
                l.ip_address, l.user_agent, l.created_at,
                u.full_name AS actor_full_name,
                r.name AS role_name
            {$baseJoin}
            {$whereSql}
            ORDER BY l.created_at DESC, l.id DESC
            LIMIT ?
            SQL;

        $rows  = $this->db->query($sql, array_merge($params, [$limit]))->getResultArray();
        $items = array_map([$this, 'formatRow'], $rows);

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    public function findById(int $id): ?array
    {
        $sql = <<<'SQL'
            SELECT
                l.id, l.event_category, l.domain_code, l.action, l.status,
                l.entity_type, l.entity_id, l.entity_label, l.document_number,
                l.parent_spbb_id, l.old_values, l.new_values, l.payload,
                l.source, l.user_id, l.actor_username, l.role_code,
                l.ip_address, l.user_agent, l.created_at,
                u.full_name AS actor_full_name,
                r.name AS role_name
            FROM master_log_activities l
            LEFT JOIN users u ON u.id = l.user_id
            LEFT JOIN roles r ON r.code = l.role_code
            WHERE l.id = ?
            LIMIT 1
            SQL;

        $row = $this->db->query($sql, [$id])->getRowArray();
        if ($row === null) {
            return null;
        }

        $formatted            = $this->formatRow($row);
        $formatted['changes'] = $this->buildChanges($formatted['old_values'], $formatted['new_values']);

        if (in_array($formatted['ip_address'], ['::1', '127.0.0.1', null, ''], true)) {
            $hostIp = gethostbyname((string) gethostname());
            if (filter_var($hostIp, FILTER_VALIDATE_IP) && $hostIp !== '127.0.0.1') {
                $formatted['ip_address'] = $hostIp;
            }
        }

        return $formatted;
    }

    /**
     * @return list<array{id: int, full_name: string, username: string, role_code: string, role_name: string}>
     */
    public function getActorOptions(): array
    {
        $rows = $this->db->query(
            'SELECT u.id, u.full_name, u.username, r.code AS role_code, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.id ASC'
        )->getResultArray();

        return array_map(static fn(array $r): array => [
            'id'        => (int) $r['id'],
            'full_name' => (string) $r['full_name'],
            'username'  => (string) $r['username'],
            'role_code' => (string) $r['role_code'],
            'role_name' => (string) $r['role_name'],
        ], $rows);
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private function buildWhere(array $filter): array
    {
        $conditions = [];
        $params     = [];

        $startDate = trim((string) ($filter['start_date'] ?? ''));
        $endDate   = trim((string) ($filter['end_date'] ?? ''));

        if ($startDate !== '') {
            $conditions[] = "l.created_at >= (? || ' 00:00:00+07')::timestamptz";
            $params[]     = $startDate;
        }
        if ($endDate !== '') {
            $conditions[] = "l.created_at <= (? || ' 23:59:59+07')::timestamptz";
            $params[]     = $endDate;
        }
        if (! empty($filter['domain_code'])) {
            $conditions[] = 'l.domain_code = ?';
            $params[]     = strtoupper(trim((string) $filter['domain_code']));
        }
        if (! empty($filter['event_category'])) {
            $conditions[] = 'l.event_category = ?';
            $params[]     = strtoupper(trim((string) $filter['event_category']));
        }
        if (! empty($filter['action'])) {
            $conditions[] = 'l.action = ?';
            $params[]     = strtoupper(trim((string) $filter['action']));
        }
        if (! empty($filter['status'])) {
            $conditions[] = 'l.status = ?';
            $params[]     = strtoupper(trim((string) $filter['status']));
        }
        if (! empty($filter['user_id'])) {
            $conditions[] = 'l.user_id = ?';
            $params[]     = (int) $filter['user_id'];
        }
        if (! empty($filter['role_code'])) {
            $conditions[] = 'l.role_code = ?';
            $params[]     = trim((string) $filter['role_code']);
        }
        if (! empty($filter['actor_username'])) {
            $conditions[] = "LOWER(COALESCE(l.actor_username, '')) = ?";
            $params[]     = strtolower(trim((string) $filter['actor_username']));
        }
        if (! empty($filter['document_number'])) {
            $conditions[] = 'l.document_number = ?';
            $params[]     = trim((string) $filter['document_number']);
        }
        if (! empty($filter['parent_spbb_id'])) {
            $conditions[] = 'l.parent_spbb_id = ?';
            $params[]     = (int) $filter['parent_spbb_id'];
        }

        $q = trim((string) ($filter['q'] ?? $filter['search'] ?? ''));
        if ($q !== '') {
            $like         = '%' . strtolower($q) . '%';
            $conditions[] = '(LOWER(COALESCE(l.document_number, \'\')) LIKE ? OR LOWER(l.entity_label) LIKE ? OR LOWER(COALESCE(l.actor_username, \'\')) LIKE ? OR LOWER(COALESCE(u.full_name, \'\')) LIKE ? OR LOWER(l.action) LIKE ? OR LOWER(l.entity_type) LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }

        return [$conditions, $params];
    }

    /**
     * @param list<string> $conditions
     * @param list<mixed>  $params
     *
     * @return array{total_logs: int, today_total: int, master_changes: int, auth_total: int, auth_success: int, auth_failed: int, failed_total: int}
     */
    private function getSummary(array $conditions, array $params, string $baseJoin): array
    {
        $whereSql = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);

        $row = $this->db->query(
            <<<SQL
            SELECT
                COUNT(*) AS total_logs,
                COUNT(*) FILTER (WHERE (l.created_at AT TIME ZONE 'Asia/Jakarta')::date = (NOW() AT TIME ZONE 'Asia/Jakarta')::date) AS today_total,
                COUNT(*) FILTER (WHERE l.event_category = 'MASTER') AS master_changes,
                COUNT(*) FILTER (WHERE l.event_category IN ('AUTH', 'SECURITY')) AS auth_total,
                COUNT(*) FILTER (WHERE l.event_category IN ('AUTH', 'SECURITY') AND l.status = 'SUCCESS') AS auth_success,
                COUNT(*) FILTER (WHERE l.event_category IN ('AUTH', 'SECURITY') AND l.status = 'FAILED') AS auth_failed,
                COUNT(*) FILTER (WHERE l.status = 'FAILED') AS failed_total
            {$baseJoin}
            {$whereSql}
            SQL,
            $params
        )->getRowArray();

        return [
            'total_logs'     => (int) ($row['total_logs'] ?? 0),
            'today_total'    => (int) ($row['today_total'] ?? 0),
            'master_changes' => (int) ($row['master_changes'] ?? 0),
            'auth_total'     => (int) ($row['auth_total'] ?? 0),
            'auth_success'   => (int) ($row['auth_success'] ?? 0),
            'auth_failed'    => (int) ($row['auth_failed'] ?? 0),
            'failed_total'   => (int) ($row['failed_total'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function formatRow(array $row): array
    {
        $oldValues = is_string($row['old_values']) ? json_decode($row['old_values'], true) : $row['old_values'];
        $newValues = is_string($row['new_values']) ? json_decode($row['new_values'], true) : $row['new_values'];
        $payload   = is_string($row['payload']) ? json_decode($row['payload'], true) : ($row['payload'] ?? []);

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
            'old_values'      => is_array($oldValues) ? $oldValues : null,
            'new_values'      => is_array($newValues) ? $newValues : null,
            'payload'         => is_array($payload) ? $payload : [],
            'source'          => (string) $row['source'],
            'user_id'         => $row['user_id'] !== null ? (int) $row['user_id'] : null,
            'actor_username'  => $row['actor_username'],
            'actor_full_name' => $row['actor_full_name'] ?? ($row['actor_username'] ?: 'Sistem'),
            'role_code'       => $row['role_code'],
            'role_name'       => $row['role_name'] ?? ($row['role_code'] ?: 'Sistem'),
            'ip_address'      => $row['ip_address'],
            'user_agent'      => $row['user_agent'],
            'created_at'      => $this->formatIsoWib((string) $row['created_at']),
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

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     *
     * @return list<array<string, mixed>>
     */
    private function buildChanges(?array $oldValues, ?array $newValues): array
    {
        if ($oldValues === null && $newValues === null) {
            return [];
        }

        $old  = $oldValues ?? [];
        $new  = $newValues ?? [];
        $keys = array_values(array_unique(array_merge(array_keys($old), array_keys($new))));

        $labels = [
            'permission_ids' => 'Hak Akses (Permissions)',
            'role_id'        => 'Peran / Level',
            'full_name'      => 'Nama Lengkap',
            'username'       => 'Username',
            'email'          => 'Email Aktif',
            'is_active'      => 'Status Akun',
            'status'         => 'Status Dokumen',
            'qc_status'      => 'Status QC',
            'result_status'  => 'Hasil Inspeksi',
            'standard_cost'  => 'Harga Standar',
            'selling_price'  => 'Harga Jual',
            'margin_percent' => 'Margin Jual Standar',
            'effective_date' => 'Tanggal Berlaku',
            'net_amount'     => 'Total Netto',
            'qty_leftover'   => 'Sisa Bahan (Leftover)',
            'qty_consumed'   => 'Bahan Terpakai',
            'hpp_deduction'  => 'Pengurang HPP',
            'version'        => 'Versi BOM',
            'spbb_type'      => 'Tipe SPBB',
            'is_billable'    => 'Ditagihkan ke Customer',
            'check_sequence' => 'Urutan Cek QC',
        ];

        $permMap = [];
        if (in_array('permission_ids', $keys, true)) {
            $permRows = $this->db->query('SELECT id, code, description FROM permissions ORDER BY id ASC')->getResultArray();
            foreach ($permRows as $pr) {
                $permMap[(int) $pr['id']] = $pr['code'] . ' — ' . $pr['description'];
            }
        }

        $roleMap = [];
        if (in_array('role_id', $keys, true)) {
            $roleRows = $this->db->query('SELECT id, code, name FROM roles ORDER BY id ASC')->getResultArray();
            foreach ($roleRows as $rr) {
                $roleMap[(int) $rr['id']] = $rr['name'] . ' (' . $rr['code'] . ')';
            }
        }

        $changes = [];
        foreach ($keys as $key) {
            $hasOld = array_key_exists($key, $old);
            $hasNew = array_key_exists($key, $new);
            $rawOld = $hasOld ? $old[$key] : null;
            $rawNew = $hasNew ? $new[$key] : null;
            $label  = $labels[$key] ?? ucwords(str_replace('_', ' ', (string) $key));

            if ($key === 'permission_ids') {
                $oldIds = is_array($rawOld) ? array_map('intval', $rawOld) : [];
                $newIds = is_array($rawNew) ? array_map('intval', $rawNew) : [];

                $addedIds   = array_values(array_diff($newIds, $oldIds));
                $removedIds = array_values(array_diff($oldIds, $newIds));

                $formatPerms = static fn(array $ids): array => array_map(
                    static fn(int $pid): string => $permMap[$pid] ?? ('Permission #' . $pid),
                    $ids
                );

                $changes[] = [
                    'field'   => $key,
                    'label'   => $label,
                    'type'    => 'list_diff',
                    'before'  => $formatPerms($oldIds),
                    'after'   => $formatPerms($newIds),
                    'added'   => $formatPerms($addedIds),
                    'removed' => $formatPerms($removedIds),
                    'changed' => $addedIds !== [] || $removedIds !== [],
                ];
                continue;
            }

            $fmtOld = $this->formatFieldValue((string) $key, $rawOld, $roleMap);
            $fmtNew = $this->formatFieldValue((string) $key, $rawNew, $roleMap);

            $changes[] = [
                'field'   => $key,
                'label'   => $label,
                'type'    => 'scalar',
                'before'  => $hasOld ? $fmtOld : '—',
                'after'   => $hasNew ? $fmtNew : '—',
                'changed' => $rawOld !== $rawNew,
            ];
        }

        return $changes;
    }

    /**
     * @param array<int, string> $roleMap
     */
    private function formatFieldValue(string $key, mixed $value, array $roleMap): string
    {
        if ($value === null) {
            return '—';
        }
        if ($key === 'role_id') {
            return $roleMap[(int) $value] ?? ('Role #' . $value);
        }
        if (is_bool($value)) {
            if ($key === 'is_active') {
                return $value ? 'Aktif' : 'Nonaktif';
            }

            return $value ? 'Ya' : 'Tidak';
        }
        if (in_array($key, ['standard_cost', 'selling_price', 'net_amount', 'hpp_deduction'], true) && is_numeric((string) $value)) {
            return 'Rp ' . $this->formatDecimal((string) $value, 2);
        }
        if ($key === 'margin_percent' && is_numeric((string) $value)) {
            return $this->formatDecimal((string) $value, 2) . '%';
        }
        if (is_array($value)) {
            return implode(', ', array_map(static fn($v): string => is_scalar($v) ? (string) $v : (string) json_encode($v), $value));
        }

        return (string) $value;
    }

    private function formatDecimal(string $raw, int $scale): string
    {
        $normalized = bcadd(str_replace(',', '.', trim($raw)), '0', $scale);
        [$intPart, $decPart] = array_pad(explode('.', $normalized, 2), 2, '');
        $sign = '';
        if (str_starts_with($intPart, '-')) {
            $sign    = '-';
            $intPart = substr($intPart, 1);
        }
        $groupedInt = implode('.', str_split(strrev($intPart), 3));
        $groupedInt = strrev($groupedInt);

        return $scale > 0 ? "{$sign}{$groupedInt},{$decPart}" : "{$sign}{$groupedInt}";
    }
}

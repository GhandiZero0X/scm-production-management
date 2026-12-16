<?php

declare(strict_types=1);

namespace App\Modules\D4\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D4\Exceptions\DomainValidationException;
use App\Modules\D4\Repositories\PgQcParameterRepository;
use App\Modules\D4\Repositories\QcParameterRepositoryInterface;
use Config\Services;

/**
 * Master Parameter Mutu QC Service (UC-31, FR-D4-14*, VAL-134, VAL-135, BR-01).
 */
class QcParameterService
{
    /**
     * SRS Tabel 2.3 (UC-31): admin_master (CRUD), qc_inspector (CRU),
     * ppic_manager (R), production (R).
     *
     * @var list<string>
     */
    public const READ_ROLES = ['admin_master', 'qc_inspector', 'ppic_manager', 'production'];

    /**
     * @var list<string>
     */
    public const WRITE_ROLES = ['admin_master', 'qc_inspector'];

    /**
     * @var list<string>
     */
    public const DEACTIVATE_ROLES = ['admin_master'];

    /**
     * @var list<string>
     */
    public const INSPECTION_STAGES = ['WO_L1', 'WO_L2', 'WO_L3', 'WO_QC', 'FINAL_IR'];

    /**
     * @var list<string>
     */
    public const DATA_TYPES = ['BOOLEAN_STATUS', 'NUMERIC_MIN', 'NUMERIC_MAX', 'NUMERIC_RANGE'];

    /**
     * @var array<string, string>
     */
    public const STAGE_LABELS = [
        'WO_L1'    => 'WO L1 — Penggorengan',
        'WO_L2'    => 'WO L2 — Pembumbuan',
        'WO_L3'    => 'WO L3 — Pengemasan',
        'WO_QC'    => 'WO-QC — Inspeksi Mutu',
        'FINAL_IR' => 'QC Akhir / Final IR',
    ];

    /**
     * @var array<string, string>
     */
    public const STAGE_SHORT_LABELS = [
        'WO_L1'    => 'WO L1',
        'WO_L2'    => 'WO L2',
        'WO_L3'    => 'WO L3',
        'WO_QC'    => 'WO-QC',
        'FINAL_IR' => 'QC Akhir (IR)',
    ];

    /**
     * @var array<string, string>
     */
    public const STAGE_CODE_PREFIXES = [
        'WO_L1'    => 'QCP-L1-',
        'WO_L2'    => 'QCP-L2-',
        'WO_L3'    => 'QCP-L3-',
        'WO_QC'    => 'QCP-QC-',
        'FINAL_IR' => 'QCP-FIN-',
    ];

    /**
     * @var array<string, string>
     */
    public const DATA_TYPE_LABELS = [
        'BOOLEAN_STATUS' => 'Status Lulus/Gagal',
        'NUMERIC_MIN'    => 'Batas Minimal',
        'NUMERIC_MAX'    => 'Batas Maksimal',
        'NUMERIC_RANGE'  => 'Rentang Numerik',
    ];

    private QcParameterRepositoryInterface $repo;
    private AuditLogServiceInterface $auditLog;

    public function __construct(
        ?QcParameterRepositoryInterface $repo = null,
        ?AuditLogServiceInterface $auditLog = null
    ) {
        $this->repo     = $repo ?? new PgQcParameterRepository();
        $this->auditLog = $auditLog ?? Services::auditLog();
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $actor
     *
     * @return list<array<string, mixed>>
     */
    public function list(array $filters = [], array $actor = []): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        $rows = $this->repo->search($filters);

        return array_map(fn (array $row): array => $this->formatRowForDisplay($row), $rows);
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array{ALL: int, WO_L1: int, WO_L2: int, WO_L3: int, WO_QC: int, FINAL_IR: int}
     */
    public function stageCounts(array $actor = []): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        return $this->repo->countByStage();
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array<string, string>
     */
    public function suggestNextCodes(array $actor = []): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        $suggestions = [];
        foreach (self::STAGE_CODE_PREFIXES as $stage => $prefix) {
            $codes = $this->repo->findCodesByPrefix($prefix);
            $max   = 0;
            foreach ($codes as $code) {
                $suffix = substr($code, strlen($prefix));
                if ($suffix !== '' && ctype_digit($suffix)) {
                    $num = (int) $suffix;
                    if ($num > $max) {
                        $max = $num;
                    }
                }
            }
            $suggestions[$stage] = $prefix . str_pad((string) ($max + 1), 2, '0', STR_PAD_LEFT);
        }

        return $suggestions;
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id, array $actor = []): ?array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanRead($resolved['role_code']);

        $row = $this->repo->findById($id);
        if ($row === null) {
            return null;
        }

        $formatted                              = $this->formatRowForDisplay($row);
        $formatted['referenced_in_inspections'] = $this->repo->isReferencedInInspections($id);

        return $formatted;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function create(array $input, array $actor = []): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanWrite($resolved['role_code']);

        $validated = $this->validatePayload($input, false);

        return $this->repo->transaction(function () use ($validated, $resolved): array {
            if ($this->repo->existsByCodeLower($validated['code'])) {
                throw DomainValidationException::unprocessable(
                    'VAL-134',
                    'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                    ['code' => ['Kode parameter QC sudah digunakan.']]
                );
            }

            $newId = $this->repo->insert($validated);

            $created = $this->repo->findById($newId) ?? array_merge(['id' => $newId], $validated);
            $created = $this->formatRowForDisplay($created);

            $label = $validated['code'] . ' — ' . $validated['name'];

            $this->recordAudit(
                'CREATE',
                $newId,
                $label,
                null,
                $created,
                [
                    'inspection_stage' => $validated['inspection_stage'],
                    'data_type'        => $validated['data_type'],
                ],
                $resolved
            );

            return $created;
        });
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function update(int $id, array $input, array $actor = []): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanWrite($resolved['role_code']);

        if ($id <= 0) {
            throw DomainValidationException::notFound('VAL-004', 'Data parameter QC tidak ditemukan.');
        }

        return $this->repo->transaction(function () use ($id, $input, $resolved): array {
            $existing = $this->repo->findByIdForUpdate($id);
            if ($existing === null) {
                throw DomainValidationException::notFound('VAL-004', 'Data parameter QC tidak ditemukan.');
            }

            $validated = $this->validatePayload($input, true, $existing);

            $wasActive = $this->toBool($existing['is_active'] ?? true);
            if ($wasActive && ! $validated['is_active']) {
                $this->assertCanDeactivate($resolved['role_code']);
            }

            if ($this->repo->existsByCodeLower($validated['code'], $id)) {
                throw DomainValidationException::unprocessable(
                    'VAL-134',
                    'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                    ['code' => ['Kode parameter QC sudah digunakan.']]
                );
            }

            $this->repo->update($id, $validated);

            $updated = $this->repo->findById($id) ?? array_merge($existing, $validated);
            $updated = $this->formatRowForDisplay($updated);

            $action = ($wasActive && ! $validated['is_active']) ? 'DEACTIVATE' : 'UPDATE';
            $label  = $validated['code'] . ' — ' . $validated['name'];

            $this->recordAudit(
                $action,
                $id,
                $label,
                $existing,
                $updated,
                [
                    'inspection_stage' => $validated['inspection_stage'],
                    'data_type'        => $validated['data_type'],
                ],
                $resolved
            );

            return $updated;
        });
    }

    /**
     * Nonaktifkan parameter QC (tidak hard delete bila sudah dipakai inspeksi — BR-01).
     * Hanya admin_master yang diizinkan (VAL-135 & Tabel 2.3).
     *
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function deactivate(int $id, array $actor = []): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanDeactivate($resolved['role_code']);

        if ($id <= 0) {
            throw DomainValidationException::notFound('VAL-004', 'Data parameter QC tidak ditemukan.');
        }

        return $this->repo->transaction(function () use ($id, $resolved): array {
            $existing = $this->repo->findByIdForUpdate($id);
            if ($existing === null) {
                throw DomainValidationException::notFound('VAL-004', 'Data parameter QC tidak ditemukan.');
            }

            $referenced = $this->repo->isReferencedInInspections($id);

            if (! $this->toBool($existing['is_active'] ?? true)) {
                return [
                    'id'                        => $id,
                    'is_active'                 => false,
                    'deactivated'               => true,
                    'referenced_in_inspections' => $referenced,
                ];
            }

            $this->repo->update($id, ['is_active' => false]);

            $updated = $this->repo->findById($id) ?? array_merge($existing, ['is_active' => false]);
            $label   = (string) ($existing['code'] ?? ('QCP#' . $id)) . ' — ' . (string) ($existing['name'] ?? '');

            $this->recordAudit(
                'DEACTIVATE',
                $id,
                $label,
                $existing,
                $updated,
                ['referenced_in_inspections' => $referenced],
                $resolved
            );

            return [
                'id'                        => $id,
                'is_active'                 => false,
                'deactivated'               => true,
                'referenced_in_inspections' => $referenced,
            ];
        });
    }

    /**
     * Toggle status aktif/nonaktif (khusus admin_master per VAL-135 & Tabel 2.3).
     *
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function toggleStatus(int $id, array $actor = []): array
    {
        $resolved = $this->resolveActor($actor);
        $this->assertCanDeactivate($resolved['role_code']);

        if ($id <= 0) {
            throw DomainValidationException::notFound('VAL-004', 'Data parameter QC tidak ditemukan.');
        }

        $existing = $this->repo->findById($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data parameter QC tidak ditemukan.');
        }

        $targetActive = ! $this->toBool($existing['is_active'] ?? true);

        if (! $targetActive) {
            return $this->deactivate($id, $actor);
        }

        return $this->repo->transaction(function () use ($id, $resolved): array {
            $locked = $this->repo->findByIdForUpdate($id);
            if ($locked === null) {
                throw DomainValidationException::notFound('VAL-004', 'Data parameter QC tidak ditemukan.');
            }

            $this->repo->update($id, ['is_active' => true]);

            $updated = $this->repo->findById($id) ?? array_merge($locked, ['is_active' => true]);
            $updated = $this->formatRowForDisplay($updated);

            $label = (string) ($locked['code'] ?? ('QCP#' . $id)) . ' — ' . (string) ($locked['name'] ?? '');

            $this->recordAudit(
                'UPDATE',
                $id,
                $label,
                $locked,
                $updated,
                ['reactivated' => true],
                $resolved
            );

            return $updated;
        });
    }

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $existing
     *
     * @return array{
     *     code: string,
     *     name: string,
     *     inspection_stage: string,
     *     data_type: string,
     *     min_value: ?string,
     *     max_value: ?string,
     *     unit_label: ?string,
     *     pass_label: string,
     *     fail_label: string,
     *     description: ?string,
     *     is_mandatory: bool,
     *     is_active: bool
     * }
     */
    private function validatePayload(array $input, bool $isUpdate, ?array $existing = null): array
    {
        $rawCode = array_key_exists('code', $input)
            ? (string) $input['code']
            : ($isUpdate && $existing !== null ? (string) ($existing['code'] ?? '') : '');
        $code = strtoupper(trim($rawCode));

        if ($code === '' || strlen($code) > 30 || preg_match('/^[A-Za-z0-9._-]+$/', $code) !== 1) {
            throw DomainValidationException::unprocessable(
                'VAL-134',
                'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                ['code' => ['Kode parameter QC wajib diisi (maks. 30 karakter alfanumerik, titik, garis bawah, atau tanda hubung).']]
            );
        }

        $rawName = array_key_exists('name', $input)
            ? (string) $input['name']
            : ($isUpdate && $existing !== null ? (string) ($existing['name'] ?? '') : '');
        $name = trim($rawName);

        if ($name === '' || mb_strlen($name) > 120) {
            throw DomainValidationException::unprocessable(
                'VAL-134',
                'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                ['name' => ['Nama parameter mutu wajib diisi (maks. 120 karakter).']]
            );
        }

        $rawStage = array_key_exists('inspection_stage', $input)
            ? (string) $input['inspection_stage']
            : ($isUpdate && $existing !== null ? (string) ($existing['inspection_stage'] ?? '') : '');
        $stage = strtoupper(trim($rawStage));

        if (! in_array($stage, self::INSPECTION_STAGES, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-134',
                'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                ['inspection_stage' => ['Tahap inspeksi harus dipilih dari daftar tahap yang tersedia.']]
            );
        }

        $rawDataType = array_key_exists('data_type', $input)
            ? (string) $input['data_type']
            : ($isUpdate && $existing !== null ? (string) ($existing['data_type'] ?? 'BOOLEAN_STATUS') : 'BOOLEAN_STATUS');
        $dataType = strtoupper(trim($rawDataType));

        if (! in_array($dataType, self::DATA_TYPES, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-134',
                'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                ['data_type' => ['Tipe pengujian harus valid.']]
            );
        }

        $rawPass = array_key_exists('pass_label', $input)
            ? (string) $input['pass_label']
            : ($isUpdate && $existing !== null ? (string) ($existing['pass_label'] ?? '') : '');
        $passLabel = trim($rawPass);

        if ($passLabel === '' || mb_strlen($passLabel) > 40) {
            throw DomainValidationException::unprocessable(
                'VAL-134',
                'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                ['pass_label' => ['Label hasil lulus wajib diisi (maks. 40 karakter).']]
            );
        }

        $rawFail = array_key_exists('fail_label', $input)
            ? (string) $input['fail_label']
            : ($isUpdate && $existing !== null ? (string) ($existing['fail_label'] ?? '') : '');
        $failLabel = trim($rawFail);

        if ($failLabel === '' || mb_strlen($failLabel) > 40) {
            throw DomainValidationException::unprocessable(
                'VAL-134',
                'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                ['fail_label' => ['Label hasil gagal wajib diisi (maks. 40 karakter).']]
            );
        }

        $rawMin = array_key_exists('min_value', $input)
            ? $input['min_value']
            : ($isUpdate && $existing !== null ? ($existing['min_value'] ?? null) : null);
        $rawMax = array_key_exists('max_value', $input)
            ? $input['max_value']
            : ($isUpdate && $existing !== null ? ($existing['max_value'] ?? null) : null);

        $minValue = null;
        $maxValue = null;

        if ($dataType === 'BOOLEAN_STATUS') {
            $minValue = null;
            $maxValue = null;
        } elseif ($dataType === 'NUMERIC_MIN') {
            $minValue = $this->parseDecimalScale2($rawMin);
            if ($minValue === null) {
                throw DomainValidationException::unprocessable(
                    'VAL-134',
                    'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                    ['min_value' => ['Batas minimum wajib berupa angka valid untuk tipe Batas Minimal.']]
                );
            }
            $maxValue = null;
        } elseif ($dataType === 'NUMERIC_MAX') {
            $maxValue = $this->parseDecimalScale2($rawMax);
            if ($maxValue === null) {
                throw DomainValidationException::unprocessable(
                    'VAL-134',
                    'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                    ['max_value' => ['Batas maksimum wajib berupa angka valid untuk tipe Batas Maksimal.']]
                );
            }
            $minValue = null;
        } elseif ($dataType === 'NUMERIC_RANGE') {
            $minValue = $this->parseDecimalScale2($rawMin);
            $maxValue = $this->parseDecimalScale2($rawMax);

            if ($minValue === null) {
                throw DomainValidationException::unprocessable(
                    'VAL-134',
                    'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                    ['min_value' => ['Batas minimum wajib berupa angka valid untuk tipe Rentang Numerik.']]
                );
            }
            if ($maxValue === null) {
                throw DomainValidationException::unprocessable(
                    'VAL-134',
                    'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                    ['max_value' => ['Batas maksimum wajib berupa angka valid untuk tipe Rentang Numerik.']]
                );
            }
            if (bccomp($maxValue, $minValue, 2) < 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-134',
                    'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                    ['max_value' => ['Batas maksimum tidak boleh lebih kecil dari batas minimum.']]
                );
            }
        }

        $rawUnit = array_key_exists('unit_label', $input)
            ? (string) ($input['unit_label'] ?? '')
            : ($isUpdate && $existing !== null ? (string) ($existing['unit_label'] ?? '') : '');
        $unitLabel = $dataType === 'BOOLEAN_STATUS' ? null : (trim($rawUnit) !== '' ? trim($rawUnit) : null);

        if ($unitLabel !== null && mb_strlen($unitLabel) > 20) {
            throw DomainValidationException::unprocessable(
                'VAL-134',
                'Kode parameter QC sudah digunakan atau batas standar numerik tidak valid.',
                ['unit_label' => ['Satuan pengukuran maksimal 20 karakter.']]
            );
        }

        $rawDesc = array_key_exists('description', $input)
            ? (string) ($input['description'] ?? '')
            : ($isUpdate && $existing !== null ? (string) ($existing['description'] ?? '') : '');
        $description = trim($rawDesc) !== '' ? trim($rawDesc) : null;

        $isMandatory = array_key_exists('is_mandatory', $input)
            ? $this->toBool($input['is_mandatory'])
            : ($isUpdate && $existing !== null ? $this->toBool($existing['is_mandatory'] ?? true) : true);

        $isActive = array_key_exists('is_active', $input)
            ? $this->toBool($input['is_active'])
            : ($isUpdate && $existing !== null ? $this->toBool($existing['is_active'] ?? true) : true);

        return [
            'code'             => $code,
            'name'             => $name,
            'inspection_stage' => $stage,
            'data_type'        => $dataType,
            'min_value'        => $minValue,
            'max_value'        => $maxValue,
            'unit_label'       => $unitLabel,
            'pass_label'       => $passLabel,
            'fail_label'       => $failLabel,
            'description'      => $description,
            'is_mandatory'     => $isMandatory,
            'is_active'        => $isActive,
        ];
    }

    private function parseDecimalScale2(mixed $value): ?string
    {
        if ($value === null || $value === '' || is_bool($value) || is_array($value)) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            $normalized = number_format((float) $value, 2, '.', '');
        } else {
            $raw = str_replace(' ', '', trim((string) $value));
            if ($raw === '') {
                return null;
            }

            if (str_contains($raw, ',')) {
                $raw = str_replace('.', '', $raw);
                $raw = str_replace(',', '.', $raw);
            }

            if (preg_match('/^-?\d+(\.\d+)?$/', $raw) !== 1) {
                return null;
            }

            $normalized = bcadd($raw, '0', 2);
        }

        if (
            bccomp($normalized, '-99999999.99', 2) < 0
            || bccomp($normalized, '99999999.99', 2) > 0
        ) {
            return null;
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function formatRowForDisplay(array $row): array
    {
        $stage    = (string) ($row['inspection_stage'] ?? '');
        $dataType = (string) ($row['data_type'] ?? 'BOOLEAN_STATUS');

        $row['stage_label']            = self::STAGE_LABELS[$stage] ?? $stage;
        $row['stage_short_label']      = self::STAGE_SHORT_LABELS[$stage] ?? $stage;
        $row['data_type_label']        = self::DATA_TYPE_LABELS[$dataType] ?? $dataType;
        $row['standard_limit_display'] = $this->formatStandardLimit($row);
        $row['status_label']           = $this->toBool($row['is_active'] ?? true) ? 'Aktif' : 'Nonaktif';

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function formatStandardLimit(array $row): string
    {
        $dataType = (string) ($row['data_type'] ?? 'BOOLEAN_STATUS');
        $unit     = trim((string) ($row['unit_label'] ?? ''));
        $suffix   = $unit !== '' ? ' ' . $unit : '';

        return match ($dataType) {
            'NUMERIC_MIN'   => '≥ ' . $this->formatIndoDecimal((string) ($row['min_value'] ?? '0.00')) . $suffix,
            'NUMERIC_MAX'   => '≤ ' . $this->formatIndoDecimal((string) ($row['max_value'] ?? '0.00')) . $suffix,
            'NUMERIC_RANGE' => $this->formatIndoDecimal((string) ($row['min_value'] ?? '0.00'))
                . ' – ' . $this->formatIndoDecimal((string) ($row['max_value'] ?? '0.00')) . $suffix,
            default => 'Status',
        };
    }

    private function formatIndoDecimal(string $value): string
    {
        $normalized = bcadd($value, '0', 2);
        $isNegative = str_starts_with($normalized, '-');
        $unsigned   = $isNegative ? substr($normalized, 1) : $normalized;
        [$intPart, $decPart] = array_pad(explode('.', $unsigned, 2), 2, '00');
        $intFormatted        = number_format((float) $intPart, 0, ',', '.');

        return ($isNegative ? '-' : '') . $intFormatted . ',' . $decPart;
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array{user_id: int, actor_username: string, role_code: string, ip_address: ?string, user_agent: ?string, source: string}
     */
    private function resolveActor(array $actor): array
    {
        if ($actor !== []) {
            $userId   = (int) ($actor['user_id'] ?? $actor['id'] ?? 0);
            $username = trim((string) ($actor['actor_username'] ?? $actor['username'] ?? ''));
            $roleCode = trim((string) ($actor['role_code'] ?? ''));
            $ip       = isset($actor['ip_address']) ? (string) $actor['ip_address'] : (isset($actor['ip']) ? (string) $actor['ip'] : null);
            $ua       = isset($actor['user_agent']) ? substr((string) $actor['user_agent'], 0, 255) : null;
            $source   = trim((string) ($actor['source'] ?? 'app')) === 'api' ? 'api' : 'app';

            return [
                'user_id'        => $userId,
                'actor_username' => $username,
                'role_code'      => $roleCode,
                'ip_address'     => $ip,
                'user_agent'     => $ua,
                'source'         => $source,
            ];
        }

        try {
            $session = Services::session();

            return [
                'user_id'        => (int) ($session->get('user_id') ?? 0),
                'actor_username' => (string) ($session->get('username') ?? ''),
                'role_code'      => (string) ($session->get('role_code') ?? ''),
                'ip_address'     => null,
                'user_agent'     => null,
                'source'         => 'app',
            ];
        } catch (\Throwable) {
            return [
                'user_id'        => 0,
                'actor_username' => '',
                'role_code'      => '',
                'ip_address'     => null,
                'user_agent'     => null,
                'source'         => 'app',
            ];
        }
    }

    private function assertCanRead(string $roleCode): void
    {
        if (! in_array($roleCode, self::READ_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-135',
                'Anda tidak memiliki hak akses untuk mengakses Master Parameter QC.'
            );
        }
    }

    private function assertCanWrite(string $roleCode): void
    {
        if (! in_array($roleCode, self::WRITE_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-135',
                'Anda tidak memiliki hak akses untuk mengubah Master Parameter QC.'
            );
        }
    }

    private function assertCanDeactivate(string $roleCode): void
    {
        if (! in_array($roleCode, self::DEACTIVATE_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-135',
                'Anda tidak memiliki hak akses untuk mengubah Master Parameter QC.'
            );
        }
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     * @param array<string, mixed>      $payload
     * @param array<string, mixed>      $resolved
     */
    private function recordAudit(
        string $action,
        int $entityId,
        string $label,
        ?array $oldValues,
        ?array $newValues,
        array $payload,
        array $resolved
    ): void {
        $this->auditLog->record([
            'event_category'  => 'MASTER',
            'domain_code'     => 'D4',
            'action'          => $action,
            'status'          => 'SUCCESS',
            'entity_type'     => 'qc_parameters',
            'entity_id'       => $entityId,
            'entity_label'    => substr($label, 0, 150),
            'document_number' => null,
            'parent_spbb_id'  => null,
            'old_values'      => $oldValues,
            'new_values'      => $newValues,
            'payload'         => $payload,
            'source'          => $resolved['source'] ?? 'app',
            'user_id'         => ($resolved['user_id'] ?? 0) > 0 ? $resolved['user_id'] : null,
            'actor_username'  => ($resolved['actor_username'] ?? '') !== '' ? $resolved['actor_username'] : null,
            'role_code'       => ($resolved['role_code'] ?? '') !== '' ? $resolved['role_code'] : null,
            'ip_address'      => $resolved['ip_address'] ?? null,
            'user_agent'      => $resolved['user_agent'] ?? null,
        ]);
    }

    private function toBool(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
    }
}

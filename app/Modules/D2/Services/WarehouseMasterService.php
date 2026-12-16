<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Repositories\PgWarehouseMasterRepository;
use App\Modules\D2\Repositories\WarehouseMasterRepositoryInterface;
use Config\Services;

/**
 * Master Gudang & Lokasi Service (UC-04, FR-D2-01, VAL-020..VAL-023, BR-01).
 * Seluruh operasi tulis hanya untuk peran `admin_master` dalam 1 DB Transaction.
 */
class WarehouseMasterService
{
    /**
     * @var list<string>
     */
    public const READ_ROLES = ['admin_master', 'warehouse', 'ppic_manager'];

    /**
     * @var list<string>
     */
    public const WRITE_ROLES = ['admin_master'];

    private WarehouseMasterRepositoryInterface $repo;
    private AuditLogServiceInterface $auditLog;

    public function __construct(
        ?WarehouseMasterRepositoryInterface $repo = null,
        ?AuditLogServiceInterface $auditLog = null
    ) {
        $this->repo     = $repo ?? new PgWarehouseMasterRepository();
        $this->auditLog = $auditLog ?? Services::auditLog();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findWarehouse(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return $this->repo->findWarehouseById($id);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function createWarehouse(array $input, array $actor = []): array
    {
        $resolvedActor = $this->resolveWriteActor($actor);
        $code          = $this->normalizeCode((string) ($input['code'] ?? ''), 20, 'code', 'Kode gudang');
        $name          = $this->normalizeName((string) ($input['name'] ?? ''), 'name', 'Nama gudang');
        $isActive      = array_key_exists('is_active', $input) ? $this->toBool($input['is_active']) : true;

        return $this->repo->transaction(function () use ($code, $name, $isActive, $resolvedActor): array {
            if ($this->repo->warehouseCodeExists($code)) {
                throw DomainValidationException::unprocessable(
                    'VAL-020',
                    'Kode gudang atau lokasi sudah digunakan.',
                    ['code' => ['Kode gudang atau lokasi sudah digunakan.']]
                );
            }

            $id = $this->repo->insertWarehouse([
                'code'      => $code,
                'name'      => $name,
                'is_active' => $isActive,
            ]);

            $created = $this->repo->findWarehouseById($id) ?? [
                'id'        => $id,
                'code'      => $code,
                'name'      => $name,
                'is_active' => $isActive,
            ];

            $this->recordMasterAudit(
                'CREATE',
                'warehouses',
                $id,
                "{$code} — {$name}",
                null,
                [
                    'code'      => $code,
                    'name'      => $name,
                    'is_active' => $isActive,
                ],
                $resolvedActor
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
    public function updateWarehouse(int $id, array $input, array $actor = []): array
    {
        $resolvedActor = $this->resolveWriteActor($actor);
        if ($id <= 0) {
            throw DomainValidationException::notFound('VAL-004', 'Gudang tidak ditemukan.');
        }

        return $this->repo->transaction(function () use ($id, $input, $resolvedActor): array {
            $existing = $this->repo->findWarehouseByIdForUpdate($id);
            if ($existing === null) {
                throw DomainValidationException::notFound('VAL-004', 'Gudang tidak ditemukan.');
            }

            $code = array_key_exists('code', $input)
                ? $this->normalizeCode((string) $input['code'], 20, 'code', 'Kode gudang')
                : (string) $existing['code'];
            $name = array_key_exists('name', $input)
                ? $this->normalizeName((string) $input['name'], 'name', 'Nama gudang')
                : (string) $existing['name'];
            $isActive = array_key_exists('is_active', $input)
                ? $this->toBool($input['is_active'])
                : (bool) $existing['is_active'];

            if ($this->repo->warehouseCodeExists($code, $id)) {
                throw DomainValidationException::unprocessable(
                    'VAL-020',
                    'Kode gudang atau lokasi sudah digunakan.',
                    ['code' => ['Kode gudang atau lokasi sudah digunakan.']]
                );
            }

            $wasActive = (bool) $existing['is_active'];
            if ($wasActive && ! $isActive) {
                $this->assertWarehouseCanDeactivate($id);
            }

            $this->repo->updateWarehouse($id, [
                'code'      => $code,
                'name'      => $name,
                'is_active' => $isActive,
            ]);

            $updated = $this->repo->findWarehouseById($id) ?? [
                'id'        => $id,
                'code'      => $code,
                'name'      => $name,
                'is_active' => $isActive,
            ];

            $action = ($wasActive && ! $isActive) ? 'DEACTIVATE' : 'UPDATE';
            $this->recordMasterAudit(
                $action,
                'warehouses',
                $id,
                "{$code} — {$name}",
                [
                    'code'      => (string) $existing['code'],
                    'name'      => (string) $existing['name'],
                    'is_active' => $wasActive,
                ],
                [
                    'code'      => $code,
                    'name'      => $name,
                    'is_active' => $isActive,
                ],
                $resolvedActor
            );

            return $updated;
        });
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function setWarehouseStatus(int $id, bool $isActive, array $actor = []): array
    {
        $resolvedActor = $this->resolveWriteActor($actor);
        if ($id <= 0) {
            throw DomainValidationException::notFound('VAL-004', 'Gudang tidak ditemukan.');
        }

        return $this->repo->transaction(function () use ($id, $isActive, $resolvedActor): array {
            $existing = $this->repo->findWarehouseByIdForUpdate($id);
            if ($existing === null) {
                throw DomainValidationException::notFound('VAL-004', 'Gudang tidak ditemukan.');
            }

            $wasActive = (bool) $existing['is_active'];
            if ($wasActive && ! $isActive) {
                $this->assertWarehouseCanDeactivate($id);
            }

            if ($wasActive !== $isActive) {
                $this->repo->updateWarehouse($id, ['is_active' => $isActive]);
            }

            $updated = $this->repo->findWarehouseById($id) ?? [
                'id'        => $id,
                'code'      => (string) $existing['code'],
                'name'      => (string) $existing['name'],
                'is_active' => $isActive,
            ];

            $action = ! $isActive ? 'DEACTIVATE' : 'UPDATE';
            $this->recordMasterAudit(
                $action,
                'warehouses',
                $id,
                "{$existing['code']} — {$existing['name']}",
                ['is_active' => $wasActive],
                ['is_active' => $isActive],
                $resolvedActor
            );

            return $updated;
        });
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function toggleWarehouseStatus(int $id, array $actor = []): array
    {
        $resolvedActor = $this->resolveWriteActor($actor);
        if ($id <= 0) {
            throw DomainValidationException::notFound('VAL-004', 'Gudang tidak ditemukan.');
        }

        return $this->repo->transaction(function () use ($id, $resolvedActor): array {
            $existing = $this->repo->findWarehouseByIdForUpdate($id);
            if ($existing === null) {
                throw DomainValidationException::notFound('VAL-004', 'Gudang tidak ditemukan.');
            }

            $wasActive = (bool) $existing['is_active'];
            $nextState = ! $wasActive;
            if ($wasActive && ! $nextState) {
                $this->assertWarehouseCanDeactivate($id);
            }

            $this->repo->updateWarehouse($id, ['is_active' => $nextState]);
            $updated = $this->repo->findWarehouseById($id) ?? array_merge($existing, ['is_active' => $nextState]);

            $this->recordMasterAudit(
                $nextState ? 'UPDATE' : 'DEACTIVATE',
                'warehouses',
                $id,
                "{$existing['code']} — {$existing['name']}",
                ['is_active' => $wasActive],
                ['is_active' => $nextState],
                $resolvedActor
            );

            return $updated;
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findLocation(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return $this->repo->findLocationById($id);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function createLocation(array $input, array $actor = []): array
    {
        $resolvedActor = $this->resolveWriteActor($actor);
        $warehouseId   = (int) ($input['warehouse_id'] ?? 0);
        if ($warehouseId <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-021',
                'Gudang induk wajib dipilih untuk lokasi.',
                ['warehouse_id' => ['Gudang induk wajib dipilih untuk lokasi.']]
            );
        }

        $code     = $this->normalizeCode((string) ($input['code'] ?? ''), 30, 'code', 'Kode lokasi');
        $name     = $this->normalizeName((string) ($input['name'] ?? ''), 'name', 'Nama lokasi');
        $isActive = array_key_exists('is_active', $input) ? $this->toBool($input['is_active']) : true;

        return $this->repo->transaction(function () use ($warehouseId, $code, $name, $isActive, $resolvedActor): array {
            $warehouse = $this->repo->findWarehouseById($warehouseId);
            if ($warehouse === null || ! (bool) ($warehouse['is_active'] ?? false)) {
                throw DomainValidationException::unprocessable(
                    'VAL-021',
                    'Gudang induk wajib dipilih untuk lokasi.',
                    ['warehouse_id' => ['Gudang induk harus dipilih dari gudang yang berstatus aktif.']]
                );
            }

            if ($this->repo->locationCodeExists($code)) {
                throw DomainValidationException::unprocessable(
                    'VAL-020',
                    'Kode gudang atau lokasi sudah digunakan.',
                    ['code' => ['Kode gudang atau lokasi sudah digunakan.']]
                );
            }

            $id = $this->repo->insertLocation([
                'warehouse_id' => $warehouseId,
                'code'         => $code,
                'name'         => $name,
                'is_active'    => $isActive,
            ]);

            $created = $this->repo->findLocationById($id) ?? [
                'id'           => $id,
                'warehouse_id' => $warehouseId,
                'code'         => $code,
                'name'         => $name,
                'is_active'    => $isActive,
            ];

            $this->recordMasterAudit(
                'CREATE',
                'warehouse_locations',
                $id,
                "{$code} — {$name}",
                null,
                [
                    'warehouse_id' => $warehouseId,
                    'code'         => $code,
                    'name'         => $name,
                    'is_active'    => $isActive,
                ],
                $resolvedActor,
                ['warehouse_code' => (string) $warehouse['code']]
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
    public function updateLocation(int $id, array $input, array $actor = []): array
    {
        $resolvedActor = $this->resolveWriteActor($actor);
        if ($id <= 0) {
            throw DomainValidationException::notFound('VAL-004', 'Lokasi rak tidak ditemukan.');
        }

        return $this->repo->transaction(function () use ($id, $input, $resolvedActor): array {
            $existing = $this->repo->findLocationByIdForUpdate($id);
            if ($existing === null) {
                throw DomainValidationException::notFound('VAL-004', 'Lokasi rak tidak ditemukan.');
            }

            $warehouseId = array_key_exists('warehouse_id', $input)
                ? (int) $input['warehouse_id']
                : (int) $existing['warehouse_id'];

            if ($warehouseId <= 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-021',
                    'Gudang induk wajib dipilih untuk lokasi.',
                    ['warehouse_id' => ['Gudang induk wajib dipilih untuk lokasi.']]
                );
            }

            $code = array_key_exists('code', $input)
                ? $this->normalizeCode((string) $input['code'], 30, 'code', 'Kode lokasi')
                : (string) $existing['code'];
            $name = array_key_exists('name', $input)
                ? $this->normalizeName((string) $input['name'], 'name', 'Nama lokasi')
                : (string) $existing['name'];
            $isActive = array_key_exists('is_active', $input)
                ? $this->toBool($input['is_active'])
                : (bool) $existing['is_active'];

            $warehouse = $this->repo->findWarehouseById($warehouseId);
            $parentChanged = $warehouseId !== (int) $existing['warehouse_id'];
            if ($warehouse === null || (($isActive || $parentChanged) && ! (bool) ($warehouse['is_active'] ?? false))) {
                throw DomainValidationException::unprocessable(
                    'VAL-021',
                    'Gudang induk wajib dipilih untuk lokasi.',
                    ['warehouse_id' => ['Gudang induk harus dipilih dari gudang yang berstatus aktif.']]
                );
            }

            if ($this->repo->locationCodeExists($code, $id)) {
                throw DomainValidationException::unprocessable(
                    'VAL-020',
                    'Kode gudang atau lokasi sudah digunakan.',
                    ['code' => ['Kode gudang atau lokasi sudah digunakan.']]
                );
            }

            if ($parentChanged) {
                $stockSum = $this->repo->sumStockByLocation($id);
                if (bccomp($stockSum, '0.0000', 4) > 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-022',
                        'Gudang induk tidak dapat diubah karena lokasi masih memiliki saldo stok.',
                        ['warehouse_id' => ['Gudang induk tidak dapat diubah karena lokasi masih memiliki saldo stok.']]
                    );
                }
            }

            $wasActive = (bool) $existing['is_active'];
            if ($wasActive && ! $isActive) {
                $this->assertLocationCanDeactivate($id);
            }

            $this->repo->updateLocation($id, [
                'warehouse_id' => $warehouseId,
                'code'         => $code,
                'name'         => $name,
                'is_active'    => $isActive,
            ]);

            $updated = $this->repo->findLocationById($id) ?? [
                'id'           => $id,
                'warehouse_id' => $warehouseId,
                'code'         => $code,
                'name'         => $name,
                'is_active'    => $isActive,
            ];

            $action = ($wasActive && ! $isActive) ? 'DEACTIVATE' : 'UPDATE';
            $this->recordMasterAudit(
                $action,
                'warehouse_locations',
                $id,
                "{$code} — {$name}",
                [
                    'warehouse_id' => (int) $existing['warehouse_id'],
                    'code'         => (string) $existing['code'],
                    'name'         => (string) $existing['name'],
                    'is_active'    => $wasActive,
                ],
                [
                    'warehouse_id' => $warehouseId,
                    'code'         => $code,
                    'name'         => $name,
                    'is_active'    => $isActive,
                ],
                $resolvedActor,
                ['warehouse_code' => (string) $warehouse['code']]
            );

            return $updated;
        });
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function setLocationStatus(int $id, bool $isActive, array $actor = []): array
    {
        $resolvedActor = $this->resolveWriteActor($actor);
        if ($id <= 0) {
            throw DomainValidationException::notFound('VAL-004', 'Lokasi rak tidak ditemukan.');
        }

        return $this->repo->transaction(function () use ($id, $isActive, $resolvedActor): array {
            $existing = $this->repo->findLocationByIdForUpdate($id);
            if ($existing === null) {
                throw DomainValidationException::notFound('VAL-004', 'Lokasi rak tidak ditemukan.');
            }

            $wasActive = (bool) $existing['is_active'];
            if ($wasActive && ! $isActive) {
                $this->assertLocationCanDeactivate($id);
            }

            if ($isActive) {
                $warehouse = $this->repo->findWarehouseById((int) $existing['warehouse_id']);
                if ($warehouse === null || ! (bool) ($warehouse['is_active'] ?? false)) {
                    throw DomainValidationException::unprocessable(
                        'VAL-021',
                        'Gudang induk wajib dipilih untuk lokasi.',
                        ['warehouse_id' => ['Lokasi tidak dapat diaktifkan karena gudang induk berstatus nonaktif.']]
                    );
                }
            }

            if ($wasActive !== $isActive) {
                $this->repo->updateLocation($id, ['is_active' => $isActive]);
            }

            $updated = $this->repo->findLocationById($id) ?? array_merge($existing, ['is_active' => $isActive]);

            $this->recordMasterAudit(
                ! $isActive ? 'DEACTIVATE' : 'UPDATE',
                'warehouse_locations',
                $id,
                "{$existing['code']} — {$existing['name']}",
                ['is_active' => $wasActive],
                ['is_active' => $isActive],
                $resolvedActor
            );

            return $updated;
        });
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array<string, mixed>
     */
    public function toggleLocationStatus(int $id, array $actor = []): array
    {
        $resolvedActor = $this->resolveWriteActor($actor);
        if ($id <= 0) {
            throw DomainValidationException::notFound('VAL-004', 'Lokasi rak tidak ditemukan.');
        }

        return $this->repo->transaction(function () use ($id, $resolvedActor): array {
            $existing = $this->repo->findLocationByIdForUpdate($id);
            if ($existing === null) {
                throw DomainValidationException::notFound('VAL-004', 'Lokasi rak tidak ditemukan.');
            }

            $wasActive = (bool) $existing['is_active'];
            $nextState = ! $wasActive;

            if ($wasActive && ! $nextState) {
                $this->assertLocationCanDeactivate($id);
            } else {
                $warehouse = $this->repo->findWarehouseById((int) $existing['warehouse_id']);
                if ($warehouse === null || ! (bool) ($warehouse['is_active'] ?? false)) {
                    throw DomainValidationException::unprocessable(
                        'VAL-021',
                        'Gudang induk wajib dipilih untuk lokasi.',
                        ['warehouse_id' => ['Lokasi tidak dapat diaktifkan karena gudang induk berstatus nonaktif.']]
                    );
                }
            }

            $this->repo->updateLocation($id, ['is_active' => $nextState]);
            $updated = $this->repo->findLocationById($id) ?? array_merge($existing, ['is_active' => $nextState]);

            $this->recordMasterAudit(
                $nextState ? 'UPDATE' : 'DEACTIVATE',
                'warehouse_locations',
                $id,
                "{$existing['code']} — {$existing['name']}",
                ['is_active' => $wasActive],
                ['is_active' => $nextState],
                $resolvedActor
            );

            return $updated;
        });
    }

    private function assertWarehouseCanDeactivate(int $warehouseId): void
    {
        $stockSum = $this->repo->sumStockByWarehouse($warehouseId);
        if (bccomp($stockSum, '0.0000', 4) > 0) {
            throw DomainValidationException::unprocessable(
                'VAL-022',
                'Gudang tidak dapat dinonaktifkan karena masih memiliki saldo stok.',
                ['is_active' => ['Gudang tidak dapat dinonaktifkan karena masih memiliki saldo stok.']]
            );
        }

        if ($this->repo->countActiveLocationsByWarehouse($warehouseId) > 0) {
            throw DomainValidationException::unprocessable(
                'VAL-022',
                'Gudang tidak dapat dinonaktifkan karena masih memiliki lokasi rak aktif.',
                ['is_active' => ['Nonaktifkan seluruh lokasi rak aktif di gudang ini terlebih dahulu.']]
            );
        }
    }

    private function assertLocationCanDeactivate(int $locationId): void
    {
        $stockSum = $this->repo->sumStockByLocation($locationId);
        if (bccomp($stockSum, '0.0000', 4) > 0) {
            throw DomainValidationException::unprocessable(
                'VAL-022',
                'Lokasi tidak dapat dinonaktifkan karena masih memiliki saldo stok.',
                ['is_active' => ['Lokasi tidak dapat dinonaktifkan karena masih memiliki saldo stok.']]
            );
        }
    }

    /**
     * @param array<string, mixed> $actor
     *
     * @return array{user_id: int, actor_username: ?string, role_code: string, source: string}
     */
    private function resolveWriteActor(array $actor): array
    {
        $userId        = (int) ($actor['user_id'] ?? 0);
        $roleCode      = trim((string) ($actor['role_code'] ?? ''));
        $actorUsername = isset($actor['actor_username']) && trim((string) $actor['actor_username']) !== ''
            ? trim((string) $actor['actor_username'])
            : (isset($actor['username']) && trim((string) $actor['username']) !== '' ? trim((string) $actor['username']) : null);
        $source        = trim((string) ($actor['source'] ?? 'app'));
        if ($source === '') {
            $source = 'app';
        }

        if ($userId <= 0 || $roleCode === '') {
            try {
                $session       = session();
                $userId        = $userId > 0 ? $userId : (int) ($session->get('user_id') ?? 0);
                $roleCode      = $roleCode !== '' ? $roleCode : trim((string) ($session->get('role_code') ?? ''));
                $actorUsername ??= $session->get('username') !== null ? (string) $session->get('username') : null;
            } catch (\Throwable) {
                // Isolated CLI/unit-test context without session
            }
        }

        if ($userId <= 0 || $roleCode === '') {
            throw DomainValidationException::unauthorized(
                'VAL-009',
                'Sesi berakhir karena tidak aktif. Silakan login kembali.'
            );
        }

        if (! in_array($roleCode, self::WRITE_ROLES, true)) {
            throw DomainValidationException::forbidden(
                'VAL-023',
                'Anda tidak memiliki hak akses untuk aksi ini.'
            );
        }

        return [
            'user_id'        => $userId,
            'actor_username' => $actorUsername,
            'role_code'      => $roleCode,
            'source'         => $source,
        ];
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     * @param array{user_id: int, actor_username: ?string, role_code: string, source: string} $actor
     * @param array<string, mixed> $extraPayload
     */
    private function recordMasterAudit(
        string $action,
        string $entityType,
        int $entityId,
        string $entityLabel,
        ?array $oldValues,
        ?array $newValues,
        array $actor,
        array $extraPayload = []
    ): void {
        $this->auditLog->record([
            'event_category' => 'MASTER',
            'domain_code'    => 'D2',
            'action'         => $action,
            'status'         => 'SUCCESS',
            'entity_type'    => $entityType,
            'entity_id'      => $entityId,
            'entity_label'   => $entityLabel,
            'old_values'     => $oldValues,
            'new_values'     => $newValues,
            'payload'        => $extraPayload,
            'source'         => $actor['source'],
            'user_id'        => $actor['user_id'],
            'actor_username' => $actor['actor_username'],
            'role_code'      => $actor['role_code'],
        ]);
    }

    private function normalizeCode(string $raw, int $maxLength, string $field, string $label): string
    {
        $code = strtoupper(trim($raw));
        if ($code === '') {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                "{$label} wajib diisi.",
                [$field => ["{$label} wajib diisi."]]
            );
        }

        if (strlen($code) > $maxLength || preg_match('/^[A-Z0-9][A-Z0-9_-]*$/', $code) !== 1) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                "{$label} hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_) maksimal {$maxLength} karakter.",
                [$field => ["{$label} tidak valid."]]
            );
        }

        return $code;
    }

    private function normalizeName(string $raw, string $field, string $label): string
    {
        $name = trim($raw);
        if ($name === '') {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                "{$label} wajib diisi.",
                [$field => ["{$label} wajib diisi."]]
            );
        }

        if (mb_strlen($name) > 100) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                "{$label} maksimal 100 karakter.",
                [$field => ["{$label} maksimal 100 karakter."]]
            );
        }

        return $name;
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array($value, [1, '1', 't', 'true', 'TRUE', 'on', 'yes'], true);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\RbacServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\RolePermissionRepository;
use Modules\Core\Traits\TransactionalServiceTrait;

class RolePermissionService implements RbacServiceInterface
{
    use TransactionalServiceTrait;

    /**
     * 9 role inti bawaan sistem (mencakup kode DB `manager_sales` & alias `manager_so`)
     * yang kode role-nya dikunci dan tidak boleh dihapus.
     *
     * @var list<string>
     */
    public const SYSTEM_CORE_ROLE_CODES = [
        'admin_master',
        'sales',
        'manager_sales',
        'manager_so',
        'ppic_manager',
        'production',
        'warehouse',
        'qc_inspector',
        'logistics',
        'manajemen',
    ];

    /**
     * Hak akses inti yang wajib tetap dimiliki peran admin_master agar Admin tidak terkunci keluar.
     */
    public const ADMIN_REQUIRED_PERMISSION = 'sys.master.manage';

    /**
     * Admin Master Data tidak diperbolehkan memiliki hak akses tulis pada Master BOM.
     *
     * @var list<string>
     */
    private const ADMIN_FORBIDDEN_BOM_PERMISSIONS = [
        'd3.ppic.manage',
        'd3.bom.create',
        'd3.bom.update',
        'd3.bom.write',
        'd3.bom.manage',
    ];

    private RolePermissionRepository $repo;
    private AuditLogServiceInterface $audit;
    private BaseConnection $db;

    public function __construct(
        ?RolePermissionRepository $repo = null,
        ?AuditLogServiceInterface $audit = null,
        ?BaseConnection $db = null
    ) {
        $this->repo  = $repo ?? new RolePermissionRepository($db);
        $this->db    = $db ?? $this->repo->connection();
        $this->audit = $audit ?? Services::auditLog();
    }

    public static function isSystemCoreRole(string $code): bool
    {
        return in_array(strtolower(trim($code)), self::SYSTEM_CORE_ROLE_CODES, true);
    }

    public function hasPermission(int $roleId, string $permissionCode): bool
    {
        $codes = array_column($this->getPermissionsByRole($roleId), 'code');

        return in_array($permissionCode, $codes, true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getPermissionsByRole(int $roleId): array
    {
        $role = $this->repo->getRoleById($roleId);
        if ($role === null) {
            throw DomainValidationException::unprocessable('VAL-012', 'Level tidak valid.');
        }

        $assignedIds = $this->repo->getPermissionIdsByRole($roleId);
        if ($assignedIds === []) {
            return [];
        }

        return array_values(array_filter(
            $this->repo->getAllPermissions(),
            static fn(array $p): bool => in_array((int) $p['id'], $assignedIds, true)
        ));
    }

    /**
     * Tambah role kustom baru beserta hak aksesnya dalam 1 transaksi database.
     *
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function createRole(array $input, ?array $actor = null): int
    {
        $code        = trim((string) ($input['code'] ?? ''));
        $name        = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $rawPermIds  = $input['permission_ids'] ?? $input['permissions'] ?? [];
        $permIds     = is_array($rawPermIds) ? $rawPermIds : [];

        $this->validateRoleCode($code);
        $this->validateRoleNameAndDescription($name, $description);

        if ($this->repo->existsCode($code)) {
            throw DomainValidationException::unprocessable(
                'VAL-015',
                'Kode role sudah digunakan.',
                ['code' => ['Kode role sudah digunakan.']]
            );
        }

        [$cleanIds, $cleanCodes] = $this->validateAndNormalizePermissionIds($permIds, $code);
        $descValue               = $description !== '' ? $description : null;

        return $this->runInTransaction(function (BaseConnection $db) use ($code, $name, $descValue, $cleanIds, $cleanCodes, $actor): int {
            $now = \App\Libraries\AppClock::dbNowWib();

            $row = $db->query(
                'INSERT INTO roles (code, name, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?) RETURNING id',
                [$code, $name, $descValue, $now, $now]
            )->getRowArray();

            $roleId = (int) ($row['id'] ?? 0);
            if ($roleId <= 0) {
                throw new DomainValidationException('Gagal menyimpan role baru.', 'VAL-004', 500);
            }

            foreach ($cleanIds as $pid) {
                $db->query(
                    'INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
                    [$roleId, $pid]
                );
            }

            $this->recordRoleAudit(
                'CREATE',
                $roleId,
                $code . ' (' . $name . ')',
                null,
                [
                    'code'             => $code,
                    'name'             => $name,
                    'description'      => $descValue,
                    'permission_ids'   => $cleanIds,
                    'permission_codes' => $cleanCodes,
                ],
                $actor
            );

            return $roleId;
        }, $this->db);
    }

    /**
     * Perbarui identitas role dan matriks hak aksesnya dalam 1 transaksi database.
     *
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function updateRole(int $roleId, array $input, ?array $actor = null): void
    {
        $existing = $this->repo->getRoleById($roleId);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data role tidak ditemukan.');
        }

        $existingCode = (string) ($existing['code'] ?? '');
        $isCoreRole   = self::isSystemCoreRole($existingCode);

        if ($isCoreRole) {
            if (array_key_exists('code', $input)) {
                $submittedCode = trim((string) $input['code']);
                if ($submittedCode !== '' && $submittedCode !== $existingCode) {
                    throw DomainValidationException::unprocessable(
                        'VAL-014',
                        'Kode role inti sistem tidak dapat diubah.',
                        ['code' => ['Kode role inti sistem tidak dapat diubah.']]
                    );
                }
            }
            $newCode = $existingCode;
        } else {
            $newCode = trim((string) ($input['code'] ?? $existingCode));
            $this->validateRoleCode($newCode);

            if ($this->repo->existsCode($newCode, $roleId)) {
                throw DomainValidationException::unprocessable(
                    'VAL-015',
                    'Kode role sudah digunakan.',
                    ['code' => ['Kode role sudah digunakan.']]
                );
            }
        }

        $name        = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $this->validateRoleNameAndDescription($name, $description);

        $rawPermIds = $input['permission_ids'] ?? $input['permissions'] ?? [];
        $permIds    = is_array($rawPermIds) ? $rawPermIds : [];

        [$cleanIds, $cleanCodes] = $this->validateAndNormalizePermissionIds($permIds, $newCode);

        $allPerms    = $this->repo->getAllPermissions();
        $permCodeMap = [];
        foreach ($allPerms as $perm) {
            $permCodeMap[(int) $perm['id']] = (string) $perm['code'];
        }

        $oldIds   = $this->repo->getPermissionIdsByRole($roleId);
        $oldCodes = array_values(array_filter(
            array_map(static fn(int $pid): ?string => $permCodeMap[$pid] ?? null, $oldIds),
            static fn(?string $c): bool => $c !== null
        ));

        $descValue = $description !== '' ? $description : null;

        $this->runInTransaction(function (BaseConnection $db) use (
            $roleId,
            $existing,
            $existingCode,
            $newCode,
            $name,
            $descValue,
            $oldIds,
            $oldCodes,
            $cleanIds,
            $cleanCodes,
            $actor
        ): void {
            $now = \App\Libraries\AppClock::dbNowWib();

            $db->query(
                'UPDATE roles SET code = ?, name = ?, description = ?, updated_at = ? WHERE id = ?',
                [$newCode, $name, $descValue, $now, $roleId]
            );

            $db->query('DELETE FROM role_permissions WHERE role_id = ?', [$roleId]);

            foreach ($cleanIds as $pid) {
                $db->query(
                    'INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
                    [$roleId, $pid]
                );
            }

            $this->recordRoleAudit(
                'UPDATE',
                $roleId,
                $newCode . ' (' . $name . ')',
                [
                    'code'             => $existingCode,
                    'name'             => (string) ($existing['name'] ?? ''),
                    'description'      => $existing['description'] ?? null,
                    'permission_ids'   => $oldIds,
                    'permission_codes' => $oldCodes,
                ],
                [
                    'code'             => $newCode,
                    'name'             => $name,
                    'description'      => $descValue,
                    'permission_ids'   => $cleanIds,
                    'permission_codes' => $cleanCodes,
                ],
                $actor
            );
        }, $this->db);
    }

    /**
     * Hapus role kustom yang belum memiliki pengguna dalam 1 transaksi database.
     *
     * @param array<string, mixed>|null $actor
     */
    public function deleteRole(int $roleId, ?array $actor = null): void
    {
        $existing = $this->repo->getRoleById($roleId);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data role tidak ditemukan.');
        }

        $code = (string) ($existing['code'] ?? '');
        if (self::isSystemCoreRole($code)) {
            throw DomainValidationException::forbidden(
                'VAL-014',
                'Role bawaan sistem tidak dapat dihapus.'
            );
        }

        $userCount = $this->repo->countUsersByRole($roleId);
        if ($userCount > 0) {
            throw DomainValidationException::unprocessable(
                'VAL-014',
                "Role tidak dapat dihapus karena masih digunakan oleh {$userCount} pengguna. Pindahkan pengguna ke role lain terlebih dahulu."
            );
        }

        $allPerms    = $this->repo->getAllPermissions();
        $permCodeMap = [];
        foreach ($allPerms as $perm) {
            $permCodeMap[(int) $perm['id']] = (string) $perm['code'];
        }

        $oldIds   = $this->repo->getPermissionIdsByRole($roleId);
        $oldCodes = array_values(array_filter(
            array_map(static fn(int $pid): ?string => $permCodeMap[$pid] ?? null, $oldIds),
            static fn(?string $c): bool => $c !== null
        ));

        $this->runInTransaction(function (BaseConnection $db) use ($roleId, $existing, $code, $oldIds, $oldCodes, $actor): void {
            $db->query('DELETE FROM role_permissions WHERE role_id = ?', [$roleId]);
            $db->query('DELETE FROM roles WHERE id = ?', [$roleId]);

            $this->recordRoleAudit(
                'DELETE',
                $roleId,
                $code . ' (' . (string) ($existing['name'] ?? '') . ')',
                [
                    'code'             => $code,
                    'name'             => (string) ($existing['name'] ?? ''),
                    'description'      => $existing['description'] ?? null,
                    'permission_ids'   => $oldIds,
                    'permission_codes' => $oldCodes,
                ],
                null,
                $actor
            );
        }, $this->db);
    }

    /**
     * @param list<int|string>          $permissionIds
     * @param array<string, mixed>|null $actor
     */
    public function syncRolePermissions(int $roleId, array $permissionIds, ?array $actor = null): void
    {
        $role = $this->repo->getRoleById($roleId);
        if ($role === null) {
            throw DomainValidationException::unprocessable('VAL-012', 'Level tidak valid.');
        }

        [$cleanIds] = $this->validateAndNormalizePermissionIds($permissionIds, (string) $role['code']);
        $oldIds     = $this->repo->getPermissionIdsByRole($roleId);

        $this->runInTransaction(function (BaseConnection $db) use ($roleId, $role, $cleanIds, $oldIds, $actor): void {
            $db->query('DELETE FROM role_permissions WHERE role_id = ?', [$roleId]);

            foreach ($cleanIds as $pid) {
                $db->query(
                    'INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
                    [$roleId, $pid]
                );
            }

            [$userId, $username, $roleCode] = $this->resolveActor($actor);

            $this->audit->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'SYS',
                'action'         => 'UPDATE',
                'status'         => 'SUCCESS',
                'entity_type'    => 'role_permissions',
                'entity_id'      => $roleId,
                'entity_label'   => $role['code'] . ' (' . $role['name'] . ')',
                'old_values'     => ['permission_ids' => $oldIds],
                'new_values'     => ['permission_ids' => $cleanIds],
                'user_id'        => $userId,
                'actor_username' => $username,
                'role_code'      => $roleCode,
            ]);
        }, $this->db);
    }

    private function validateRoleCode(string $code): void
    {
        if ($code === '') {
            throw DomainValidationException::unprocessable(
                'VAL-010',
                'Kode role wajib diisi.',
                ['code' => ['Kode role wajib diisi.']]
            );
        }

        if (strlen($code) > 30) {
            throw DomainValidationException::unprocessable(
                'VAL-010',
                'Kode role maksimal 30 karakter.',
                ['code' => ['Kode role maksimal 30 karakter.']]
            );
        }

        if (preg_match('/^[a-z0-9_]+$/', $code) !== 1) {
            throw DomainValidationException::unprocessable(
                'VAL-010',
                'Kode role hanya boleh menggunakan huruf kecil, angka, dan garis bawah (_).',
                ['code' => ['Kode role hanya boleh menggunakan huruf kecil, angka, dan garis bawah (_).']]
            );
        }
    }

    private function validateRoleNameAndDescription(string $name, string $description): void
    {
        if ($name === '') {
            throw DomainValidationException::unprocessable(
                'VAL-016',
                'Nama role wajib diisi.',
                ['name' => ['Nama role wajib diisi.']]
            );
        }

        if (mb_strlen($name) > 60) {
            throw DomainValidationException::unprocessable(
                'VAL-016',
                'Nama role maksimal 60 karakter.',
                ['name' => ['Nama role maksimal 60 karakter.']]
            );
        }

        if (mb_strlen($description) > 255) {
            throw DomainValidationException::unprocessable(
                'VAL-016',
                'Deskripsi role maksimal 255 karakter.',
                ['description' => ['Deskripsi role maksimal 255 karakter.']]
            );
        }
    }

    /**
     * @param list<int|string> $permissionIds
     *
     * @return array{0: list<int>, 1: list<string>}
     */
    private function validateAndNormalizePermissionIds(array $permissionIds, string $roleCode): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map('intval', $permissionIds),
            static fn(int $id): bool => $id > 0
        )));
        sort($cleanIds);

        $allPerms        = $this->repo->getAllPermissions();
        $permCodeMap     = [];
        $requiredAdminId = null;

        foreach ($allPerms as $perm) {
            $pid               = (int) $perm['id'];
            $pCode             = (string) $perm['code'];
            $permCodeMap[$pid] = $pCode;
            if ($pCode === self::ADMIN_REQUIRED_PERMISSION) {
                $requiredAdminId = $pid;
            }
        }

        foreach ($cleanIds as $pid) {
            if (! array_key_exists($pid, $permCodeMap)) {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'Terdapat hak akses yang tidak valid.',
                    ['permission_ids' => ["Permission ID {$pid} tidak ditemukan."]]
                );
            }
        }

        if (strtolower(trim($roleCode)) === 'admin_master') {
            if ($requiredAdminId !== null && ! in_array($requiredAdminId, $cleanIds, true)) {
                throw DomainValidationException::unprocessable(
                    'VAL-014',
                    'Hak akses inti sys.master.manage tidak dapat dicabut dari peran Admin Master Data agar Admin tidak terkunci keluar.',
                    ['permission_ids' => ['Hak akses sys.master.manage wajib tetap aktif untuk peran Admin Master Data.']]
                );
            }

            foreach ($cleanIds as $pid) {
                $code = $permCodeMap[$pid];
                if (
                    in_array($code, self::ADMIN_FORBIDDEN_BOM_PERMISSIONS, true)
                    || preg_match('/^d3\.bom\.(create|update|write|manage|delete)$/', $code) === 1
                ) {
                    throw DomainValidationException::forbidden(
                        'VAL-033',
                        'Admin Master Data tidak diperbolehkan memiliki hak akses tulis pada Master BOM.'
                    );
                }
            }
        }

        $cleanCodes = array_values(array_map(
            static fn(int $pid): string => $permCodeMap[$pid],
            $cleanIds
        ));

        return [$cleanIds, $cleanCodes];
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     * @param array<string, mixed>|null $actor
     */
    private function recordRoleAudit(
        string $action,
        int $roleId,
        string $entityLabel,
        ?array $oldValues,
        ?array $newValues,
        ?array $actor = null
    ): void {
        [$userId, $username, $roleCode] = $this->resolveActor($actor);

        $this->audit->record([
            'event_category' => 'MASTER',
            'domain_code'    => 'SYS',
            'action'         => $action,
            'status'         => 'SUCCESS',
            'entity_type'    => 'roles',
            'entity_id'      => $roleId,
            'entity_label'   => $entityLabel,
            'old_values'     => $oldValues,
            'new_values'     => $newValues,
            'user_id'        => $userId,
            'actor_username' => $username,
            'role_code'      => $roleCode,
        ]);
    }

    /**
     * @param array<string, mixed>|null $actor
     *
     * @return array{0: ?int, 1: ?string, 2: ?string}
     */
    private function resolveActor(?array $actor): array
    {
        $userId   = $actor['user_id'] ?? null;
        $username = $actor['actor_username'] ?? ($actor['username'] ?? null);
        $roleCode = $actor['role_code'] ?? null;

        if ($userId === null) {
            try {
                $session  = session();
                $userId   = $session->get('user_id');
                $username = $session->get('username');
                $roleCode = $session->get('role_code');
            } catch (\Throwable) {
                // CLI or isolated test context
            }
        }

        return [
            $userId !== null ? (int) $userId : null,
            $username !== null ? (string) $username : null,
            $roleCode !== null ? (string) $roleCode : null,
        ];
    }
}

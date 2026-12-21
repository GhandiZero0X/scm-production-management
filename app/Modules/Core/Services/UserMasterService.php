<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use App\Contracts\Sys\AuditLogServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Services;
use Modules\Core\Exceptions\DomainValidationException;
use Modules\Core\Repositories\UserRepository;
use Modules\Core\Traits\TransactionalServiceTrait;

class UserMasterService
{
    use TransactionalServiceTrait;

    private UserRepository $repo;
    private AuditLogServiceInterface $audit;
    private BaseConnection $db;

    public function __construct(
        ?UserRepository $repo = null,
        ?AuditLogServiceInterface $audit = null,
        ?BaseConnection $db = null
    ) {
        $this->repo  = $repo ?? new UserRepository($db);
        $this->db    = $db ?? $this->repo->connection();
        $this->audit = $audit ?? Services::auditLog();
    }

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     *
     * @return array{user_id: int, recovery_codes: list<string>}
     */
    public function createUser(array $input, ?array $actor = null): array
    {
        $fullName = trim((string) ($input['full_name'] ?? ''));
        $username = strtolower(trim((string) ($input['username'] ?? '')));
        $email    = strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $roleId   = (int) ($input['role_id'] ?? 0);
        $isActive = $this->toBool($input['is_active'] ?? true);

        if ($fullName === '' || $username === '' || $email === '' || $roleId <= 0 || $password === '') {
            throw DomainValidationException::unprocessable(
                'VAL-010',
                'Seluruh field wajib (Nama Lengkap, Username, Email, Peran, Kata Sandi) wajib diisi.'
            );
        }

        if (! preg_match('/^[a-z0-9_-]{4,50}$/', $username)) {
            throw DomainValidationException::unprocessable(
                'VAL-010',
                'Username minimal 4 karakter dan hanya boleh huruf, angka, garis bawah (_), atau tanda hubung (-).',
                ['username' => ['Format username tidak valid.']]
            );
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw DomainValidationException::unprocessable(
                'VAL-010',
                'Format alamat email tidak valid.',
                ['email' => ['Format email tidak valid.']]
            );
        }

        if ($this->repo->existsUsername($username)) {
            throw DomainValidationException::unprocessable(
                'VAL-011',
                'Username sudah digunakan.',
                ['username' => ['Username sudah digunakan.']]
            );
        }

        if ($this->repo->existsEmail($email)) {
            throw DomainValidationException::unprocessable(
                'VAL-011',
                'Email sudah digunakan.',
                ['email' => ['Email sudah digunakan.']]
            );
        }

        if (! $this->repo->roleExists($roleId)) {
            throw DomainValidationException::unprocessable(
                'VAL-012',
                'Level tidak valid.',
                ['role_id' => ['Level tidak valid.']]
            );
        }

        if (mb_strlen($password) < 8) {
            throw DomainValidationException::unprocessable(
                'VAL-013',
                'Kata sandi tidak memenuhi ketentuan.',
                ['password' => ['Kata sandi minimal 8 karakter.']]
            );
        }

        return $this->runInTransaction(function (BaseConnection $db) use ($fullName, $username, $email, $password, $roleId, $isActive, $actor): array {
            $now          = \App\Libraries\AppClock::dbNowWib();
            $passwordHash = password_hash($password, PASSWORD_BCRYPT);

            $row = $db->query(
                <<<'SQL'
                INSERT INTO users (
                    full_name, username, email, password_hash, role_id, is_active,
                    pin_hash, pin_set_at, totp_secret_encrypted, totp_enabled_at, totp_last_used_timestep,
                    first_login_completed_at, mfa_enabled,
                    failed_login_count, locked_until, auto_logout_enabled, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, NULL, NULL, NULL, NULL, NULL, NULL, FALSE, 0, NULL, TRUE, ?, ?)
                RETURNING id
                SQL,
                [$fullName, $username, $email, $passwordHash, $roleId, $isActive, $now, $now]
            )->getRowArray();

            $userId = (int) ($row['id'] ?? 0);
            if ($userId <= 0) {
                throw new DomainValidationException('VAL-004', 'Gagal menyimpan akun pengguna.', 500);
            }

            $plainRecoveryCodes = [];
            $roleCode           = $this->repo->findRoleCodeById($roleId);
            if ($roleCode === AuthService::RECOVERY_ALLOWED_ROLE) {
                for ($i = 0; $i < AuthService::RECOVERY_CODE_COUNT; $i++) {
                    $rawCode              = 'JFN-' . strtoupper(bin2hex(random_bytes(2))) . '-' . strtoupper(bin2hex(random_bytes(2)));
                    $plainRecoveryCodes[] = $rawCode;

                    $db->query(
                        'INSERT INTO user_recovery_codes (user_id, code_hash, created_at) VALUES (?, ?, ?)',
                        [$userId, password_hash($rawCode, PASSWORD_BCRYPT), $now]
                    );
                }
            }

            $this->recordAudit(
                'MASTER',
                'CREATE',
                $userId,
                $username,
                null,
                [
                    'full_name'                => $fullName,
                    'username'                 => $username,
                    'email'                    => $email,
                    'role_id'                  => $roleId,
                    'is_active'                => $isActive,
                    'mfa_enabled'              => false,
                    'pin_hash'                 => null,
                    'first_login_completed_at' => null,
                ],
                ['recovery_code_count' => count($plainRecoveryCodes)],
                $actor
            );

            return ['user_id' => $userId, 'recovery_codes' => $plainRecoveryCodes];
        }, $this->db);
    }

    /**
     * @param array<string, mixed>      $input
     * @param array<string, mixed>|null $actor
     */
    public function updateUser(int $id, array $input, ?array $actor = null): void
    {
        $existing = $this->repo->findById($id);
        if ($existing === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data pengguna tidak ditemukan.');
        }

        $fullName = trim((string) ($input['full_name'] ?? ''));
        $email    = strtolower(trim((string) ($input['email'] ?? '')));
        $roleId   = (int) ($input['role_id'] ?? 0);
        $isActive = $this->toBool($input['is_active'] ?? true);
        $password = (string) ($input['password'] ?? '');

        if ($fullName === '' || $email === '' || $roleId <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-010',
                'Field Nama Lengkap, Email, dan Peran wajib diisi.'
            );
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw DomainValidationException::unprocessable(
                'VAL-010',
                'Format alamat email tidak valid.',
                ['email' => ['Format email tidak valid.']]
            );
        }

        if ($this->repo->existsEmail($email, $id)) {
            throw DomainValidationException::unprocessable(
                'VAL-011',
                'Email sudah digunakan.',
                ['email' => ['Email sudah digunakan.']]
            );
        }

        if (! $this->repo->roleExists($roleId)) {
            throw DomainValidationException::unprocessable(
                'VAL-012',
                'Level tidak valid.',
                ['role_id' => ['Level tidak valid.']]
            );
        }

        if ($password !== '' && mb_strlen($password) < 8) {
            throw DomainValidationException::unprocessable(
                'VAL-013',
                'Kata sandi tidak memenuhi ketentuan.',
                ['password' => ['Kata sandi minimal 8 karakter.']]
            );
        }

        $actorId = $this->resolveActorId($actor);
        if ($actorId === $id && ! $isActive) {
            throw DomainValidationException::unprocessable(
                'VAL-014',
                'Anda tidak dapat menonaktifkan akun Anda sendiri yang sedang aktif.'
            );
        }

        $this->runInTransaction(function (BaseConnection $db) use ($id, $existing, $fullName, $email, $roleId, $isActive, $password, $actor): void {
            $now = \App\Libraries\AppClock::dbNowWib();

            if ($password !== '') {
                $db->query(
                    'UPDATE users SET full_name = ?, email = ?, role_id = ?, is_active = ?, password_hash = ?, active_session_token = NULL, active_session_updated_at = NULL, updated_at = ? WHERE id = ?',
                    [$fullName, $email, $roleId, $isActive, password_hash($password, PASSWORD_BCRYPT), $now, $id]
                );
            } elseif (! $isActive) {
                $db->query(
                    'UPDATE users SET full_name = ?, email = ?, role_id = ?, is_active = ?, active_session_token = NULL, active_session_updated_at = NULL, updated_at = ? WHERE id = ?',
                    [$fullName, $email, $roleId, $isActive, $now, $id]
                );
            } else {
                $db->query(
                    'UPDATE users SET full_name = ?, email = ?, role_id = ?, is_active = ?, updated_at = ? WHERE id = ?',
                    [$fullName, $email, $roleId, $isActive, $now, $id]
                );
            }

            $this->recordAudit(
                'MASTER',
                'UPDATE',
                $id,
                (string) $existing['username'],
                [
                    'full_name' => (string) $existing['full_name'],
                    'email'     => (string) $existing['email'],
                    'role_id'   => (int) $existing['role_id'],
                    'is_active' => $this->toBool($existing['is_active']),
                ],
                [
                    'full_name' => $fullName,
                    'email'     => $email,
                    'role_id'   => $roleId,
                    'is_active' => $isActive,
                ],
                ['password_changed' => $password !== ''],
                $actor
            );
        }, $this->db);
    }

    /**
     * @param array<string, mixed>|null $actor
     */
    public function toggleActive(int $id, ?array $actor = null): bool
    {
        $user = $this->repo->findById($id);
        if ($user === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data pengguna tidak ditemukan.');
        }

        $currentlyActive = $this->toBool($user['is_active'] ?? false);
        $actorId         = $this->resolveActorId($actor);
        if ($actorId === $id && $currentlyActive) {
            throw DomainValidationException::unprocessable(
                'VAL-014',
                'Anda tidak dapat menonaktifkan akun Anda sendiri yang sedang aktif.'
            );
        }

        $newStatus = ! $currentlyActive;

        return $this->runInTransaction(function (BaseConnection $db) use ($id, $user, $currentlyActive, $newStatus, $actor): bool {
            if (! $newStatus) {
                $db->query(
                    'UPDATE users SET is_active = ?, active_session_token = NULL, active_session_updated_at = NULL, updated_at = ? WHERE id = ?',
                    [$newStatus, \App\Libraries\AppClock::dbNowWib(), $id]
                );
            } else {
                $db->query(
                    'UPDATE users SET is_active = ?, updated_at = ? WHERE id = ?',
                    [$newStatus, \App\Libraries\AppClock::dbNowWib(), $id]
                );
            }

            $this->recordAudit(
                'MASTER',
                $newStatus ? 'UPDATE' : 'DEACTIVATE',
                $id,
                (string) $user['username'],
                ['is_active' => $currentlyActive],
                ['is_active' => $newStatus],
                [],
                $actor
            );

            return $newStatus;
        }, $this->db);
    }

    /**
     * @param array<string, mixed>|null $actor
     */
    public function unlockAccount(int $id, ?array $actor = null): void
    {
        $user = $this->repo->findById($id);
        if ($user === null) {
            throw DomainValidationException::notFound('VAL-004', 'Data pengguna tidak ditemukan.');
        }

        $this->runInTransaction(function (BaseConnection $db) use ($id, $user, $actor): void {
            $db->query(
                'UPDATE users SET failed_login_count = 0, locked_until = NULL, updated_at = ? WHERE id = ?',
                [\App\Libraries\AppClock::dbNowWib(), $id]
            );

            $this->recordAudit(
                'SECURITY',
                'UPDATE',
                $id,
                (string) $user['username'],
                [
                    'failed_login_count' => (int) ($user['failed_login_count'] ?? 0),
                    'locked_until'       => $user['locked_until'] ?? null,
                ],
                [
                    'failed_login_count' => 0,
                    'locked_until'       => null,
                ],
                ['event' => 'ADMIN_UNLOCK_ACCOUNT'],
                $actor
            );
        }, $this->db);
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 't', 'true', 'y', 'yes', 'on'], true);
    }

    /**
     * @param array<string, mixed>|null $actor
     */
    private function resolveActorId(?array $actor): ?int
    {
        if ($actor !== null && isset($actor['user_id'])) {
            return (int) $actor['user_id'];
        }

        try {
            $uid = session()->get('user_id');

            return $uid !== null ? (int) $uid : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     * @param array<string, mixed>      $payload
     * @param array<string, mixed>|null $actor
     */
    private function recordAudit(
        string $category,
        string $action,
        int $entityId,
        string $entityLabel,
        ?array $oldValues,
        ?array $newValues,
        array $payload = [],
        ?array $actor = null
    ): void {
        $userId   = $actor['user_id'] ?? null;
        $username = $actor['actor_username'] ?? null;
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

        $this->audit->record([
            'event_category' => $category,
            'domain_code'    => 'SYS',
            'action'         => $action,
            'status'         => 'SUCCESS',
            'entity_type'    => 'users',
            'entity_id'      => $entityId,
            'entity_label'   => $entityLabel,
            'old_values'     => $oldValues,
            'new_values'     => $newValues,
            'payload'        => $payload,
            'user_id'        => $userId,
            'actor_username' => $username,
            'role_code'      => $roleCode,
        ]);
    }
}

<?php

namespace Modules\Core\Services;

use App\Models\Core\UserModel;
use App\Contracts\Admin\AuditLogContractInterface;
use Modules\Core\Exceptions\DomainException;
use Modules\Core\Traits\TransactionalServiceTrait;

class UserMasterService
{
    use TransactionalServiceTrait;

    public function __construct(
        private readonly UserModel $userModel = new UserModel(),
        private readonly AuditLogContractInterface $audit = new AuditLogService()
    ) {}

    public function createUser(array $input): array
    {
        return $this->runInTransaction(function ($db) use ($input) {
            $userId = $this->userModel->insert([
                'full_name'                => trim($input['full_name']),
                'username'                 => strtolower(trim($input['username'])),
                'email'                    => strtolower(trim($input['email'])),
                'password_hash'            => password_hash($input['password'], PASSWORD_BCRYPT),
                'role_id'                  => (int) $input['role_id'],
                'is_active'                => (bool) ($input['is_active'] ?? true),
                'pin_hash'                 => null,
                'pin_set_at'               => null,
                'first_login_completed_at' => null,
                'mfa_enabled'              => false,
                'failed_login_count'       => 0,
                'locked_until'             => null,
            ], true);

            if (!$userId) {
                throw new DomainException('Gagal menyimpan akun pengguna.', 'VAL-004', 500);
            }

            $plainRecoveryCodes = [];
            for ($i = 0; $i < 5; $i++) {
                $rawCode = strtoupper(bin2hex(random_bytes(4)));
                $plainRecoveryCodes[] = $rawCode;

                $db->table('user_recovery_codes')->insert([
                    'user_id'   => $userId,
                    'code_hash' => password_hash($rawCode, PASSWORD_BCRYPT),
                ]);
            }

            $this->audit->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'SYS',
                'action'         => 'CREATE',
                'entity_type'    => 'users',
                'entity_id'      => $userId,
                'entity_label'   => strtolower(trim($input['username'])),
                'new_values'     => [
                    'full_name'   => trim($input['full_name']),
                    'username'    => strtolower(trim($input['username'])),
                    'email'       => strtolower(trim($input['email'])),
                    'role_id'     => (int) $input['role_id'],
                    'mfa_enabled' => false,
                ],
            ]);

            return ['user_id' => $userId, 'recovery_codes' => $plainRecoveryCodes];
        });
    }

    public function updateUser(int $id, array $input): void
    {
        $existing = $this->userModel->find($id);
        if (!$existing) {
            throw new DomainException('Data pengguna tidak ditemukan.', 'VAL-004', 404);
        }

        $this->runInTransaction(function () use ($id, $existing, $input) {
            $data = [
                'full_name' => trim($input['full_name']),
                'email'     => strtolower(trim($input['email'])),
                'role_id'   => (int) $input['role_id'],
                'is_active' => $this->toBool($input['is_active'] ?? true),
            ];

            if (!empty($input['password'])) {
                $data['password_hash'] = password_hash($input['password'], PASSWORD_BCRYPT);
            }

            $this->userModel->update($id, $data);

            $this->audit->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'SYS',
                'action'         => 'UPDATE',
                'entity_type'    => 'users',
                'entity_id'      => $id,
                'entity_label'   => $existing['username'],
                'old_values'     => [
                    'full_name' => $existing['full_name'],
                    'email'     => $existing['email'],
                    'role_id'   => $existing['role_id'],
                    'is_active' => $existing['is_active'],
                ],
                'new_values'     => [
                    'full_name' => $data['full_name'],
                    'email'     => $data['email'],
                    'role_id'   => $data['role_id'],
                    'is_active' => $data['is_active'],
                ],
            ]);
        });
    }

    public function toggleActive(int $id): bool
    {
        $user = $this->userModel->find($id);
        if (!$user) {
            throw new DomainException('Data pengguna tidak ditemukan.', 'VAL-004', 404);
        }

        $currentlyActive = $this->toBool($user['is_active'] ?? false);
        if ((int) session()->get('user_id') === $id && $currentlyActive) {
            throw new DomainException('Anda tidak dapat menonaktifkan akun Anda sendiri yang sedang aktif.', 'VAL-014', 422);
        }

        $newStatus = ! $currentlyActive;

        return $this->runInTransaction(function () use ($id, $user, $newStatus) {
            $this->userModel->update($id, ['is_active' => $newStatus]);

            $this->audit->record([
                'event_category' => 'MASTER',
                'domain_code'    => 'SYS',
                'action'         => $newStatus ? 'UPDATE' : 'DEACTIVATE',
                'entity_type'    => 'users',
                'entity_id'      => $id,
                'entity_label'   => $user['username'],
                'old_values'     => ['is_active' => $user['is_active']],
                'new_values'     => ['is_active' => $newStatus],
            ]);

            return $newStatus;
        });
    }

    public function unlockAccount(int $id): void
    {
        $user = $this->userModel->find($id);
        if (!$user) {
            throw new DomainException('Data pengguna tidak ditemukan.', 'VAL-004', 404);
        }

        $this->runInTransaction(function () use ($id, $user) {
            $this->userModel->update($id, [
                'failed_login_count' => 0,
                'locked_until'       => null,
            ]);

            $this->audit->record([
                'event_category' => 'SECURITY',
                'domain_code'    => 'SYS',
                'action'         => 'UPDATE',
                'entity_type'    => 'users',
                'entity_id'      => $id,
                'entity_label'   => $user['username'],
                'payload'        => ['event' => 'ADMIN_UNLOCK_ACCOUNT'],
            ]);
        });
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 't', 'true', 'y', 'yes', 'on'], true);
    }
}

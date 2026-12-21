<?php

declare(strict_types=1);

namespace App\Models\Core;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'full_name',
        'username',
        'email',
        'password_hash',
        'role_id',
        'is_active',
        'pin_hash',
        'pin_set_at',
        'totp_secret_encrypted',
        'totp_enabled_at',
        'totp_last_used_timestep',
        'first_login_completed_at',
        'mfa_enabled',
        'failed_login_count',
        'locked_until',
        'last_login_at',
        'active_session_token',
        'active_session_updated_at',
        'auto_logout_enabled',
    ];

    public function findByUsernameOrEmail(string $identity): ?array
    {
        $identity = strtolower(trim($identity));

        $user = $this->db->table('users u')
            ->select('u.*, r.code AS role_code, r.name AS role_name')
            ->join('roles r', 'r.id = u.role_id')
            ->groupStart()
                ->where('LOWER(u.username)', $identity)
                ->orWhere('LOWER(u.email)', $identity)
            ->groupEnd()
            ->get()
            ->getRowArray();

        return $user ?: null;
    }

    public function findWithRole(int $userId): ?array
    {
        $user = $this->db->table('users u')
            ->select('u.*, r.code AS role_code, r.name AS role_name')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.id', $userId)
            ->get()
            ->getRowArray();

        return $user ?: null;
    }
}

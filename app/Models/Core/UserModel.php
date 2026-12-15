<?php

namespace Modules\Core\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table         = 'users';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $allowedFields = [
        'full_name',
        'username',
        'email',
        'password_hash',
        'role_id',
        'is_active',
        'pin_hash',
        'pin_set_at',
        'first_login_completed_at',
        'mfa_enabled',
        'failed_login_count',
        'locked_until',
        'last_login_at',
    ];
}

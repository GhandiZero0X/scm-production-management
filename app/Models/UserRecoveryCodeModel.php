<?php

namespace App\Models;

use CodeIgniter\Model;

class UserRecoveryCodeModel extends Model
{
    protected $table            = 'user_recovery_codes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['user_id', 'code_hash', 'used_at'];
    protected $useTimestamps    = false;
}

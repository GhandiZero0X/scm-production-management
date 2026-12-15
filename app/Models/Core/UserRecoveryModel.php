<?php

namespace Modules\Core\Models;

use CodeIgniter\Model;

class UserRecoveryCodeModel extends Model
{
    protected $table         = 'user_recovery_codes';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;

    protected $allowedFields = [
        'user_id',
        'code_hash',
        'used_at',
    ];
}

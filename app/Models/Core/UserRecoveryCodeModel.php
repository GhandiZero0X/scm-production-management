<?php

declare(strict_types=1);

namespace App\Models\Core;

use CodeIgniter\Model;

class UserRecoveryCodeModel extends Model
{
    protected $table            = 'user_recovery_codes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'user_id',
        'code_hash',
        'used_at',
        'created_at',
    ];
}

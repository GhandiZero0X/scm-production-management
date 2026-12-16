<?php

declare(strict_types=1);

namespace App\Models\Core;

use CodeIgniter\Model;

class UserAuthTokenModel extends Model
{
    protected $table            = 'user_auth_tokens';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'user_id',
        'token_type',
        'token_hash',
        'expires_at',
        'used_at',
        'revoked_at',
        'created_at',
    ];
}

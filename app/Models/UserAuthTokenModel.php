<?php

namespace App\Models;

use CodeIgniter\Model;

class UserAuthTokenModel extends Model
{
    protected $table            = 'user_auth_tokens';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['user_id', 'token_type', 'token_hash', 'expires_at', 'used_at', 'revoked_at'];
    protected $useTimestamps    = false;
}

<?php

declare(strict_types=1);

namespace App\Models\Core;

use CodeIgniter\Model;

class EmailOtpModel extends Model
{
    protected $table            = 'email_otp_codes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'user_id',
        'otp_hash',
        'expires_at',
        'used_at',
        'created_at',
    ];
}

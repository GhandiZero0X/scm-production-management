<?php

namespace App\Models;

use CodeIgniter\Model;

class EmailOtpModel extends Model
{
    protected $table            = 'email_otp_codes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['user_id', 'otp_hash', 'expires_at', 'used_at'];
    protected $useTimestamps    = false;
}

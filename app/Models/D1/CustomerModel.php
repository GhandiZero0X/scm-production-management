<?php

declare(strict_types=1);

namespace App\Models\D1;

use CodeIgniter\Model;

class CustomerModel extends Model
{
    protected $table            = 'customers';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'code',
        'name',
        'contact_info',
        'shipping_address',
        'credit_limit',
        'payment_term_days',
        'temp_credit_limit',
        'temp_limit_start',
        'temp_limit_end',
        'temp_limit_reason',
        'temp_limit_set_by',
        'temp_limit_set_at',
        'is_active',
    ];
}

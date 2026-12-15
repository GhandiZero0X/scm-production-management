<?php

declare(strict_types=1);

namespace App\Models\D2;

use CodeIgniter\Model;

class WarehouseLocationModel extends Model
{
    protected $table            = 'warehouse_locations';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'warehouse_id',
        'code',
        'name',
        'is_active',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
}

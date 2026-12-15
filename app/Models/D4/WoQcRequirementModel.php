<?php

declare(strict_types=1);

namespace App\Models\D4;

use CodeIgniter\Model;

class WoQcRequirementModel extends Model
{
    protected $table            = 'wo_qc_requirements';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'work_order_id',
        'item_id',
        'qty_required',
        'created_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
}

<?php

declare(strict_types=1);

namespace App\Models\D3;

use CodeIgniter\Model;

class ProResultModel extends Model
{
    protected $table            = 'pro_results';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['pro_id', 'qty_produced', 'status', 'total_hpp_snapshot', 'hpp_per_unit_snapshot', 'shelf_life_months_snapshot', 'expired_date', 'created_by', 'qty_good', 'qty_reject', 'qty_rework', 'variance_reason'];
    protected $useTimestamps    = false;
}

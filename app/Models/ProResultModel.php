<?php

namespace App\Models;

use CodeIgniter\Model;

class ProResultModel extends Model
{
    protected $table            = 'pro_results';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['pro_id', 'qty_produced', 'status', 'total_hpp_snapshot', 'hpp_per_unit_snapshot', 'created_by'];
    protected $useTimestamps    = false;
}

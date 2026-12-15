<?php

namespace App\Models;

use CodeIgniter\Model;

class BomLevelModel extends Model
{
    protected $table            = 'bom_levels';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['bom_header_id', 'level_no', 'level_name', 'overhead_utility_rate'];
    protected $useTimestamps    = false;
}

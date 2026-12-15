<?php

namespace App\Models;

use CodeIgniter\Model;

class ItemStandardCostModel extends Model
{
    protected $table            = 'item_standard_costs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['item_id', 'standard_cost', 'effective_date', 'is_active', 'created_by', 'updated_by'];
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class BomItemModel extends Model
{
    protected $table            = 'bom_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['bom_level_id', 'item_id', 'qty_per_unit'];
    protected $useTimestamps    = false;
}

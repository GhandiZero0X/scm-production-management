<?php

namespace App\Models;

use CodeIgniter\Model;

class BomHeaderModel extends Model
{
    protected $table            = 'bom_headers';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['item_fg_id', 'version', 'is_active', 'notes', 'created_by', 'updated_by'];
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
}

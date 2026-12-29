<?php

declare(strict_types=1);

namespace App\Models\Core;

use CodeIgniter\Model;

class ItemModel extends Model
{
    protected $table            = 'items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'code',
        'name',
        'item_type',
        'unit_id',
        'net_weight_grams',
        'shelf_life_months',
        'is_active',
    ];
}

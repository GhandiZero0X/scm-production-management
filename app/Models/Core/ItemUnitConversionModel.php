<?php

declare(strict_types=1);

namespace App\Models\Core;

use CodeIgniter\Model;

class ItemUnitConversionModel extends Model
{
    protected $table            = 'item_unit_conversions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'item_id',
        'unit_id',
        'conversion_factor',
        'is_default_sales',
        'is_active',
    ];
}

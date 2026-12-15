<?php

declare(strict_types=1);

namespace App\Models\D2;

use CodeIgniter\Model;

class SpbbItemModel extends Model
{
    protected $table            = 'spbb_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'spbb_id',
        'item_id',
        'batch_id',
        'source_location_id',
        'dest_location_id',
        'qty_requested',
        'qty_issued',
        'standard_cost_snapshot',
    ];

    protected $useTimestamps = false;
}

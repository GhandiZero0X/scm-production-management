<?php

declare(strict_types=1);

namespace App\Models\D2;

use CodeIgniter\Model;

class DoDispatchAllocationModel extends Model
{
    protected $table            = 'do_dispatch_allocations';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'delivery_order_id',
        'delivery_order_item_id',
        'item_id',
        'warehouse_id',
        'location_id',
        'batch_id',
        'sales_order_id',
        'qty_picked',
        'dispatched_by',
        'dispatched_at',
    ];

    protected $useTimestamps = false;
}

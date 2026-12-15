<?php

declare(strict_types=1);

namespace App\Models\D4;

use CodeIgniter\Model;

class DeliveryOrderItemModel extends Model
{
    protected $table            = 'delivery_order_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'delivery_order_id',
        'sales_order_item_id',
        'item_id',
        'unit_id',
        'conversion_factor_snapshot',
        'qty_delivered',
        'qty_delivered_base',
    ];

    protected $useTimestamps = false;
}

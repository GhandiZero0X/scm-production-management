<?php

declare(strict_types=1);

namespace App\Models\D1;

use CodeIgniter\Model;

class SalesReturnItemModel extends Model
{
    protected $table            = 'sales_return_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'sales_return_id',
        'delivery_order_item_id',
        'sales_order_item_id',
        'item_id',
        'unit_id',
        'conversion_factor_snapshot',
        'qty_return',
        'qty_return_base',
        'exceeds_qty_limit',
        'below_min_order_qty',
        'qty_received_defect',
        'qty_received_defect_base',
        'qty_replaced',
        'qty_replaced_base',
    ];
    protected $useTimestamps    = false;
}

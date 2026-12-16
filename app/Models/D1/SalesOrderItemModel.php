<?php

declare(strict_types=1);

namespace App\Models\D1;

use CodeIgniter\Model;

class SalesOrderItemModel extends Model
{
    protected $table            = 'sales_order_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'sales_order_id',
        'item_id',
        'unit_id',
        'conversion_factor_snapshot',
        'qty_ordered',
        'qty_ordered_base',
        'qty_delivered',
        'qty_delivered_base',
        'base_unit_price',
        'standard_margin_pct_snapshot',
        'tiered_discount_amount',
        'auto_cap_adjustment',
        'net_unit_price',
        'subtotal_net',
        'estimated_hpp_unit_snapshot',
        'floor_price_snapshot',
        'hpp_zone',
        'selling_price_id',
        'discount_scheme_id',
        'reject_price_scheme_id',
    ];
}

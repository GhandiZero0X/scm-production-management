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
        'hpp_unit_snapshot',
        'margin_pct_snapshot',
        'floor_price_unit_snapshot',
        'normal_price_unit_snapshot',
        'discount_tier_amount',
        'discount_autocap_adjustment',
        'discount_final_amount',
        'net_unit_price',
        'line_subtotal_gross',
        'line_subtotal_net',
        'item_zone',
        'discount_breakdown_json',
    ];
}

<?php

declare(strict_types=1);

namespace App\Models\D1;

use CodeIgniter\Model;

class SalesOrderModel extends Model
{
    protected $table            = 'sales_orders';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'so_number',
        'so_type',
        'customer_id',
        'shipping_address',
        'order_date',
        'status',
        'hpp_zone_status',
        'subtotal_amount',
        'discount_amount',
        'total_amount',
        'notes',
        'revision_notes',
        'created_by',
        'submitted_at',
        'approved_by',
        'approved_at',
    ];
}

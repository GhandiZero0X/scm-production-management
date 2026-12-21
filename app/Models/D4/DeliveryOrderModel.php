<?php

declare(strict_types=1);

namespace App\Models\D4;

use CodeIgniter\Model;

class DeliveryOrderModel extends Model
{
    protected $table            = 'delivery_orders';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'do_number',
        'do_type',
        'sales_order_id',
        'sales_return_id',
        'is_billable',
        'status',
        'shipping_address',
        'delivery_notes',
        'dispatched_by',
        'dispatched_at',
        'received_at',
        'received_confirmed_by',
        'payment_status',
        'payment_due_date',
        'payment_reference',
        'paid_at',
        'paid_confirmed_by',
        'created_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
}

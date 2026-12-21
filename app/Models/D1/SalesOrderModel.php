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
        'so_date',
        'status',
        'hpp_zone',
        'gross_amount',
        'total_discount_amount',
        'net_amount',
        'revision_notes',
        'approval_level',
        'approval_reasons',
        'non_profit_reason',
        'non_profit_notes',
        'credit_limit_snapshot',
        'credit_exposure_snapshot',
        'arrears_amount_snapshot',
        'required_guarantee_amount',
        'settlement_option',
        'guarantee_type',
        'guarantee_value',
        'guarantee_doc_number',
        'guarantee_due_date',
        'guarantee_status',
        'guarantee_notes',
        'created_by',
        'approved_by',
        'approved_at',
    ];
}

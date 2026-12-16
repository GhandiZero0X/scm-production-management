<?php

declare(strict_types=1);

namespace App\Models\D2;

use CodeIgniter\Model;

class IrReceiptItemModel extends Model
{
    protected $table            = 'ir_receipt_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'ir_receipt_id',
        'item_id',
        'qc_category',
        'sales_order_id',
        'warehouse_id',
        'location_id',
        'batch_id',
        'qty_received',
        'expired_date',
    ];

    protected $useTimestamps = false;
}

<?php

declare(strict_types=1);

namespace App\Models\D2;

use CodeIgniter\Model;

class ReturnReceiptItemModel extends Model
{
    protected $table            = 'return_receipt_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'return_receipt_id',
        'sales_return_item_id',
        'item_id',
        'location_id',
        'source_batch_id',
        'batch_id',
        'qty_received',
        'expired_date',
    ];

    protected $useTimestamps = false;
}

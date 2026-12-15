<?php

declare(strict_types=1);

namespace App\Models\D2;

use CodeIgniter\Model;

class StockBalanceModel extends Model
{
    protected $table            = 'stock_balances';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'item_id',
        'warehouse_id',
        'location_id',
        'batch_id',
        'sales_order_id',
        'qty_on_hand',
        'updated_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = '';
    protected $updatedField  = 'updated_at';
}

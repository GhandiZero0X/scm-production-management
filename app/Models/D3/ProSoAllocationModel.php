<?php

declare(strict_types=1);

namespace App\Models\D3;

use CodeIgniter\Model;

class ProSoAllocationModel extends Model
{
    protected $table            = 'pro_so_allocations';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['pro_id', 'sales_order_id', 'sales_order_item_id', 'sales_return_id', 'priority_order', 'qty_allocated', 'qty_fulfilled'];
    protected $useTimestamps    = false;
}

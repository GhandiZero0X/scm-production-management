<?php

declare(strict_types=1);

namespace App\Models\D3;

use CodeIgniter\Model;

class ProductionOrderModel extends Model
{
    protected $table            = 'production_orders';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['pro_number', 'pro_type', 'item_fg_id', 'bom_header_id', 'qty_target', 'status', 'total_hpp_material', 'total_hpp_overhead', 'total_hpp_spbb_lanjutan', 'total_hpp_leftover_deduction', 'total_hpp', 'hpp_per_unit', 'created_by', 'batch_number', 'batch_started_at'];
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
}

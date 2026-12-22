<?php

declare(strict_types=1);

namespace App\Models\D3;

use CodeIgniter\Model;

class WorkOrderModel extends Model
{
    protected $table            = 'work_orders';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['pro_id', 'wo_number', 'wo_type', 'level_name', 'status', 'qc_status', 'qty_target', 'qty_output', 'overhead_rate_snapshot', 'hpp_material_snapshot', 'hpp_overhead_snapshot', 'hpp_level_total', 'started_at', 'completed_at', 'operator_name', 'execution_notes', 'released_by', 'released_at', 'qty_good', 'qty_reject', 'qty_rework', 'variance_reason', 'output_uom', 'output_item_name'];
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
}

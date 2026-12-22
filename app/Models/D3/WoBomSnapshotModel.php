<?php

declare(strict_types=1);

namespace App\Models\D3;

use CodeIgniter\Model;

class WoBomSnapshotModel extends Model
{
    protected $table            = 'wo_bom_snapshots';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['work_order_id', 'item_id', 'item_type_snapshot', 'item_standard_cost_id', 'qty_per_unit_snapshot', 'qty_required', 'qty_from_wh_prod', 'qty_leftover', 'meter_start', 'meter_end', 'qty_consumed', 'standard_cost_snapshot', 'subtotal_cost', 'qty_recipe', 'qty_reserve', 'qty_reserve_used'];
    protected $useTimestamps    = false;
}

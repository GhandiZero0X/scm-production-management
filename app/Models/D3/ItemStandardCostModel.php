<?php

declare(strict_types=1);

namespace App\Models\D3;

use CodeIgniter\Model;

class ItemStandardCostModel extends Model
{
    protected $table            = 'item_standard_costs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['item_id', 'standard_cost', 'effective_date', 'is_active', 'created_by', 'updated_by'];
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    public function activeWithItem(): array
    {
        return $this->select('item_standard_costs.*, items.code AS item_code, items.name AS item_name, items.item_type, units.code AS unit_code, units.name AS unit_name')
            ->join('items', 'items.id = item_standard_costs.item_id')
            ->join('units', 'units.id = items.unit_id')
            ->where('item_standard_costs.is_active', true)
            ->whereIn('items.item_type', ['RM', 'JASA'])
            ->orderBy('items.item_type')
            ->orderBy('items.code')
            ->findAll();
    }
}

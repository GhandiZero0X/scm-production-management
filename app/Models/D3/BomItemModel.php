<?php

declare(strict_types=1);

namespace App\Models\D3;

use CodeIgniter\Model;

class BomItemModel extends Model
{
    protected $table            = 'bom_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['bom_level_id', 'item_id', 'qty_per_unit'];
    protected $useTimestamps    = false;

    public function forBomLevel(int $bomLevelId): array
    {
        return $this->select('bom_items.*, items.code AS item_code, items.name AS item_name, items.item_type')
            ->join('items', 'items.id = bom_items.item_id')
            ->where('bom_items.bom_level_id', $bomLevelId)
            ->orderBy('items.code')
            ->findAll();
    }
}

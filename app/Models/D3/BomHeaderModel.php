<?php

declare(strict_types=1);

namespace App\Models\D3;

use CodeIgniter\Model;

class BomHeaderModel extends Model
{
    protected $table            = 'bom_headers';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['item_fg_id', 'version', 'is_active', 'notes', 'created_by', 'updated_by'];
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    public function activeWithFinishedItem(): array
    {
        return $this->select('bom_headers.*, items.code AS item_code, items.name AS item_name')
            ->join('items', 'items.id = bom_headers.item_fg_id')
            ->where('bom_headers.is_active', true)
            ->orderBy('items.code')
            ->findAll();
    }
}

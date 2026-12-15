<?php

declare(strict_types=1);

namespace App\Models\D3;

use CodeIgniter\Model;

class BomLevelModel extends Model
{
    protected $table            = 'bom_levels';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['bom_header_id', 'level_no', 'level_name', 'overhead_utility_rate'];
    protected $useTimestamps    = false;
    protected $validationRules  = [
        'level_no' => 'required|in_list[1,2,3,4]',
        'overhead_utility_rate' => 'permit_empty|numeric|greater_than_equal_to[0]',
    ];

    public function forBomHeader(int $bomHeaderId): array
    {
        return $this->where('bom_header_id', $bomHeaderId)
            ->orderBy('level_no')
            ->findAll();
    }
}

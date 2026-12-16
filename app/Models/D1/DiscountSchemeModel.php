<?php

declare(strict_types=1);

namespace App\Models\D1;

use CodeIgniter\Model;

class DiscountSchemeModel extends Model
{
    protected $table            = 'discount_schemes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'name',
        'item_id',
        'method',
        'min_margin_pct',
        'danger_zone_action',
        'tiers',
        'is_active',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * @return list<array<string, mixed>>
     */
    public function findActiveForItem(int $itemId): array
    {
        return $this->where('is_active', true)
            ->groupStart()
                ->where('item_id', $itemId)
                ->orWhere('item_id', null)
            ->groupEnd()
            ->orderBy('item_id', 'DESC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }
}

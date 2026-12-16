<?php

declare(strict_types=1);

namespace App\Models\D1;

use CodeIgniter\Model;

class ItemSellingPriceModel extends Model
{
    protected $table            = 'item_selling_prices';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'item_id',
        'standard_margin_pct',
        'effective_date',
        'is_active',
        'created_by',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * @return array<string, mixed>|null
     */
    public function findActiveByItemId(int $itemId): ?array
    {
        $row = $this->where('item_id', $itemId)
            ->where('is_active', true)
            ->first();

        return is_array($row) ? $row : null;
    }
}

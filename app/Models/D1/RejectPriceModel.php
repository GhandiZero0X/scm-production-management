<?php

declare(strict_types=1);

namespace App\Models\D1;

use CodeIgniter\Model;

class RejectPriceModel extends Model
{
    protected $table            = 'reject_price_schemes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'item_id',
        'reject_price',
        'is_active',
    ];
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    /**
     * Mengambil daftar harga khusus Reject aktif per item FG (per 1 satuan dasar PCS).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getActiveCatalog(): array
    {
        return $this->db->table('reject_price_schemes rps')
            ->select('rps.id, rps.item_id, rps.reject_price, i.code AS item_code, i.name AS item_name')
            ->join('items i', 'i.id = rps.item_id', 'inner')
            ->where('rps.is_active', true)
            ->where('i.item_type', 'FG')
            ->where('i.is_active', true)
            ->orderBy('i.code', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActiveByItemId(int $itemId): ?array
    {
        $row = $this->where('item_id', $itemId)
            ->where('is_active', true)
            ->orderBy('id', 'DESC')
            ->first();

        return is_array($row) ? $row : null;
    }
}

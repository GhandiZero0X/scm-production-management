<?php

declare(strict_types=1);

namespace App\Models\D2;

use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Model;

class StockLedgerModel extends Model
{
    protected $table            = 'stock_ledger';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'movement_type',
        'item_id',
        'warehouse_id',
        'location_id',
        'batch_id',
        'sales_order_id',
        'qty_change',
        'reference_type',
        'reference_id',
        'reference_number',
        'notes',
        'created_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = '';

    public function update($id = null, $data = null): bool
    {
        throw DomainValidationException::forbidden(
            'VAL-003',
            'Operasi ditolak: Stock Ledger bersifat append-only dan tidak dapat diubah atau dihapus.'
        );
    }

    public function delete($id = null, bool $purge = false)
    {
        throw DomainValidationException::forbidden(
            'VAL-003',
            'Operasi ditolak: Stock Ledger bersifat append-only dan tidak dapat diubah atau dihapus.'
        );
    }
}

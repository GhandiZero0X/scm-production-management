<?php

declare(strict_types=1);

namespace App\Models\D2;

use CodeIgniter\Model;

class RmReceivingItemModel extends Model
{
    protected $table            = 'rm_receiving_items';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'rm_receiving_id',
        'item_id',
        'location_id',
        'batch_id',
        'qty_received',
        'expired_date',
    ];

    protected $useTimestamps = false;
}

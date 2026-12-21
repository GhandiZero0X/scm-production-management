<?php

declare(strict_types=1);

namespace App\Models\D2;

use CodeIgniter\Model;

class RmReceivingModel extends Model
{
    protected $table            = 'rm_receivings';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'receiving_number',
        'supplier_type',
        'supplier_doc_ref',
        'receipt_date',
        'warehouse_id',
        'notes',
        'idempotency_key',
        'created_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = '';
}

<?php

declare(strict_types=1);

namespace App\Models\D2;

use CodeIgniter\Model;

class IrReceiptModel extends Model
{
    protected $table            = 'ir_receipts';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'ir_receipt_number',
        'inspection_report_id',
        'hold_resolution_id',
        'receipt_date',
        'idempotency_key',
        'posted_by',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = '';
}

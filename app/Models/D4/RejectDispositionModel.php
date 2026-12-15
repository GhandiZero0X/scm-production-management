<?php

declare(strict_types=1);

namespace App\Models\D4;

use CodeIgniter\Model;

class RejectDispositionModel extends Model
{
    protected $table            = 'reject_dispositions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'inspection_report_id',
        'return_inspection_id',
        'batch_id',
        'item_id',
        'qty_disposed',
        'disposition_type',
        'disposition_notes',
        'decided_by',
        'decided_at',
    ];

    protected $useTimestamps = false;
}

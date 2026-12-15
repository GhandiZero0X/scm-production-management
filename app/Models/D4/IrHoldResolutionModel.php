<?php

declare(strict_types=1);

namespace App\Models\D4;

use CodeIgniter\Model;

class IrHoldResolutionModel extends Model
{
    protected $table            = 'ir_hold_resolutions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'inspection_report_id',
        'resolution_type',
        'qty_resolved',
        'notes',
        'resolved_by',
        'resolved_at',
    ];

    protected $useTimestamps = false;
}

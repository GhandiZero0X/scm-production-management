<?php

declare(strict_types=1);

namespace App\Models\D4;

use CodeIgniter\Model;

class InspectionReportModel extends Model
{
    protected $table            = 'inspection_reports';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'ir_number',
        'pro_result_id',
        'qty_inspected',
        'qty_accepted',
        'qty_hold',
        'hold_notes',
        'qty_rejected',
        'qty_hold_remaining',
        'status',
        'inspector_id',
        'inspected_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
}

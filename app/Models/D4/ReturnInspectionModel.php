<?php

declare(strict_types=1);

namespace App\Models\D4;

use CodeIgniter\Model;

class ReturnInspectionModel extends Model
{
    protected $table            = 'return_inspections';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'ir_return_number',
        'sales_return_id',
        'return_receipt_id',
        'seal_integrity',
        'net_weight_gram',
        'net_weight_status',
        'packaging_gas_integrity',
        'defect_classification',
        'physical_condition_notes',
        'inspector_id',
        'inspected_at',
        'created_at',
    ];

    protected $useTimestamps = false;
}

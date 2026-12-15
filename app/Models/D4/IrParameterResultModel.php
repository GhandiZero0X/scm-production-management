<?php

declare(strict_types=1);

namespace App\Models\D4;

use CodeIgniter\Model;

class IrParameterResultModel extends Model
{
    protected $table            = 'ir_parameter_results';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'inspection_report_id',
        'qc_parameter_id',
        'measured_value',
        'result_label',
        'is_passed',
        'notes',
    ];

    protected $useTimestamps = false;
}

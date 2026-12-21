<?php

declare(strict_types=1);

namespace App\Models\D1;

use CodeIgniter\Model;

class SalesReturnModel extends Model
{
    protected $table            = 'sales_returns';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'return_number',
        'delivery_order_id',
        'sales_order_id',
        'status',
        'do_received_at_snapshot',
        'submitted_at',
        'claim_notes',
        'exception_notes',
        'ir_evidence_id',
        'qc_verification_notes',
        'qc_verified_by',
        'qc_verified_at',
        'approved_by',
        'approved_at',
        'created_by',
    ];
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
}

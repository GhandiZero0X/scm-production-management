<?php

declare(strict_types=1);

namespace App\Models\D2;

use CodeIgniter\Model;

class SpbbDocumentModel extends Model
{
    protected $table            = 'spbb_documents';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'spbb_number',
        'spbb_type',
        'pro_id',
        'wo_id',
        'parent_spbb_id',
        'status',
        'request_notes',
        'idempotency_key',
        'requested_by',
        'posted_by',
        'posted_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
}

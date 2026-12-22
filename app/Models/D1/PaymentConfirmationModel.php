<?php

declare(strict_types=1);

namespace App\Models\D1;

use CodeIgniter\Model;

class PaymentConfirmationModel extends Model
{
    protected $table            = 'payment_confirmations';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'customer_id',
        'sales_order_id',
        'delivery_order_id',
        'payment_type',
        'payment_method',
        'amount',
        'payment_date',
        'payment_reference',
        'proof_path',
        'proof_original_name',
        'proof_mime_type',
        'proof_size_bytes',
        'status',
        'notes',
        'confirmed_by',
        'confirmed_at',
        'refunded_by',
        'refunded_at',
        'refund_notes',
    ];
}

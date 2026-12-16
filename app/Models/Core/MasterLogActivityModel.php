<?php

declare(strict_types=1);

namespace App\Models\Core;

use CodeIgniter\Model;
use Modules\Core\Exceptions\DomainValidationException;

class MasterLogActivityModel extends Model
{
    protected $table            = 'master_log_activities';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'event_category',
        'domain_code',
        'action',
        'status',
        'entity_type',
        'entity_id',
        'entity_label',
        'document_number',
        'parent_spbb_id',
        'old_values',
        'new_values',
        'payload',
        'source',
        'user_id',
        'actor_username',
        'role_code',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    public function update($id = null, $data = null): bool
    {
        throw DomainValidationException::forbidden(
            'VAL-122',
            'Operasi ditolak: Master Log Activity bersifat append-only dan tidak dapat diubah atau dihapus.'
        );
    }

    public function delete($id = null, bool $purge = false)
    {
        throw DomainValidationException::forbidden(
            'VAL-122',
            'Operasi ditolak: Master Log Activity bersifat append-only dan tidak dapat diubah atau dihapus.'
        );
    }
}

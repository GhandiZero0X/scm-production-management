<?php

namespace App\Models;

use CodeIgniter\Model;

class MasterLogActivityModel extends Model
{
    protected $table            = 'master_log_activities';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['event_category', 'domain_code', 'action', 'status', 'entity_type', 'entity_id', 'entity_label', 'document_number', 'parent_spbb_id', 'old_values', 'new_values', 'payload', 'source', 'user_id', 'actor_username', 'role_code', 'ip_address', 'user_agent'];
    protected $useTimestamps    = false;
}

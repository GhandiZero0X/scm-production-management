<?php

namespace App\Models;

use CodeIgniter\Model;

class PermissionModel extends Model
{
    protected $table            = 'permissions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['code', 'domain_code', 'description'];
    protected $useTimestamps    = false;

    public function codesForRole(int $roleId): array
    {
        $rows = $this->db->table('permissions p')
            ->select('p.code')
            ->join('role_permissions rp', 'rp.permission_id = p.id')
            ->where('rp.role_id', $roleId)
            ->get()->getResultArray();

        return array_column($rows, 'code');
    }
}

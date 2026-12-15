<?php

declare(strict_types=1);

namespace App\Modules\D3\Repositories;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class PgPpicMasterRepository implements PpicMasterRepositoryInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function connection(): BaseConnection
    {
        return $this->db;
    }

    public function lockStandardCostsForItem(int $itemId): void
    {
        $this->db->query('SELECT id FROM items WHERE id = ? FOR UPDATE', [$itemId]);
        $this->db->query('SELECT id FROM item_standard_costs WHERE item_id = ? FOR UPDATE', [$itemId]);
    }

    public function lockStandardCost(int $id): void
    {
        $this->db->query('SELECT id FROM item_standard_costs WHERE id = ? FOR UPDATE', [$id]);
    }

    public function lockBomHeadersForProduct(int $itemFgId): void
    {
        $this->db->query('SELECT id FROM items WHERE id = ? FOR UPDATE', [$itemFgId]);
        $this->db->query('SELECT id FROM bom_headers WHERE item_fg_id = ? FOR UPDATE', [$itemFgId]);
    }

    public function lockBomHeader(int $id): void
    {
        $this->db->query('SELECT id FROM bom_headers WHERE id = ? FOR UPDATE', [$id]);
    }
}

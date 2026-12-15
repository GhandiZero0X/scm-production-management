<?php

declare(strict_types=1);

namespace App\Services\Bridge\D4;

use App\Contracts\D4\WoQcRequirementServiceInterface;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Bridge adapter for API-29 (GET /api/v1/qc/wo-requirements).
 */
class BridgeWoQcRequirementService implements WoQcRequirementServiceInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @return array<string, mixed>
     */
    public function getByWorkOrder(int $workOrderId): array
    {
        $items = $this->db->query(
            'SELECT wqr.id, wqr.work_order_id, wqr.item_id, i.code AS item_code,
                    i.name AS item_name, i.item_type, u.code AS unit_code, wqr.qty_required
             FROM wo_qc_requirements wqr
             INNER JOIN items i ON i.id = wqr.item_id
             INNER JOIN units u ON u.id = i.unit_id
             WHERE wqr.work_order_id = ?
             ORDER BY wqr.id ASC',
            [$workOrderId]
        )->getResultArray();

        return [
            'work_order_id' => $workOrderId,
            'requirements'  => $items,
        ];
    }
}

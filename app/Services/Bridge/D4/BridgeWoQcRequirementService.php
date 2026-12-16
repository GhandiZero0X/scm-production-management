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

        $normalized = array_map(static function (array $r): array {
            $id       = (int) $r['id'];
            $unitCode = (string) $r['unit_code'];

            return [
                'wo_qc_requirement_id' => $id,
                'id'                   => $id,
                'work_order_id'        => (int) $r['work_order_id'],
                'item_id'              => (int) $r['item_id'],
                'item_code'            => (string) $r['item_code'],
                'item_name'            => (string) $r['item_name'],
                'item_type'            => (string) $r['item_type'],
                'unit_code'            => $unitCode,
                'unit_base'            => $unitCode,
                'qty_required'         => bcadd((string) $r['qty_required'], '0', 4),
            ];
        }, $items);

        return [
            'work_order_id' => $workOrderId,
            'items'         => $normalized,
            'requirements'  => $normalized,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Bridge\D3;

use App\Contracts\D3\ProResultQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Bridge adapter for API-26 (GET /api/v1/production/pro-results).
 */
class BridgeProResultQueryService implements ProResultQueryServiceInterface
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @param array<string, mixed> $filter
     *
     * @return list<array<string, mixed>>
     */
    public function listPendingQc(array $filter = []): array
    {
        $status   = trim((string) ($filter['status'] ?? 'Pending QC'));
        $limit    = min(100, max(1, (int) ($filter['limit'] ?? 50)));

        return $this->db->query(
            'SELECT pr.id, pr.pro_id, po.pro_number, po.item_fg_id AS item_id, i.code AS item_code, i.name AS item_name,
                    pr.qty_produced, pr.status, pr.total_hpp_snapshot, pr.hpp_per_unit_snapshot, pr.created_at
             FROM pro_results pr
             INNER JOIN production_orders po ON po.id = pr.pro_id
             INNER JOIN items i ON i.id = po.item_fg_id
             WHERE pr.status = ?
             ORDER BY pr.id DESC
             LIMIT ?',
            [$status, $limit]
        )->getResultArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function getById(int $proResultId): array
    {
        $row = $this->db->query(
            'SELECT pr.id, pr.pro_id, po.pro_number, po.item_fg_id AS item_id, i.code AS item_code, i.name AS item_name,
                    pr.qty_produced, pr.status, pr.total_hpp_snapshot, pr.hpp_per_unit_snapshot, pr.created_at
             FROM pro_results pr
             INNER JOIN production_orders po ON po.id = pr.pro_id
             INNER JOIN items i ON i.id = po.item_fg_id
             WHERE pr.id = ?
             LIMIT 1',
            [$proResultId]
        )->getRowArray();

        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', 'Hasil PRO tidak ditemukan.');
        }

        return $row;
    }
}

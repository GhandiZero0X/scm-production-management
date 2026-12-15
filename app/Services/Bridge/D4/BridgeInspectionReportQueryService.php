<?php

declare(strict_types=1);

namespace App\Services\Bridge\D4;

use App\Contracts\D4\InspectionReportQueryServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Bridge adapter for API-31 (GET /api/v1/qc/inspection-reports).
 */
class BridgeInspectionReportQueryService implements InspectionReportQueryServiceInterface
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
    public function listOrGetEvidence(array $filter = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (! empty($filter['status'])) {
            $where[]  = 'ir.status = ?';
            $params[] = trim((string) $filter['status']);
        }

        if (! empty($filter['pro_result_id'])) {
            $where[]  = 'ir.pro_result_id = ?';
            $params[] = (int) $filter['pro_result_id'];
        }

        $limit    = min(100, max(1, (int) ($filter['limit'] ?? 50)));
        $whereSql = implode(' AND ', $where);

        return $this->db->query(
            "SELECT ir.id, ir.ir_number, ir.pro_result_id, ir.seal_integrity,
                    ir.net_weight_gram, ir.net_weight_status, ir.packaging_gas_integrity,
                    ir.qty_inspected, ir.qty_accepted, ir.qty_hold, ir.qty_rejected,
                    ir.qty_hold_remaining, ir.status, ir.inspector_id, ir.inspected_at
             FROM inspection_reports ir
             WHERE {$whereSql}
             ORDER BY ir.inspected_at DESC, ir.id DESC
             LIMIT ?",
            array_merge($params, [$limit])
        )->getResultArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function getEvidence(int $irId): array
    {
        $row = $this->db->query(
            'SELECT ir.*, pr.pro_id, po.pro_number, po.item_id
             FROM inspection_reports ir
             INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
             INNER JOIN production_orders po ON po.id = pr.pro_id
             WHERE ir.id = ?
             LIMIT 1',
            [$irId]
        )->getRowArray();

        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', 'Inspection Report tidak ditemukan.');
        }

        $row['parameters'] = $this->db->query(
            'SELECT ipr.*, qp.code AS param_code, qp.name AS param_name
             FROM ir_parameter_results ipr
             INNER JOIN qc_parameters qp ON qp.id = ipr.qc_parameter_id
             WHERE ipr.inspection_report_id = ?
             ORDER BY ipr.id ASC',
            [$irId]
        )->getResultArray();

        return $row;
    }
}

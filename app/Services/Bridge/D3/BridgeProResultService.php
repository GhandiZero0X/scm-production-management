<?php

declare(strict_types=1);

namespace App\Services\Bridge\D3;

use App\Contracts\D3\ProResultServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;

/**
 * Bridge adapter for API-27 (PATCH /api/v1/production/pro-results/{id}/status).
 */
class BridgeProResultService implements ProResultServiceInterface
{
    private BaseConnection $db;
    private AuditLogServiceInterface $auditLog;

    public function __construct(
        ?BaseConnection $db = null,
        ?AuditLogServiceInterface $auditLog = null
    ) {
        $this->db       = $db ?? Database::connect();
        $this->auditLog = $auditLog ?? Services::auditLog();
    }

    /**
     * @return array<string, mixed>
     */
    public function markInspected(int $proResultId, int $irId, ?string $idempotencyKey = null): array
    {
        if ($proResultId <= 0 || $irId <= 0) {
            throw new DomainValidationException('VAL-002', 'Parameter pro_result_id dan ir_id wajib valid.', 422);
        }

        $row = $this->db->query(
            'SELECT pr.id, pr.pro_id, po.pro_number, pr.status
             FROM pro_results pr
             INNER JOIN production_orders po ON po.id = pr.pro_id
             WHERE pr.id = ?
             LIMIT 1',
            [$proResultId]
        )->getRowArray();

        if ($row === null) {
            throw DomainValidationException::notFound('VAL-004', 'Hasil PRO tidak ditemukan.');
        }

        $currentStatus = (string) ($row['status'] ?? '');
        if ($currentStatus === 'Inspected') {
            return [
                'id'           => (int) $row['id'],
                'pro_id'       => (int) $row['pro_id'],
                'pro_number'   => (string) ($row['pro_number'] ?? ''),
                'status'       => 'Inspected',
                'ir_id'        => $irId,
                'already_done' => true,
            ];
        }

        if ($currentStatus !== 'Pending QC') {
            throw DomainValidationException::conflict('ST-001', 'Status PRO Result tidak dapat diubah ke Inspected.');
        }

        $this->db->table('pro_results')
            ->where('id', $proResultId)
            ->update(['status' => 'Inspected']);

        $this->auditLog->record([
            'event_category' => 'API',
            'domain_code'    => 'D3',
            'action'         => 'PRO_RESULT_INSPECTED',
            'status'         => 'SUCCESS',
            'entity_type'    => 'pro_results',
            'entity_id'      => $proResultId,
            'entity_label'   => (string) ($row['pro_number'] ?? ('PRO-RES-' . $proResultId)),
            'source'         => 'api',
            'payload_after'  => [
                'status'          => 'Inspected',
                'ir_id'           => $irId,
                'idempotency_key' => $idempotencyKey,
            ],
        ]);

        return [
            'id'           => (int) $row['id'],
            'pro_id'       => (int) $row['pro_id'],
            'pro_number'   => (string) ($row['pro_number'] ?? ''),
            'status'       => 'Inspected',
            'ir_id'        => $irId,
            'already_done' => false,
        ];
    }
}

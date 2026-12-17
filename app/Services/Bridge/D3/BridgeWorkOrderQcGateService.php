<?php

declare(strict_types=1);

namespace App\Services\Bridge\D3;

use App\Contracts\D3\WorkOrderQcGateServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\AuditLogService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Bridge adapter for API-22 (PATCH /api/v1/production/work-orders/{id}/qc-status).
 */
class BridgeWorkOrderQcGateService implements WorkOrderQcGateServiceInterface
{
    private BaseConnection $db;
    private AuditLogServiceInterface $auditLog;

    public function __construct(
        ?BaseConnection $db = null,
        ?AuditLogServiceInterface $auditLog = null
    ) {
        $this->db       = $db ?? Database::connect();
        $this->auditLog = $auditLog ?? new AuditLogService($this->db);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function updateQcStatus(int $woId, array $payload, ?string $idempotencyKey = null): array
    {
        $qcStatus         = strtoupper(trim((string) ($payload['qc_status'] ?? '')));
        $notes            = trim((string) ($payload['notes'] ?? ''));
        $inspectionNumber = trim((string) ($payload['inspection_number'] ?? ''));
        $inspectionId     = isset($payload['wo_qc_inspection_id']) ? (int) $payload['wo_qc_inspection_id'] : null;
        $checkSequence    = (int) ($payload['check_sequence'] ?? 1);
        $inspectorId      = (int) ($payload['inspector_id'] ?? 0);
        $actorUsername    = trim((string) ($payload['actor_username'] ?? 'qc_inspector'));
        $roleCode         = trim((string) ($payload['role_code'] ?? 'qc_inspector'));

        if (! in_array($qcStatus, ['LULUS', 'TIDAK_LULUS'], true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'qc_status harus LULUS atau TIDAK_LULUS.');
        }

        if ($qcStatus === 'TIDAK_LULUS' && $notes === '') {
            throw DomainValidationException::unprocessable(
                'VAL-137',
                'Catatan temuan QC wajib diisi apabila qc_status = TIDAK_LULUS.',
                ['notes' => ['Catatan temuan wajib diisi ketika status TIDAK LULUS.']]
            );
        }

        $nowWib = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $nowSql = $nowWib->format('Y-m-d H:i:sP');

        $managedTx = $this->db->transDepth === 0;
        if ($managedTx) {
            $this->db->transBegin();
        }

        try {
            $wo = $this->db->query(
                'SELECT wo.*, po.pro_number
                 FROM work_orders wo
                 INNER JOIN production_orders po ON po.id = wo.pro_id
                 WHERE wo.id = ?
                 FOR UPDATE OF wo',
                [$woId]
            )->getRowArray();

            if ($wo === null) {
                throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
            }

            if ((string) $wo['qc_status'] === 'LULUS') {
                throw DomainValidationException::conflict(
                    'VAL-136',
                    "Work Order {$wo['wo_number']} sudah berstatus LULUS dan bersifat final (tidak dapat diubah lagi)."
                );
            }

            $oldWoStatus   = (string) $wo['status'];
            $oldWoQcStatus = (string) $wo['qc_status'];
            $newWoStatus   = $oldWoStatus;

            if ($qcStatus === 'TIDAK_LULUS') {
                $newWoStatus = 'Rework';
            } elseif ((string) ($wo['wo_type'] ?? '') === 'QC') {
                $newWoStatus = 'Completed';
            } elseif ($oldWoStatus === 'Rework') {
                $newWoStatus = ((float) $wo['qty_output'] > 0) ? 'Completed' : 'In Progress';
            }

            $this->db->table('work_orders')
                ->where('id', $woId)
                ->update([
                    'qc_status'  => $qcStatus,
                    'status'     => $newWoStatus,
                    'updated_at' => $nowSql,
                ]);

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D4',
                'action'          => $qcStatus === 'LULUS' ? 'QC_PASS' : 'QC_FAIL',
                'status'          => 'SUCCESS',
                'entity_type'     => 'wo_qc_inspections',
                'entity_id'       => $inspectionId,
                'entity_label'    => $inspectionNumber !== '' ? $inspectionNumber : (string) $wo['wo_number'],
                'document_number' => $inspectionNumber !== '' ? $inspectionNumber : null,
                'old_values'      => [
                    'wo_status'    => $oldWoStatus,
                    'wo_qc_status' => $oldWoQcStatus,
                ],
                'new_values'      => [
                    'result_status'  => $qcStatus,
                    'check_sequence' => $checkSequence,
                    'wo_status'      => $newWoStatus,
                    'wo_qc_status'   => $qcStatus,
                ],
                'payload'         => [
                    'wo_number'     => (string) $wo['wo_number'],
                    'pro_number'    => (string) $wo['pro_number'],
                    'wo_type'       => (string) $wo['wo_type'],
                    'failed_params' => $payload['failed_params'] ?? [],
                ],
                'source'          => 'app',
                'user_id'         => $inspectorId > 0 ? $inspectorId : null,
                'actor_username'  => $actorUsername,
                'role_code'       => $roleCode,
                'ip_address'      => $payload['ip_address'] ?? null,
                'user_agent'      => $payload['user_agent'] ?? null,
            ]);

            if ($managedTx) {
                $this->db->transCommit();
            }

            return [
                'work_order_id' => $woId,
                'wo_number'     => (string) $wo['wo_number'],
                'wo_status'     => $newWoStatus,
                'qc_status'     => $qcStatus,
            ];
        } catch (Throwable $e) {
            if ($managedTx && $this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            throw $e;
        }
    }
}

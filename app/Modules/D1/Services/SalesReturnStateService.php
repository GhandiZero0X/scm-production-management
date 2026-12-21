<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\D1\SalesReturnStateServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Models\D1\SalesReturnModel;
use App\Modules\D1\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

class SalesReturnStateService implements SalesReturnStateServiceInterface
{
    /**
     * Transisi status retur yang diizinkan per status asal.
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED_TRANSITIONS = [
        'Pending QC'              => ['Verified Defect', 'Cancelled'],
        'Verified Defect'         => ['Approved', 'Cancelled'],
        'Approved'                => ['Replacement In Progress', 'Completed', 'Cancelled'],
        'Replacement In Progress' => ['Completed'],
        'Completed'               => [],
        'Cancelled'               => [],
    ];

    public function __construct(
        private readonly ?BaseConnection $db = null,
        private readonly ?SalesReturnModel $retModel = null,
        private readonly ?AuditLogServiceInterface $audit = null
    ) {}

    private function conn(): BaseConnection
    {
        return $this->db ?? Database::connect();
    }

    private function returnModel(): SalesReturnModel
    {
        return $this->retModel ?? new SalesReturnModel();
    }

    private function auditService(): AuditLogServiceInterface
    {
        return $this->audit ?? \Config\Services::auditLog();
    }

    /**
     * API-07: Memperbarui status dokumen Retur Penjualan (RET) secara idempotent.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateStatus(int $retId, array $payload, ?string $idempotencyKey = null): array
    {
        if ($retId <= 0) {
            throw DomainValidationException::badRequest('VAL-400', 'ID dokumen retur tidak valid.');
        }

        $targetStatus = trim((string) ($payload['status'] ?? $payload['target_status'] ?? ''));
        if ($targetStatus === '') {
            throw DomainValidationException::unprocessable('VAL-400', 'Field status wajib diisi.');
        }

        $db      = $this->conn();
        $idemKey = trim((string) ($idempotencyKey ?? ''));

        $db->transBegin();

        try {
            if ($idemKey !== '') {
                $existingLog = $db->table('master_log_activities')
                    ->where('entity_type', 'sales_returns')
                    ->where('entity_id', $retId)
                    ->where('CAST(payload AS TEXT) LIKE', '%' . $db->escapeLikeString($idemKey) . '%')
                    ->orderBy('id', 'DESC')
                    ->get()
                    ->getRowArray();

                if ($existingLog !== null) {
                    $currentRet = $db->table('sales_returns')->where('id', $retId)->get()->getRowArray();
                    $db->transCommit();

                    return [
                        'sales_return_id' => $retId,
                        'return_number'   => (string) ($currentRet['return_number'] ?? ''),
                        'status'          => (string) ($currentRet['status'] ?? $targetStatus),
                        'idempotent'      => true,
                    ];
                }
            }

            $ret = $db->query('SELECT * FROM sales_returns WHERE id = ? FOR UPDATE', [$retId])->getRowArray();
            if ($ret === null) {
                throw DomainValidationException::notFound('Dokumen Retur Penjualan tidak ditemukan.');
            }

            $currentStatus = (string) ($ret['status'] ?? '');
            $itemsProgress = is_array($payload['items_progress'] ?? null) ? $payload['items_progress'] : [];
            if ($currentStatus === $targetStatus && $itemsProgress === []) {
                throw DomainValidationException::conflict(
                    'VAL-054',
                    "RET ini sudah berstatus '{$currentStatus}' dan tidak dapat diubah ke status yang sama."
                );
            }

            $allowedNext = self::ALLOWED_TRANSITIONS[$currentStatus] ?? [];
            if ($currentStatus !== $targetStatus && ! in_array($targetStatus, $allowedNext, true)) {
                throw DomainValidationException::unprocessable(
                    'VAL-053',
                    "Transisi status retur dari '{$currentStatus}' ke '{$targetStatus}' tidak diizinkan."
                );
            }

            $now     = \App\Libraries\AppClock::dbNowWib();
            $actorId = isset($payload['actor_id']) && (int) $payload['actor_id'] > 0
                ? (int) $payload['actor_id']
                : (int) (session('user_id') ?? 0);

            $updateData = [
                'updated_at' => $now,
            ];

            if ($targetStatus === 'Verified Defect') {
                $updateData['status']                = 'Verified Defect';
                $updateData['qc_verified_at']        = $now;
                $updateData['qc_verification_notes'] = isset($payload['qc_verification_notes'])
                    ? (trim((string) $payload['qc_verification_notes']) ?: null)
                    : ($ret['qc_verification_notes'] ?? null);
                if ($actorId > 0) {
                    $updateData['qc_verified_by'] = $actorId;
                }
                if (isset($payload['ir_evidence_id']) && (int) $payload['ir_evidence_id'] > 0) {
                    $updateData['ir_evidence_id'] = (int) $payload['ir_evidence_id'];
                }
                $auditAction = 'VERIFY_QC';
            } elseif ($targetStatus === 'Approved') {
                if ($currentStatus !== 'Verified Defect') {
                    throw DomainValidationException::unprocessable(
                        'VAL-053',
                        'RET belum berstatus Verified Defect sehingga belum dapat disetujui.'
                    );
                }
                $updateData['status'] = 'Approved';
                $updateData['approved_at'] = $now;
                if ($actorId > 0) {
                    $updateData['approved_by'] = $actorId;
                }
                $auditAction = 'APPROVE';
            } elseif ($targetStatus === 'Cancelled') {
                $updateData['status'] = 'Cancelled';
                if (isset($payload['qc_verification_notes']) && trim((string) $payload['qc_verification_notes']) !== '') {
                    $updateData['qc_verification_notes'] = trim((string) $payload['qc_verification_notes']);
                } elseif (isset($payload['notes']) && trim((string) $payload['notes']) !== '') {
                    $updateData['qc_verification_notes'] = trim((string) $payload['notes']);
                }
                if ($actorId > 0 && $currentStatus === 'Pending QC') {
                    $updateData['qc_verified_by'] = $actorId;
                    $updateData['qc_verified_at'] = $now;
                }
                $auditAction = 'CANCEL';
            } elseif ($targetStatus === 'Replacement In Progress') {
                $updateData['status'] = 'Replacement In Progress';
                $auditAction = 'UPDATE_STATUS';
            } else {
                // Completed
                $updateData['status'] = 'Completed';
                $auditAction = 'COMPLETE';
            }

            foreach ($itemsProgress as $progress) {
                $sriId = (int) ($progress['sales_return_item_id'] ?? 0);
                if ($sriId <= 0) {
                    continue;
                }
                $sri = $db->query(
                    'SELECT * FROM sales_return_items WHERE id = ? AND sales_return_id = ? FOR UPDATE',
                    [$sriId, $retId]
                )->getRowArray();
                if ($sri === null) {
                    throw DomainValidationException::notFound('Baris item retur tidak ditemukan.');
                }
                $fields = [];
                foreach (['qty_received_defect', 'qty_received_defect_base', 'qty_replaced', 'qty_replaced_base'] as $field) {
                    if (isset($progress[$field])) {
                        $fields[$field] = bcadd((string) ($sri[$field] ?? '0'), (string) $progress[$field], 4);
                    }
                }
                if ($fields !== []) {
                    $db->table('sales_return_items')->where('id', $sriId)->update($fields);
                }
            }

            $this->returnModel()->update($retId, $updateData);

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => $auditAction,
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_returns',
                'entity_id'       => $retId,
                'entity_label'    => (string) $ret['return_number'],
                'document_number' => (string) $ret['return_number'],
                'user_id'         => $actorId > 0 ? $actorId : null,
                'old_values'      => ['status' => $currentStatus],
                'new_values'      => ['status' => $targetStatus],
                'payload'         => [
                    'idempotency_key'  => $idemKey !== '' ? $idemKey : null,
                    'notes'            => $payload['notes'] ?? $payload['qc_verification_notes'] ?? null,
                    'reference_type'   => $payload['reference_type'] ?? null,
                    'reference_id'     => $payload['reference_id'] ?? null,
                    'reference_number' => $payload['reference_number'] ?? null,
                ],
            ]);

            $db->transCommit();

            return [
                'sales_return_id' => $retId,
                'return_number'   => (string) $ret['return_number'],
                'previous_status' => $currentStatus,
                'status'          => $targetStatus,
                'updated_at'      => \App\Libraries\AppClock::toIsoWib($now),
                'idempotent'      => false,
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }
}

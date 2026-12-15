<?php

declare(strict_types=1);

namespace App\Services\Bridge\D1;

use App\Contracts\D1\SalesReturnStateServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\AuditLogService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Bridge adapter for API-07 (PATCH /api/v1/returns/{id}/status).
 */
class BridgeSalesReturnStateService implements SalesReturnStateServiceInterface
{
    private BaseConnection $db;
    private AuditLogServiceInterface $auditLog;

    public function __construct(?BaseConnection $db = null, ?AuditLogServiceInterface $auditLog = null)
    {
        $this->db       = $db ?? Database::connect();
        $this->auditLog = $auditLog ?? new AuditLogService($this->db);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function updateStatus(int $retId, array $payload, ?string $idempotencyKey = null): array
    {
        if ($retId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'sales_return_id tidak valid.');
        }

        $actorId   = (int) ($payload['actor_id'] ?? 0);
        $newStatus = trim((string) ($payload['status'] ?? ''));

        if ($actorId <= 0 || $newStatus === '') {
            throw DomainValidationException::unprocessable('VAL-002', 'actor_id dan status wajib diisi.');
        }

        $allowedStatuses = [
            'Pending QC',
            'Cancelled',
            'Verified Defect',
            'Approved',
            'Replacement In Progress',
            'Completed',
        ];
        if (! in_array($newStatus, $allowedStatuses, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                "Status Sales Return '{$newStatus}' tidak valid."
            );
        }

        $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            $ret = $this->db->query(
                'SELECT id, return_number, status FROM sales_returns WHERE id = ? FOR UPDATE',
                [$retId]
            )->getRowArray();

            if ($ret === null) {
                throw DomainValidationException::notFound('VAL-004', 'Sales Return tidak ditemukan.');
            }

            $this->db->query(
                'UPDATE sales_returns SET status = ?, updated_at = ? WHERE id = ?',
                [$newStatus, $now, $retId]
            );

            $itemUpdates = $payload['item_updates'] ?? [];
            if (is_array($itemUpdates)) {
                foreach ($itemUpdates as $upd) {
                    $sriId = (int) ($upd['sales_return_item_id'] ?? 0);
                    if ($sriId <= 0) {
                        continue;
                    }

                    $qtyDefDelta = bcadd((string) ($upd['qty_received_defect_delta'] ?? '0'), '0', 4);
                    if (bccomp($qtyDefDelta, '0.0000', 4) > 0) {
                        $this->db->query(
                            'UPDATE sales_return_items
                             SET qty_received_defect = qty_received_defect + ?,
                                 qty_received_defect_base = qty_received_defect_base + (? * conversion_factor_snapshot)
                             WHERE id = ? AND sales_return_id = ?',
                            [$qtyDefDelta, $qtyDefDelta, $sriId, $retId]
                        );
                    }
                }
            }

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => 'BRIDGE_UPDATE_RETURN_STATUS',
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_returns',
                'entity_id'       => $retId,
                'entity_label'    => (string) $ret['return_number'],
                'document_number' => (string) $ret['return_number'],
                'user_id'         => $actorId,
                'old_values'      => ['status' => $ret['status']],
                'new_values'      => ['status' => $newStatus],
                'payload'         => ['idempotency_key' => $idempotencyKey],
            ]);

            $this->db->transCommit();

            return [
                'sales_return_id' => $retId,
                'return_number'   => $ret['return_number'],
                'status'          => $newStatus,
                'updated_at'      => $now,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}

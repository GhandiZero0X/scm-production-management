<?php

declare(strict_types=1);

namespace App\Services\Bridge\D3;

use App\Contracts\D3\WorkOrderMaterialSyncServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\AuditLogService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Bridge adapter for API-23 (PATCH /api/v1/production/work-orders/{id}/spbb-sync).
 */
class BridgeWorkOrderMaterialSyncService implements WorkOrderMaterialSyncServiceInterface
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
    public function syncPostedSpbb(int $woId, array $payload, ?string $idempotencyKey = null): array
    {
        if ($woId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'work_order_id tidak valid.');
        }

        $actorId = (int) ($payload['actor_id'] ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'actor_id wajib diisi.');
        }

        $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            $wo = $this->db->query(
                'SELECT id, wo_number, status FROM work_orders WHERE id = ? FOR UPDATE',
                [$woId]
            )->getRowArray();

            if ($wo === null) {
                throw DomainValidationException::notFound('VAL-004', 'Work Order tidak ditemukan.');
            }

            $items = $payload['items'] ?? [];
            if (is_array($items)) {
                foreach ($items as $entry) {
                    $itemId    = (int) ($entry['item_id'] ?? 0);
                    $qtyIssued = bcadd((string) ($entry['qty_issued'] ?? '0'), '0', 4);
                    if ($itemId <= 0 || bccomp($qtyIssued, '0.0000', 4) <= 0) {
                        continue;
                    }

                    $this->db->query(
                        'UPDATE wo_bom_snapshots
                         SET qty_from_wh_prod = qty_from_wh_prod + ?
                         WHERE work_order_id = ? AND item_id = ?',
                        [$qtyIssued, $woId, $itemId]
                    );
                }
            }

            $this->db->query(
                'UPDATE work_orders SET updated_at = ? WHERE id = ?',
                [$now, $woId]
            );

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D3',
                'action'          => 'BRIDGE_WO_SPBB_SYNC',
                'status'          => 'SUCCESS',
                'entity_type'     => 'work_orders',
                'entity_id'       => $woId,
                'entity_label'    => (string) $wo['wo_number'],
                'document_number' => (string) $wo['wo_number'],
                'user_id'         => $actorId,
                'old_values'      => null,
                'new_values'      => ['spbb_id' => $payload['spbb_id'] ?? null],
                'payload'         => [
                    'spbb_id'         => $payload['spbb_id'] ?? null,
                    'idempotency_key' => $idempotencyKey,
                ],
            ]);

            $this->db->transCommit();

            return [
                'work_order_id' => $woId,
                'wo_number'     => $wo['wo_number'],
                'synced_at'     => $now,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}

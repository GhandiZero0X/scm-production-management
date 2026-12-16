<?php

declare(strict_types=1);

namespace App\Services\Bridge\D4;

use App\Contracts\D4\DeliveryOrderDispatchServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\AuditLogService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Bridge adapter for API-33 (PATCH /api/v1/delivery-orders/{id}/status).
 */
class BridgeDeliveryOrderDispatchService implements DeliveryOrderDispatchServiceInterface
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
    public function markDispatched(int $doId, array $payload, ?string $idempotencyKey = null): array
    {
        if ($doId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'delivery_order_id tidak valid.');
        }

        $actorId = (int) ($payload['actor_id'] ?? $payload['dispatched_by'] ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'actor_id wajib diisi.');
        }

        if (isset($payload['target_status']) && trim((string) $payload['target_status']) !== '' && trim((string) $payload['target_status']) !== 'Kirim') {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'target_status melalui gudang wajib bernilai Kirim.'
            );
        }

        $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:sP');

        $this->db->transBegin();

        try {
            $do = $this->db->query(
                'SELECT id, do_number, status FROM delivery_orders WHERE id = ? FOR UPDATE',
                [$doId]
            )->getRowArray();

            if ($do === null) {
                throw DomainValidationException::notFound('VAL-004', 'Delivery Order tidak ditemukan.');
            }

            if ($do['status'] !== 'Siap Kirim') {
                throw DomainValidationException::conflict(
                    'VAL-093',
                    'Dokumen DO sudah berstatus Kirim/Diterima dan tidak dapat diposting ulang.'
                );
            }

            $this->db->query(
                'UPDATE delivery_orders
                 SET status = ?, dispatched_by = ?, dispatched_at = ?, updated_at = ?
                 WHERE id = ?',
                ['Kirim', $actorId, $now, $now, $doId]
            );

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D4',
                'action'          => 'BRIDGE_DO_DISPATCHED',
                'status'          => 'SUCCESS',
                'entity_type'     => 'delivery_orders',
                'entity_id'       => $doId,
                'entity_label'    => (string) $do['do_number'],
                'document_number' => (string) $do['do_number'],
                'user_id'         => $actorId,
                'old_values'      => ['status' => $do['status']],
                'new_values'      => ['status' => 'Kirim'],
                'payload'         => ['idempotency_key' => $idempotencyKey],
            ]);

            $this->db->transCommit();

            return [
                'delivery_order_id' => $doId,
                'do_number'         => (string) $do['do_number'],
                'previous_status'   => (string) $do['status'],
                'new_status'        => 'Kirim',
                'status'            => 'Kirim',
                'dispatched_at'     => $now,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}

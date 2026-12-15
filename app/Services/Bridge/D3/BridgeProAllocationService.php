<?php

declare(strict_types=1);

namespace App\Services\Bridge\D3;

use App\Contracts\D3\ProAllocationServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\AuditLogService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

/**
 * Bridge adapter for API-24 (GET /api/v1/production/pro/{id}/so-allocations)
 * and API-25 (PATCH /api/v1/production/pro/{id}/so-allocations/fulfillment).
 */
class BridgeProAllocationService implements ProAllocationServiceInterface
{
    private BaseConnection $db;
    private AuditLogServiceInterface $auditLog;

    public function __construct(?BaseConnection $db = null, ?AuditLogServiceInterface $auditLog = null)
    {
        $this->db       = $db ?? Database::connect();
        $this->auditLog = $auditLog ?? new AuditLogService($this->db);
    }

    /**
     * @return array<string, mixed>
     */
    public function getOrderedAllocations(int $proId): array
    {
        if ($proId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'pro_id tidak valid.');
        }

        $pro = $this->db->query(
            'SELECT id, pro_number, item_id, qty_planned, status FROM production_orders WHERE id = ? LIMIT 1',
            [$proId]
        )->getRowArray();

        if ($pro === null) {
            throw DomainValidationException::notFound('VAL-004', 'Production Order tidak ditemukan.');
        }

        $allocations = $this->db->query(
            'SELECT psa.id, psa.pro_id, psa.sales_order_id, so.so_number, psa.sales_order_item_id,
                    psa.sales_return_id, psa.priority_order, psa.qty_allocated, psa.qty_fulfilled
             FROM pro_so_allocations psa
             INNER JOIN sales_orders so ON so.id = psa.sales_order_id
             WHERE psa.pro_id = ?
             ORDER BY psa.priority_order ASC, psa.id ASC',
            [$proId]
        )->getResultArray();

        return [
            'pro_id'      => (int) $pro['id'],
            'pro_number'  => $pro['pro_number'],
            'item_id'     => (int) $pro['item_id'],
            'allocations' => $allocations,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function recordFulfillment(int $proId, array $payload, ?string $idempotencyKey = null): array
    {
        if ($proId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'pro_id tidak valid.');
        }

        $actorId = (int) ($payload['actor_id'] ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'actor_id wajib diisi.');
        }

        $allocations = $payload['allocations'] ?? [];
        if (! is_array($allocations) || $allocations === []) {
            throw DomainValidationException::unprocessable('VAL-002', 'Daftar pemenuhan alokasi SO wajib diisi.');
        }

        $this->db->transBegin();

        try {
            $updated = [];
            foreach ($allocations as $entry) {
                $allocId  = (int) ($entry['allocation_id'] ?? 0);
                $qtyDelta = bcadd((string) ($entry['qty_fulfilled_delta'] ?? '0'), '0', 4);
                if ($allocId <= 0 || bccomp($qtyDelta, '0.0000', 4) <= 0) {
                    continue;
                }

                $row = $this->db->query(
                    'SELECT id, qty_allocated, qty_fulfilled
                     FROM pro_so_allocations
                     WHERE id = ? AND pro_id = ?
                     FOR UPDATE',
                    [$allocId, $proId]
                )->getRowArray();

                if ($row === null) {
                    throw DomainValidationException::notFound('VAL-004', "Alokasi PRO-SO #{$allocId} tidak ditemukan.");
                }

                $newFulfilled = bcadd((string) $row['qty_fulfilled'], $qtyDelta, 4);
                $this->db->query(
                    'UPDATE pro_so_allocations SET qty_fulfilled = ? WHERE id = ?',
                    [$newFulfilled, $allocId]
                );

                $updated[] = [
                    'allocation_id' => $allocId,
                    'qty_fulfilled' => $newFulfilled,
                ];
            }

            $this->auditLog->record([
                'event_category' => 'TRANSACTION',
                'domain_code'    => 'D3',
                'action'         => 'BRIDGE_PRO_SO_FULFILLMENT',
                'status'         => 'SUCCESS',
                'entity_type'    => 'pro_so_allocations',
                'entity_id'      => $proId,
                'entity_label'   => "PRO#{$proId}",
                'user_id'        => $actorId,
                'old_values'     => null,
                'new_values'     => ['updated' => $updated],
                'payload'        => ['idempotency_key' => $idempotencyKey],
            ]);

            $this->db->transCommit();

            return [
                'pro_id'  => $proId,
                'updated' => $updated,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}

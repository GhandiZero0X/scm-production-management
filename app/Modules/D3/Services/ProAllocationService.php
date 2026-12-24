<?php

declare(strict_types=1);

namespace App\Modules\D3\Services;

use App\Contracts\D3\ProAllocationServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\AuditLogService;
use App\Modules\D2\Services\IdempotencyGuard;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Throwable;

/**
 * Native D3 service for API-24 (GET /api/v1/production/pro/{id}/so-allocations)
 * and API-25 (PATCH /api/v1/production/pro/{id}/so-allocations/fulfillment).
 */
class ProAllocationService implements ProAllocationServiceInterface
{
    private BaseConnection $db;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotency;

    public function __construct(
        ?BaseConnection $db = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null
    ) {
        $this->db          = $db ?? Database::connect();
        $this->auditLog    = $auditLog ?? new AuditLogService($this->db);
        $this->idempotency = $idempotency ?? new IdempotencyGuard($this->db);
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
            'SELECT id, pro_number, pro_type, item_fg_id, qty_target, status FROM production_orders WHERE id = ? LIMIT 1',
            [$proId]
        )->getRowArray();

        if ($pro === null) {
            throw DomainValidationException::notFound('VAL-004', 'Production Order tidak ditemukan.');
        }

        $rawAllocations = $this->db->query(
            <<<'SQL'
            SELECT psa.id, psa.pro_id, psa.sales_order_id, so.so_number,
                   c.name AS customer_name,
                   psa.sales_order_item_id, psa.sales_return_id, sr.status AS sales_return_status,
                   psa.priority_order, psa.qty_allocated, psa.qty_fulfilled,
                   soi.sales_order_id AS soi_sales_order_id, soi.item_id AS soi_item_id,
                   soi.qty_ordered AS so_qty_ordered,
                   soi.qty_ordered_base AS so_qty_ordered_base,
                   soi.qty_delivered_base AS so_qty_delivered_base,
                   u.code AS so_unit_code
            FROM pro_so_allocations psa
            INNER JOIN sales_orders so ON so.id = psa.sales_order_id
            INNER JOIN customers c ON c.id = so.customer_id
            INNER JOIN sales_order_items soi ON soi.id = psa.sales_order_item_id
            INNER JOIN units u ON u.id = soi.unit_id
            LEFT JOIN sales_returns sr ON sr.id = psa.sales_return_id
            WHERE psa.pro_id = ?
            ORDER BY psa.priority_order ASC, psa.id ASC
            SQL,
            [$proId]
        )->getResultArray();

        $allocations = [];
        foreach ($rawAllocations as $row) {
            if ((int) ($row['soi_sales_order_id'] ?? 0) !== (int) $row['sales_order_id']
                || (int) ($row['soi_item_id'] ?? 0) !== (int) $pro['item_fg_id']) {
                throw DomainValidationException::unprocessable('VAL-002', 'Baris Sales Order pada alokasi PRO tidak valid untuk PRO ini.');
            }
            $qtyAllocated = bcadd((string) $row['qty_allocated'], '0', 4);
            $qtyFulfilled = bcadd((string) $row['qty_fulfilled'], '0', 4);
            $qtyOpen      = bcsub($qtyAllocated, $qtyFulfilled, 4);
            if (bccomp($qtyOpen, '0.0000', 4) < 0) {
                $qtyOpen = '0.0000';
            }

            $allocations[] = [
                'id'                    => (int) $row['id'],
                'pro_so_allocation_id'  => (int) $row['id'],
                'pro_id'                => (int) $row['pro_id'],
                'sales_order_id'        => (int) $row['sales_order_id'],
                'so_number'             => (string) $row['so_number'],
                'customer_name'         => (string) $row['customer_name'],
                'sales_order_item_id'   => (int) $row['sales_order_item_id'],
                'sales_return_id'       => $row['sales_return_id'] !== null ? (int) $row['sales_return_id'] : null,
                'sales_return_status'   => $row['sales_return_status'] !== null ? (string) $row['sales_return_status'] : null,
                'priority_order'        => (int) $row['priority_order'],
                'qty_allocated'         => $qtyAllocated,
                'qty_fulfilled'         => $qtyFulfilled,
                'qty_open'              => $qtyOpen,
                'so_qty_ordered'        => bcadd((string) $row['so_qty_ordered'], '0', 4),
                'so_qty_ordered_base'   => bcadd((string) $row['so_qty_ordered_base'], '0', 4),
                'so_qty_delivered_base' => bcadd((string) $row['so_qty_delivered_base'], '0', 4),
                'so_unit_code'          => (string) $row['so_unit_code'],
            ];
        }

        return [
            'pro_id'      => (int) $pro['id'],
            'pro_number'  => (string) $pro['pro_number'],
            'pro_type'    => (string) $pro['pro_type'],
            'item_fg_id'  => (int) $pro['item_fg_id'],
            'item_id'     => (int) $pro['item_fg_id'],
            'qty_target'  => bcadd((string) $pro['qty_target'], '0', 4),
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
        // API-25 hanya konsumen D2 (Warehouse). Role kosong ditolak.
        if (trim((string) ($payload['role_code'] ?? '')) !== 'warehouse') {
            throw DomainValidationException::forbidden('VAL-003', 'Pemenuhan alokasi SO hanya boleh dicatat Warehouse (D2).');
        }

        $allocations = $payload['allocations'] ?? [];
        if (! is_array($allocations) || $allocations === []) {
            throw DomainValidationException::unprocessable('VAL-002', 'Daftar pemenuhan alokasi SO wajib diisi.');
        }

        $cleanKey = null;
        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $cleanKey = $this->idempotency->requireKey($idempotencyKey);
        }

        $this->db->transBegin();

        try {
            if ($cleanKey !== null) {
                $this->idempotency->claimInAuditLog('D3', 'PRO_SO_FULFILLMENT', $cleanKey, 'VAL-086', 'Pemenuhan alokasi PRO-SO dengan Idempotency-Key ini sudah pernah diproses.');
                // Kunci lama dari masa Bridge tetap tidak boleh diputar ulang.
                $this->idempotency->assertUniqueInAuditLog('D3', 'BRIDGE_PRO_SO_FULFILLMENT', $cleanKey, 'VAL-086', 'Pemenuhan alokasi PRO-SO dengan Idempotency-Key ini sudah pernah diproses.');
            }
            $updated = [];
            foreach ($allocations as $entry) {
                if (! is_array($entry)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Setiap pemenuhan alokasi SO harus berupa objek.');
                }

                $allocId  = (int) ($entry['pro_so_allocation_id'] ?? $entry['allocation_id'] ?? 0);
                $rawDelta = $entry['qty_fulfilled_delta'] ?? null;
                if ($allocId <= 0 || is_bool($rawDelta) || ! is_numeric(trim((string) $rawDelta))) {
                    throw DomainValidationException::unprocessable('VAL-002', 'pro_so_allocation_id dan qty_fulfilled_delta numerik wajib valid.');
                }
                $qtyDelta = bcadd(trim((string) $rawDelta), '0', 4);
                if (bccomp($qtyDelta, '0.0000', 4) <= 0) {
                    throw DomainValidationException::unprocessable('VAL-002', 'qty_fulfilled_delta harus lebih dari 0.');
                }
                if (isset($entry['sales_order_id']) && (int) $entry['sales_order_id'] > 0) {
                    $expectedSoId = (int) $entry['sales_order_id'];
                } else {
                    $expectedSoId = 0;
                }

                $row = $this->db->query(
                    'SELECT id, sales_order_id, qty_allocated, qty_fulfilled
                     FROM pro_so_allocations
                     WHERE id = ? AND pro_id = ?
                     FOR UPDATE',
                    [$allocId, $proId]
                )->getRowArray();

                if ($row === null) {
                    throw DomainValidationException::notFound('VAL-004', "Alokasi PRO-SO #{$allocId} tidak ditemukan.");
                }
                if ($expectedSoId > 0 && (int) $row['sales_order_id'] !== $expectedSoId) {
                    throw DomainValidationException::unprocessable('VAL-002', 'sales_order_id tidak cocok dengan alokasi PRO-SO.');
                }

                $qtyAllocated = bcadd((string) $row['qty_allocated'], '0', 4);
                $newFulfilled = bcadd((string) $row['qty_fulfilled'], $qtyDelta, 4);

                if (bccomp($newFulfilled, $qtyAllocated, 4) > 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-002',
                        "Total qty_fulfilled ({$newFulfilled}) melebihi qty_allocated ({$qtyAllocated})."
                    );
                }

                $this->db->query(
                    'UPDATE pro_so_allocations SET qty_fulfilled = ? WHERE id = ?',
                    [$newFulfilled, $allocId]
                );

                $updated[] = [
                    'allocation_id'            => $allocId,
                    'pro_so_allocation_id'     => $allocId,
                    'sales_order_id'           => (int) $row['sales_order_id'],
                    'qty_allocated'            => $qtyAllocated,
                    'qty_fulfilled'            => $newFulfilled,
                    'qty_remaining_to_fulfill' => bcsub($qtyAllocated, $newFulfilled, 4),
                ];
            }

            $this->auditLog->record([
                'event_category' => 'TRANSACTION',
                'domain_code'    => 'D3',
                'action'         => 'PRO_SO_FULFILLMENT',
                'status'         => 'SUCCESS',
                'entity_type'    => 'pro_so_allocations',
                'entity_id'      => $proId,
                'entity_label'   => "PRO#{$proId}",
                'user_id'        => $actorId,
                'old_values'     => null,
                'new_values'     => ['updated' => $updated],
                'payload'        => [
                    'ir_receipt_id'   => $payload['ir_receipt_id'] ?? null,
                    'idempotency_key' => $cleanKey,
                ],
            ]);

            $this->db->transCommit();

            return [
                'pro_id'              => $proId,
                'updated_allocations' => $updated,
                'updated'             => $updated,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}

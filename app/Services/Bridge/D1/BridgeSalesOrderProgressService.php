<?php

declare(strict_types=1);

namespace App\Services\Bridge\D1;

use App\Contracts\D1\SalesOrderProgressServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\AuditLogService;
use App\Modules\D2\Services\IdempotencyGuard;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Bridge adapter for API-05 (PATCH /api/v1/sales-orders/{id}/delivery-progress).
 * Updates sales_order_items.qty_delivered[_base] and sales_orders.status inside a single DB transaction.
 */
class BridgeSalesOrderProgressService implements SalesOrderProgressServiceInterface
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
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function adjustProgress(int $soId, array $payload, ?string $idempotencyKey = null): array
    {
        if ($soId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'sales_order_id tidak valid.');
        }

        $actorId = (int) ($payload['actor_id'] ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'actor_id wajib diisi.');
        }

        $items = $payload['items'] ?? [];
        if (! is_array($items) || $items === []) {
            throw DomainValidationException::unprocessable('VAL-002', 'Daftar item progress pengiriman wajib diisi.');
        }

        $direction = strtoupper(trim((string) ($payload['direction'] ?? '')));
        if ($direction !== '' && ! in_array($direction, ['INCREASE', 'DECREASE'], true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'direction harus bernilai INCREASE atau DECREASE.');
        }

        $cleanKey = null;
        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $cleanKey = $this->idempotency->requireKey($idempotencyKey);
            $this->idempotency->assertUniqueInAuditLog(
                'D1',
                'BRIDGE_SO_DELIVERY_PROGRESS',
                $cleanKey,
                'VAL-086',
                'Pembaruan progress Sales Order dengan Idempotency-Key ini sudah pernah diproses.'
            );
        }

        $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:sP');

        $this->db->transBegin();

        try {
            $so = $this->db->query(
                'SELECT id, so_number, status FROM sales_orders WHERE id = ? FOR UPDATE',
                [$soId]
            )->getRowArray();

            if ($so === null) {
                throw DomainValidationException::notFound('VAL-004', 'Sales Order tidak ditemukan.');
            }

            if (in_array((string) $so['status'], ['Draft', 'Submitted', 'Pending Approval'], true)) {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'Sales Order belum disetujui sehingga progress pengiriman tidak dapat diubah.'
                );
            }

            $updatedItems = [];
            foreach ($items as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $soiId = (int) ($entry['sales_order_item_id'] ?? 0);
                if ($soiId <= 0) {
                    continue;
                }

                $soi = $this->db->query(
                    'SELECT id, conversion_factor_snapshot, qty_ordered, qty_ordered_base, qty_delivered, qty_delivered_base
                     FROM sales_order_items
                     WHERE id = ? AND sales_order_id = ?
                     FOR UPDATE',
                    [$soiId, $soId]
                )->getRowArray();

                if ($soi === null) {
                    throw DomainValidationException::notFound('VAL-004', "Item SO #{$soiId} tidak ditemukan.");
                }

                $factor = bcadd((string) ($soi['conversion_factor_snapshot'] ?? '1.0000'), '0', 4);
                if (bccomp($factor, '0.0000', 4) <= 0) {
                    $factor = '1.0000';
                }

                [$deltaQty, $deltaBase] = $this->resolveDeltas($entry, $direction, $factor);
                if (bccomp($deltaBase, '0.0000', 4) === 0 && bccomp($deltaQty, '0.0000', 4) === 0) {
                    continue;
                }

                $qtyOrdered     = bcadd((string) $soi['qty_ordered'], '0', 4);
                $qtyOrderedBase = bcadd((string) $soi['qty_ordered_base'], '0', 4);
                $newDel         = bcadd((string) $soi['qty_delivered'], $deltaQty, 4);
                $newDelBase     = bcadd((string) $soi['qty_delivered_base'], $deltaBase, 4);

                if (bccomp($newDelBase, '0.0000', 4) < 0 || bccomp($newDel, '0.0000', 4) < 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-002',
                        'Progress pengiriman tidak boleh negatif.'
                    );
                }

                if (bccomp($newDelBase, $qtyOrderedBase, 4) > 0 || bccomp($newDel, $qtyOrdered, 4) > 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-002',
                        'Progress pengiriman tidak boleh melebihi kuantitas pesanan Sales Order.'
                    );
                }

                $this->db->query(
                    'UPDATE sales_order_items SET qty_delivered = ?, qty_delivered_base = ? WHERE id = ?',
                    [$newDel, $newDelBase, $soiId]
                );

                $updatedItems[] = [
                    'sales_order_item_id' => $soiId,
                    'qty_delivered'       => $newDel,
                    'qty_delivered_base'  => $newDelBase,
                    'qty_remaining_base'  => bcsub($qtyOrderedBase, $newDelBase, 4),
                ];
            }

            $agg = $this->db->query(
                'SELECT COALESCE(SUM(qty_ordered_base), 0) AS total_ord,
                        COALESCE(SUM(qty_delivered_base), 0) AS total_del
                 FROM sales_order_items
                 WHERE sales_order_id = ?',
                [$soId]
            )->getRowArray();

            $totalOrd = bcadd((string) ($agg['total_ord'] ?? '0'), '0', 4);
            $totalDel = bcadd((string) ($agg['total_del'] ?? '0'), '0', 4);

            $prevStatus = (string) $so['status'];
            if (bccomp($totalDel, '0.0000', 4) <= 0) {
                $newStatus = 'Approved';
            } elseif (bccomp($totalDel, $totalOrd, 4) >= 0 && bccomp($totalOrd, '0.0000', 4) > 0) {
                $newStatus = 'Fully Delivered';
            } else {
                $newStatus = 'Partially Delivered';
            }

            $this->db->query(
                'UPDATE sales_orders SET status = ?, updated_at = ? WHERE id = ?',
                [$newStatus, $now, $soId]
            );

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => 'BRIDGE_SO_DELIVERY_PROGRESS',
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_orders',
                'entity_id'       => $soId,
                'entity_label'    => (string) $so['so_number'],
                'document_number' => (string) ($payload['reference_number'] ?? $so['so_number']),
                'user_id'         => $actorId,
                'old_values'      => ['status' => $prevStatus],
                'new_values'      => ['status' => $newStatus, 'items' => $updatedItems],
                'payload'         => [
                    'direction'       => $direction !== '' ? $direction : 'LEGACY_DELTA',
                    'reference_type'  => $payload['reference_type'] ?? null,
                    'reference_id'    => $payload['reference_id'] ?? null,
                    'sales_return_id' => $payload['sales_return_id'] ?? null,
                    'idempotency_key' => $cleanKey,
                ],
            ]);

            $this->db->transCommit();

            return [
                'sales_order_id'  => $soId,
                'so_number'       => (string) $so['so_number'],
                'previous_status' => $prevStatus,
                'new_status'      => $newStatus,
                'status'          => $newStatus,
                'items'           => $updatedItems,
                'updated_at'      => $now,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return array{0: string, 1: string}
     */
    private function resolveDeltas(array $entry, string $direction, string $factor): array
    {
        if (array_key_exists('qty_delivered_delta', $entry)) {
            $deltaQty  = bcadd((string) $entry['qty_delivered_delta'], '0', 4);
            $deltaBase = bcmul($deltaQty, $factor, 4);

            return [$deltaQty, $deltaBase];
        }

        $rawDeltaBase = isset($entry['qty_delta_base']) && $entry['qty_delta_base'] !== ''
            ? bcadd((string) $entry['qty_delta_base'], '0', 4)
            : null;
        $rawDelta = isset($entry['qty_delta']) && $entry['qty_delta'] !== ''
            ? bcadd((string) $entry['qty_delta'], '0', 4)
            : null;

        if ($rawDeltaBase !== null && $rawDelta === null) {
            $rawDelta = bcdiv($rawDeltaBase, $factor, 4);
        } elseif ($rawDelta !== null && $rawDeltaBase === null) {
            $rawDeltaBase = bcmul($rawDelta, $factor, 4);
        }

        $deltaQty  = $rawDelta ?? '0.0000';
        $deltaBase = $rawDeltaBase ?? '0.0000';

        if ($direction === 'DECREASE') {
            $deltaQty  = bcmul((string) preg_replace('/^-/', '', $deltaQty), '-1', 4);
            $deltaBase = bcmul((string) preg_replace('/^-/', '', $deltaBase), '-1', 4);
        } elseif ($direction === 'INCREASE') {
            $deltaQty  = (string) preg_replace('/^-/', '', $deltaQty);
            $deltaBase = (string) preg_replace('/^-/', '', $deltaBase);
        }

        return [$deltaQty, $deltaBase];
    }
}

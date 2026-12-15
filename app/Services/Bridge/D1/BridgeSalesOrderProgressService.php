<?php

declare(strict_types=1);

namespace App\Services\Bridge\D1;

use App\Contracts\D1\SalesOrderProgressServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Services\AuditLogService;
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

        $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            $so = $this->db->query(
                'SELECT id, so_number, status FROM sales_orders WHERE id = ? FOR UPDATE',
                [$soId]
            )->getRowArray();

            if ($so === null) {
                throw DomainValidationException::notFound('VAL-004', 'Sales Order tidak ditemukan.');
            }

            foreach ($items as $entry) {
                $soiId    = (int) ($entry['sales_order_item_id'] ?? 0);
                $deltaQty = bcadd((string) ($entry['qty_delivered_delta'] ?? '0'), '0', 4);
                if ($soiId <= 0 || bccomp($deltaQty, '0.0000', 4) === 0) {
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

                $factor      = (string) ($soi['conversion_factor_snapshot'] ?? '1.0000');
                $newDel      = bcadd((string) $soi['qty_delivered'], $deltaQty, 4);
                $deltaBase   = bcmul($deltaQty, $factor, 4);
                $newDelBase  = bcadd((string) $soi['qty_delivered_base'], $deltaBase, 4);

                if (bccomp($newDelBase, '0.0000', 4) < 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-002',
                        'Progress pengiriman tidak boleh negatif.'
                    );
                }

                $this->db->query(
                    'UPDATE sales_order_items SET qty_delivered = ?, qty_delivered_base = ? WHERE id = ?',
                    [$newDel, $newDelBase, $soiId]
                );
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

            $newStatus = $so['status'];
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
                'document_number' => (string) $so['so_number'],
                'user_id'         => $actorId,
                'old_values'      => ['status' => $so['status']],
                'new_values'      => ['status' => $newStatus],
                'payload'         => ['idempotency_key' => $idempotencyKey],
            ]);

            $this->db->transCommit();

            return [
                'sales_order_id' => $soId,
                'so_number'      => $so['so_number'],
                'status'         => $newStatus,
                'updated_at'     => $now,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}

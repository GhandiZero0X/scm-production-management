<?php

declare(strict_types=1);

namespace App\Modules\D4\Services;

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
class DeliveryOrderDispatchService implements DeliveryOrderDispatchServiceInterface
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

        $now = \App\Libraries\AppClock::dbNowWib();

        $this->db->transBegin();

        try {
            $do = $this->db->query(
                'SELECT id, do_number, do_type, sales_order_id, sales_return_id, status FROM delivery_orders WHERE id = ? FOR UPDATE',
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

            $skipDownstreamSync = ! empty($payload['skip_downstream_sync']);

            if (! $skipDownstreamSync) {
                $doItems = $this->db->query(
                    'SELECT sales_order_item_id, qty_delivered, qty_delivered_base FROM delivery_order_items WHERE delivery_order_id = ? ORDER BY id',
                    [$doId]
                )->getResultArray();
                $progressItems = [];
                foreach ($doItems as $doItem) {
                    // qty_delta tidak dikirim dari satuan DO, service progres SO
                    // menurunkannya dari qty_delta_base memakai faktor konversi SO.
                    $progressItems[] = [
                        'sales_order_item_id' => (int) $doItem['sales_order_item_id'],
                        'qty_delta_base'      => (string) $doItem['qty_delivered_base'],
                    ];
                }
                if ($progressItems !== []) {
                    \Config\Services::salesOrderProgress()->adjustProgress(
                        (int) $do['sales_order_id'],
                        [
                            'reference_type'   => 'DELIVERY_ORDER',
                            'reference_id'     => $doId,
                            'reference_number' => (string) $do['do_number'],
                            'direction'        => 'INCREASE',
                            'sales_return_id'  => $do['sales_return_id'] !== null ? (int) $do['sales_return_id'] : null,
                            'actor_id'         => $actorId,
                            'items'            => $progressItems,
                        ],
                        ($idempotencyKey !== null && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : 'do-dispatch-' . $doId) . '-so'
                    );
                }

                if (! empty($do['sales_return_id'])) {
                    $returnId = (int) $do['sales_return_id'];
                    $returnItems = $this->db->query(
                        'SELECT id, sales_order_item_id, qty_return_base, qty_replaced_base FROM sales_return_items WHERE sales_return_id = ? ORDER BY id',
                        [$returnId]
                    )->getResultArray();
                    $replacedBySoi = [];
                    foreach ($doItems as $doItem) {
                        $replacedBySoi[(int) $doItem['sales_order_item_id']] = $doItem;
                    }
                    $itemsProgress = [];
                    $fullyReplaced = $returnItems !== [];
                    foreach ($returnItems as $returnItem) {
                        $doItem = $replacedBySoi[(int) $returnItem['sales_order_item_id']] ?? null;
                        $deltaBase = $doItem !== null ? (string) $doItem['qty_delivered_base'] : '0.0000';
                        if ($doItem !== null) {
                            $itemsProgress[] = [
                                'sales_return_item_id' => (int) $returnItem['id'],
                                'qty_replaced'         => (string) $doItem['qty_delivered'],
                                'qty_replaced_base'    => $deltaBase,
                            ];
                        }
                        $nextReplaced = bcadd((string) $returnItem['qty_replaced_base'], $deltaBase, 4);
                        if (bccomp($nextReplaced, (string) $returnItem['qty_return_base'], 4) < 0) {
                            $fullyReplaced = false;
                        }
                    }
                    $returnRow = $this->db->query('SELECT status FROM sales_returns WHERE id = ?', [$returnId])->getRowArray();
                    $currentReturnStatus = (string) ($returnRow['status'] ?? 'Replacement In Progress');
                    \Config\Services::salesReturnState()->updateStatus(
                        $returnId,
                        [
                            'target_status'  => $fullyReplaced ? 'Completed' : $currentReturnStatus,
                            'actor_id'       => $actorId,
                            'items_progress' => $itemsProgress,
                            'reference_type' => 'DELIVERY_ORDER',
                            'reference_id'   => $doId,
                            'reference_number' => (string) $do['do_number'],
                        ],
                        ($idempotencyKey !== null && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : 'do-dispatch-' . $doId) . '-ret'
                    );
                }
            }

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
                'dispatched_at'     => \App\Libraries\AppClock::toIsoWib($now),
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}

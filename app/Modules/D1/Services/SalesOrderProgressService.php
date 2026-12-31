<?php

declare(strict_types=1);

namespace App\Modules\D1\Services;

use App\Contracts\D1\SalesOrderProgressServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D1\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

class SalesOrderProgressService implements SalesOrderProgressServiceInterface
{
    public function __construct(
        private readonly ?BaseConnection $db = null,
        private readonly ?AuditLogServiceInterface $audit = null,
        private readonly mixed $idempotency = null
    ) {}

    private function conn(): BaseConnection
    {
        return $this->db ?? Database::connect();
    }

    private function auditService(): AuditLogServiceInterface
    {
        return $this->audit ?? \Config\Services::auditLog();
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function adjustProgress(int $soId, array $payload, ?string $idempotencyKey = ''): array
    {
        $db = $this->conn();
        $db->transBegin();

        try {
            $direction = strtoupper(trim((string) ($payload['direction'] ?? '')));
            if (! in_array($direction, ['INCREASE', 'DECREASE'], true)) {
                throw DomainValidationException::unprocessable('VAL-049', 'Parameter direction wajib INCREASE atau DECREASE.');
            }

            $idemKey = trim((string) ($idempotencyKey ?? ''));
            if ($idemKey !== '') {
                $dup = $db->query(
                    "SELECT id FROM master_log_activities WHERE entity_type = 'sales_orders' AND entity_id = ? AND status = 'SUCCESS' AND payload->>'idempotency_key' = ? LIMIT 1",
                    [$soId, $idemKey]
                )->getRowArray();

                if ($dup !== null) {
                    throw DomainValidationException::conflict('VAL-086', 'Idempotency-Key sudah pernah diproses sebelumnya.');
                }
            }

            $so = $db->query('SELECT * FROM sales_orders WHERE id = ? FOR UPDATE', [$soId])->getRowArray();
            if ($so === null) {
                throw DomainValidationException::notFound();
            }

            if (in_array((string) $so['status'], ['Draft', 'Submitted', 'Pending Approval'], true)) {
                throw DomainValidationException::unprocessable(
                    'VAL-050',
                    'Status SO belum Approved sehingga progres pengiriman tidak dapat diperbarui.'
                );
            }

            $prevStatus = (string) $so['status'];
            $updatedItems = [];
            $allFulfilled = true;
            $anyDelivered = false;

            foreach ((array) ($payload['items'] ?? []) as $line) {
                $soiId = (int) ($line['sales_order_item_id'] ?? 0);
                $deltaBase = bcadd((string) ($line['qty_delta_base'] ?? '0'), '0', 4);

                $soi = $db->query(
                    'SELECT * FROM sales_order_items WHERE id = ? AND sales_order_id = ? FOR UPDATE',
                    [$soiId, $soId]
                )->getRowArray();

                if ($soi === null) {
                    throw DomainValidationException::notFound('Baris item Sales Order tidak ditemukan.');
                }

                // qty_delta dalam satuan SO. Bila pengirim hanya memberi qty base
                // (satuan dokumen pengirim bisa beda), turunkan memakai faktor SO.
                if (isset($line['qty_delta']) && $line['qty_delta'] !== '') {
                    $delta = bcadd((string) $line['qty_delta'], '0', 4);
                } else {
                    $factor = bcadd((string) ($soi['conversion_factor_snapshot'] ?? '1'), '0', 4);
                    $delta  = bccomp($factor, '0.0000', 4) > 0 ? bcdiv($deltaBase, $factor, 4) : '0.0000';
                }

                $currQty = bcadd((string) $soi['qty_delivered'], '0', 4);
                $currBase = bcadd((string) $soi['qty_delivered_base'], '0', 4);
                $ordBase = bcadd((string) $soi['qty_ordered_base'], '0', 4);

                $nextQty = $direction === 'INCREASE' ? bcadd($currQty, $delta, 4) : bcsub($currQty, $delta, 4);
                $nextBase = $direction === 'INCREASE' ? bcadd($currBase, $deltaBase, 4) : bcsub($currBase, $deltaBase, 4);

                if (bccomp($nextBase, '0.0000', 4) < 0 || bccomp($nextBase, $ordBase, 4) > 0 || bccomp($nextQty, '0.0000', 4) < 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-051',
                        'Hasil qty_delivered_base tidak boleh negatif atau melebihi qty_ordered_base.'
                    );
                }

                $db->table('sales_order_items')
                    ->where('id', $soiId)
                    ->update([
                        'qty_delivered'      => $nextQty,
                        'qty_delivered_base' => $nextBase,
                    ]);

                if (bccomp($nextBase, $ordBase, 4) < 0) {
                    $allFulfilled = false;
                }
                if (bccomp($nextBase, '0.0000', 4) > 0) {
                    $anyDelivered = true;
                }

                $updatedItems[] = [
                    'sales_order_item_id' => $soiId,
                    'qty_delivered'       => $nextQty,
                    'qty_delivered_base'  => $nextBase,
                    'qty_remaining_base'  => bcsub($ordBase, $nextBase, 4),
                ];
            }

            $newStatus = ($allFulfilled && $anyDelivered)
                ? 'Fully Delivered'
                : ($anyDelivered ? 'Partially Delivered' : 'Approved');

            $db->table('sales_orders')
                ->where('id', $soId)
                ->update(['status' => $newStatus, 'updated_at' => \App\Libraries\AppClock::dbNowWib()]);

            $this->auditService()->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D1',
                'action'          => 'POST',
                'status'          => 'SUCCESS',
                'entity_type'     => 'sales_orders',
                'entity_id'       => $soId,
                'entity_label'    => (string) $so['so_number'],
                'document_number' => (string) $so['so_number'],
                'user_id'         => (int) ($payload['actor_id'] ?? 0),
                'actor_username'  => $payload['actor_username'] ?? null,
                'role_code'       => $payload['role_code'] ?? null,
                'old_values'      => ['status' => $prevStatus],
                'new_values'      => ['status' => $newStatus],
                'payload'         => [
                    'idempotency_key'  => $idemKey,
                    'direction'        => $direction,
                    'reference_type'   => $payload['reference_type'] ?? null,
                    'reference_id'     => $payload['reference_id'] ?? null,
                    'reference_number' => $payload['reference_number'] ?? null,
                ],
            ]);

            $db->transCommit();

            return [
                'sales_order_id'  => $soId,
                'so_number'       => (string) $so['so_number'],
                'previous_status' => $prevStatus,
                'new_status'      => $newStatus,
                'items'           => $updatedItems,
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }
}

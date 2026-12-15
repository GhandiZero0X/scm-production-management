<?php

declare(strict_types=1);

namespace App\Services\Bridge\D1;

use App\Contracts\D1\SalesReturnStateServiceInterface;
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
 * Bridge adapter for API-07 (PATCH /api/v1/returns/{id}/status).
 */
class BridgeSalesReturnStateService implements SalesReturnStateServiceInterface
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
    public function updateStatus(int $retId, array $payload, ?string $idempotencyKey = null): array
    {
        if ($retId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'sales_return_id tidak valid.');
        }

        $actorId   = (int) ($payload['actor_id'] ?? 0);
        $newStatus = trim((string) ($payload['target_status'] ?? $payload['status'] ?? ''));

        if ($actorId <= 0 || $newStatus === '') {
            throw DomainValidationException::unprocessable('VAL-002', 'actor_id dan target_status wajib diisi.');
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

        $cleanKey = null;
        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $cleanKey = $this->idempotency->requireKey($idempotencyKey);
            $this->idempotency->assertUniqueInAuditLog(
                'D1',
                'BRIDGE_UPDATE_RETURN_STATUS',
                $cleanKey,
                'VAL-086',
                'Pembaruan status Sales Return dengan Idempotency-Key ini sudah pernah diproses.'
            );
        }

        $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:sP');

        $this->db->transBegin();

        try {
            $ret = $this->db->query(
                'SELECT id, return_number, status FROM sales_returns WHERE id = ? FOR UPDATE',
                [$retId]
            )->getRowArray();

            if ($ret === null) {
                throw DomainValidationException::notFound('VAL-004', 'Sales Return tidak ditemukan.');
            }

            $prevStatus = (string) $ret['status'];

            if ($newStatus === 'Replacement In Progress' && $prevStatus !== 'Approved') {
                throw DomainValidationException::unprocessable(
                    'VAL-088',
                    'Return Receipt hanya dapat diposting untuk dokumen RET berstatus Approved.'
                );
            }

            if (in_array($newStatus, ['Cancelled', 'Verified Defect'], true) && $prevStatus !== 'Pending QC') {
                throw DomainValidationException::unprocessable(
                    'VAL-106',
                    'Verifikasi hanya dapat dilakukan pada dokumen RET berstatus Pending QC.'
                );
            }

            if ($newStatus === 'Completed' && $prevStatus !== 'Replacement In Progress') {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'Status RET harus Replacement In Progress sebelum diselesaikan menjadi Completed.'
                );
            }

            $this->db->query(
                'UPDATE sales_returns SET status = ?, updated_at = ? WHERE id = ?',
                [$newStatus, $now, $retId]
            );

            $itemUpdates = $payload['items_progress'] ?? $payload['item_updates'] ?? [];
            if (is_array($itemUpdates)) {
                foreach ($itemUpdates as $upd) {
                    if (! is_array($upd)) {
                        continue;
                    }

                    $sriId = (int) ($upd['sales_return_item_id'] ?? 0);
                    if ($sriId <= 0) {
                        continue;
                    }

                    $sri = $this->db->query(
                        'SELECT id, conversion_factor_snapshot, qty_return, qty_return_base,
                                qty_received_defect, qty_received_defect_base,
                                qty_replaced, qty_replaced_base
                         FROM sales_return_items
                         WHERE id = ? AND sales_return_id = ?
                         FOR UPDATE',
                        [$sriId, $retId]
                    )->getRowArray();

                    if ($sri === null) {
                        throw DomainValidationException::notFound('VAL-004', "Item Sales Return #{$sriId} tidak ditemukan.");
                    }

                    $factor = bcadd((string) ($sri['conversion_factor_snapshot'] ?? '1.0000'), '0', 4);
                    if (bccomp($factor, '0.0000', 4) <= 0) {
                        $factor = '1.0000';
                    }

                    $qtyReturn     = bcadd((string) $sri['qty_return'], '0', 4);
                    $qtyReturnBase = bcadd((string) $sri['qty_return_base'], '0', 4);

                    $newDef     = bcadd((string) $sri['qty_received_defect'], '0', 4);
                    $newDefBase = bcadd((string) $sri['qty_received_defect_base'], '0', 4);

                    if (isset($upd['qty_received_defect_base']) || isset($upd['qty_received_defect'])) {
                        $newDefBase = isset($upd['qty_received_defect_base'])
                            ? bcadd((string) $upd['qty_received_defect_base'], '0', 4)
                            : bcmul(bcadd((string) $upd['qty_received_defect'], '0', 4), $factor, 4);
                        $newDef = isset($upd['qty_received_defect'])
                            ? bcadd((string) $upd['qty_received_defect'], '0', 4)
                            : bcdiv($newDefBase, $factor, 4);
                    } elseif (isset($upd['qty_received_defect_delta'])) {
                        $deltaDef     = bcadd((string) $upd['qty_received_defect_delta'], '0', 4);
                        $deltaDefBase = bcmul($deltaDef, $factor, 4);
                        $newDef       = bcadd($newDef, $deltaDef, 4);
                        $newDefBase   = bcadd($newDefBase, $deltaDefBase, 4);
                    }

                    if (bccomp($newDefBase, '0.0000', 4) < 0 || bccomp($newDefBase, $qtyReturnBase, 4) > 0 || bccomp($newDef, $qtyReturn, 4) > 0) {
                        throw DomainValidationException::unprocessable(
                            'VAL-089',
                            'Kuantitas diterima harus > 0 dan tidak boleh melebihi qty_return.'
                        );
                    }

                    $newRepl     = bcadd((string) $sri['qty_replaced'], '0', 4);
                    $newReplBase = bcadd((string) $sri['qty_replaced_base'], '0', 4);

                    if (isset($upd['qty_replaced_base']) || isset($upd['qty_replaced'])) {
                        $newReplBase = isset($upd['qty_replaced_base'])
                            ? bcadd((string) $upd['qty_replaced_base'], '0', 4)
                            : bcmul(bcadd((string) $upd['qty_replaced'], '0', 4), $factor, 4);
                        $newRepl = isset($upd['qty_replaced'])
                            ? bcadd((string) $upd['qty_replaced'], '0', 4)
                            : bcdiv($newReplBase, $factor, 4);
                    }

                    if (bccomp($newReplBase, '0.0000', 4) < 0 || bccomp($newReplBase, $newDefBase, 4) > 0 || bccomp($newRepl, $newDef, 4) > 0) {
                        throw DomainValidationException::unprocessable(
                            'VAL-002',
                            'Kuantitas pengganti tidak boleh melebihi kuantitas barang defect yang diterima.'
                        );
                    }

                    $this->db->query(
                        'UPDATE sales_return_items
                         SET qty_received_defect = ?,
                             qty_received_defect_base = ?,
                             qty_replaced = ?,
                             qty_replaced_base = ?
                         WHERE id = ?',
                        [$newDef, $newDefBase, $newRepl, $newReplBase, $sriId]
                    );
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
                'old_values'      => ['status' => $prevStatus],
                'new_values'      => ['status' => $newStatus],
                'payload'         => ['idempotency_key' => $cleanKey],
            ]);

            $this->db->transCommit();

            return [
                'sales_return_id' => $retId,
                'return_number'   => (string) $ret['return_number'],
                'previous_status' => $prevStatus,
                'new_status'      => $newStatus,
                'status'          => $newStatus,
                'updated_at'      => $now,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}

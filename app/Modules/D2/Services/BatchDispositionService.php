<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\BatchDispositionServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * API-14: Marks a batch in WH-DEFECT as SIAP_JUAL_REJECT (disposisi jual BS/reject).
 */
class BatchDispositionService implements BatchDispositionServiceInterface
{
    private BaseConnection $db;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotencyGuard;

    public function __construct(
        ?BaseConnection $db = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotencyGuard = null
    ) {
        $this->db               = $db ?? Database::connect();
        $this->auditLog         = $auditLog ?? new AuditLogService($this->db);
        $this->idempotencyGuard = $idempotencyGuard ?? new IdempotencyGuard($this->db);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function markSellableReject(int $batchId, array $payload, ?string $idempotencyKey = null): array
    {
        if ($batchId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'batch_id tidak valid.');
        }

        $disposition = strtoupper(trim((string) ($payload['reject_disposition'] ?? 'SIAP_JUAL_REJECT')));
        if ($disposition !== 'SIAP_JUAL_REJECT') {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'reject_disposition yang didukung hanya SIAP_JUAL_REJECT.'
            );
        }

        $actorId = (int) ($payload['actor_id'] ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'actor_id wajib diisi.');
        }

        $reason = trim((string) ($payload['reason'] ?? 'Disposisi batch defect menjadi SIAP_JUAL_REJECT'));
        $now    = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
                $this->idempotencyGuard->assertUniqueInAuditLog(
                    'D2',
                    'DISPOSE_BATCH_SIAP_JUAL_REJECT',
                    $idempotencyKey,
                    'VAL-086',
                    'Disposisi batch sudah pernah diproses dengan Idempotency-Key yang sama.'
                );
            }

            $batch = $this->db->query(
                'SELECT id, batch_number, item_id, source_type, expired_date, reject_disposition FROM batches WHERE id = ? FOR UPDATE',
                [$batchId]
            )->getRowArray();

            if ($batch === null) {
                throw DomainValidationException::notFound('VAL-004', 'Batch tidak ditemukan.');
            }

            $defectStock = $this->db->query(
                "SELECT COALESCE(SUM(sb.qty_on_hand), 0) AS qty
                 FROM stock_balances sb
                 INNER JOIN warehouses w ON w.id = sb.warehouse_id
                 WHERE sb.batch_id = ? AND w.code = 'WH-DEFECT'",
                [$batchId]
            )->getRowArray();

            $qtyInDefect = bcadd((string) ($defectStock['qty'] ?? '0'), '0', 4);
            if (
                bccomp($qtyInDefect, '0.0000', 4) <= 0
                && ! in_array($batch['source_type'] ?? '', ['IR_RECEIPT', 'RETURN_RECEIPT'], true)
            ) {
                throw DomainValidationException::unprocessable(
                    'VAL-096',
                    'Batch harus berasal dari IR_RECEIPT/RETURN_RECEIPT atau memiliki saldo aktif di WH-DEFECT.'
                );
            }

            if (($batch['reject_disposition'] ?? '') === 'SIAP_JUAL_REJECT') {
                throw DomainValidationException::conflict(
                    'VAL-096',
                    'Batch sudah berstatus SIAP_JUAL_REJECT.'
                );
            }

            $this->db->query(
                'UPDATE batches SET reject_disposition = ?, updated_at = ? WHERE id = ?',
                ['SIAP_JUAL_REJECT', $now, $batchId]
            );

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D2',
                'action'          => 'DISPOSE_BATCH_SIAP_JUAL_REJECT',
                'status'          => 'SUCCESS',
                'entity_type'     => 'batches',
                'entity_id'       => $batchId,
                'entity_label'    => (string) $batch['batch_number'],
                'document_number' => (string) $batch['batch_number'],
                'user_id'         => $actorId,
                'old_values'      => ['reject_disposition' => $batch['reject_disposition'] ?? null],
                'new_values'      => ['reject_disposition' => 'SIAP_JUAL_REJECT'],
                'payload'         => [
                    'reason'          => $reason,
                    'idempotency_key' => $idempotencyKey,
                ],
            ]);

            $this->db->transCommit();

            return [
                'batch_id'           => $batchId,
                'batch_number'       => $batch['batch_number'],
                'item_id'            => (int) $batch['item_id'],
                'reject_disposition' => 'SIAP_JUAL_REJECT',
                'updated_at'         => $now,
            ];
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}

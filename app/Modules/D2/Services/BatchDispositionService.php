<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\BatchDispositionServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * API-14 (PATCH /api/v1/inventory/batches/{id}/reject-disposition):
 * Marks a batch physically located in WH-DEFECT as SIAP_JUAL_REJECT.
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

        $dispositionType = strtoupper(trim((string) ($payload['disposition_type'] ?? '')));
        $rejectDispInput = strtoupper(trim((string) ($payload['reject_disposition'] ?? '')));

        if ($dispositionType !== '' && $dispositionType !== 'DIJUAL_KEMBALI') {
            throw DomainValidationException::unprocessable(
                'VAL-104',
                'Disposisi tindak lanjut barang Rejected wajib bernilai DIJUAL_KEMBALI.',
                ['disposition_type' => ['Nilai harus DIJUAL_KEMBALI.']]
            );
        }

        if ($rejectDispInput !== '' && $rejectDispInput !== 'SIAP_JUAL_REJECT') {
            throw DomainValidationException::unprocessable(
                'VAL-104',
                'Disposisi tindak lanjut barang Rejected wajib bernilai SIAP_JUAL_REJECT.',
                ['reject_disposition' => ['Nilai harus SIAP_JUAL_REJECT.']]
            );
        }

        if ($dispositionType === '' && $rejectDispInput === '') {
            throw DomainValidationException::unprocessable(
                'VAL-104',
                'Disposisi tindak lanjut barang Rejected wajib dipilih.',
                ['disposition_type' => ['Nilai wajib diisi DIJUAL_KEMBALI.']]
            );
        }

        $actorId = (int) ($payload['decided_by'] ?? $payload['actor_id'] ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'decided_by atau actor_id wajib diisi.');
        }

        $reason = trim((string) ($payload['disposition_notes'] ?? $payload['reason'] ?? 'Disposisi batch defect menjadi SIAP_JUAL_REJECT'));
        $now    = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format(DateTimeInterface::ATOM);

        $this->db->transBegin();

        try {
            $cleanKey = null;
            if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
                $cleanKey = $this->idempotencyGuard->requireKey($idempotencyKey);
                $this->idempotencyGuard->assertUniqueInAuditLog(
                    'D2',
                    'DISPOSE_BATCH_SIAP_JUAL_REJECT',
                    $cleanKey,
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
            if (bccomp($qtyInDefect, '0.0000', 4) <= 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-104',
                    'Disposisi SIAP_JUAL_REJECT hanya berlaku untuk batch yang memiliki saldo aktif di WH-DEFECT.',
                    ['batch_id' => ['Batch tidak berada di WH-DEFECT dengan saldo aktif.']]
                );
            }

            if (($batch['reject_disposition'] ?? '') === 'SIAP_JUAL_REJECT') {
                throw DomainValidationException::conflict(
                    'VAL-104',
                    'Batch sudah berstatus SIAP_JUAL_REJECT.'
                );
            }

            $this->db->query(
                'UPDATE batches SET reject_disposition = ?, updated_at = ? WHERE id = ?',
                ['SIAP_JUAL_REJECT', $now, $batchId]
            );

            $auditPayload = [
                'reject_disposition_id' => $payload['reject_disposition_id'] ?? null,
                'source_type'           => $payload['source_type'] ?? null,
                'disposition_type'      => $dispositionType !== '' ? $dispositionType : 'DIJUAL_KEMBALI',
                'reason'                => $reason,
                'qty_in_wh_defect'      => $qtyInDefect,
                'idempotency_key'       => $cleanKey,
            ];
            if (! empty($payload['_request_domain'])) {
                $auditPayload['request_domain'] = (string) $payload['_request_domain'];
            }
            if (! empty($payload['_correlation_id'])) {
                $auditPayload['correlation_id'] = (string) $payload['_correlation_id'];
            }
            $auditSource = ! empty($payload['_source']) ? (string) $payload['_source'] : 'app';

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
                'payload'         => $auditPayload,
                'source'          => $auditSource,
            ]);

            $this->db->transCommit();

            return [
                'batch_id'           => $batchId,
                'batch_number'       => (string) $batch['batch_number'],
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

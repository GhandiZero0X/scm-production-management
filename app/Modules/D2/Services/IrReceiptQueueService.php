<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\IrReceiptQueueServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * API-13 (POST /api/v1/inventory/qc-receipt):
 * Validates & registers initial IR and Hold Resolution results for the Warehouse IR Receipt queue.
 */
class IrReceiptQueueService implements IrReceiptQueueServiceInterface
{
    private BaseConnection $db;
    private IdempotencyGuard $idempotency;
    private AuditLogServiceInterface $auditLog;

    public function __construct(
        ?BaseConnection $db = null,
        ?IdempotencyGuard $idempotency = null,
        ?AuditLogServiceInterface $auditLog = null
    ) {
        $this->db          = $db ?? Database::connect();
        $this->idempotency = $idempotency ?? new IdempotencyGuard($this->db);
        $this->auditLog    = $auditLog ?? new AuditLogService($this->db);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function enqueueOrPost(array $payload, ?string $idempotencyKey = null): array
    {
        $irId             = (int) ($payload['inspection_report_id'] ?? 0);
        $holdResolutionId = isset($payload['hold_resolution_id']) && $payload['hold_resolution_id'] !== '' && $payload['hold_resolution_id'] !== null
            ? (int) $payload['hold_resolution_id']
            : null;
        $resolutionType = isset($payload['resolution_type']) && $payload['resolution_type'] !== '' && $payload['resolution_type'] !== null
            ? strtoupper(trim((string) $payload['resolution_type']))
            : null;

        if ($irId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'inspection_report_id wajib valid.');
        }

        if ($holdResolutionId !== null && $holdResolutionId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'hold_resolution_id tidak valid.');
        }

        if ($resolutionType !== null && ! in_array($resolutionType, ['RELEASE_ACCEPTED', 'CONFIRM_REJECTED'], true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'resolution_type harus bernilai RELEASE_ACCEPTED atau CONFIRM_REJECTED.'
            );
        }

        $qtyAccepted = $this->normalizeNonNegativeQty($payload['qty_accepted'] ?? '0', 'qty_accepted');
        $qtyHold     = $this->normalizeNonNegativeQty($payload['qty_hold'] ?? '0', 'qty_hold');
        $qtyRejected = $this->normalizeNonNegativeQty($payload['qty_rejected'] ?? '0', 'qty_rejected');
        $holdNotes   = isset($payload['hold_notes']) ? trim((string) $payload['hold_notes']) : '';

        if (bccomp($qtyHold, '0.0000', 4) > 0 && $holdNotes === '') {
            throw DomainValidationException::unprocessable(
                'VAL-102b',
                'Catatan alasan barang Hold wajib diisi apabila kuantitas Hold lebih dari 0.',
                ['hold_notes' => ['Catatan alasan barang Hold wajib diisi.']]
            );
        }

        $cleanKey = null;
        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $cleanKey = $this->idempotency->requireKey($idempotencyKey);
            $this->idempotency->assertUniqueKey('ir_receipts', $cleanKey, 'VAL-086');
            $this->idempotency->assertUniqueInAuditLog(
                'D2',
                'ENQUEUE_QC_RECEIPT',
                $cleanKey,
                'VAL-086',
                'Dokumen IR atau penyelesaian Hold ini sudah pernah diproses sebelumnya.'
            );
        }

        if ($holdResolutionId === null) {
            $existing = $this->db->query(
                'SELECT id FROM ir_receipts WHERE inspection_report_id = ? AND hold_resolution_id IS NULL LIMIT 1',
                [$irId]
            )->getRowArray();
        } else {
            $existing = $this->db->query(
                'SELECT id FROM ir_receipts WHERE hold_resolution_id = ? LIMIT 1',
                [$holdResolutionId]
            )->getRowArray();
        }

        if ($existing !== null) {
            throw DomainValidationException::conflict(
                'VAL-086',
                'Dokumen IR atau RET ini sudah pernah diposting sebelumnya.'
            );
        }

        $irRow = $this->db->query(
            'SELECT ir.id, ir.ir_number, ir.qty_accepted, ir.qty_hold, ir.qty_rejected,
                    pr.expired_date, pr.shelf_life_months_snapshot, po.batch_number
             FROM inspection_reports ir
             INNER JOIN pro_results pr ON pr.id = ir.pro_result_id
             INNER JOIN production_orders po ON po.id = pr.pro_id
             WHERE ir.id = ?
             LIMIT 1',
            [$irId]
        )->getRowArray();
        if ($irRow === null) {
            throw DomainValidationException::notFound('VAL-004', 'Inspection Report tidak ditemukan.');
        }
        if ($holdResolutionId === null
            && (bccomp($qtyAccepted, bcadd((string) $irRow['qty_accepted'], '0', 4), 4) !== 0
                || bccomp($qtyHold, bcadd((string) $irRow['qty_hold'], '0', 4), 4) !== 0
                || bccomp($qtyRejected, bcadd((string) $irRow['qty_rejected'], '0', 4), 4) !== 0)) {
            throw DomainValidationException::unprocessable('VAL-002', 'Kuantitas Accepted, Hold, dan Rejected harus sama dengan Inspection Report.');
        }

        $officialExpiredDate = isset($irRow['expired_date']) && trim((string) $irRow['expired_date']) !== ''
            ? substr(trim((string) $irRow['expired_date']), 0, 10)
            : null;
        $submittedExpiredDate = isset($payload['expired_date']) && trim((string) $payload['expired_date']) !== ''
            ? substr(trim((string) $payload['expired_date']), 0, 10)
            : null;
        if ($officialExpiredDate !== null && $submittedExpiredDate !== null && $submittedExpiredDate !== $officialExpiredDate) {
            throw DomainValidationException::unprocessable(
                'VAL-087',
                'Tanggal kedaluwarsa pada antrean IR Receipt harus sesuai dengan tanggal kedaluwarsa resmi PRO Result (' . $officialExpiredDate . ').',
                ['expired_date' => ['Tanggal kedaluwarsa harus sesuai dengan PRO Result.']]
            );
        }
        $shelfLifeSnapshot = isset($irRow['shelf_life_months_snapshot']) && (int) $irRow['shelf_life_months_snapshot'] > 0
            ? (int) $irRow['shelf_life_months_snapshot']
            : null;
        $batchNumber = isset($irRow['batch_number']) && trim((string) $irRow['batch_number']) !== ''
            ? trim((string) $irRow['batch_number'])
            : null;

        $actorId = (int) ($payload['actor_id'] ?? $payload['user_id'] ?? 0);
        if ($actorId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'actor_id wajib diisi dari sesi pengguna yang sah.');
        }
        if ($actorId > 0) {
            $irNumber     = trim((string) ($payload['ir_number'] ?? $irRow['ir_number'] ?? "IR#{$irId}"));
            $auditPayload = [
                'hold_resolution_id'         => $holdResolutionId,
                'resolution_type'            => $resolutionType,
                'batch_number'               => $batchNumber,
                'expired_date'               => $officialExpiredDate,
                'shelf_life_months_snapshot' => $shelfLifeSnapshot,
                'postable_accepted'          => $qtyAccepted,
                'postable_rejected'          => $qtyRejected,
                'quarantined_hold'           => $qtyHold,
                'idempotency_key'            => $cleanKey,
            ];
            if (! empty($payload['_request_domain'])) {
                $auditPayload['request_domain'] = (string) $payload['_request_domain'];
            }
            if (! empty($payload['_correlation_id'])) {
                $auditPayload['correlation_id'] = (string) $payload['_correlation_id'];
            }
            $auditSource = ! empty($payload['_source']) ? (string) $payload['_source'] : 'app';

            $this->auditLog->record([
                'event_category'  => 'API',
                'domain_code'     => 'D2',
                'action'          => 'ENQUEUE_QC_RECEIPT',
                'status'          => 'SUCCESS',
                'entity_type'     => 'inspection_reports',
                'entity_id'       => $irId,
                'entity_label'    => $irNumber,
                'document_number' => $irNumber,
                'user_id'         => $actorId,
                'payload'         => $auditPayload,
                'source'          => $auditSource,
            ]);
        }

        return [
            'receipt_queue_status'       => 'READY_FOR_WAREHOUSE',
            'inspection_report_id'       => $irId,
            'hold_resolution_id'         => $holdResolutionId,
            'batch_number'               => $batchNumber,
            'expired_date'               => $officialExpiredDate,
            'shelf_life_months_snapshot' => $shelfLifeSnapshot,
            'postable_accepted'          => $qtyAccepted,
            'postable_rejected'          => $qtyRejected,
            'quarantined_hold'           => $qtyHold,
        ];
    }

    private function normalizeNonNegativeQty(mixed $value, string $field): string
    {
        if (is_bool($value) || is_array($value) || is_object($value)) {
            throw DomainValidationException::unprocessable(
                'VAL-102',
                'Nilai Accepted, Hold, dan Rejected tidak boleh bernilai negatif.',
                [$field => ['Nilai harus berupa angka >= 0.']]
            );
        }

        $str = trim((string) $value);
        if ($str === '' || ! is_numeric($str)) {
            throw DomainValidationException::unprocessable(
                'VAL-102',
                'Nilai Accepted, Hold, dan Rejected tidak boleh bernilai negatif.',
                [$field => ['Nilai harus berupa angka >= 0.']]
            );
        }

        $normalized = bcadd($str, '0', 4);
        if (bccomp($normalized, '0.0000', 4) < 0) {
            throw DomainValidationException::unprocessable(
                'VAL-102',
                'Nilai Accepted, Hold, dan Rejected tidak boleh bernilai negatif.',
                [$field => ['Nilai tidak boleh negatif.']]
            );
        }

        return $normalized;
    }
}

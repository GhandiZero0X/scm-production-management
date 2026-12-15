<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\IrReceiptQueueServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * API-13: Validates & registers IR / Hold Resolution results for Warehouse IR Receipt queue.
 */
class IrReceiptQueueService implements IrReceiptQueueServiceInterface
{
    private BaseConnection $db;
    private IdempotencyGuard $idempotency;

    public function __construct(?BaseConnection $db = null, ?IdempotencyGuard $idempotency = null)
    {
        $this->db          = $db ?? Database::connect();
        $this->idempotency = $idempotency ?? new IdempotencyGuard($this->db);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function enqueueOrPost(array $payload, ?string $idempotencyKey = null): array
    {
        $irId             = (int) ($payload['inspection_report_id'] ?? 0);
        $holdResolutionId = isset($payload['hold_resolution_id']) && $payload['hold_resolution_id'] !== ''
            ? (int) $payload['hold_resolution_id']
            : null;
        $qtyAccepted      = bcadd((string) ($payload['qty_accepted'] ?? '0'), '0', 4);
        $qtyHold          = bcadd((string) ($payload['qty_hold'] ?? '0'), '0', 4);
        $qtyRejected      = bcadd((string) ($payload['qty_rejected'] ?? '0'), '0', 4);
        $holdNotes        = isset($payload['hold_notes']) ? trim((string) $payload['hold_notes']) : '';

        if ($irId <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'inspection_report_id wajib valid.');
        }

        if (bccomp($qtyHold, '0.0000', 4) > 0 && $holdNotes === '') {
            throw DomainValidationException::unprocessable(
                'VAL-102b',
                'Catatan alasan barang Hold wajib diisi apabila kuantitas Hold lebih dari 0.'
            );
        }

        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $idempotencyKey = $this->idempotency->requireKey($idempotencyKey);
            $this->idempotency->assertUniqueKey('ir_receipts', $idempotencyKey, 'VAL-086');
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
                'Dokumen IR atau penyelesaian Hold ini sudah pernah diposting sebelumnya.'
            );
        }

        return [
            'receipt_queue_status' => 'READY_FOR_WAREHOUSE',
            'inspection_report_id' => $irId,
            'hold_resolution_id'   => $holdResolutionId,
            'postable_accepted'    => $qtyAccepted,
            'postable_rejected'    => $qtyRejected,
            'quarantined_hold'     => $qtyHold,
        ];
    }
}

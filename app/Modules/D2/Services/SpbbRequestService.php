<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\SpbbRequestServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * API-10: Creates SPBB request documents (AWAL | LANJUTAN | WO_QC) in Requested status.
 */
class SpbbRequestService implements SpbbRequestServiceInterface
{
    /**
     * @var list<string>
     */
    private const VALID_TYPES = ['AWAL', 'LANJUTAN', 'WO_QC'];

    private BaseConnection $db;
    private DocumentSequenceServiceInterface $sequence;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotency;

    public function __construct(
        ?BaseConnection $db = null,
        ?DocumentSequenceServiceInterface $sequence = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null
    ) {
        $this->db          = $db ?? Database::connect();
        $this->sequence    = $sequence ?? new DocumentSequenceService($this->db);
        $this->auditLog    = $auditLog ?? new AuditLogService($this->db);
        $this->idempotency = $idempotency ?? new IdempotencyGuard($this->db);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function createRequest(array $payload, ?string $idempotencyKey = null): array
    {
        $spbbType     = strtoupper(trim((string) ($payload['spbb_type'] ?? '')));
        $proId        = (int) ($payload['pro_id'] ?? 0);
        $woId         = (int) ($payload['wo_id'] ?? 0);
        $parentSpbbId = isset($payload['parent_spbb_id']) && $payload['parent_spbb_id'] !== '' ? (int) $payload['parent_spbb_id'] : null;
        $requestNotes = isset($payload['request_notes']) && trim((string) $payload['request_notes']) !== '' ? trim((string) $payload['request_notes']) : null;
        $requestedBy  = (int) ($payload['requested_by'] ?? 0);
        $items        = $payload['items'] ?? [];

        if (! in_array($spbbType, self::VALID_TYPES, true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'spbb_type tidak valid (AWAL | LANJUTAN | WO_QC).');
        }

        if ($proId <= 0 || $woId <= 0 || $requestedBy <= 0 || ! is_array($items) || $items === []) {
            throw DomainValidationException::unprocessable('VAL-002', 'pro_id, wo_id, requested_by, dan items wajib diisi.');
        }

        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $idempotencyKey = $this->idempotency->requireKey($idempotencyKey);
            $this->idempotency->assertUniqueKey('spbb_documents', $idempotencyKey, 'VAL-082');
        } else {
            $idempotencyKey = null;
        }

        if ($spbbType === 'LANJUTAN') {
            if ($parentSpbbId === null || $parentSpbbId <= 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-083',
                    'SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal (parent_spbb_id) yang valid.'
                );
            }

            if ($requestNotes === null) {
                throw DomainValidationException::unprocessable(
                    'VAL-068a',
                    'Alasan kenapa bahan yang sudah dilebihkan habis wajib diisi untuk SPBB Lanjutan.'
                );
            }

            $parent = $this->db->query(
                "SELECT id, pro_id, wo_id, spbb_type, status FROM spbb_documents WHERE id = ? AND spbb_type = 'AWAL' LIMIT 1",
                [$parentSpbbId]
            )->getRowArray();

            if ($parent === null || (int) $parent['pro_id'] !== $proId || (int) $parent['wo_id'] !== $woId) {
                throw DomainValidationException::unprocessable(
                    'VAL-083',
                    'SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal (parent_spbb_id) yang valid.'
                );
            }
        }

        if ($spbbType === 'AWAL') {
            $existingAwal = $this->db->query(
                "SELECT id FROM spbb_documents WHERE wo_id = ? AND spbb_type = 'AWAL' LIMIT 1",
                [$woId]
            )->getRowArray();

            if ($existingAwal !== null) {
                throw DomainValidationException::conflict(
                    'VAL-082',
                    'SPBB untuk level Work Order ini sudah pernah diterbitkan.'
                );
            }
        }

        $validatedItems = [];
        foreach ($items as $entry) {
            $itemId       = (int) ($entry['item_id'] ?? 0);
            $qtyRequested = bcadd((string) ($entry['qty_requested'] ?? '0'), '0', 4);
            $stdCost      = bcadd((string) ($entry['standard_cost_snapshot'] ?? '0'), '0', 2);

            if ($itemId <= 0 || bccomp($qtyRequested, '0.0000', 4) <= 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Qty permintaan SPBB harus lebih dari 0.');
            }

            $itemRow = $this->db->query(
                'SELECT id, item_type, is_active FROM items WHERE id = ? LIMIT 1',
                [$itemId]
            )->getRowArray();

            if ($itemRow === null) {
                throw DomainValidationException::notFound('VAL-077', 'Item bahan baku tidak ditemukan.');
            }

            if ((string) $itemRow['item_type'] === 'JASA' || (string) $itemRow['item_type'] === 'FG') {
                throw DomainValidationException::unprocessable(
                    'VAL-077',
                    'Item bertipe JASA atau FG tidak dapat diminta melalui SPBB.'
                );
            }

            $validatedItems[] = [
                'item_id'                => $itemId,
                'qty_requested'          => $qtyRequested,
                'standard_cost_snapshot' => $stdCost,
            ];
        }

        $nowWib = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:sP');

        $this->db->transBegin();

        try {
            $seq        = $this->sequence->generateNext('SPBB');
            $spbbNumber = $seq['document_number'];

            $doc = $this->db->query(
                <<<'SQL'
                INSERT INTO spbb_documents (
                    spbb_number, spbb_type, pro_id, wo_id, parent_spbb_id,
                    status, request_notes, idempotency_key, requested_by, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, 'Requested', ?, ?, ?, ?, ?)
                RETURNING id
                SQL,
                [
                    $spbbNumber,
                    $spbbType,
                    $proId,
                    $woId,
                    $parentSpbbId,
                    $requestNotes,
                    $idempotencyKey,
                    $requestedBy,
                    $nowWib,
                    $nowWib,
                ]
            )->getRowArray();

            $spbbId = (int) $doc['id'];

            foreach ($validatedItems as $vi) {
                $this->db->query(
                    <<<'SQL'
                    INSERT INTO spbb_items (spbb_id, item_id, qty_requested, qty_issued, standard_cost_snapshot)
                    VALUES (?, ?, ?, 0.0000, ?)
                    SQL,
                    [$spbbId, $vi['item_id'], $vi['qty_requested'], $vi['standard_cost_snapshot']]
                );
            }

            $this->auditLog->record([
                'event_category'  => 'TRANSACTION',
                'domain_code'     => 'D2',
                'action'          => 'CREATE',
                'status'          => 'SUCCESS',
                'entity_type'     => 'spbb_documents',
                'entity_id'       => $spbbId,
                'entity_label'    => $spbbNumber,
                'document_number' => $spbbNumber,
                'parent_spbb_id'  => $parentSpbbId,
                'new_values'      => [
                    'spbb_type' => $spbbType,
                    'pro_id'    => $proId,
                    'wo_id'     => $woId,
                    'status'    => 'Requested',
                ],
                'payload'         => [
                    'items_count'     => count($validatedItems),
                    'idempotency_key' => $idempotencyKey,
                ],
                'source'          => 'app',
                'user_id'         => $requestedBy,
            ]);

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return [
            'spbb_id'     => $spbbId,
            'spbb_number' => $spbbNumber,
            'spbb_type'   => $spbbType,
            'status'      => 'Requested',
        ];
    }
}

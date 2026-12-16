<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\SpbbRequestServiceInterface;
use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Services\Bridge\D3\BridgeWorkOrderQueryService;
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
    private WorkOrderQueryServiceInterface $woQuery;

    public function __construct(
        ?BaseConnection $db = null,
        ?DocumentSequenceServiceInterface $sequence = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null,
        ?WorkOrderQueryServiceInterface $woQuery = null
    ) {
        $this->db          = $db ?? Database::connect();
        $this->sequence    = $sequence ?? new DocumentSequenceService($this->db);
        $this->auditLog    = $auditLog ?? new AuditLogService($this->db);
        $this->idempotency = $idempotency ?? new IdempotencyGuard($this->db);
        $this->woQuery     = $woQuery ?? new BridgeWorkOrderQueryService($this->db);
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

        // Validate WO existence, PRO ownership, and WO status via D3 API-21
        $wo = $this->woQuery->getById($woId);
        if ((int) ($wo['pro_id'] ?? 0) !== $proId) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Work Order tidak sesuai dengan Production Order (pro_id) yang dipilih.'
            );
        }

        $woStatus = (string) ($wo['status'] ?? '');
        $woType   = strtoupper(trim((string) ($wo['wo_type'] ?? '')));

        if ($spbbType === 'AWAL') {
            if ($woStatus !== 'Released') {
                throw DomainValidationException::unprocessable(
                    'VAL-081',
                    'SPBB Awal hanya dapat dibuat untuk Work Order berstatus Released.'
                );
            }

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
        } elseif ($spbbType === 'WO_QC') {
            if ($woType !== 'QC' || $woStatus !== 'Released') {
                throw DomainValidationException::unprocessable(
                    'VAL-081',
                    'SPBB WO-QC hanya dapat dibuat untuk Work Order bertipe QC berstatus Released.'
                );
            }
        } elseif ($spbbType === 'LANJUTAN') {
            if (! in_array($woStatus, ['Released', 'In Progress', 'Rework'], true)) {
                throw DomainValidationException::unprocessable(
                    'VAL-067',
                    'Request hanya dapat diajukan untuk WO yang sedang berjalan atau berstatus Rework.'
                );
            }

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

            if (
                $parent === null
                || (int) $parent['pro_id'] !== $proId
                || (int) $parent['wo_id'] !== $woId
                || (string) $parent['status'] !== 'Posted'
            ) {
                throw DomainValidationException::unprocessable(
                    'VAL-083',
                    'SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal (parent_spbb_id) yang valid.'
                );
            }
        }

        $validatedItems = [];
        foreach ($items as $entry) {
            if (! is_array($entry)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Format item permintaan SPBB tidak valid.');
            }

            $itemId       = (int) ($entry['item_id'] ?? 0);
            $qtyRequested = $this->normalizePositiveQty($entry['qty_requested'] ?? null);
            $stdCost      = $this->normalizeNonNegMoney($entry['standard_cost_snapshot'] ?? '0');

            if ($itemId <= 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'item_id permintaan SPBB wajib valid.');
            }

            $itemRow = $this->db->query(
                'SELECT id, item_type, is_active FROM items WHERE id = ? LIMIT 1',
                [$itemId]
            )->getRowArray();

            if ($itemRow === null) {
                throw DomainValidationException::notFound(
                    'VAL-077',
                    'Item bahan baku tidak ditemukan, tidak aktif, atau bertipe non-inventori (Jasa).'
                );
            }

            $isActive = is_bool($itemRow['is_active'])
                ? $itemRow['is_active']
                : in_array($itemRow['is_active'], [true, 1, '1', 't', 'true', 'TRUE'], true);

            $itemType = (string) $itemRow['item_type'];
            if (! $isActive || $itemType === 'JASA' || $itemType === 'FG') {
                throw DomainValidationException::unprocessable(
                    'VAL-077',
                    'Item bertipe JASA, FG, atau tidak aktif tidak dapat diminta melalui SPBB.'
                );
            }

            if ($spbbType === 'WO_QC' && $itemType !== 'QC_CONSUMABLE') {
                throw DomainValidationException::unprocessable(
                    'VAL-077',
                    'SPBB WO-QC hanya diperbolehkan untuk item bertipe QC_CONSUMABLE.'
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

            $auditPayload = [
                'items_count'     => count($validatedItems),
                'idempotency_key' => $idempotencyKey,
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
                'payload'         => $auditPayload,
                'source'          => $auditSource,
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

    private function normalizePositiveQty(mixed $rawQty): string
    {
        if (is_int($rawQty) || is_float($rawQty)) {
            $str = number_format((float) $rawQty, 4, '.', '');
        } elseif (is_string($rawQty)) {
            $str = trim($rawQty);
        } else {
            throw DomainValidationException::unprocessable('VAL-002', 'Qty permintaan SPBB harus lebih dari 0.');
        }

        if (! preg_match('/^\d+(\.\d+)?$/', $str)) {
            throw DomainValidationException::unprocessable('VAL-002', 'Qty permintaan SPBB harus lebih dari 0.');
        }

        $normalized = bcadd($str, '0', 4);
        if (bccomp($normalized, '0.0000', 4) <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'Qty permintaan SPBB harus lebih dari 0.');
        }

        return $normalized;
    }

    private function normalizeNonNegMoney(mixed $rawMoney): string
    {
        if (is_int($rawMoney) || is_float($rawMoney)) {
            $str = number_format((float) $rawMoney, 2, '.', '');
        } elseif (is_string($rawMoney)) {
            $str = trim($rawMoney);
            if ($str === '') {
                $str = '0';
            }
        } else {
            throw DomainValidationException::unprocessable('VAL-002', 'standard_cost_snapshot harus numerik >= 0.');
        }

        if (! preg_match('/^\d+(\.\d+)?$/', $str)) {
            throw DomainValidationException::unprocessable('VAL-002', 'standard_cost_snapshot harus numerik >= 0.');
        }

        return bcadd($str, '0', 2);
    }
}

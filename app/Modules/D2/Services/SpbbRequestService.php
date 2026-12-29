<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\SpbbRequestServiceInterface;
use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Contracts\Sys\DocumentSequenceServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D2\Support\D2ValidationHelper;
use App\Modules\D3\Services\WorkOrderQueryService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * API-10: Creates SPBB request documents (AWAL | LANJUTAN) in Requested status.
 */
class SpbbRequestService implements SpbbRequestServiceInterface
{
    /**
     * @var list<string>
     */
    private const VALID_TYPES = ['AWAL', 'LANJUTAN'];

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
        $this->woQuery     = $woQuery ?? new WorkOrderQueryService($this->db);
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
        $requestNotes = D2ValidationHelper::normalizeOptionalText(
            $payload['request_notes'] ?? null,
            D2ValidationHelper::MAX_TEXT_NOTES_LENGTH,
            'request_notes',
            'spbb_lanjutan_notes_max',
            'Catatan permintaan SPBB maksimal 1000 karakter.'
        );
        $requestedBy  = (int) ($payload['requested_by'] ?? 0);
        $items        = $payload['items'] ?? [];

        if (! in_array($spbbType, self::VALID_TYPES, true)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                D2ValidationHelper::msg('spbb_type_invalid', [], 'Jenis SPBB tidak valid (AWAL atau LANJUTAN).')
            );
        }

        if ($proId <= 0 || $woId <= 0 || $requestedBy <= 0 || ! is_array($items) || $items === []) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                D2ValidationHelper::msg('spbb_req_fields', [], 'Production Order, Work Order, pemohon, dan daftar item wajib diisi.')
            );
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
        if (! in_array($woType, ['L1', 'L2', 'L3'], true)) {
            throw DomainValidationException::unprocessable('VAL-002', 'SPBB hanya untuk Work Order L1, L2, atau L3.');
        }

        if ($spbbType === 'AWAL') {
            if ($woStatus !== 'Released') {
                throw DomainValidationException::unprocessable(
                    'VAL-081',
                    D2ValidationHelper::msg('spbb_awal_wo_released', [], 'SPBB Awal hanya dapat dibuat untuk Work Order berstatus Released.')
                );
            }

            $existingAwal = $this->db->query(
                "SELECT id FROM spbb_documents WHERE wo_id = ? AND spbb_type = 'AWAL' LIMIT 1",
                [$woId]
            )->getRowArray();

            if ($existingAwal !== null) {
                throw DomainValidationException::conflict(
                    'VAL-082',
                    D2ValidationHelper::msg('spbb_awal_duplicate', [], 'SPBB untuk level Work Order ini sudah pernah diterbitkan.')
                );
            }
        } elseif ($spbbType === 'LANJUTAN') {
            $woQcStatus = strtoupper(trim((string) ($wo['qc_status'] ?? '')));
            $completedWaitingQc = $woStatus === 'Completed' && $woQcStatus === 'PENDING';
            if (! in_array($woStatus, ['Released', 'In Progress', 'Rework'], true) && ! $completedWaitingQc) {
                throw DomainValidationException::unprocessable(
                    'VAL-067',
                    D2ValidationHelper::msg('spbb_lanjutan_wo_status', [], 'SPBB Lanjutan hanya dapat diajukan saat WO Released, In Progress, Rework, atau Completed menunggu inspeksi QC.')
                );
            }

            if ($parentSpbbId === null || $parentSpbbId <= 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-083',
                    D2ValidationHelper::msg('spbb_lanjutan_parent_required', [], 'SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal yang valid.'),
                    ['parent_spbb_id' => [D2ValidationHelper::msg('spbb_lanjutan_parent_required', [], 'SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal yang valid.')]]
                );
            }

            if ($requestNotes === null) {
                $notesMsg = D2ValidationHelper::msg('spbb_lanjutan_notes_required', [], 'Catatan alasan permintaan wajib diisi untuk SPBB Lanjutan.');
                throw DomainValidationException::unprocessable(
                    'VAL-068a',
                    $notesMsg,
                    ['request_notes' => [$notesMsg]]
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
                    D2ValidationHelper::msg('spbb_lanjutan_parent_required', [], 'SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal yang valid.'),
                    ['parent_spbb_id' => [D2ValidationHelper::msg('spbb_lanjutan_parent_required', [], 'SPBB Lanjutan wajib terhubung ke dokumen SPBB Awal yang valid.')]]
                );
            }
        }

        $validatedItems = [];
        foreach (array_values($items) as $idx => $entry) {
            if (! is_array($entry)) {
                throw DomainValidationException::unprocessable('VAL-002', 'Format item permintaan SPBB tidak valid.');
            }

            $itemId  = (int) ($entry['item_id'] ?? 0);
            $stdCost = $this->normalizeNonNegMoney($entry['standard_cost_snapshot'] ?? '0');

            if ($itemId <= 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'item_id permintaan SPBB wajib valid.');
            }

            $itemRow = $this->db->query(
                'SELECT id, item_type, is_active, (SELECT code FROM units WHERE id = items.unit_id LIMIT 1) AS unit_code FROM items WHERE id = ? LIMIT 1',
                [$itemId]
            )->getRowArray();

            if ($itemRow === null) {
                throw DomainValidationException::notFound(
                    'VAL-077',
                    D2ValidationHelper::msg('spbb_item_invalid', [], 'Item bahan baku tidak ditemukan, tidak aktif, atau bertipe non-inventori (Jasa).')
                );
            }

            $isActive = is_bool($itemRow['is_active'])
                ? $itemRow['is_active']
                : in_array($itemRow['is_active'], [true, 1, '1', 't', 'true', 'TRUE'], true);

            $itemType = (string) $itemRow['item_type'];
            if (! $isActive || ! in_array($itemType, ['RM', 'QC_CONSUMABLE'], true)) {
                throw DomainValidationException::unprocessable(
                    'VAL-077',
                    D2ValidationHelper::msg('spbb_item_invalid', [], 'Item bahan baku tidak ditemukan, tidak aktif, atau bertipe non-inventori (Jasa).')
                );
            }
            if ($spbbType === 'LANJUTAN' && $woStatus === 'Completed' && $itemType !== 'QC_CONSUMABLE') {
                throw DomainValidationException::unprocessable(
                    'VAL-067',
                    'Saat WO Completed menunggu inspeksi QC, SPBB Lanjutan hanya untuk Perlengkapan QC.'
                );
            }

            $unitCode     = isset($itemRow['unit_code']) ? (string) $itemRow['unit_code'] : null;
            $qtyRequested = $this->normalizePositiveQty($entry['qty_requested'] ?? null, $unitCode, "items.{$idx}.qty_requested");

            $validatedItems[] = [
                'item_id'                => $itemId,
                'item_type'              => $itemType,
                'qty_requested'          => $qtyRequested,
                'standard_cost_snapshot' => $stdCost,
            ];
        }

        $this->assertSnapshotAllocation($spbbType, $woId, $validatedItems);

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
                    'reason'    => $requestNotes,
                    'items'     => array_map(static fn (array $item): array => [
                        'item_id' => (int) $item['item_id'],
                        'item_type' => (string) $item['item_type'],
                        'qty_requested' => (string) $item['qty_requested'],
                    ], $validatedItems),
                ],
                'payload'         => $auditPayload,
                'source'          => $auditSource,
                'user_id'         => $requestedBy,
            ]);

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            if ($e instanceof DomainValidationException) {
                throw $e;
            }

            if (str_contains(strtolower($e->getMessage()), 'idempotency_key')) {
                throw DomainValidationException::conflict(
                    'VAL-082',
                    D2ValidationHelper::msg('spbb_awal_duplicate', [], 'SPBB untuk level Work Order ini sudah pernah diterbitkan.')
                );
            }

            if (function_exists('log_message')) {
                log_message('error', '[SpbbRequestService::createRequest] {message}', ['message' => $e->getMessage()]);
            }

            throw new DomainValidationException(
                'VAL-004',
                D2ValidationHelper::msg('tx_failed', [], 'Transaksi gagal diproses dan seluruh perubahan dibatalkan. Silakan coba lagi.'),
                500,
                [],
                $e
            );
        }

        return [
            'spbb_id'     => $spbbId,
            'spbb_number' => $spbbNumber,
            'spbb_type'   => $spbbType,
            'status'      => 'Requested',
        ];
    }

    /**
     * SPBB hanya mengikuti snapshot WO L1, L2, atau L3. SPBB Awal tidak
     * melebihi kebutuhan neto sesudah sisa WH-PROD, SPBB Lanjutan hanya
     * sesudah cadangan habis. Untuk Perlengkapan QC sisa alokasi juga
     * harus habis, karena cadangan pemeriksaan ulang adalah bagian dari
     * alokasi standar yang sama.
     *
     * @param list<array<string, mixed>> $validatedItems
     */
    private function assertSnapshotAllocation(string $spbbType, int $woId, array $validatedItems): void
    {
        $rows = $this->db->query(
            '/*spbb-snapshot-check*/ SELECT item_id, item_type_snapshot, qty_required, qty_additional, qty_from_wh_prod, qty_recipe, qty_reserve, qty_reserve_used, qty_consumed, qty_leftover FROM wo_bom_snapshots WHERE work_order_id = ?',
            [$woId]
        )->getResultArray();
        if ($rows === []) {
            throw DomainValidationException::unprocessable('VAL-002', 'Snapshot kebutuhan Work Order tidak ditemukan, SPBB tidak dapat diterbitkan.');
        }

        $byItem = [];
        foreach ($rows as $row) {
            $itemId = (int) $row['item_id'];
            if (! isset($byItem[$itemId])) {
                $byItem[$itemId] = [
                    'item_type' => (string) $row['item_type_snapshot'],
                    'qty_required' => '0.0000',
                    'qty_additional' => '0.0000',
                    'qty_from_wh_prod' => '0.0000',
                    'qty_reserve' => '0.0000',
                    'qty_reserve_used' => '0.0000',
                    'qty_consumed' => '0.0000',
                ];
            }
            foreach (['qty_required', 'qty_additional', 'qty_from_wh_prod', 'qty_reserve', 'qty_reserve_used', 'qty_consumed'] as $field) {
                $byItem[$itemId][$field] = bcadd($byItem[$itemId][$field], bcadd((string) ($row[$field] ?? '0'), '0', 4), 4);
            }
        }

        $requestedByItem = [];
        foreach ($validatedItems as $item) {
            $itemId = (int) $item['item_id'];
            $requestedByItem[$itemId] = bcadd($requestedByItem[$itemId] ?? '0.0000', (string) $item['qty_requested'], 4);
            if (! isset($byItem[$itemId]) || $byItem[$itemId]['item_type'] !== (string) $item['item_type']) {
                throw DomainValidationException::unprocessable('VAL-002', 'Item SPBB tidak terdaftar pada snapshot kebutuhan Work Order ini.');
            }
        }

        foreach ($requestedByItem as $itemId => $qtyRequested) {
            $snap = $byItem[$itemId];
            if ($spbbType === 'AWAL') {
                $netRequired = bcsub($snap['qty_required'], $snap['qty_from_wh_prod'], 4);
                if (bccomp($netRequired, '0.0000', 4) < 0) {
                    $netRequired = '0.0000';
                }
                if (bccomp($qtyRequested, $netRequired, 4) > 0) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Kuantitas SPBB Awal melebihi kebutuhan snapshot sesudah dipotong sisa WH-PROD.');
                }
                continue;
            }

            $reserveRemaining = bcsub($snap['qty_reserve'], $snap['qty_reserve_used'], 4);
            if (bccomp($reserveRemaining, '0.0000', 4) > 0) {
                throw DomainValidationException::unprocessable('VAL-002', 'Cadangan item ini masih tersisa ' . $reserveRemaining . ', SPBB Lanjutan ditolak selama cadangan masih ada.');
            }
            if ($snap['item_type'] === 'QC_CONSUMABLE') {
                $allocation = bcadd($snap['qty_required'], $snap['qty_additional'], 4);
                $allocationRemaining = bcsub($allocation, $snap['qty_consumed'], 4);
                if (bccomp($allocationRemaining, '0.0000', 4) > 0) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Sisa Perlengkapan QC masih ' . $allocationRemaining . ', SPBB Lanjutan ditolak selama cadangan dan sisa alokasi belum habis.');
                }
            }
        }
    }

    private function normalizePositiveQty(mixed $rawQty, ?string $unitCode = null, string $fieldKey = 'qty_requested'): string
    {
        $check = D2ValidationHelper::validateQuantity($rawQty, $unitCode);
        if (! $check['valid'] || $check['value'] === null) {
            $msg = D2ValidationHelper::quantityErrorMessage(
                (string) ($check['reason'] ?? 'invalid'),
                $unitCode,
                'qty_positive',
                'Kuantitas permintaan SPBB harus lebih dari 0.'
            );
            throw DomainValidationException::unprocessable('VAL-002', $msg, [$fieldKey => [$msg]]);
        }

        return $check['value'];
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

<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\WhProdConsumptionServiceInterface;
use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Modules\D3\Services\WorkOrderQueryService;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * API-12: Deducts net consumption (PROD_CONSUME) from WH-PROD FEFO batches after WO Completed & LULUS QC.
 */
class WhProdConsumptionService implements WhProdConsumptionServiceInterface
{
    private BaseConnection $db;
    private StockMutationService $stockMutation;
    private AuditLogServiceInterface $auditLog;
    private IdempotencyGuard $idempotency;
    private ?string $clockDate;
    private WorkOrderQueryServiceInterface $woQuery;

    public function __construct(
        ?BaseConnection $db = null,
        ?StockMutationService $stockMutation = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null,
        ?string $clockDate = null,
        ?WorkOrderQueryServiceInterface $woQuery = null
    ) {
        $this->db            = $db ?? Database::connect();
        $this->stockMutation = $stockMutation ?? new StockMutationService(null, $this->db);
        $this->auditLog      = $auditLog ?? new AuditLogService($this->db);
        $this->idempotency   = $idempotency ?? new IdempotencyGuard($this->db);
        $this->clockDate     = $clockDate;
        $this->woQuery       = $woQuery ?? new WorkOrderQueryService($this->db);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function consumeNet(array $payload, ?string $idempotencyKey = null): array
    {
        if (strtoupper(trim((string) ($payload['consumption_type'] ?? ''))) === 'QC_INSPECTION') {
            return $this->consumeQcConsumables($payload, $idempotencyKey);
        }
        if (strtoupper(trim((string) ($payload['consumption_type'] ?? ''))) === 'RM_DELTA') {
            return $this->consumeRmDelta($payload, $idempotencyKey);
        }
        $workOrderId = (int) ($payload['work_order_id'] ?? 0);
        $woNumber    = trim((string) ($payload['wo_number'] ?? ''));
        $consumedBy  = (int) ($payload['consumed_by'] ?? 0);
        $items       = $payload['items'] ?? [];

        if ($workOrderId <= 0 || $woNumber === '' || $consumedBy <= 0 || ! is_array($items) || $items === []) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'work_order_id, wo_number, consumed_by, dan items wajib diisi.'
            );
        }

        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $idempotencyKey = $this->idempotency->requireKey($idempotencyKey);
            $this->idempotency->assertUniqueInAuditLog('D2', 'PROD_CONSUME', $idempotencyKey, 'VAL-086');
        } else {
            $idempotencyKey = null;
        }

        // Validate WO status Completed & qc_status LULUS via D3 API-21 (FR-D3-07)
        $wo = $this->woQuery->getById($workOrderId);
        if (isset($payload['pro_id']) && (int) $payload['pro_id'] > 0 && isset($wo['pro_id']) && (int) $wo['pro_id'] !== (int) $payload['pro_id']) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Work Order tidak sesuai dengan Production Order (pro_id) yang dipilih.'
            );
        }

        $woStatus = trim((string) ($wo['status'] ?? ''));
        $qcStatus = strtoupper(trim((string) ($wo['qc_status'] ?? '')));
        if ($woStatus !== 'Completed' || $qcStatus !== 'LULUS') {
            throw DomainValidationException::unprocessable(
                'VAL-061',
                'Konsumsi bahan WH-PROD hanya dapat diposting setelah Work Order berstatus Completed dan Lulus QC.',
                ['work_order_id' => ['Work Order harus berstatus Completed dengan qc_status LULUS.']]
            );
        }

        $whProd = $this->db->query("SELECT id FROM warehouses WHERE code = 'WH-PROD' LIMIT 1")->getRowArray();
        if ($whProd === null) {
            throw DomainValidationException::notFound('VAL-002', 'Gudang WH-PROD tidak ditemukan.');
        }
        $whProdId = (int) $whProd['id'];

        $todayStr = ($this->clockDate !== null && trim($this->clockDate) !== '')
            ? trim($this->clockDate)
            : (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        $consumedBatches = [];

        $this->db->transBegin();

        try {
            $this->db->query('/*wh-prod-lock*/ SELECT pg_advisory_xact_lock(hashtext(?))', ['prod-consume-wo-' . $workOrderId]);
            $lockedWo = $this->db->query(
                '/*wh-prod-wo-lock*/ SELECT id, pro_id, wo_number, status, qc_status FROM work_orders WHERE id = ? FOR UPDATE',
                [$workOrderId]
            )->getRowArray();
            if ($lockedWo === null || (string) $lockedWo['status'] !== 'Completed' || strtoupper((string) $lockedWo['qc_status']) !== 'LULUS'
                || (string) $lockedWo['wo_number'] !== $woNumber) {
                throw DomainValidationException::unprocessable('VAL-061', 'Konsumsi bahan WH-PROD hanya dapat diposting setelah Work Order berstatus Completed dan Lulus QC.');
            }
            $alreadyConsumed = $this->db->query(
                "/*wh-prod-used*/ SELECT id FROM master_log_activities WHERE domain_code = 'D2' AND action = 'PROD_CONSUME' AND status = 'SUCCESS' AND entity_type = 'work_orders' AND entity_id = ? LIMIT 1",
                [$workOrderId]
            )->getRowArray();
            if ($alreadyConsumed !== null) {
                throw DomainValidationException::conflict('VAL-086', 'Konsumsi WH-PROD untuk Work Order ini sudah pernah diposting.');
            }
            // Item dan qty diturunkan dari snapshot WO, payload hanya dicocokkan.
            $snapRows = $this->db->query(
                "/*wh-prod-snapshots*/ SELECT item_id, qty_consumed, qty_leftover, qty_from_wh_prod FROM wo_bom_snapshots WHERE work_order_id = ? AND item_type_snapshot = 'RM' ORDER BY item_id ASC",
                [$workOrderId]
            )->getResultArray();
            $derived = [];
            foreach ($snapRows as $snap) {
                $iid = (int) $snap['item_id'];
                if (! isset($derived[$iid])) {
                    $derived[$iid] = ['item_id' => $iid, 'qty_consumed' => '0.0000', 'qty_leftover' => '0.0000', 'qty_from_wh_prod' => '0.0000'];
                }
                foreach (['qty_consumed', 'qty_leftover', 'qty_from_wh_prod'] as $f) {
                    $derived[$iid][$f] = bcadd($derived[$iid][$f], bcadd((string) ($snap[$f] ?? '0'), '0', 4), 4);
                }
            }
            $payloadByItem = [];
            foreach ($items as $entry) {
                if (! is_array($entry)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Format items konsumsi WH-PROD tidak valid.');
                }
                $iid = (int) ($entry['item_id'] ?? 0);
                if ($iid <= 0 || isset($payloadByItem[$iid])) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Item konsumsi WH-PROD tidak boleh dobel.');
                }
                $itemRow = $this->db->query(
                    'SELECT id, item_type, is_active FROM items WHERE id = ? LIMIT 1',
                    [$iid]
                )->getRowArray();
                if ($itemRow !== null && in_array(strtoupper((string) ($itemRow['item_type'] ?? '')), ['JASA', 'FG'], true)) {
                    throw DomainValidationException::unprocessable(
                        'VAL-077',
                        'Item tipe JASA adalah non-inventori dan tidak boleh dicatat pada transaksi stok gudang.'
                    );
                }
                $payloadByItem[$iid] = $entry;
            }
            foreach ($derived as $iid => $d) {
                if (bccomp($d['qty_consumed'], '0.0000', 4) <= 0) {
                    continue;
                }
                if (! isset($payloadByItem[$iid])
                    || bccomp($this->normalizeNonNegQty($payloadByItem[$iid]['qty_consumed'] ?? '0'), $d['qty_consumed'], 4) !== 0
                    || (isset($payloadByItem[$iid]['qty_leftover']) && bccomp($this->normalizeNonNegQty($payloadByItem[$iid]['qty_leftover']), $d['qty_leftover'], 4) !== 0)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Kuantitas konsumsi WH-PROD harus sama dengan snapshot Work Order.');
                }
            }
            foreach ($payloadByItem as $iid => $entry) {
                if (! isset($derived[$iid]) || bccomp($derived[$iid]['qty_consumed'], '0.0000', 4) <= 0) {
                    if (bccomp($this->normalizeNonNegQty($entry['qty_consumed'] ?? '0'), '0.0000', 4) > 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Item konsumsi WH-PROD tidak ada pada snapshot bahan baku Work Order ini.');
                    }
                }
            }
            $items = array_values(array_filter($derived, static fn (array $d): bool => bccomp($d['qty_consumed'], '0.0000', 4) > 0));
            foreach ($items as $entry) {
                $itemId      = (int) ($entry['item_id'] ?? 0);
                $qtyConsumed = $this->normalizeNonNegQty($entry['qty_consumed'] ?? '0');
                $qtyLeftover = $this->normalizeNonNegQty($entry['qty_leftover'] ?? '0');

                if (bccomp($qtyConsumed, '0.0000', 4) < 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-063b',
                        'Kuantitas konsumsi bahan baku tidak boleh negatif.'
                    );
                }

                if (bccomp($qtyLeftover, '0.0000', 4) < 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-063b',
                        'Kuantitas sisa bahan baku tidak boleh negatif.'
                    );
                }

                if ($itemId > 0) {
                    $itemRow = $this->db->query(
                        'SELECT id, item_type, is_active FROM items WHERE id = ? LIMIT 1',
                        [$itemId]
                    )->getRowArray();
                    if ($itemRow !== null && in_array(strtoupper((string) ($itemRow['item_type'] ?? '')), ['JASA', 'FG'], true)) {
                        throw DomainValidationException::unprocessable(
                            'VAL-077',
                            'Item tipe JASA adalah non-inventori dan tidak boleh dicatat pada transaksi stok gudang.'
                        );
                    }
                }

                if (isset($entry['qty_from_wh_prod'], $entry['qty_spbb_issued'])) {
                    $totalReceived = bcadd(
                        $this->normalizeNonNegQty($entry['qty_from_wh_prod']),
                        $this->normalizeNonNegQty($entry['qty_spbb_issued']),
                        4
                    );
                    if (bccomp($qtyLeftover, $totalReceived, 4) > 0) {
                        throw DomainValidationException::unprocessable(
                            'VAL-063b',
                            'Kuantitas sisa bahan baku tidak boleh negatif dan tidak boleh melebihi total bahan yang diterima WO.'
                        );
                    }
                }

                if ($itemId <= 0 || bccomp($qtyConsumed, '0.0000', 4) <= 0) {
                    continue;
                }

                // Lock candidate FEFO balances in WH-PROD
                $balances = $this->db->query(
                    <<<'SQL'
                    SELECT sb.id, sb.location_id, sb.batch_id, sb.qty_on_hand,
                           b.batch_number, b.expired_date
                    FROM stock_balances sb
                    JOIN batches b ON b.id = sb.batch_id
                    WHERE sb.item_id = ?
                      AND sb.warehouse_id = ?
                      AND sb.sales_order_id IS NULL
                      AND sb.qty_on_hand > 0
                    ORDER BY b.expired_date ASC, sb.batch_id ASC
                    FOR UPDATE OF sb
                    SQL,
                    [$itemId, $whProdId]
                )->getResultArray();

                $remainingToConsume = $qtyConsumed;
                $expiredEncountered = false;

                foreach ($balances as $bal) {
                    if (bccomp($remainingToConsume, '0.0000', 4) <= 0) {
                        break;
                    }

                    $expiredDate = (string) $bal['expired_date'];
                    if ($expiredDate <= $todayStr) {
                        $expiredEncountered = true;
                        continue;
                    }

                    $available = bcadd((string) $bal['qty_on_hand'], '0', 4);
                    $deduct    = bccomp($available, $remainingToConsume, 4) >= 0 ? $remainingToConsume : $available;

                    $mutation = $this->stockMutation->stockOut([
                        'item_id'          => $itemId,
                        'warehouse_id'     => $whProdId,
                        'location_id'      => (int) $bal['location_id'],
                        'batch_id'         => (int) $bal['batch_id'],
                        'sales_order_id'   => null,
                        'qty'              => $deduct,
                        'reference_type'   => 'PROD_CONSUME',
                        'reference_id'     => $workOrderId,
                        'reference_number' => $woNumber,
                        'notes'            => "Pemakaian aktual {$woNumber}",
                        'created_by'       => $consumedBy,
                    ]);

                    $consumedBatches[] = [
                        'item_id'               => $itemId,
                        'batch_id'              => (int) $bal['batch_id'],
                        'batch_number'          => (string) $bal['batch_number'],
                        'qty_consumed'          => $deduct,
                        'remaining_wh_prod_qty' => $mutation['new_balance'],
                        'remaining_wh_prod'     => $mutation['new_balance'],
                        'expired_date'          => $expiredDate,
                    ];

                    $remainingToConsume = bcsub($remainingToConsume, $deduct, 4);
                }

                if (bccomp($remainingToConsume, '0.0000', 4) > 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-063b',
                        $expiredEncountered
                            ? 'Batch bahan sisa di Gudang Produksi sudah kedaluwarsa (Expired) dan tidak dapat digunakan.'
                            : 'Saldo aktif WH-PROD tidak mencukupi untuk konsumsi produksi.'
                    );
                }
            }

            $auditPayload = ['idempotency_key' => $idempotencyKey];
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
                'action'          => 'PROD_CONSUME',
                'status'          => 'SUCCESS',
                'entity_type'     => 'work_orders',
                'entity_id'       => $workOrderId,
                'entity_label'    => $woNumber,
                'document_number' => $woNumber,
                'new_values'      => ['consumed_batches' => $consumedBatches],
                'payload'         => $auditPayload,
                'source'          => $auditSource,
                'user_id'         => $consumedBy,
            ]);

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return [
            'wo_number'        => $woNumber,
            'consumed_batches' => $consumedBatches,
        ];
    }

    /**
     * Potong selisih (delta = qty_consumed - qty_consumed_posted) dari WH-PROD FEFO
     * saat WO diselesaikan (termasuk perbaikan ulang Rework), tanpa reversal.
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function consumeRmDelta(array $payload, ?string $idempotencyKey = null): array
    {
        $workOrderId = (int) ($payload['work_order_id'] ?? 0);
        $woNumber    = trim((string) ($payload['wo_number'] ?? ''));
        $consumedBy  = (int) ($payload['consumed_by'] ?? 0);

        if ($workOrderId <= 0 || $woNumber === '' || $consumedBy <= 0) {
            throw DomainValidationException::unprocessable('VAL-002', 'work_order_id, wo_number, dan consumed_by wajib diisi.');
        }

        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $idempotencyKey = $this->idempotency->requireKey($idempotencyKey);
            $this->idempotency->assertUniqueInAuditLog('D2', 'PROD_CONSUME', $idempotencyKey, 'VAL-086');
        } else {
            $idempotencyKey = null;
        }

        $whProd = $this->db->query("SELECT id FROM warehouses WHERE code = 'WH-PROD' LIMIT 1")->getRowArray();
        if ($whProd === null) {
            throw DomainValidationException::notFound('VAL-002', 'Gudang WH-PROD tidak ditemukan.');
        }
        $whProdId = (int) $whProd['id'];

        $todayStr = ($this->clockDate !== null && trim($this->clockDate) !== '')
            ? trim($this->clockDate)
            : (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');

        $consumedBatches = [];
        $deltaTotal      = '0.0000';

        $this->db->transBegin();
        try {
            $this->db->query('/*wh-prod-delta-lock*/ SELECT pg_advisory_xact_lock(hashtext(?))', ['prod-consume-wo-' . $workOrderId]);
            $lockedWo = $this->db->query(
                '/*wh-prod-delta-wo*/ SELECT id, pro_id, wo_number, status, qc_status FROM work_orders WHERE id = ? FOR UPDATE',
                [$workOrderId]
            )->getRowArray();
            if ($lockedWo === null || (string) $lockedWo['status'] !== 'Completed' || (string) $lockedWo['wo_number'] !== $woNumber) {
                throw DomainValidationException::unprocessable('VAL-061', 'Pemotongan bahan WH-PROD hanya dilakukan saat Work Order berstatus Completed.');
            }

            $snapQuery = $this->db->query(
                "/*wh-prod-delta-snaps*/ SELECT id, item_id, qty_consumed, qty_consumed_posted
                 FROM wo_bom_snapshots
                 WHERE work_order_id = ? AND item_type_snapshot = 'RM'
                 ORDER BY item_id ASC, id ASC
                 FOR UPDATE",
                [$workOrderId]
            );
            if ($snapQuery === false) {
                $err = $this->db->error();
                throw new \RuntimeException('Gagal membaca snapshot bahan WO: ' . ($err['message'] ?? 'kolom qty_consumed_posted mungkin belum tersedia di database.'));
            }
            $snapRows = $snapQuery->getResultArray();

            foreach ($snapRows as $snap) {
                $snapId   = (int) $snap['id'];
                $itemId   = (int) $snap['item_id'];
                $consumed = bcadd((string) ($snap['qty_consumed'] ?? '0'), '0', 4);
                $posted   = bcadd((string) ($snap['qty_consumed_posted'] ?? '0'), '0', 4);
                $delta    = bcsub($consumed, $posted, 4);

                if (bccomp($delta, '0.0000', 4) < 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-063b',
                        'Pemakaian bahan tidak boleh lebih kecil dari jumlah yang sudah dipotong dari WH-PROD (' . $posted . ').'
                    );
                }
                if (bccomp($delta, '0.0000', 4) === 0) {
                    continue;
                }

                $balances = $this->db->query(
                    <<<'SQL'
                    SELECT sb.id, sb.location_id, sb.batch_id, sb.qty_on_hand,
                           b.batch_number, b.expired_date
                    FROM stock_balances sb
                    JOIN batches b ON b.id = sb.batch_id
                    WHERE sb.item_id = ?
                      AND sb.warehouse_id = ?
                      AND sb.sales_order_id IS NULL
                      AND sb.qty_on_hand > 0
                    ORDER BY b.expired_date ASC, sb.batch_id ASC
                    FOR UPDATE OF sb
                    SQL,
                    [$itemId, $whProdId]
                )->getResultArray();

                $remaining          = $delta;
                $expiredEncountered = false;
                foreach ($balances as $bal) {
                    if (bccomp($remaining, '0.0000', 4) <= 0) {
                        break;
                    }
                    $expiredDate = (string) $bal['expired_date'];
                    if ($expiredDate <= $todayStr) {
                        $expiredEncountered = true;
                        continue;
                    }
                    $available = bcadd((string) $bal['qty_on_hand'], '0', 4);
                    $deduct    = bccomp($available, $remaining, 4) >= 0 ? $remaining : $available;

                    $mutation = $this->stockMutation->stockOut([
                        'item_id'          => $itemId,
                        'warehouse_id'     => $whProdId,
                        'location_id'      => (int) $bal['location_id'],
                        'batch_id'         => (int) $bal['batch_id'],
                        'sales_order_id'   => null,
                        'qty'              => $deduct,
                        'reference_type'   => 'PROD_CONSUME',
                        'reference_id'     => $workOrderId,
                        'reference_number' => $woNumber,
                        'notes'            => "Pemakaian aktual (delta) {$woNumber}",
                        'created_by'       => $consumedBy,
                    ]);

                    $consumedBatches[] = [
                        'item_id'               => $itemId,
                        'batch_id'              => (int) $bal['batch_id'],
                        'batch_number'          => (string) $bal['batch_number'],
                        'qty_consumed'          => $deduct,
                        'remaining_wh_prod_qty' => $mutation['new_balance'],
                        'remaining_wh_prod'     => $mutation['new_balance'],
                        'expired_date'          => $expiredDate,
                    ];

                    $remaining = bcsub($remaining, $deduct, 4);
                }

                if (bccomp($remaining, '0.0000', 4) > 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-063b',
                        $expiredEncountered
                            ? 'Batch bahan sisa di Gudang Produksi sudah kedaluwarsa (Expired) dan tidak dapat digunakan.'
                            : 'Saldo aktif WH-PROD tidak mencukupi untuk konsumsi produksi.'
                    );
                }

                $this->db->table('wo_bom_snapshots')
                    ->where('id', $snapId)
                    ->update(['qty_consumed_posted' => $consumed]);
                $deltaTotal = bcadd($deltaTotal, $delta, 4);
            }

            if ($consumedBatches !== []) {
                $this->auditLog->record([
                    'event_category'  => 'TRANSACTION',
                    'domain_code'     => 'D2',
                    'action'          => 'PROD_CONSUME',
                    'status'          => 'SUCCESS',
                    'entity_type'     => 'work_orders',
                    'entity_id'       => $workOrderId,
                    'entity_label'    => $woNumber,
                    'document_number' => $woNumber,
                    'new_values'      => [
                        'consumption_type' => 'RM_DELTA',
                        'delta_total'      => $deltaTotal,
                        'consumed_batches' => $consumedBatches,
                    ],
                    'payload'         => [
                        'idempotency_key'  => $idempotencyKey,
                        'consumption_type' => 'RM_DELTA',
                    ],
                    'source'          => ! empty($payload['_source']) ? (string) $payload['_source'] : 'app',
                    'user_id'         => $consumedBy,
                ]);
            }

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return [
            'work_order_id'    => $workOrderId,
            'wo_number'        => $woNumber,
            'delta_total'      => $deltaTotal,
            'consumed_batches' => $consumedBatches,
        ];
    }

    /**
     * Pemakaian Perlengkapan QC pada satu inspeksi. Stok WH-PROD berkurang
     * saat inspeksi dicatat, termasuk hasil TIDAK_LULUS, karena consumable
     * sudah benar-benar terpakai. Sisa layak tetap di WH-PROD.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function consumeQcConsumables(array $payload, ?string $idempotencyKey = null): array
    {
        $workOrderId = (int) ($payload['work_order_id'] ?? 0);
        $woNumber = trim((string) ($payload['wo_number'] ?? ''));
        $inspectionId = (int) ($payload['wo_qc_inspection_id'] ?? 0);
        $inspectionNumber = trim((string) ($payload['inspection_number'] ?? ''));
        $batchNumber = trim((string) ($payload['batch_number'] ?? ''));
        $consumedBy = (int) ($payload['consumed_by'] ?? 0);
        $actorRole = trim((string) ($payload['actor_role_code'] ?? $payload['role_code'] ?? ''));
        if ($actorRole !== 'qc_inspector') {
            throw DomainValidationException::forbidden('VAL-003', 'Hanya QC Inspector yang dapat mencatat qty terpakai nyata Perlengkapan QC saat inspeksi. Production dan PPIC tidak mengisi pemakaian ini.');
        }
        $items = $payload['items'] ?? [];
        if ($workOrderId <= 0 || $woNumber === '' || $inspectionId <= 0 || $inspectionNumber === '' || $batchNumber === '' || $consumedBy <= 0 || ! is_array($items)) {
            throw DomainValidationException::unprocessable('VAL-002', 'work_order_id, wo_number, wo_qc_inspection_id, inspection_number, batch_number, consumed_by, dan items wajib diisi untuk pemakaian Perlengkapan QC.');
        }
        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $idempotencyKey = $this->idempotency->requireKey($idempotencyKey);
            $this->idempotency->assertUniqueInAuditLog('D2', 'QC_CONSUME', $idempotencyKey, 'VAL-086');
        } else {
            $idempotencyKey = null;
        }

        $wo = $this->woQuery->getById($workOrderId);
        if (isset($payload['pro_id']) && (int) $payload['pro_id'] > 0 && isset($wo['pro_id']) && (int) $wo['pro_id'] !== (int) $payload['pro_id']) {
            throw DomainValidationException::unprocessable('VAL-002', 'Work Order tidak sesuai dengan Production Order (pro_id) yang dipilih.');
        }
        if ((string) ($wo['status'] ?? '') !== 'Completed' || strtoupper((string) ($wo['qc_status'] ?? '')) !== 'PENDING') {
            throw DomainValidationException::unprocessable('VAL-061', 'Pemakaian Perlengkapan QC hanya dapat dicatat saat Work Order Completed dan menunggu inspeksi QC.');
        }

        $whProd = $this->db->query("SELECT id FROM warehouses WHERE code = 'WH-PROD' LIMIT 1")->getRowArray();
        if ($whProd === null) {
            throw DomainValidationException::notFound('VAL-002', 'Gudang WH-PROD tidak ditemukan.');
        }
        $whProdId = (int) $whProd['id'];
        $todayStr = ($this->clockDate !== null && trim($this->clockDate) !== '')
            ? trim($this->clockDate)
            : (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        $consumedBatches = [];

        $this->db->transBegin();
        try {
            $this->db->query('/*qc-consume-lock*/ SELECT pg_advisory_xact_lock(hashtext(?))', ['qc-consume-inspection-' . $inspectionId]);
            $inspection = $this->db->query(
                '/*qc-consume-inspection*/ SELECT id, work_order_id, pro_id, inspection_number, inspector_id FROM wo_qc_inspections WHERE id = ? FOR UPDATE',
                [$inspectionId]
            )->getRowArray();
            if ($inspection === null || (int) ($inspection['work_order_id'] ?? 0) !== $workOrderId
                || (string) ($inspection['inspection_number'] ?? '') !== $inspectionNumber
                || (int) ($inspection['inspector_id'] ?? 0) !== $consumedBy
                || (isset($payload['pro_id']) && (int) $payload['pro_id'] > 0 && (int) ($inspection['pro_id'] ?? 0) !== (int) $payload['pro_id'])) {
                throw DomainValidationException::unprocessable('VAL-002', 'Inspeksi QC tidak valid untuk pemakaian Perlengkapan QC ini.');
            }
            $alreadyQcConsumed = $this->db->query(
                "/*qc-consume-used*/ SELECT id FROM master_log_activities WHERE domain_code = 'D2' AND action = 'QC_CONSUME' AND status = 'SUCCESS' AND entity_type = 'wo_qc_inspections' AND entity_id = ? LIMIT 1",
                [$inspectionId]
            )->getRowArray();
            if ($alreadyQcConsumed !== null) {
                throw DomainValidationException::conflict('VAL-086', 'Pemakaian Perlengkapan QC untuk inspeksi ini sudah pernah diposting.');
            }
            $seenQcItems = [];
            foreach ($items as $entry) {
                if (! is_array($entry)) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Format items Perlengkapan QC tidak valid.');
                }
                $itemId = (int) ($entry['item_id'] ?? 0);
                if ($itemId > 0 && isset($seenQcItems[$itemId])) {
                    throw DomainValidationException::unprocessable('VAL-002', 'Item Perlengkapan QC tidak boleh dobel dalam satu inspeksi.');
                }
                $seenQcItems[$itemId] = true;
                $qtyUsed = $this->normalizeNonNegQty($entry['qty_used'] ?? $entry['qty_consumed'] ?? '0');
                if ($itemId > 0 && bccomp($qtyUsed, '0.0000', 4) > 0) {
                    $snap = $this->db->query(
                        "/*qc-consume-snapshot*/ SELECT qty_required, qty_additional, qty_consumed FROM wo_bom_snapshots WHERE work_order_id = ? AND item_id = ? AND item_type_snapshot = 'QC_CONSUMABLE' ORDER BY id ASC LIMIT 1",
                        [$workOrderId, $itemId]
                    )->getRowArray();
                    if ($snap === null) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Item Perlengkapan QC tidak ada pada snapshot Work Order ini.');
                    }
                    $remainingAlloc = bcsub(bcadd(bcadd((string) ($snap['qty_required'] ?? '0'), '0', 4), bcadd((string) ($snap['qty_additional'] ?? '0'), '0', 4), 4), bcadd((string) ($snap['qty_consumed'] ?? '0'), '0', 4), 4);
                    if (bccomp($qtyUsed, $remainingAlloc, 4) > 0) {
                        throw DomainValidationException::unprocessable('VAL-002', 'Kuantitas terpakai Perlengkapan QC melebihi sisa alokasi snapshot Work Order.');
                    }
                }
                if ($itemId <= 0 || bccomp($qtyUsed, '0.0000', 4) <= 0) {
                    continue;
                }
                $itemRow = $this->db->query('SELECT id, item_type, is_active FROM items WHERE id = ? LIMIT 1', [$itemId])->getRowArray();
                $isActive = $itemRow !== null && (is_bool($itemRow['is_active']) ? $itemRow['is_active'] : in_array($itemRow['is_active'], [true, 1, '1', 't', 'true', 'TRUE'], true));
                if ($itemRow === null || ! $isActive || (string) $itemRow['item_type'] !== 'QC_CONSUMABLE') {
                    throw DomainValidationException::unprocessable('VAL-077', 'Pemakaian inspeksi QC hanya untuk item Perlengkapan QC yang aktif.');
                }
                $balances = $this->db->query(
                    <<<'SQL'
                    SELECT sb.id, sb.location_id, sb.batch_id, sb.qty_on_hand,
                           b.batch_number, b.expired_date
                    FROM stock_balances sb
                    JOIN batches b ON b.id = sb.batch_id
                    WHERE sb.item_id = ?
                      AND sb.warehouse_id = ?
                      AND sb.sales_order_id IS NULL
                      AND sb.qty_on_hand > 0
                    ORDER BY b.expired_date ASC, sb.batch_id ASC
                    FOR UPDATE OF sb
                    SQL,
                    [$itemId, $whProdId]
                )->getResultArray();
                $remaining = $qtyUsed;
                $expiredEncountered = false;
                foreach ($balances as $bal) {
                    if (bccomp($remaining, '0.0000', 4) <= 0) {
                        break;
                    }
                    if ((string) $bal['expired_date'] <= $todayStr) {
                        $expiredEncountered = true;
                        continue;
                    }
                    $available = bcadd((string) $bal['qty_on_hand'], '0', 4);
                    $deduct = bccomp($available, $remaining, 4) >= 0 ? $remaining : $available;
                    $mutation = $this->stockMutation->stockOut([
                        'item_id' => $itemId,
                        'warehouse_id' => $whProdId,
                        'location_id' => (int) $bal['location_id'],
                        'batch_id' => (int) $bal['batch_id'],
                        'sales_order_id' => null,
                        'qty' => $deduct,
                        'reference_type' => 'QC_CONSUME',
                        'reference_id' => $inspectionId,
                        'reference_number' => $inspectionNumber,
                        'notes' => "Perlengkapan QC {$inspectionNumber} {$woNumber} batch produksi {$batchNumber}",
                        'created_by' => $consumedBy,
                    ]);
                    $consumedBatches[] = [
                        'item_id' => $itemId,
                        'batch_id' => (int) $bal['batch_id'],
                        'batch_number' => (string) $bal['batch_number'],
                        'production_batch_number' => $batchNumber,
                        'qty_consumed' => $deduct,
                        'remaining_wh_prod_qty' => $mutation['new_balance'],
                        'remaining_wh_prod' => $mutation['new_balance'],
                        'expired_date' => (string) $bal['expired_date'],
                    ];
                    $remaining = bcsub($remaining, $deduct, 4);
                }
                if (bccomp($remaining, '0.0000', 4) > 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-063b',
                        $expiredEncountered
                            ? 'Batch Perlengkapan QC di WH-PROD sudah kedaluwarsa dan tidak dapat digunakan.'
                            : 'Saldo aktif WH-PROD tidak mencukupi untuk pemakaian Perlengkapan QC.'
                    );
                }
            }
            $this->auditLog->record([
                'event_category' => 'TRANSACTION',
                'domain_code' => 'D2',
                'action' => 'QC_CONSUME',
                'status' => 'SUCCESS',
                'entity_type' => 'wo_qc_inspections',
                'entity_id' => $inspectionId,
                'entity_label' => $inspectionNumber,
                'document_number' => $inspectionNumber,
                'new_values' => [
                    'work_order_id' => $workOrderId,
                    'wo_number' => $woNumber,
                    'batch_number' => $batchNumber,
                    'consumed_batches' => $consumedBatches,
                ],
                'payload' => ['idempotency_key' => $idempotencyKey, 'consumption_type' => 'QC_INSPECTION'],
                'source' => (string) ($payload['_source'] ?? 'app'),
                'user_id' => $consumedBy,
            ]);
            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return [
            'wo_number' => $woNumber,
            'inspection_number' => $inspectionNumber,
            'batch_number' => $batchNumber,
            'consumed_batches' => $consumedBatches,
        ];
    }

    private function normalizeNonNegQty(mixed $rawQty): string
    {
        if (is_int($rawQty) || is_float($rawQty)) {
            $str = number_format((float) $rawQty, 4, '.', '');
        } elseif (is_string($rawQty)) {
            $str = trim($rawQty);
            if ($str === '') {
                $str = '0';
            }
        } else {
            throw DomainValidationException::unprocessable('VAL-063b', 'Kuantitas konsumsi atau sisa bahan tidak valid.');
        }

        if (! preg_match('/^-?\d+(\.\d+)?$/', $str)) {
            throw DomainValidationException::unprocessable('VAL-063b', 'Kuantitas konsumsi atau sisa bahan harus berupa angka.');
        }

        return bcadd($str, '0', 4);
    }
}

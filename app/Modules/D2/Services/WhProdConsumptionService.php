<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\WhProdConsumptionServiceInterface;
use App\Contracts\D3\WorkOrderQueryServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use App\Services\Bridge\D3\BridgeWorkOrderQueryService;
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
        $this->woQuery       = $woQuery ?? new BridgeWorkOrderQueryService($this->db);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function consumeNet(array $payload, ?string $idempotencyKey = null): array
    {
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
            foreach ($items as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $itemId      = (int) ($entry['item_id'] ?? 0);
                $qtyConsumed = $this->normalizeNonNegQty($entry['qty_consumed'] ?? '0');
                $qtyLeftover = $this->normalizeNonNegQty($entry['qty_leftover'] ?? '0');

                if (bccomp($qtyConsumed, '0.0000', 4) < 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-063b',
                        'Qty konsumsi bahan baku tidak boleh negatif.'
                    );
                }

                if (bccomp($qtyLeftover, '0.0000', 4) < 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-063b',
                        'Qty sisa bahan baku tidak boleh negatif.'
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
                            'Qty sisa bahan baku tidak boleh negatif dan tidak boleh melebihi total bahan yang diterima WO.'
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
            throw DomainValidationException::unprocessable('VAL-063b', 'Qty konsumsi atau sisa bahan tidak valid.');
        }

        if (! preg_match('/^-?\d+(\.\d+)?$/', $str)) {
            throw DomainValidationException::unprocessable('VAL-063b', 'Qty konsumsi atau sisa bahan harus berupa angka.');
        }

        return bcadd($str, '0', 4);
    }
}

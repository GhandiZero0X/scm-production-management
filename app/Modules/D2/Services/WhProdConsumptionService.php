<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\WhProdConsumptionServiceInterface;
use App\Contracts\Sys\AuditLogServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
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

    public function __construct(
        ?BaseConnection $db = null,
        ?StockMutationService $stockMutation = null,
        ?AuditLogServiceInterface $auditLog = null,
        ?IdempotencyGuard $idempotency = null
    ) {
        $this->db            = $db ?? Database::connect();
        $this->stockMutation = $stockMutation ?? new StockMutationService(null, $this->db);
        $this->auditLog      = $auditLog ?? new AuditLogService($this->db);
        $this->idempotency   = $idempotency ?? new IdempotencyGuard($this->db);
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

        $whProd = $this->db->query("SELECT id FROM warehouses WHERE code = 'WH-PROD' LIMIT 1")->getRowArray();
        if ($whProd === null) {
            throw DomainValidationException::notFound('VAL-002', 'Gudang WH-PROD tidak ditemukan.');
        }
        $whProdId = (int) $whProd['id'];

        $todayStr        = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        $consumedBatches = [];

        $this->db->transBegin();

        try {
            foreach ($items as $entry) {
                $itemId      = (int) ($entry['item_id'] ?? 0);
                $qtyConsumed = bcadd((string) ($entry['qty_consumed'] ?? '0'), '0', 4);
                $qtyLeftover = bcadd((string) ($entry['qty_leftover'] ?? '0'), '0', 4);

                if (bccomp($qtyLeftover, '0.0000', 4) < 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-063b',
                        'Qty sisa bahan baku tidak boleh negatif.'
                    );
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

                foreach ($balances as $bal) {
                    if (bccomp($remainingToConsume, '0.0000', 4) <= 0) {
                        break;
                    }

                    $expiredDate = (string) $bal['expired_date'];
                    if ($expiredDate <= $todayStr) {
                        throw DomainValidationException::unprocessable(
                            'VAL-063b',
                            'Batch bahan sisa di Gudang Produksi sudah kedaluwarsa (Expired) dan tidak dapat digunakan.'
                        );
                    }

                    $available = number_format((float) $bal['qty_on_hand'], 4, '.', '');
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
                        'item_id'           => $itemId,
                        'batch_id'          => (int) $bal['batch_id'],
                        'batch_number'      => (string) $bal['batch_number'],
                        'qty_consumed'      => $deduct,
                        'remaining_wh_prod' => $mutation['new_balance'],
                        'expired_date'      => $expiredDate,
                    ];

                    $remainingToConsume = bcsub($remainingToConsume, $deduct, 4);
                }

                if (bccomp($remainingToConsume, '0.0000', 4) > 0) {
                    throw DomainValidationException::unprocessable(
                        'VAL-063b',
                        'Saldo aktif WH-PROD tidak mencukupi untuk konsumsi produksi.'
                    );
                }
            }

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
                'payload'         => ['idempotency_key' => $idempotencyKey],
                'source'          => 'app',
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
}

<?php

declare(strict_types=1);

namespace App\Modules\D2\Services;

use App\Contracts\D2\InventoryAvailabilityServiceInterface;
use App\Modules\D2\Exceptions\DomainValidationException;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * API-09: Checks active non-expired RM availability across WH-PROD (FEFO priority) and WH-RM.
 */
class InventoryAvailabilityService implements InventoryAvailabilityServiceInterface
{
    private BaseConnection $db;
    private StockMutationService $stockMutation;
    private ?string $clockDate;

    public function __construct(
        ?BaseConnection $db = null,
        ?StockMutationService $stockMutation = null,
        ?string $clockDate = null
    ) {
        $this->db            = $db ?? Database::connect();
        $this->stockMutation = $stockMutation ?? new StockMutationService(null, $this->db);
        $this->clockDate     = $clockDate;
    }

    /**
     * @param list<array{item_id: int, qty_required: string|float|int}> $requiredItems
     *
     * @return array<string, mixed>
     */
    public function checkRmStock(array $requiredItems): array
    {
        if ($requiredItems === []) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Daftar item kebutuhan bahan baku tidak boleh kosong.'
            );
        }

        $todayStr = $this->clockDate
            ?? (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');

        $reservedInCall       = [];
        $isSufficient         = true;
        $hasNearExpiryWarning = false;
        $resultItems          = [];

        foreach ($requiredItems as $entry) {
            $itemId      = (int) ($entry['item_id'] ?? 0);
            $qtyRequired = $this->normalizePositiveQty($entry['qty_required'] ?? null);

            if ($itemId <= 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'item_id dan qty_required harus valid dan lebih dari 0.'
                );
            }

            $item = $this->db->query(
                <<<'SQL'
                SELECT i.id, i.code, i.name, i.item_type, i.is_active, u.code AS unit_code
                FROM items i
                INNER JOIN units u ON u.id = i.unit_id
                WHERE i.id = ?
                LIMIT 1
                SQL,
                [$itemId]
            )->getRowArray();

            if ($item === null) {
                throw DomainValidationException::notFound(
                    'VAL-077',
                    'Item bahan baku tidak ditemukan.',
                    ['item_id' => ["Item ID {$itemId} tidak ditemukan."]]
                );
            }

            $isActive = is_bool($item['is_active'])
                ? $item['is_active']
                : in_array($item['is_active'], [true, 1, '1', 't', 'true', 'TRUE'], true);

            if (! $isActive || (string) $item['item_type'] === 'JASA' || ! in_array((string) $item['item_type'], ['RM', 'QC_CONSUMABLE'], true)) {
                throw DomainValidationException::unprocessable(
                    'VAL-077',
                    'Item bahan baku tidak ditemukan, tidak aktif, atau bertipe non-inventori (Jasa).',
                    ['item_id' => ["Item {$item['code']} ({$item['item_type']}) tidak valid untuk pengecekan stok RM."]]
                );
            }

            $rows = $this->db->query(
                <<<'SQL'
                SELECT w.code AS warehouse_code, b.id AS batch_id, b.batch_number, b.expired_date,
                       SUM(sb.qty_on_hand) AS qty_on_hand
                FROM stock_balances sb
                INNER JOIN warehouses w ON w.id = sb.warehouse_id
                INNER JOIN batches b ON b.id = sb.batch_id
                WHERE sb.item_id = ?
                  AND w.code IN ('WH-PROD', 'WH-RM')
                  AND sb.sales_order_id IS NULL
                  AND sb.qty_on_hand > 0
                GROUP BY w.code, b.id, b.batch_number, b.expired_date
                ORDER BY b.expired_date ASC, b.id ASC
                SQL,
                [$itemId]
            )->getResultArray();

            $whProdActive      = '0.0000';
            $whRmActive        = '0.0000';
            $expiredBlocked    = '0.0000';
            $whProdBatches     = [];
            $whRmBatches       = [];
            $nearExpiryWarns   = [];

            foreach ($rows as $row) {
                $qty       = bcadd((string) $row['qty_on_hand'], '0', 4);
                $ageStatus = $this->stockMutation->classifyBatchAge((string) $row['expired_date'], $todayStr);

                if ($ageStatus === StockMutationService::AGE_EXPIRED) {
                    $expiredBlocked = bcadd($expiredBlocked, $qty, 4);
                    continue;
                }

                $batchInfo = [
                    'batch_id'     => (int) $row['batch_id'],
                    'batch_number' => (string) $row['batch_number'],
                    'expired_date' => (string) $row['expired_date'],
                    'age_status'   => $ageStatus,
                    'qty_on_hand'  => $qty,
                ];

                if ($ageStatus === StockMutationService::AGE_NEAR_EXPIRY) {
                    $hasNearExpiryWarning = true;
                    $nearExpiryWarns[]    = array_merge(
                        ['warehouse_code' => (string) $row['warehouse_code']],
                        $batchInfo
                    );
                }

                if ($row['warehouse_code'] === 'WH-PROD') {
                    $whProdActive    = bcadd($whProdActive, $qty, 4);
                    $whProdBatches[] = $batchInfo;
                } else {
                    $whRmActive    = bcadd($whRmActive, $qty, 4);
                    $whRmBatches[] = $batchInfo;
                }
            }

            // Saldo WH-PROD yang sudah dijanjikan ke WO lain yang belum
            // konsumsi neto tidak boleh dialokasikan lagi.
            $committedRow = $this->db->query(
                "/*wh-prod-committed*/ SELECT COALESCE(SUM(wbs.qty_from_wh_prod), 0) AS committed FROM wo_bom_snapshots wbs INNER JOIN work_orders wo ON wo.id = wbs.work_order_id WHERE wbs.item_id = ? AND wbs.qty_from_wh_prod > 0 AND NOT (wo.status = 'Completed' AND wo.qc_status = 'LULUS')",
                [$itemId]
            )->getRowArray();
            $committed = bcadd((string) ($committedRow['committed'] ?? '0'), '0', 4);
            $committed = bcadd($committed, $reservedInCall[$itemId] ?? '0.0000', 4);
            $whProdAvailable = bcsub($whProdActive, $committed, 4);
            if (bccomp($whProdAvailable, '0.0000', 4) < 0) {
                $whProdAvailable = '0.0000';
            }
            $fromWhProd = bccomp($whProdAvailable, $qtyRequired, 4) >= 0 ? $qtyRequired : $whProdAvailable;
            $reservedInCall[$itemId] = bcadd($reservedInCall[$itemId] ?? '0.0000', $fromWhProd, 4);
            $netSpbbQty = bcsub($qtyRequired, $fromWhProd, 4);
            $shortage   = bccomp($netSpbbQty, $whRmActive, 4) > 0
                ? bcsub($netSpbbQty, $whRmActive, 4)
                : '0.0000';

            if (bccomp($shortage, '0.0000', 4) > 0) {
                $isSufficient = false;
            }

            $resultItems[] = [
                'item_id'                  => $itemId,
                'item_code'                => (string) $item['code'],
                'item_name'                => (string) $item['name'],
                'unit_base'                => (string) $item['unit_code'],
                'qty_required'             => $qtyRequired,
                'wh_prod_active_qty'       => $whProdAvailable,
                'wh_prod_committed_qty'    => $committed,
                'wh_rm_active_qty'         => $whRmActive,
                'expired_qty_blocked'      => $expiredBlocked,
                'recommended_from_wh_prod' => $fromWhProd,
                'net_spbb_qty'             => $netSpbbQty,
                'shortage_qty'             => $shortage,
                'has_near_expiry_warning'  => $nearExpiryWarns !== [],
                'near_expiry_warnings'     => $nearExpiryWarns,
                'wh_prod_batches'          => $whProdBatches,
                'wh_rm_batches'            => $whRmBatches,
            ];
        }

        return [
            'is_sufficient'           => $isSufficient,
            'has_near_expiry_warning' => $hasNearExpiryWarning,
            'items'                   => $resultItems,
        ];
    }

    private function normalizePositiveQty(mixed $rawQty): string
    {
        if (is_int($rawQty) || is_float($rawQty)) {
            $str = number_format((float) $rawQty, 4, '.', '');
        } elseif (is_string($rawQty)) {
            $str = trim($rawQty);
        } else {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Kuantitas harus berupa angka lebih dari 0.'
            );
        }

        if (! preg_match('/^\d+(\.\d+)?$/', $str)) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Kuantitas harus berupa angka lebih dari 0.'
            );
        }

        $normalized = bcadd($str, '0', 4);
        if (bccomp($normalized, '0.0000', 4) <= 0) {
            throw DomainValidationException::unprocessable(
                'VAL-002',
                'Kuantitas harus berupa angka lebih dari 0.'
            );
        }

        return $normalized;
    }
}

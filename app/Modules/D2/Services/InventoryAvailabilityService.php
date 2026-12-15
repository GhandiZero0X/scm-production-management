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

    public function __construct(?BaseConnection $db = null, ?StockMutationService $stockMutation = null)
    {
        $this->db            = $db ?? Database::connect();
        $this->stockMutation = $stockMutation ?? new StockMutationService(null, $this->db);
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
                'Daftar item kebutuhan RM tidak boleh kosong.'
            );
        }

        $todayStr     = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        $isSufficient = true;
        $resultItems  = [];

        foreach ($requiredItems as $entry) {
            $itemId      = (int) ($entry['item_id'] ?? 0);
            $qtyRequired = bcadd((string) ($entry['qty_required'] ?? '0'), '0', 4);

            if ($itemId <= 0 || bccomp($qtyRequired, '0.0000', 4) <= 0) {
                throw DomainValidationException::unprocessable(
                    'VAL-002',
                    'item_id dan qty_required harus valid dan lebih dari 0.'
                );
            }

            $item = $this->db->query(
                'SELECT id, code, name, item_type, is_active FROM items WHERE id = ? LIMIT 1',
                [$itemId]
            )->getRowArray();

            if ($item === null) {
                throw DomainValidationException::notFound(
                    'VAL-077',
                    'Item bahan baku tidak ditemukan.',
                    ['item_id' => ["Item ID {$itemId} tidak ditemukan."]]
                );
            }

            if ((string) $item['item_type'] === 'JASA') {
                throw DomainValidationException::unprocessable(
                    'VAL-077',
                    'Item bertipe JASA tidak boleh dicek sebagai stok gudang.',
                    ['item_id' => ["Item {$item['code']} bertipe JASA."]]
                );
            }

            $rows = $this->db->query(
                <<<'SQL'
                SELECT w.code AS warehouse_code, b.id AS batch_id, b.batch_number, b.expired_date,
                       SUM(sb.qty_on_hand) AS qty_on_hand
                FROM stock_balances sb
                JOIN warehouses w ON w.id = sb.warehouse_id
                JOIN batches b ON b.id = sb.batch_id
                WHERE sb.item_id = ?
                  AND w.code IN ('WH-PROD', 'WH-RM')
                  AND sb.qty_on_hand > 0
                  AND b.expired_date > ?
                GROUP BY w.code, b.id, b.batch_number, b.expired_date
                ORDER BY b.expired_date ASC, b.id ASC
                SQL,
                [$itemId, $todayStr]
            )->getResultArray();

            $whProdActive = '0.0000';
            $whRmActive   = '0.0000';
            $whProdBatches = [];

            foreach ($rows as $row) {
                $qty = number_format((float) $row['qty_on_hand'], 4, '.', '');
                if ($row['warehouse_code'] === 'WH-PROD') {
                    $whProdActive   = bcadd($whProdActive, $qty, 4);
                    $whProdBatches[] = [
                        'batch_id'     => (int) $row['batch_id'],
                        'batch_number' => (string) $row['batch_number'],
                        'expired_date' => (string) $row['expired_date'],
                        'age_status'   => $this->stockMutation->classifyBatchAge((string) $row['expired_date'], $todayStr),
                        'qty_on_hand'  => $qty,
                    ];
                } else {
                    $whRmActive = bcadd($whRmActive, $qty, 4);
                }
            }

            $fromWhProd = bccomp($whProdActive, $qtyRequired, 4) >= 0 ? $qtyRequired : $whProdActive;
            $netSpbbQty = bcsub($qtyRequired, $fromWhProd, 4);
            $shortage   = bccomp($netSpbbQty, $whRmActive, 4) > 0
                ? bcsub($netSpbbQty, $whRmActive, 4)
                : '0.0000';

            if (bccomp($shortage, '0.0000', 4) > 0) {
                $isSufficient = false;
            }

            $resultItems[] = [
                'item_id'                   => $itemId,
                'qty_required'              => $qtyRequired,
                'wh_prod_active_qty'        => $whProdActive,
                'wh_rm_active_qty'          => $whRmActive,
                'recommended_from_wh_prod'  => $fromWhProd,
                'net_spbb_qty'              => $netSpbbQty,
                'shortage_qty'              => $shortage,
                'wh_prod_batches'           => $whProdBatches,
            ];
        }

        return [
            'is_sufficient' => $isSufficient,
            'items'         => $resultItems,
        ];
    }
}

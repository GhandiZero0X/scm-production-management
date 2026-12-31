<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use RuntimeException;

class TransactionHistorySeeder extends Seeder
{
    /** @var array<int, array<string, mixed>> */
    private array $ledgerRows = [];

    /** @var array<string, array{item_id:int, warehouse_id:int, location_id:int, batch_id:int, sales_order_id:?int, qty_scaled:int, updated_at:string}> */
    private array $balanceMap = [];

    /** @var array<int, array{batch_number:string, item_id:int, expired_date:string}> */
    private array $batchMeta = [];

    private int $ledgerId = 1;

    /** @var array<int, string> */
    private array $proBatchNumbers = [];

    public function run()
    {
        $this->seedBatches();
        $this->seedRmReceivings();
        $this->seedSalesOrders();
        $this->seedProductionAndWorkOrders();
        $this->seedSpbbDocuments();
        $this->seedWoQcInspections();
        $this->recalculateProductionHppAndResults();
        $this->seedInspectionReportsAndHold();
        $this->seedIrReceipts();
        $this->seedDeliveryOrdersAndAllocations();
        $this->seedSalesReturnsAndReplacements();
        $this->seedPaymentAndCreditData();
        $this->seedRejectDispositionsAndRejectSales();
        $this->seedStockBalancesAndLedger();
        $this->seedDocumentSequences();
        $this->seedMasterLogActivities();
    }

    /**
     * Catat mutasi ke stock_ledger sekaligus update saldo in-memory stock_balances.
     * Menjamin 100% tidak ada item JASA, tidak ada saldo negatif, dan 0 selisih.
     */
    private function addStockLedger(
        string $movementType,
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId,
        float $qtyAbs,
        string $referenceType,
        int $referenceId,
        string $referenceNumber,
        string $notes,
        int $createdBy,
        string $createdAt
    ): void {
        // Item bertipe JASA (9=Listrik, 10=Air, 11=Gas) dilarang keras masuk stok
        if (in_array($itemId, [9, 10, 11], true)) {
            throw new RuntimeException("Item JASA (id={$itemId}) tidak boleh masuk stock_ledger.");
        }

        $qtyScaled = (int) round($qtyAbs * 10000);
        if ($qtyScaled <= 0) {
            throw new RuntimeException('qtyAbs harus > 0.');
        }

        $this->addStockLedgerScaled(
            $movementType,
            $itemId,
            $warehouseId,
            $locationId,
            $batchId,
            $salesOrderId,
            $qtyScaled,
            $referenceType,
            $referenceId,
            $referenceNumber,
            $notes,
            $createdBy,
            $createdAt
        );
    }

    private function addStockLedgerScaled(
        string $movementType,
        int $itemId,
        int $warehouseId,
        int $locationId,
        int $batchId,
        ?int $salesOrderId,
        int $qtyScaled,
        string $referenceType,
        int $referenceId,
        string $referenceNumber,
        string $notes,
        int $createdBy,
        string $createdAt
    ): void {
        if (in_array($itemId, [9, 10, 11], true)) {
            throw new RuntimeException("Item JASA (id={$itemId}) tidak boleh masuk stock_ledger.");
        }
        if ($qtyScaled <= 0) {
            throw new RuntimeException("qtyScaled harus > 0 pada {$referenceNumber}.");
        }

        $signedScaled = $movementType === 'IN' ? $qtyScaled : -$qtyScaled;
        $qtyChangeStr = number_format($signedScaled / 10000, 4, '.', '');

        $this->ledgerRows[] = [
            'id'               => $this->ledgerId++,
            'movement_type'    => $movementType,
            'item_id'          => $itemId,
            'warehouse_id'     => $warehouseId,
            'location_id'      => $locationId,
            'batch_id'         => $batchId,
            'sales_order_id'   => $salesOrderId,
            'qty_change'       => $qtyChangeStr,
            'reference_type'   => $referenceType,
            'reference_id'     => $referenceId,
            'reference_number' => $referenceNumber,
            'notes'            => $notes,
            'created_by'       => $createdBy,
            'created_at'       => $createdAt,
        ];

        $key = "{$itemId}|{$warehouseId}|{$locationId}|{$batchId}|" . ($salesOrderId ?? 'NULL');
        if (! isset($this->balanceMap[$key])) {
            $this->balanceMap[$key] = [
                'item_id'        => $itemId,
                'warehouse_id'   => $warehouseId,
                'location_id'    => $locationId,
                'batch_id'       => $batchId,
                'sales_order_id' => $salesOrderId,
                'qty_scaled'     => 0,
                'updated_at'     => $createdAt,
            ];
        }

        $this->balanceMap[$key]['qty_scaled'] += $signedScaled;
        $this->balanceMap[$key]['updated_at']  = $createdAt;

        if ($this->balanceMap[$key]['qty_scaled'] < 0) {
            throw new RuntimeException("Saldo negatif terdeteksi untuk key {$key} pada {$referenceNumber}.");
        }
    }

    private function getWarehouseItemTotalScaled(int $warehouseId, int $itemId): int
    {
        $total = 0;
        foreach ($this->balanceMap as $row) {
            if ($row['warehouse_id'] === $warehouseId && $row['item_id'] === $itemId && $row['sales_order_id'] === null && $row['qty_scaled'] > 0) {
                $total += $row['qty_scaled'];
            }
        }
        return $total;
    }

    /**
     * Keluarkan stok dari WH-PROD secara FEFO (expired_date ASC, batch_id ASC).
     */
    private function consumeWhProdFefo(
        int $itemId,
        int $qtyScaled,
        string $referenceType,
        int $woId,
        string $woNumber,
        string $notes,
        int $createdBy,
        string $createdAt
    ): void {
        if ($qtyScaled <= 0) {
            return;
        }

        $candidates = [];
        foreach ($this->balanceMap as $row) {
            if ($row['warehouse_id'] === 2 && $row['item_id'] === $itemId && $row['sales_order_id'] === null && $row['qty_scaled'] > 0) {
                $batchId = $row['batch_id'];
                $expDate = $this->batchMeta[$batchId]['expired_date'] ?? '9999-12-31';
                $candidates[] = [
                    'expired_date' => $expDate,
                    'batch_id'     => $batchId,
                    'location_id'  => $row['location_id'],
                    'qty_scaled'   => $row['qty_scaled'],
                ];
            }
        }

        usort($candidates, static function (array $a, array $b): int {
            $cmp = strcmp($a['expired_date'], $b['expired_date']);
            if ($cmp !== 0) {
                return $cmp;
            }
            if ($a['batch_id'] !== $b['batch_id']) {
                return $a['batch_id'] <=> $b['batch_id'];
            }
            return $a['location_id'] <=> $b['location_id'];
        });

        $remaining = $qtyScaled;
        foreach ($candidates as $cand) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, $cand['qty_scaled']);
            $this->addStockLedgerScaled(
                'OUT',
                $itemId,
                2,
                $cand['location_id'],
                $cand['batch_id'],
                null,
                $take,
                $referenceType,
                $woId,
                $woNumber,
                $notes,
                $createdBy,
                $createdAt
            );
            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw new RuntimeException("Saldo WH-PROD tidak mencukupi untuk item {$itemId} pada {$woNumber} (kurang {$remaining}).");
        }
    }

    private function seedBatches(): void
    {
        $rows = [
            // Oktober 2026 RM (1-5)
            ['id' => 1, 'batch_number' => 'BTH-RM-202610-001', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-04-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            ['id' => 2, 'batch_number' => 'BTH-RM-202610-002', 'item_id' => 5, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-10-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            ['id' => 3, 'batch_number' => 'BTH-RM-202610-003', 'item_id' => 6, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-10-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            ['id' => 4, 'batch_number' => 'BTH-RM-202610-004', 'item_id' => 7, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-10-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            ['id' => 5, 'batch_number' => 'BTH-RM-202610-005', 'item_id' => 8, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-10-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            // Oktober 2026 FG (6-8) - nomor batch diupdate ke BTH-PRO-... di seedProductionAndWorkOrders()
            ['id' => 6, 'batch_number' => 'BTH-FG-202610-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-04-04', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-06 15:00:00+07', 'updated_at' => '2026-10-06 15:00:00+07'],
            ['id' => 7, 'batch_number' => 'BTH-FG-202610-002', 'item_id' => 2, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-04-10', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-12 15:00:00+07', 'updated_at' => '2026-10-12 15:00:00+07'],
            ['id' => 8, 'batch_number' => 'BTH-FG-202610-003', 'item_id' => 3, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-04-16', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-18 15:00:00+07', 'updated_at' => '2026-10-18 15:00:00+07'],
            // November 2026 RM (9-13)
            ['id' => 9, 'batch_number' => 'BTH-RM-202611-001', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-05-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-02 08:00:00+07', 'updated_at' => '2026-11-02 08:00:00+07'],
            ['id' => 10, 'batch_number' => 'BTH-RM-202611-002', 'item_id' => 5, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-11-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-02 08:00:00+07', 'updated_at' => '2026-11-02 08:00:00+07'],
            ['id' => 11, 'batch_number' => 'BTH-RM-202611-003', 'item_id' => 6, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-11-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-02 08:00:00+07', 'updated_at' => '2026-11-02 08:00:00+07'],
            ['id' => 12, 'batch_number' => 'BTH-RM-202611-004', 'item_id' => 7, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-11-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-02 08:00:00+07', 'updated_at' => '2026-11-02 08:00:00+07'],
            ['id' => 13, 'batch_number' => 'BTH-RM-202611-005', 'item_id' => 8, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-11-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-02 08:00:00+07', 'updated_at' => '2026-11-02 08:00:00+07'],
            // November 2026 FG & DEFECT (14-16)
            ['id' => 14, 'batch_number' => 'BTH-FG-202611-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-05-04', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-08 15:00:00+07', 'updated_at' => '2026-11-08 15:00:00+07'],
            ['id' => 15, 'batch_number' => 'BTH-DEF-202611-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-05-04', 'reject_disposition' => 'SIAP_JUAL_REJECT', 'created_at' => '2026-11-08 15:00:00+07', 'updated_at' => '2026-11-09 10:00:00+07'],
            ['id' => 16, 'batch_number' => 'BTH-FG-202611-002', 'item_id' => 2, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-05-13', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-15 15:00:00+07', 'updated_at' => '2026-11-15 15:00:00+07'],
            // Desember 2026 RM: Near-Expiry (17: 2026-12-22) & Expired (18: 2026-12-10) & Fresh (19-21)
            ['id' => 17, 'batch_number' => 'BTH-RM-202612-001', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2026-12-22', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 18, 'batch_number' => 'BTH-RM-202612-002', 'item_id' => 6, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2026-12-10', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 19, 'batch_number' => 'BTH-RM-202612-003', 'item_id' => 5, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 20, 'batch_number' => 'BTH-RM-202612-004', 'item_id' => 7, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 21, 'batch_number' => 'BTH-RM-202612-005', 'item_id' => 8, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            // Desember 2026 FG & Return (22-24)
            ['id' => 22, 'batch_number' => 'BTH-FG-202612-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-03', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-04 15:00:00+07', 'updated_at' => '2026-12-04 15:00:00+07'],
            ['id' => 23, 'batch_number' => 'BTH-RET-202612-001', 'item_id' => 1, 'source_type' => 'RETURN_RECEIPT', 'expired_date' => '2027-06-03', 'reject_disposition' => 'SIAP_JUAL_REJECT', 'created_at' => '2026-12-06 10:00:00+07', 'updated_at' => '2026-12-06 15:00:00+07'],
            ['id' => 24, 'batch_number' => 'BTH-FG-202612-002', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-07', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-08 15:00:00+07', 'updated_at' => '2026-12-08 15:00:00+07'],
            ['id' => 25, 'batch_number' => 'BTH-QC-202612-001', 'item_id' => 12, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            // Tambahan Batch QC Consumable & RM Bumbu baru (26-31)
            ['id' => 26, 'batch_number' => 'BTH-QC-202610-001', 'item_id' => 12, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-10-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            ['id' => 27, 'batch_number' => 'BTH-QC-202610-002', 'item_id' => 13, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-10-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            ['id' => 28, 'batch_number' => 'BTH-RM-202612-006', 'item_id' => 25, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 29, 'batch_number' => 'BTH-QC-202612-002', 'item_id' => 13, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 30, 'batch_number' => 'BTH-QC-202612-003', 'item_id' => 32, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 31, 'batch_number' => 'BTH-RM-202612-007', 'item_id' => 6, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-12-15', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-05 09:00:00+07', 'updated_at' => '2026-12-05 09:00:00+07'],
            // Desember 2026 RM & QC Consumable Segar dari RCV-202612-0003 (32-39) untuk skenario demo 15-30 Des
            ['id' => 32, 'batch_number' => 'BTH-RM-202612-008', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-06-15', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-15 08:00:00+07', 'updated_at' => '2026-12-15 08:00:00+07'],
            ['id' => 33, 'batch_number' => 'BTH-RM-202612-009', 'item_id' => 5, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-12-15', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-15 08:00:00+07', 'updated_at' => '2026-12-15 08:00:00+07'],
            ['id' => 34, 'batch_number' => 'BTH-RM-202612-010', 'item_id' => 6, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-12-15', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-15 08:00:00+07', 'updated_at' => '2026-12-15 08:00:00+07'],
            ['id' => 35, 'batch_number' => 'BTH-RM-202612-011', 'item_id' => 7, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-12-15', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-15 08:00:00+07', 'updated_at' => '2026-12-15 08:00:00+07'],
            ['id' => 36, 'batch_number' => 'BTH-RM-202612-012', 'item_id' => 8, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-12-15', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-15 08:00:00+07', 'updated_at' => '2026-12-15 08:00:00+07'],
            ['id' => 37, 'batch_number' => 'BTH-QC-202612-004', 'item_id' => 12, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-12-15', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-15 08:00:00+07', 'updated_at' => '2026-12-15 08:00:00+07'],
            ['id' => 38, 'batch_number' => 'BTH-QC-202612-005', 'item_id' => 13, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-12-15', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-15 08:00:00+07', 'updated_at' => '2026-12-15 08:00:00+07'],
            ['id' => 39, 'batch_number' => 'BTH-QC-202612-006', 'item_id' => 32, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-12-15', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-15 08:00:00+07', 'updated_at' => '2026-12-15 08:00:00+07'],
            // Desember 2026 FG demo (40-43) - nomor batch diupdate ke BTH-PRO-... di seedProductionAndWorkOrders()
            ['id' => 40, 'batch_number' => 'BTH-FG-202612-003', 'item_id' => 2, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-19', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-20 15:00:00+07', 'updated_at' => '2026-12-20 15:00:00+07'],
            ['id' => 41, 'batch_number' => 'BTH-FG-202612-004', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-21', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-21 19:30:00+07', 'updated_at' => '2026-12-21 19:30:00+07'],
            ['id' => 42, 'batch_number' => 'BTH-FG-202612-005', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-24', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-25 11:00:00+07', 'updated_at' => '2026-12-25 11:00:00+07'],
            ['id' => 43, 'batch_number' => 'BTH-FG-202612-006', 'item_id' => 2, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-26', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-27 11:30:00+07', 'updated_at' => '2026-12-27 11:30:00+07'],
        ];

        foreach ($rows as $r) {
            $this->batchMeta[$r['id']] = [
                'batch_number' => $r['batch_number'],
                'item_id'      => $r['item_id'],
                'expired_date' => $r['expired_date'],
            ];
        }

        $this->db->table('batches')->insertBatch($rows);
    }

    private function seedRmReceivings(): void
    {
        $this->db->table('rm_receivings')->insertBatch([
            ['id' => 1, 'receiving_number' => 'RCV-202610-0001', 'supplier_type' => 'PERUSAHAAN', 'supplier_doc_ref' => 'SJ-SUP-20261002', 'receipt_date' => '2026-10-02', 'warehouse_id' => 1, 'notes' => 'Penerimaan bahan baku awal Oktober 2026', 'idempotency_key' => 'idem-rcv-202610-01', 'created_by' => 6, 'created_at' => '2026-10-02 08:30:00+07'],
            ['id' => 2, 'receiving_number' => 'RCV-202611-0001', 'supplier_type' => 'PERUSAHAAN', 'supplier_doc_ref' => 'SJ-SUP-20261102', 'receipt_date' => '2026-11-02', 'warehouse_id' => 1, 'notes' => 'Penerimaan bahan baku November 2026', 'idempotency_key' => 'idem-rcv-202611-01', 'created_by' => 6, 'created_at' => '2026-11-02 08:30:00+07'],
            ['id' => 3, 'receiving_number' => 'RCV-202612-0001', 'supplier_type' => 'PERUSAHAAN', 'supplier_doc_ref' => 'SJ-SUP-20261201', 'receipt_date' => '2026-12-01', 'warehouse_id' => 1, 'notes' => 'Penerimaan bahan baku Desember 2026 (termasuk batch near-expiry & short-expiry)', 'idempotency_key' => 'idem-rcv-202612-01', 'created_by' => 6, 'created_at' => '2026-12-01 08:30:00+07'],
            ['id' => 4, 'receiving_number' => 'RCV-202612-0002', 'supplier_type' => 'UMKM', 'supplier_doc_ref' => null, 'receipt_date' => '2026-12-05', 'warehouse_id' => 1, 'notes' => 'Pembelian bahan tambahan dari UMKM / Toko Kelontong tanpa surat jalan', 'idempotency_key' => 'idem-rcv-202612-02', 'created_by' => 6, 'created_at' => '2026-12-05 09:00:00+07'],
            ['id' => 5, 'receiving_number' => 'RCV-202612-0003', 'supplier_type' => 'PERUSAHAAN', 'supplier_doc_ref' => 'SJ-SUP-20261215', 'receipt_date' => '2026-12-15', 'warehouse_id' => 1, 'notes' => 'Penerimaan stok segar bahan baku & perlengkapan QC pertengahan Desember 2026', 'idempotency_key' => 'idem-rcv-202612-03', 'created_by' => 6, 'created_at' => '2026-12-15 08:30:00+07'],
        ]);

        $items = [
            // Okt
            [1, 1, 4, 1, 1, 2000.0, '2027-04-01', 'RCV-202610-0001', '2026-10-02 08:30:00+07'],
            [2, 1, 5, 1, 2, 400.0, '2027-10-01', 'RCV-202610-0001', '2026-10-02 08:30:00+07'],
            [3, 1, 6, 1, 3, 200.0, '2027-10-01', 'RCV-202610-0001', '2026-10-02 08:30:00+07'],
            [4, 1, 7, 1, 4, 200.0, '2027-10-01', 'RCV-202610-0001', '2026-10-02 08:30:00+07'],
            [5, 1, 8, 2, 5, 10000.0, '2028-10-01', 'RCV-202610-0001', '2026-10-02 08:30:00+07'],
            // Nov
            [6, 2, 4, 1, 9, 1000.0, '2027-05-01', 'RCV-202611-0001', '2026-11-02 08:30:00+07'],
            [7, 2, 5, 1, 10, 300.0, '2027-11-01', 'RCV-202611-0001', '2026-11-02 08:30:00+07'],
            [8, 2, 6, 1, 11, 100.0, '2027-11-01', 'RCV-202611-0001', '2026-11-02 08:30:00+07'],
            [9, 2, 7, 1, 12, 100.0, '2027-11-01', 'RCV-202611-0001', '2026-11-02 08:30:00+07'],
            [10, 2, 8, 2, 13, 5000.0, '2028-11-01', 'RCV-202611-0001', '2026-11-02 08:30:00+07'],
            // Des
            [11, 3, 4, 1, 17, 500.0, '2026-12-22', 'RCV-202612-0001', '2026-12-01 08:30:00+07'],
            [12, 3, 6, 1, 18, 25.0, '2026-12-10', 'RCV-202612-0001', '2026-12-01 08:30:00+07'],
            [13, 3, 5, 1, 19, 200.0, '2027-12-01', 'RCV-202612-0001', '2026-12-01 08:30:00+07'],
            [14, 3, 7, 1, 20, 100.0, '2027-12-01', 'RCV-202612-0001', '2026-12-01 08:30:00+07'],
            [15, 3, 8, 2, 21, 5000.0, '2028-12-01', 'RCV-202612-0001', '2026-12-01 08:30:00+07'],
            [16, 3, 12, 2, 25, 200.0, '2028-12-01', 'RCV-202612-0001', '2026-12-01 08:30:00+07'],
            // Tambahan penerimaan QC Consumable & Bumbu Keju (17-21)
            [17, 1, 12, 2, 26, 300.0, '2028-10-01', 'RCV-202610-0001', '2026-10-02 08:30:00+07'],
            [18, 1, 13, 2, 27, 300.0, '2028-10-01', 'RCV-202610-0001', '2026-10-02 08:30:00+07'],
            [19, 3, 25, 1, 28, 6.0, '2027-12-01', 'RCV-202612-0001', '2026-12-01 08:30:00+07'],
            [20, 3, 13, 2, 29, 200.0, '2028-12-01', 'RCV-202612-0001', '2026-12-01 08:30:00+07'],
            [21, 3, 32, 2, 30, 200.0, '2028-12-01', 'RCV-202612-0001', '2026-12-01 08:30:00+07'],
            // Pembelian kecil UMKM / Toko Kelontong (tanpa dokumen supplier)
            [22, 4, 6, 1, 31, 10.0, '2027-12-15', 'RCV-202612-0002', '2026-12-05 09:00:00+07'],
            // Stok segar pertengahan Desember 2026 (RCV-202612-0003)
            [23, 5, 4, 1, 32, 3000.0, '2027-06-15', 'RCV-202612-0003', '2026-12-15 08:30:00+07'],
            [24, 5, 5, 1, 33, 600.0, '2027-12-15', 'RCV-202612-0003', '2026-12-15 08:30:00+07'],
            [25, 5, 6, 1, 34, 200.0, '2027-12-15', 'RCV-202612-0003', '2026-12-15 08:30:00+07'],
            [26, 5, 7, 1, 35, 200.0, '2027-12-15', 'RCV-202612-0003', '2026-12-15 08:30:00+07'],
            [27, 5, 8, 2, 36, 10000.0, '2028-12-15', 'RCV-202612-0003', '2026-12-15 08:30:00+07'],
            [28, 5, 12, 2, 37, 200.0, '2028-12-15', 'RCV-202612-0003', '2026-12-15 08:30:00+07'],
            [29, 5, 13, 2, 38, 200.0, '2028-12-15', 'RCV-202612-0003', '2026-12-15 08:30:00+07'],
            [30, 5, 32, 2, 39, 200.0, '2028-12-15', 'RCV-202612-0003', '2026-12-15 08:30:00+07'],
        ];

        $rows = [];
        foreach ($items as [$id, $rcvId, $itemId, $locId, $batchId, $qty, $exp, $rcvNum, $ts]) {
            $rows[] = [
                'id'              => $id,
                'rm_receiving_id' => $rcvId,
                'item_id'         => $itemId,
                'location_id'     => $locId,
                'batch_id'        => $batchId,
                'qty_received'    => number_format($qty, 4, '.', ''),
                'expired_date'    => $exp,
            ];
            $this->addStockLedger('IN', $itemId, 1, $locId, $batchId, null, $qty, 'RECEIVING_RM', $rcvId, $rcvNum, 'Receiving bahan baku', 6, $ts);
        }
        $this->db->table('rm_receiving_items')->insertBatch($rows);
    }

    private function seedSalesOrders(): void
    {
        $this->db->table('sales_orders')->insertBatch([
            // Okt
            ['id' => 1, 'so_number' => 'SO-202610-0001', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-10-03', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '8960000.00', 'total_discount_amount' => '168000.00', 'net_amount' => '8792000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '50000000.00', 'credit_exposure_snapshot' => '0.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-10-03 10:00:00+07', 'created_at' => '2026-10-03 09:00:00+07', 'updated_at' => '2026-10-08 14:00:00+07'],
            ['id' => 2, 'so_number' => 'SO-202610-0002', 'so_type' => 'REGULER', 'customer_id' => 2, 'so_date' => '2026-10-09', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '9184000.00', 'total_discount_amount' => '172200.00', 'net_amount' => '9011800.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '30000000.00', 'credit_exposure_snapshot' => '0.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-10-09 10:00:00+07', 'created_at' => '2026-10-09 09:00:00+07', 'updated_at' => '2026-10-14 14:00:00+07'],
            ['id' => 3, 'so_number' => 'SO-202610-0003', 'so_type' => 'REGULER', 'customer_id' => 3, 'so_date' => '2026-10-15', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '4760000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4760000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '25000000.00', 'credit_exposure_snapshot' => '0.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-10-15 10:00:00+07', 'created_at' => '2026-10-15 09:00:00+07', 'updated_at' => '2026-10-20 14:00:00+07'],
            // Nov
            ['id' => 4, 'so_number' => 'SO-202611-0001', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-11-03', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '7168000.00', 'total_discount_amount' => '78400.00', 'net_amount' => '7089600.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '50000000.00', 'credit_exposure_snapshot' => '0.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-11-03 10:00:00+07', 'created_at' => '2026-11-03 09:00:00+07', 'updated_at' => '2026-11-10 14:00:00+07'],
            ['id' => 5, 'so_number' => 'SO-202611-0002', 'so_type' => 'REGULER', 'customer_id' => 4, 'so_date' => '2026-11-03', 'status' => 'Partially Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '4032000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4032000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '20000000.00', 'credit_exposure_snapshot' => '0.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-11-03 11:00:00+07', 'created_at' => '2026-11-03 10:15:00+07', 'updated_at' => '2026-11-11 14:00:00+07'],
            ['id' => 6, 'so_number' => 'SO-202611-0003', 'so_type' => 'REGULER', 'customer_id' => 2, 'so_date' => '2026-11-12', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '4592000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4592000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '30000000.00', 'credit_exposure_snapshot' => '0.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-11-12 10:00:00+07', 'created_at' => '2026-11-12 09:00:00+07', 'updated_at' => '2026-11-17 14:00:00+07'],
            ['id' => 7, 'so_number' => 'SO-REJ-202611-0001', 'so_type' => 'REJECT', 'customer_id' => 5, 'so_date' => '2026-11-10', 'status' => 'Fully Delivered', 'hpp_zone' => null, 'gross_amount' => '140000.00', 'total_discount_amount' => '0.00', 'net_amount' => '140000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '0.00', 'credit_exposure_snapshot' => '0.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-11-10 11:00:00+07', 'created_at' => '2026-11-10 10:00:00+07', 'updated_at' => '2026-11-11 16:00:00+07'],
            // Des
            ['id' => 8, 'so_number' => 'SO-202612-0001', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-12-02', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '4480000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4480000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '50000000.00', 'credit_exposure_snapshot' => '0.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-02 10:00:00+07', 'created_at' => '2026-12-02 09:00:00+07', 'updated_at' => '2026-12-09 14:00:00+07'],
            ['id' => 9, 'so_number' => 'SO-202612-0002', 'so_type' => 'REGULER', 'customer_id' => 3, 'so_date' => '2026-12-10', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '7347200.00', 'total_discount_amount' => '80360.00', 'net_amount' => '7266840.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '25000000.00', 'credit_exposure_snapshot' => '0.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-10 11:00:00+07', 'created_at' => '2026-12-10 09:30:00+07', 'updated_at' => '2026-12-10 11:00:00+07'],
            // SO-10: net_unit_price = 404.600 >= floor_price = 391.000 -> Zona AMAN; DP & tunggakan DO-5 diupdate di seedPaymentAndCreditData()
            ['id' => 10, 'so_number' => 'SO-202612-0003', 'so_type' => 'REGULER', 'customer_id' => 4, 'so_date' => '2026-12-12', 'status' => 'Pending Approval', 'hpp_zone' => 'AMAN', 'gross_amount' => '28560000.00', 'total_discount_amount' => '4284000.00', 'net_amount' => '24276000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '["TUNGGAKAN_DO","SUBMIT_DENGAN_DP"]', 'credit_limit_snapshot' => '20000000.00', 'credit_exposure_snapshot' => '4032000.00', 'arrears_amount_snapshot' => '3584000.00', 'required_guarantee_amount' => '8308000.00', 'created_by' => 2, 'approved_by' => null, 'approved_at' => null, 'created_at' => '2026-12-12 10:00:00+07', 'updated_at' => '2026-12-12 10:05:00+07'],
            // SO Approved untuk PRO aktif baru (11-14)
            ['id' => 11, 'so_number' => 'SO-202612-0004', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-12-11', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '5376000.00', 'total_discount_amount' => '0.00', 'net_amount' => '5376000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '50000000.00', 'credit_exposure_snapshot' => '4480000.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-11 11:00:00+07', 'created_at' => '2026-12-11 09:00:00+07', 'updated_at' => '2026-12-11 11:00:00+07'],
            ['id' => 12, 'so_number' => 'SO-202612-0005', 'so_type' => 'REGULER', 'customer_id' => 2, 'so_date' => '2026-12-12', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '4760000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4760000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '30000000.00', 'credit_exposure_snapshot' => '0.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-12 11:00:00+07', 'created_at' => '2026-12-12 09:00:00+07', 'updated_at' => '2026-12-12 11:00:00+07'],
            ['id' => 13, 'so_number' => 'SO-202612-0006', 'so_type' => 'REGULER', 'customer_id' => 3, 'so_date' => '2026-12-12', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '9296000.00', 'total_discount_amount' => '174300.00', 'net_amount' => '9121700.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '25000000.00', 'credit_exposure_snapshot' => '7266840.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-12 14:00:00+07', 'created_at' => '2026-12-12 12:30:00+07', 'updated_at' => '2026-12-12 14:00:00+07'],
            ['id' => 14, 'so_number' => 'SO-202612-0007', 'so_type' => 'REGULER', 'customer_id' => 4, 'so_date' => '2026-12-13', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '4480000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4480000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '["TUNGGAKAN_DO"]', 'credit_limit_snapshot' => '20000000.00', 'credit_exposure_snapshot' => '15308000.00', 'arrears_amount_snapshot' => '3584000.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-13 09:30:00+07', 'created_at' => '2026-12-13 08:30:00+07', 'updated_at' => '2026-12-13 09:30:00+07'],
            // 3 SO Approved BERSIH (belum dialokasikan ke PRO manapun) untuk demo Buat PRO Tunggal/Konsolidasi (15-17)
            ['id' => 15, 'so_number' => 'SO-202612-0008', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-12-14', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '4480000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4480000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '50000000.00', 'credit_exposure_snapshot' => '5376000.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-14 10:00:00+07', 'created_at' => '2026-12-14 09:00:00+07', 'updated_at' => '2026-12-14 10:00:00+07'],
            ['id' => 16, 'so_number' => 'SO-202612-0009', 'so_type' => 'REGULER', 'customer_id' => 2, 'so_date' => '2026-12-14', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '3584000.00', 'total_discount_amount' => '0.00', 'net_amount' => '3584000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '30000000.00', 'credit_exposure_snapshot' => '4760000.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-14 11:00:00+07', 'created_at' => '2026-12-14 10:15:00+07', 'updated_at' => '2026-12-14 11:00:00+07'],
            ['id' => 17, 'so_number' => 'SO-202612-0010', 'so_type' => 'REGULER', 'customer_id' => 3, 'so_date' => '2026-12-15', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '5510400.00', 'total_discount_amount' => '0.00', 'net_amount' => '5510400.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'credit_limit_snapshot' => '25000000.00', 'credit_exposure_snapshot' => '16388540.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-15 09:30:00+07', 'created_at' => '2026-12-15 08:30:00+07', 'updated_at' => '2026-12-15 09:30:00+07'],
        ]);

        // SO demo lanjutan (18-25, periode 16-30 Desember 2026) khusus CUST-001 & CUST-002
        $this->db->table('sales_orders')->insertBatch([
            // Skenario 1: IR Receipt + QC Hold Resolution
            ['id' => 18, 'so_number' => 'SO-202612-0011', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-12-16', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '4480000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4480000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'non_profit_reason' => null, 'non_profit_notes' => null, 'credit_limit_snapshot' => '50000000.00', 'credit_exposure_snapshot' => '9856000.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-16 10:00:00+07', 'created_at' => '2026-12-16 09:00:00+07', 'updated_at' => '2026-12-16 10:00:00+07'],
            // Skenario 2: Goods Issue DO Siap Kirim + Logistics Buat DO Reguler (WH-FG > 0)
            ['id' => 19, 'so_number' => 'SO-202612-0012', 'so_type' => 'REGULER', 'customer_id' => 2, 'so_date' => '2026-12-18', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '9184000.00', 'total_discount_amount' => '172200.00', 'net_amount' => '9011800.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'non_profit_reason' => null, 'non_profit_notes' => null, 'credit_limit_snapshot' => '30000000.00', 'credit_exposure_snapshot' => '8344000.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-18 10:30:00+07', 'created_at' => '2026-12-18 09:30:00+07', 'updated_at' => '2026-12-18 10:30:00+07'],
            // Skenario 3: Logistics Konfirmasi DO Diterima (DO-11 status Kirim)
            ['id' => 20, 'so_number' => 'SO-202612-0013', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-12-20', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '4480000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4480000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'non_profit_reason' => null, 'non_profit_notes' => null, 'credit_limit_snapshot' => '50000000.00', 'credit_exposure_snapshot' => '14336000.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-20 10:00:00+07', 'created_at' => '2026-12-20 09:00:00+07', 'updated_at' => '2026-12-22 09:00:00+07'],
            // Skenario 4A: Sales Buat Retur Normal (>= 1.000 PCS, 30 DUS = 1.200 PCS, DO-12 Diterima & LUNAS)
            ['id' => 21, 'so_number' => 'SO-202612-0014', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-12-23', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '13440000.00', 'total_discount_amount' => '392000.00', 'net_amount' => '13048000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'non_profit_reason' => null, 'non_profit_notes' => null, 'credit_limit_snapshot' => '50000000.00', 'credit_exposure_snapshot' => '18816000.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-23 10:00:00+07', 'created_at' => '2026-12-23 09:00:00+07', 'updated_at' => '2026-12-26 10:00:00+07'],
            // Skenario 4B: Warehouse Return Receipt (RET-2 Approved) & QC Verifikasi Retur (RET-3 Pending QC)
            ['id' => 22, 'so_number' => 'SO-202612-0015', 'so_type' => 'REGULER', 'customer_id' => 2, 'so_date' => '2026-12-25', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '11480000.00', 'total_discount_amount' => '287000.00', 'net_amount' => '11193000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'non_profit_reason' => null, 'non_profit_notes' => null, 'credit_limit_snapshot' => '30000000.00', 'credit_exposure_snapshot' => '17355800.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-25 10:30:00+07', 'created_at' => '2026-12-25 09:30:00+07', 'updated_at' => '2026-12-28 11:00:00+07'],
            // Skenario 5A: QC Final IR (PRO-18 -> PRO Result 13 Pending QC)
            ['id' => 23, 'so_number' => 'SO-202612-0016', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-12-27', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '4760000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4760000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'non_profit_reason' => null, 'non_profit_notes' => null, 'credit_limit_snapshot' => '50000000.00', 'credit_exposure_snapshot' => '18816000.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-27 12:00:00+07', 'created_at' => '2026-12-27 11:00:00+07', 'updated_at' => '2026-12-27 12:00:00+07'],
            // Skenario 5B: QC Inspeksi WO Lini (PRO-19 -> WO L1 Completed + PENDING)
            ['id' => 24, 'so_number' => 'SO-202612-0017', 'so_type' => 'REGULER', 'customer_id' => 2, 'so_date' => '2026-12-28', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '4480000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4480000.00', 'revision_notes' => null, 'approval_level' => 'MANAGER_SO', 'approval_reasons' => '[]', 'non_profit_reason' => null, 'non_profit_notes' => null, 'credit_limit_snapshot' => '30000000.00', 'credit_exposure_snapshot' => '17355800.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-28 15:30:00+07', 'created_at' => '2026-12-28 15:00:00+07', 'updated_at' => '2026-12-28 15:30:00+07'],
            // Skenario 5C: Manajemen Approval SO Zona Bahaya (DIREKSI)
            ['id' => 25, 'so_number' => 'SO-202612-0018', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-12-30', 'status' => 'Pending Approval', 'hpp_zone' => 'BAHAYA', 'gross_amount' => '2240000.00', 'total_discount_amount' => '840000.00', 'net_amount' => '1400000.00', 'revision_notes' => null, 'approval_level' => 'DIREKSI', 'approval_reasons' => '["ZONA_BAHAYA"]', 'non_profit_reason' => 'PROMO', 'non_profit_notes' => 'Promo penetrasi outlet baru Surabaya Barat', 'credit_limit_snapshot' => '50000000.00', 'credit_exposure_snapshot' => '23576000.00', 'arrears_amount_snapshot' => '0.00', 'required_guarantee_amount' => '0.00', 'created_by' => 2, 'approved_by' => null, 'approved_at' => null, 'created_at' => '2026-12-30 09:00:00+07', 'updated_at' => '2026-12-30 09:05:00+07'],
        ]);

        $this->db->table('sales_order_items')->insertBatch([
            ['id' => 1, 'sales_order_id' => 1, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '20.0000', 'qty_ordered_base' => '800.0000', 'qty_delivered' => '20.0000', 'qty_delivered_base' => '800.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '168000.00', 'net_unit_price' => '439600.00', 'subtotal_net' => '8792000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 2, 'sales_order_id' => 2, 'item_id' => 2, 'unit_id' => 5, 'conversion_factor_snapshot' => '800.0000', 'qty_ordered' => '1.0000', 'qty_ordered_base' => '800.0000', 'qty_delivered' => '1.0000', 'qty_delivered_base' => '800.0000', 'base_unit_price' => '9184000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '172200.00', 'net_unit_price' => '9011800.00', 'subtotal_net' => '9011800.00', 'estimated_hpp_unit_snapshot' => '6560000.00', 'floor_price_snapshot' => '7544000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 2, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            // item_id=3 (Balado) memakai discount_scheme_id=2 (Skema Diskon All-Unit Balado)
            ['id' => 3, 'sales_order_id' => 3, 'item_id' => 3, 'unit_id' => 2, 'conversion_factor_snapshot' => '10.0000', 'qty_ordered' => '40.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '40.0000', 'qty_delivered_base' => '400.0000', 'base_unit_price' => '119000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '119000.00', 'subtotal_net' => '4760000.00', 'estimated_hpp_unit_snapshot' => '85000.00', 'floor_price_snapshot' => '97750.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 3, 'discount_scheme_id' => 2, 'reject_price_scheme_id' => null],
            ['id' => 4, 'sales_order_id' => 4, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '16.0000', 'qty_ordered_base' => '640.0000', 'qty_delivered' => '16.0000', 'qty_delivered_base' => '640.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '78400.00', 'net_unit_price' => '443100.00', 'subtotal_net' => '7089600.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 5, 'sales_order_id' => 5, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '9.0000', 'qty_ordered_base' => '360.0000', 'qty_delivered' => '8.0000', 'qty_delivered_base' => '320.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '4032000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 6, 'sales_order_id' => 6, 'item_id' => 2, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '10.0000', 'qty_delivered_base' => '400.0000', 'base_unit_price' => '459200.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '459200.00', 'subtotal_net' => '4592000.00', 'estimated_hpp_unit_snapshot' => '328000.00', 'floor_price_snapshot' => '377200.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 2, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 7, 'sales_order_id' => 7, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '1.0000', 'qty_ordered_base' => '40.0000', 'qty_delivered' => '1.0000', 'qty_delivered_base' => '40.0000', 'base_unit_price' => '140000.00', 'standard_margin_pct_snapshot' => null, 'tiered_discount_amount' => '0.00', 'net_unit_price' => '140000.00', 'subtotal_net' => '140000.00', 'estimated_hpp_unit_snapshot' => null, 'floor_price_snapshot' => null, 'hpp_zone' => null, 'selling_price_id' => null, 'discount_scheme_id' => null, 'reject_price_scheme_id' => 1],
            ['id' => 8, 'sales_order_id' => 8, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '10.0000', 'qty_delivered_base' => '400.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '4480000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 9, 'sales_order_id' => 9, 'item_id' => 2, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '16.0000', 'qty_ordered_base' => '640.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '459200.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '80360.00', 'net_unit_price' => '454177.50', 'subtotal_net' => '7266840.00', 'estimated_hpp_unit_snapshot' => '328000.00', 'floor_price_snapshot' => '377200.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 2, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            // SO-10 item: net_unit_price = 404.600 >= floor_price = 391.000 -> Zona AMAN
            ['id' => 10, 'sales_order_id' => 10, 'item_id' => 3, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '60.0000', 'qty_ordered_base' => '2400.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '476000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '4284000.00', 'net_unit_price' => '404600.00', 'subtotal_net' => '24276000.00', 'estimated_hpp_unit_snapshot' => '340000.00', 'floor_price_snapshot' => '391000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 3, 'discount_scheme_id' => 2, 'reject_price_scheme_id' => null],
            ['id' => 11, 'sales_order_id' => 11, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '12.0000', 'qty_ordered_base' => '480.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '5376000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            // item_id=3 (Balado) memakai discount_scheme_id=2 (Skema Diskon All-Unit Balado)
            ['id' => 12, 'sales_order_id' => 12, 'item_id' => 3, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '476000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '476000.00', 'subtotal_net' => '4760000.00', 'estimated_hpp_unit_snapshot' => '340000.00', 'floor_price_snapshot' => '391000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 3, 'discount_scheme_id' => 2, 'reject_price_scheme_id' => null],
            ['id' => 13, 'sales_order_id' => 13, 'item_id' => 14, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '20.0000', 'qty_ordered_base' => '800.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '464800.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '174300.00', 'net_unit_price' => '456085.00', 'subtotal_net' => '9121700.00', 'estimated_hpp_unit_snapshot' => '332000.00', 'floor_price_snapshot' => '381800.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 4, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 14, 'sales_order_id' => 14, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '4480000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 15, 'sales_order_id' => 15, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '4480000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 16, 'sales_order_id' => 16, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '8.0000', 'qty_ordered_base' => '320.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '3584000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 17, 'sales_order_id' => 17, 'item_id' => 2, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '12.0000', 'qty_ordered_base' => '480.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '459200.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '459200.00', 'subtotal_net' => '5510400.00', 'estimated_hpp_unit_snapshot' => '328000.00', 'floor_price_snapshot' => '377200.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 2, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            // Item SO demo lanjutan (18-25)
            ['id' => 18, 'sales_order_id' => 18, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '4480000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 19, 'sales_order_id' => 19, 'item_id' => 2, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '20.0000', 'qty_ordered_base' => '800.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '459200.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '172200.00', 'net_unit_price' => '450590.00', 'subtotal_net' => '9011800.00', 'estimated_hpp_unit_snapshot' => '328000.00', 'floor_price_snapshot' => '377200.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 2, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 20, 'sales_order_id' => 20, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '10.0000', 'qty_delivered_base' => '400.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '4480000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 21, 'sales_order_id' => 21, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '30.0000', 'qty_ordered_base' => '1200.0000', 'qty_delivered' => '30.0000', 'qty_delivered_base' => '1200.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '392000.00', 'net_unit_price' => '434933.33', 'subtotal_net' => '13048000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 22, 'sales_order_id' => 22, 'item_id' => 2, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '25.0000', 'qty_ordered_base' => '1000.0000', 'qty_delivered' => '25.0000', 'qty_delivered_base' => '1000.0000', 'base_unit_price' => '459200.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '287000.00', 'net_unit_price' => '447720.00', 'subtotal_net' => '11193000.00', 'estimated_hpp_unit_snapshot' => '328000.00', 'floor_price_snapshot' => '377200.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 2, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 23, 'sales_order_id' => 23, 'item_id' => 3, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '476000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '476000.00', 'subtotal_net' => '4760000.00', 'estimated_hpp_unit_snapshot' => '340000.00', 'floor_price_snapshot' => '391000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 3, 'discount_scheme_id' => 2, 'reject_price_scheme_id' => null],
            ['id' => 24, 'sales_order_id' => 24, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '4480000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 25, 'sales_order_id' => 25, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '5.0000', 'qty_ordered_base' => '200.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '840000.00', 'net_unit_price' => '280000.00', 'subtotal_net' => '1400000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'BAHAYA', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
        ]);
    }

    private function seedProductionAndWorkOrders(): void
    {
        $proSpecs = [
            // [id, pro_number, ym, pro_type, item_fg_id, bom_header_id, qty_target, status, created_at, updated_at]
            [1, 'PRO-202610-0001', '202610', 'TUNGGAL', 1, 1, '800.0000', 'Completed', '2026-10-03 11:00:00+07', '2026-10-06 14:00:00+07'],
            [2, 'PRO-202610-0002', '202610', 'TUNGGAL', 2, 2, '800.0000', 'Completed', '2026-10-09 11:00:00+07', '2026-10-12 14:00:00+07'],
            [3, 'PRO-202610-0003', '202610', 'TUNGGAL', 3, 3, '400.0000', 'Completed', '2026-10-15 11:00:00+07', '2026-10-18 14:00:00+07'],
            [4, 'PRO-202611-0001', '202611', 'KONSOLIDASI', 1, 1, '1000.0000', 'Completed', '2026-11-03 13:00:00+07', '2026-11-08 14:00:00+07'],
            [5, 'PRO-202611-0002', '202611', 'TUNGGAL', 2, 2, '400.0000', 'Completed', '2026-11-12 11:00:00+07', '2026-11-15 14:00:00+07'],
            [6, 'PRO-202612-0001', '202612', 'TUNGGAL', 1, 4, '400.0000', 'Completed', '2026-12-02 11:00:00+07', '2026-12-04 14:00:00+07'],
            [7, 'PRO-202612-0002', '202612', 'TAMBAHAN_RETUR', 1, 4, '20.0000', 'Completed', '2026-12-07 08:00:00+07', '2026-12-08 14:00:00+07'],
            [8, 'PRO-202612-0003', '202612', 'TUNGGAL', 2, 5, '640.0000', 'In Progress', '2026-12-10 13:00:00+07', '2026-12-12 14:00:00+07'],
            [9, 'PRO-202612-0004', '202612', 'TUNGGAL', 1, 4, '480.0000', 'In Progress', '2026-12-11 13:00:00+07', '2026-12-13 15:30:00+07'],
            [10, 'PRO-202612-0005', '202612', 'TUNGGAL', 3, 6, '400.0000', 'In Progress', '2026-12-12 13:00:00+07', '2026-12-14 08:00:00+07'],
            [11, 'PRO-202612-0006', '202612', 'TUNGGAL', 14, 8, '800.0000', 'In Progress', '2026-12-12 15:00:00+07', '2026-12-14 09:00:00+07'],
            [12, 'PRO-202612-0007', '202612', 'TUNGGAL', 1, 4, '400.0000', 'In Progress', '2026-12-13 10:00:00+07', '2026-12-14 09:00:00+07'],
            // PRO demo lanjutan (13-19, 16-29 Desember 2026)
            [13, 'PRO-202612-0008', '202612', 'TUNGGAL', 1, 4, '400.0000', 'Completed', '2026-12-16 11:00:00+07', '2026-12-18 11:00:00+07'],
            [14, 'PRO-202612-0009', '202612', 'TUNGGAL', 2, 5, '800.0000', 'Completed', '2026-12-18 11:30:00+07', '2026-12-20 11:00:00+07'],
            [15, 'PRO-202612-0010', '202612', 'TUNGGAL', 1, 4, '400.0000', 'Completed', '2026-12-20 11:00:00+07', '2026-12-21 19:00:00+07'],
            [16, 'PRO-202612-0011', '202612', 'TUNGGAL', 1, 4, '1200.0000', 'Completed', '2026-12-23 11:00:00+07', '2026-12-25 10:00:00+07'],
            [17, 'PRO-202612-0012', '202612', 'TUNGGAL', 2, 5, '1000.0000', 'Completed', '2026-12-25 11:30:00+07', '2026-12-27 10:30:00+07'],
            [18, 'PRO-202612-0013', '202612', 'TUNGGAL', 3, 6, '400.0000', 'Completed', '2026-12-27 13:00:00+07', '2026-12-29 09:00:00+07'],
            [19, 'PRO-202612-0014', '202612', 'TUNGGAL', 1, 4, '400.0000', 'In Progress', '2026-12-28 16:00:00+07', '2026-12-29 11:30:00+07'],
        ];

        $proRows = [];
        foreach ($proSpecs as [$id, $proNum, $ym, $proType, $fgId, $bomId, $qtyTarget, $status, $createdAt, $updatedAt]) {
            $batchNum = sprintf('BTH-PRO-%s-%06d', $ym, $id);
            $this->proBatchNumbers[$id] = $batchNum;
            $proRows[] = [
                'id'                           => $id,
                'pro_number'                   => $proNum,
                'pro_type'                     => $proType,
                'item_fg_id'                   => $fgId,
                'bom_header_id'                => $bomId,
                'qty_target'                   => $qtyTarget,
                'status'                       => $status,
                'total_hpp_material'           => '0.00',
                'total_hpp_overhead'           => '0.00',
                'total_hpp_spbb_lanjutan'      => '0.00',
                'total_hpp_leftover_deduction' => '0.00',
                'total_hpp'                    => '0.00',
                'hpp_per_unit'                 => '0.00',
                'batch_number'                 => $batchNum,
                'batch_started_at'             => $createdAt,
                'created_by'                   => 5,
                'created_at'                   => $createdAt,
                'updated_at'                   => $updatedAt,
            ];
        }
        $this->db->table('production_orders')->insertBatch($proRows);

        // Batch FG gudang memakai nomor batch produksi yang sama, reject memakai sub-batch turunan -RJ.
        $batchMap = [
            6  => [1, 'GOOD', null],
            7  => [2, 'GOOD', null],
            8  => [3, 'GOOD', null],
            14 => [4, 'GOOD', null],
            15 => [4, 'REJECT', 14],
            16 => [5, 'GOOD', null],
            22 => [6, 'GOOD', null],
            24 => [7, 'GOOD', null],
            40 => [14, 'GOOD', null],
            41 => [15, 'GOOD', null],
            42 => [16, 'GOOD', null],
            43 => [17, 'GOOD', null],
        ];
        foreach ($batchMap as $batchId => [$proId, $kind, $parentId]) {
            $number = $this->proBatchNumbers[$proId] . ($kind === 'REJECT' ? '-RJ' : '');
            $this->batchMeta[$batchId]['batch_number'] = $number;
            $this->db->table('batches')->where('id', $batchId)->update([
                'batch_number'    => $number,
                'pro_id'          => $proId,
                'parent_batch_id' => $parentId,
                'batch_kind'      => $kind,
            ]);
        }

        $this->db->table('pro_so_allocations')->insertBatch([
            ['id' => 1, 'pro_id' => 1, 'sales_order_id' => 1, 'sales_order_item_id' => 1, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '800.0000', 'qty_fulfilled' => '800.0000'],
            ['id' => 2, 'pro_id' => 2, 'sales_order_id' => 2, 'sales_order_item_id' => 2, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '800.0000', 'qty_fulfilled' => '800.0000'],
            ['id' => 3, 'pro_id' => 3, 'sales_order_id' => 3, 'sales_order_item_id' => 3, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '400.0000', 'qty_fulfilled' => '400.0000'],
            ['id' => 4, 'pro_id' => 4, 'sales_order_id' => 4, 'sales_order_item_id' => 4, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '640.0000', 'qty_fulfilled' => '640.0000'],
            ['id' => 5, 'pro_id' => 4, 'sales_order_id' => 5, 'sales_order_item_id' => 5, 'sales_return_id' => null, 'priority_order' => 2, 'qty_allocated' => '360.0000', 'qty_fulfilled' => '320.0000'],
            ['id' => 6, 'pro_id' => 5, 'sales_order_id' => 6, 'sales_order_item_id' => 6, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '400.0000', 'qty_fulfilled' => '400.0000'],
            ['id' => 7, 'pro_id' => 6, 'sales_order_id' => 8, 'sales_order_item_id' => 8, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '400.0000', 'qty_fulfilled' => '400.0000'],
            ['id' => 8, 'pro_id' => 7, 'sales_order_id' => 8, 'sales_order_item_id' => 8, 'sales_return_id' => 1, 'priority_order' => 1, 'qty_allocated' => '20.0000', 'qty_fulfilled' => '20.0000'],
            ['id' => 9, 'pro_id' => 8, 'sales_order_id' => 9, 'sales_order_item_id' => 9, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '640.0000', 'qty_fulfilled' => '0.0000'],
            ['id' => 10, 'pro_id' => 9, 'sales_order_id' => 11, 'sales_order_item_id' => 11, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '480.0000', 'qty_fulfilled' => '0.0000'],
            ['id' => 11, 'pro_id' => 10, 'sales_order_id' => 12, 'sales_order_item_id' => 12, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '400.0000', 'qty_fulfilled' => '0.0000'],
            ['id' => 12, 'pro_id' => 11, 'sales_order_id' => 13, 'sales_order_item_id' => 13, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '800.0000', 'qty_fulfilled' => '0.0000'],
            ['id' => 13, 'pro_id' => 12, 'sales_order_id' => 14, 'sales_order_item_id' => 14, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '400.0000', 'qty_fulfilled' => '0.0000'],
            // Alokasi PRO demo lanjutan (14-20)
            ['id' => 14, 'pro_id' => 13, 'sales_order_id' => 18, 'sales_order_item_id' => 18, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '400.0000', 'qty_fulfilled' => '0.0000'],
            ['id' => 15, 'pro_id' => 14, 'sales_order_id' => 19, 'sales_order_item_id' => 19, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '800.0000', 'qty_fulfilled' => '800.0000'],
            ['id' => 16, 'pro_id' => 15, 'sales_order_id' => 20, 'sales_order_item_id' => 20, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '400.0000', 'qty_fulfilled' => '400.0000'],
            ['id' => 17, 'pro_id' => 16, 'sales_order_id' => 21, 'sales_order_item_id' => 21, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '1200.0000', 'qty_fulfilled' => '1200.0000'],
            ['id' => 18, 'pro_id' => 17, 'sales_order_id' => 22, 'sales_order_item_id' => 22, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '1000.0000', 'qty_fulfilled' => '1000.0000'],
            ['id' => 19, 'pro_id' => 18, 'sales_order_id' => 23, 'sales_order_item_id' => 23, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '400.0000', 'qty_fulfilled' => '0.0000'],
            ['id' => 20, 'pro_id' => 19, 'sales_order_id' => 24, 'sales_order_item_id' => 24, 'sales_return_id' => null, 'priority_order' => 1, 'qty_allocated' => '400.0000', 'qty_fulfilled' => '0.0000'],
        ]);

        // Work Orders (3 WOs per PRO = 36 WOs)
        $fgNames = [
            1  => 'Keripik Kentang Original 100g',
            2  => 'Keripik Kentang BBQ 100g',
            3  => 'Keripik Kentang Balado 100g',
            14 => 'Keripik Kentang Keju Cheddar 100g',
        ];

        $proMeta = [
            1  => ['PRO-202610-0001', 1, 800, '2026-10-04'],
            2  => ['PRO-202610-0002', 2, 800, '2026-10-10'],
            3  => ['PRO-202610-0003', 3, 400, '2026-10-16'],
            4  => ['PRO-202611-0001', 1, 1000, '2026-11-04'],
            5  => ['PRO-202611-0002', 2, 400, '2026-11-13'],
            6  => ['PRO-202612-0001', 1, 400, '2026-12-03'],
            7  => ['PRO-202612-0002', 1, 20, '2026-12-07'],
            8  => ['PRO-202612-0003', 2, 640, '2026-12-11'],
            9  => ['PRO-202612-0004', 1, 480, '2026-12-12'],
            10 => ['PRO-202612-0005', 3, 400, '2026-12-13'],
            11 => ['PRO-202612-0006', 14, 800, '2026-12-13'],
            12 => ['PRO-202612-0007', 1, 400, '2026-12-13'],
            13 => ['PRO-202612-0008', 1, 400, '2026-12-17'],
            14 => ['PRO-202612-0009', 2, 800, '2026-12-19'],
            15 => ['PRO-202612-0010', 1, 400, '2026-12-21'],
            16 => ['PRO-202612-0011', 1, 1200, '2026-12-24'],
            17 => ['PRO-202612-0012', 2, 1000, '2026-12-26'],
            18 => ['PRO-202612-0013', 3, 400, '2026-12-28'],
            19 => ['PRO-202612-0014', 1, 400, '2026-12-29'],
        ];

        $woRows   = [];
        $snapRows = [];
        $snapId   = 1;

        // Running utility meter counters for JASA items
        $meterElectric = 1000.0;
        $meterWater    = 300.0;
        $meterGas      = 50.0;

        foreach ($proMeta as $proId => [$proNum, $fgId, $qty, $baseDate]) {
            $numPart = substr($proNum, 4); // YYYYMM-XXXX

            $levels = [
                ['L1', 'Penggorengan', '08:00:00', '08:30:00', '11:30:00'],
                ['L2', 'Pembumbuan', '12:30:00', '13:00:00', '15:00:00'],
                ['L3', 'Pengemasan', '15:30:00', '16:00:00', '18:00:00'],
            ];

            foreach ($levels as $idx => [$type, $lvlName, $relT, $startT, $endT]) {
                $woId      = ($proId - 1) * 3 + $idx + 1;
                $status    = 'Completed';
                $qcStatus  = 'LULUS';
                $qtyOut    = $qty;
                $woDate    = $baseDate;
                $relAt     = "{$woDate} {$relT}+07";
                $startAt   = "{$woDate} {$startT}+07";
                $endAt     = "{$woDate} {$endT}+07";
                $relBy     = 5;
                $execNotes = null;

                if ($proId === 8) {
                    if ($type === 'L1') {
                        $status   = 'Completed';
                        $qcStatus = 'LULUS';
                    } elseif ($type === 'L2') {
                        $status   = 'In Progress';
                        $qcStatus = 'PENDING';
                        $qtyOut   = 0;
                        $endAt    = null;
                        $woDate   = '2026-12-12';
                        $relAt    = '2026-12-12 08:00:00+07';
                        $startAt  = '2026-12-12 08:30:00+07';
                    } else {
                        $status   = 'Released';
                        $qcStatus = 'PENDING';
                        $qtyOut   = 0;
                        $startAt  = null;
                        $endAt    = null;
                    }
                } elseif ($proId === 9) {
                    if ($type === 'L1') {
                        $status   = 'Completed';
                        $qcStatus = 'LULUS';
                    } elseif ($type === 'L2') {
                        $status    = 'Rework';
                        $qcStatus  = 'TIDAK_LULUS';
                        $qtyOut    = $qty;
                        $relAt     = '2026-12-13 12:30:00+07';
                        $startAt   = '2026-12-13 13:00:00+07';
                        $endAt     = null;
                        $execNotes = 'Rework pembumbuan ulang memakai cadangan bumbu Master BOM karena bumbu menggumpal';
                    } else {
                        $status   = 'Released';
                        $qcStatus = 'PENDING';
                        $qtyOut   = 0;
                        $startAt  = null;
                        $endAt    = null;
                    }
                } elseif ($proId === 10) {
                    if ($type === 'L1') {
                        $status   = 'Completed';
                        $qcStatus = 'LULUS';
                    } elseif ($type === 'L2') {
                        $status    = 'Released';
                        $qcStatus  = 'PENDING';
                        $qtyOut    = 0;
                        $relAt     = '2026-12-14 08:00:00+07';
                        $startAt   = null;
                        $endAt     = null;
                        $execNotes = 'WO telah dirilis, menunggu gudang memposting SPBB Awal';
                    } else {
                        $status   = 'Released';
                        $qcStatus = 'PENDING';
                        $qtyOut   = 0;
                        $startAt  = null;
                        $endAt    = null;
                    }
                } elseif ($proId === 11) {
                    if ($type === 'L1') {
                        $status   = 'Completed';
                        $qcStatus = 'LULUS';
                    } elseif ($type === 'L2') {
                        $status    = 'Pending Material';
                        $qcStatus  = 'PENDING';
                        $qtyOut    = 0;
                        $relBy     = null;
                        $relAt     = null;
                        $startAt   = null;
                        $endAt     = null;
                        $execNotes = 'Pending Material: stok RM-BMB-KJU aktif di WH-RM hanya 6 kg, kurang 11,6 kg dari kebutuhan 17,6 kg (resep 16 kg + cadangan 1,6 kg)';
                    } else {
                        $status   = 'Released';
                        $qcStatus = 'PENDING';
                        $qtyOut   = 0;
                        $startAt  = null;
                        $endAt    = null;
                    }
                } elseif ($proId === 12 && $type === 'L3') {
                    // PRO 12 siap PRO Result: target 400, L3 hasil jadi 398
                    $qtyOut    = 398;
                    $execNotes = 'Hasil jadi 398 pcs dari target 400 pcs, 2 pcs kemasan rusak saat pengemasan';
                } elseif ($proId === 19) {
                    if ($type === 'L1') {
                        $status    = 'Completed';
                        $qcStatus  = 'PENDING';
                        $execNotes = 'Penggorengan L1 selesai 40 kg WIP, menunggu inspeksi QC Inspector';
                    } else {
                        $status   = 'Released';
                        $qcStatus = 'PENDING';
                        $qtyOut   = 0;
                        $startAt  = null;
                        $endAt    = null;
                    }
                }

                $isWipKg     = in_array($type, ['L1', 'L2'], true);
                $woUom       = $isWipKg ? 'KG' : 'PCS';
                $woOutName   = match ($type) {
                    'L1'    => 'WIP-L1 Keripik Kentang Tawar',
                    'L2'    => 'WIP-L2 Keripik Kentang Berbumbu',
                    default => $fgNames[$fgId] ?? null,
                };
                $woTargetVal = $isWipKg ? ($qty * 0.1) : $qty;
                $woOutputVal = $isWipKg ? ($qtyOut * 0.1) : $qtyOut;

                $woRows[] = [
                    'id'                     => $woId,
                    'pro_id'                 => $proId,
                    'wo_number'              => "WO-{$numPart}-{$type}",
                    'wo_type'                => $type,
                    'level_name'             => $lvlName,
                    'status'                 => $status,
                    'qc_status'              => $qcStatus,
                    'output_uom'             => $woUom,
                    'output_item_name'       => $woOutName,
                    'qty_target'             => number_format($woTargetVal, 4, '.', ''),
                    'qty_output'             => number_format($woOutputVal, 4, '.', ''),
                    'overhead_rate_snapshot' => '0.00',
                    'hpp_material_snapshot'  => '0.00',
                    'hpp_overhead_snapshot'  => '0.00',
                    'hpp_level_total'        => '0.00',
                    'started_at'             => $startAt,
                    'completed_at'           => $endAt,
                    'operator_name'          => 'Budi Produksi',
                    'execution_notes'        => $execNotes,
                    'released_by'            => $relBy,
                    'released_at'            => $relAt,
                    'created_at'             => "{$baseDate} 07:30:00+07",
                    'updated_at'             => $endAt ?? $startAt ?? $relAt ?? "{$baseDate} 07:30:00+07",
                ];

                $isDoneL1ToL3 = ($status === 'Completed' && $qcStatus === 'LULUS');

                // Helper pembuat snapshot RM yang 100% konsisten dengan cadangan rework 10%, tambahan, sisa, dan subtotal
                $makeRmSnap = static function (
                    int $itemId,
                    int $costId,
                    float $qtyPerUnit,
                    float $stdCost,
                    float $qtyTarget,
                    string $woStatus,
                    float $qtyAdditional = 0.0,
                    ?float $overrideConsumed = null,
                    ?float $overridePosted = null
                ) use (&$snapId, $woId): array {
                    $qtyRecipe  = round($qtyPerUnit * $qtyTarget, 4);
                    $qtyReserve = ($itemId === 8) ? 0.0 : round($qtyRecipe * 0.10, 4);
                    $qtyReq     = round($qtyRecipe + $qtyReserve, 4);

                    if ($overrideConsumed !== null) {
                        $qtyConsumed = round($overrideConsumed, 4);
                    } elseif ($woStatus === 'Completed') {
                        $qtyConsumed = $qtyRecipe;
                    } else {
                        $qtyConsumed = 0.0;
                    }

                    if ($overridePosted !== null) {
                        $qtyPosted = round($overridePosted, 4);
                    } elseif ($woStatus === 'Completed') {
                        $qtyPosted = $qtyConsumed;
                    } else {
                        $qtyPosted = 0.0;
                    }

                    $qtyAlloc = round($qtyReq + $qtyAdditional, 4);
                    if ($woStatus === 'Completed' || $overrideConsumed !== null) {
                        $qtyLeftover    = max(0.0, round($qtyAlloc - $qtyConsumed, 4));
                        $qtyReserveUsed = min(max(0.0, round($qtyConsumed - $qtyRecipe, 4)), $qtyReserve);
                        $subtotalCost   = round($qtyConsumed * $stdCost, 2);
                    } else {
                        $qtyLeftover    = 0.0;
                        $qtyReserveUsed = 0.0;
                        $subtotalCost   = round($qtyReq * $stdCost, 2);
                    }

                    return [
                        'id'                     => $snapId++,
                        'work_order_id'          => $woId,
                        'item_id'                => $itemId,
                        'item_type_snapshot'     => 'RM',
                        'item_standard_cost_id'  => $costId,
                        'qty_per_unit_snapshot'  => number_format($qtyPerUnit, 4, '.', ''),
                        'usage_basis_snapshot'   => 'PER_UNIT',
                        'qty_recipe'             => number_format($qtyRecipe, 4, '.', ''),
                        'qty_reserve'            => number_format($qtyReserve, 4, '.', ''),
                        'qty_reserve_used'       => number_format($qtyReserveUsed, 4, '.', ''),
                        'qty_required'           => number_format($qtyReq, 4, '.', ''),
                        'qty_additional'         => number_format($qtyAdditional, 4, '.', ''),
                        'qty_from_wh_prod'       => '0.0000', // diisi dinamis oleh seedSpbbDocuments()
                        'qty_leftover'           => number_format($qtyLeftover, 4, '.', ''),
                        'meter_start'            => null,
                        'meter_end'              => null,
                        'qty_consumed'           => number_format($qtyConsumed, 4, '.', ''),
                        'qty_consumed_posted'    => number_format($qtyPosted, 4, '.', ''),
                        'standard_cost_snapshot' => number_format($stdCost, 2, '.', ''),
                        'subtotal_cost'          => number_format($subtotalCost, 2, '.', ''),
                    ];
                };

                // Build wo_bom_snapshots for L1, L2, and L3
                if ($type === 'L1') {
                    // Kentang (4): PRO 1 hemat 5kg (consumed 195), PRO 4 habis + SPBB Lanjutan 5kg (consumed 280)
                    $ktgExtra    = ($proId === 4) ? 5.0 : 0.0;
                    $ktgConsumed = match ($proId) {
                        1       => 195.0,
                        4       => 280.0,
                        default => null,
                    };
                    $snapRows[] = $makeRmSnap(4, 1, 0.25, 16000.0, $qty, $status, $ktgExtra, $ktgConsumed);
                    // Minyak (5)
                    $snapRows[] = $makeRmSnap(5, 2, 0.05, 20000.0, $qty, $status);

                    // JASA: Listrik (9), Air (10), Gas (11)
                    $useElec = 0.05 * $qty;
                    $snapRows[] = [
                        'id' => $snapId++,
                        'work_order_id' => $woId,
                        'item_id' => 9,
                        'item_type_snapshot' => 'JASA',
                        'item_standard_cost_id' => 6,
                        'qty_per_unit_snapshot' => '0.0500',
                        'usage_basis_snapshot' => 'PER_UNIT',
                        'qty_recipe' => number_format($useElec, 4, '.', ''),
                        'qty_reserve' => '0.0000',
                        'qty_reserve_used' => '0.0000',
                        'qty_required' => number_format($useElec, 4, '.', ''),
                        'qty_additional' => '0.0000',
                        'qty_from_wh_prod' => '0.0000',
                        'qty_leftover' => '0.0000',
                        'meter_start' => number_format($meterElectric, 4, '.', ''),
                        'meter_end' => number_format($meterElectric + $useElec, 4, '.', ''),
                        'qty_consumed' => number_format($useElec, 4, '.', ''),
                        'qty_consumed_posted' => '0.0000',
                        'standard_cost_snapshot' => '2000.00',
                        'subtotal_cost' => number_format($useElec * 2000, 2, '.', ''),
                    ];
                    $meterElectric += $useElec;

                    $useWater = 0.01 * $qty;
                    $snapRows[] = [
                        'id' => $snapId++,
                        'work_order_id' => $woId,
                        'item_id' => 10,
                        'item_type_snapshot' => 'JASA',
                        'item_standard_cost_id' => 7,
                        'qty_per_unit_snapshot' => '0.0100',
                        'usage_basis_snapshot' => 'PER_UNIT',
                        'qty_recipe' => number_format($useWater, 4, '.', ''),
                        'qty_reserve' => '0.0000',
                        'qty_reserve_used' => '0.0000',
                        'qty_required' => number_format($useWater, 4, '.', ''),
                        'qty_additional' => '0.0000',
                        'qty_from_wh_prod' => '0.0000',
                        'qty_leftover' => '0.0000',
                        'meter_start' => number_format($meterWater, 4, '.', ''),
                        'meter_end' => number_format($meterWater + $useWater, 4, '.', ''),
                        'qty_consumed' => number_format($useWater, 4, '.', ''),
                        'qty_consumed_posted' => '0.0000',
                        'standard_cost_snapshot' => '10000.00',
                        'subtotal_cost' => number_format($useWater * 10000, 2, '.', ''),
                    ];
                    $meterWater += $useWater;

                    $useGas = 0.015 * $qty;
                    $snapRows[] = [
                        'id' => $snapId++,
                        'work_order_id' => $woId,
                        'item_id' => 11,
                        'item_type_snapshot' => 'JASA',
                        'item_standard_cost_id' => 8,
                        'qty_per_unit_snapshot' => '0.0150',
                        'usage_basis_snapshot' => 'PER_UNIT',
                        'qty_recipe' => number_format($useGas, 4, '.', ''),
                        'qty_reserve' => '0.0000',
                        'qty_reserve_used' => '0.0000',
                        'qty_required' => number_format($useGas, 4, '.', ''),
                        'qty_additional' => '0.0000',
                        'qty_from_wh_prod' => '0.0000',
                        'qty_leftover' => '0.0000',
                        'meter_start' => number_format($meterGas, 4, '.', ''),
                        'meter_end' => number_format($meterGas + $useGas, 4, '.', ''),
                        'qty_consumed' => number_format($useGas, 4, '.', ''),
                        'qty_consumed_posted' => '0.0000',
                        'standard_cost_snapshot' => '20000.00',
                        'subtotal_cost' => number_format($useGas * 20000, 2, '.', ''),
                    ];
                    $meterGas += $useGas;
                } elseif ($type === 'L2') {
                    if ($fgId === 1) {
                        $bmbItem    = 6;
                        $bmbCostId  = 3;
                        $bmbCost    = 50000.0;
                        $bmbPerUnit = 0.02;
                    } elseif ($fgId === 14) {
                        $bmbItem    = 25;
                        $bmbCostId  = 12;
                        $bmbCost    = 65000.0;
                        $bmbPerUnit = 0.02;
                    } else {
                        $bmbItem    = 7;
                        $bmbCostId  = 4;
                        $bmbCost    = 60000.0;
                        $bmbPerUnit = $fgId === 3 ? 0.025 : 0.02;
                    }

                    // PRO 9 L2 (Rework): resep 9.6, cadangan 0.96, 60% cadangan terpakai (0.576) -> consumed 10.176; posted 9.6 (percobaan 1)
                    $bmbConsumed = ($proId === 9) ? 10.176 : null;
                    $bmbPosted   = ($proId === 9) ? 9.6 : null;
                    $snapRows[]  = $makeRmSnap($bmbItem, $bmbCostId, $bmbPerUnit, $bmbCost, $qty, $status, 0.0, $bmbConsumed, $bmbPosted);

                    $qtyReqJsa = 0.15 * $qty;
                    if ($isDoneL1ToL3) {
                        $l2ElecStart = number_format($meterElectric, 4, '.', '');
                        $l2ElecEnd   = number_format($meterElectric + $qtyReqJsa, 4, '.', '');
                        $meterElectric += $qtyReqJsa;
                    } elseif (in_array($status, ['In Progress', 'Rework'], true)) {
                        $l2ElecStart = number_format($meterElectric, 4, '.', '');
                        $l2ElecEnd   = null;
                    } else {
                        $l2ElecStart = null;
                        $l2ElecEnd   = null;
                    }

                    $snapRows[] = [
                        'id' => $snapId++,
                        'work_order_id' => $woId,
                        'item_id' => 9,
                        'item_type_snapshot' => 'JASA',
                        'item_standard_cost_id' => 6,
                        'qty_per_unit_snapshot' => '0.1500',
                        'usage_basis_snapshot' => 'PER_UNIT',
                        'qty_recipe' => number_format($qtyReqJsa, 4, '.', ''),
                        'qty_reserve' => '0.0000',
                        'qty_reserve_used' => '0.0000',
                        'qty_required' => number_format($qtyReqJsa, 4, '.', ''),
                        'qty_additional' => '0.0000',
                        'qty_from_wh_prod' => '0.0000',
                        'qty_leftover' => '0.0000',
                        'meter_start' => $l2ElecStart,
                        'meter_end' => $l2ElecEnd,
                        'qty_consumed' => number_format($qtyReqJsa, 4, '.', ''),
                        'qty_consumed_posted' => '0.0000',
                        'standard_cost_snapshot' => '2000.00',
                        'subtotal_cost' => number_format($qtyReqJsa * 2000, 2, '.', ''),
                    ];
                } elseif ($type === 'L3') {
                    // Kemasan (8): tidak ada cadangan rework (qty_reserve = 0)
                    $snapRows[] = $makeRmSnap(8, 5, 1.0, 1000.0, $qty, $status);

                    $qtyReqJsa = 0.10 * $qty;
                    if ($isDoneL1ToL3) {
                        $l3ElecStart  = number_format($meterElectric, 4, '.', '');
                        $l3ElecEnd    = number_format($meterElectric + $qtyReqJsa, 4, '.', '');
                        $meterElectric += $qtyReqJsa;
                        $l3WaterMeter = number_format($meterWater, 4, '.', '');
                        $l3GasMeter   = number_format($meterGas, 4, '.', '');
                    } else {
                        $l3ElecStart  = null;
                        $l3ElecEnd    = null;
                        $l3WaterMeter = null;
                        $l3GasMeter   = null;
                    }

                    $snapRows[] = [
                        'id' => $snapId++,
                        'work_order_id' => $woId,
                        'item_id' => 9,
                        'item_type_snapshot' => 'JASA',
                        'item_standard_cost_id' => 6,
                        'qty_per_unit_snapshot' => '0.1000',
                        'usage_basis_snapshot' => 'PER_UNIT',
                        'qty_recipe' => number_format($qtyReqJsa, 4, '.', ''),
                        'qty_reserve' => '0.0000',
                        'qty_reserve_used' => '0.0000',
                        'qty_required' => number_format($qtyReqJsa, 4, '.', ''),
                        'qty_additional' => '0.0000',
                        'qty_from_wh_prod' => '0.0000',
                        'qty_leftover' => '0.0000',
                        'meter_start' => $l3ElecStart,
                        'meter_end' => $l3ElecEnd,
                        'qty_consumed' => number_format($qtyReqJsa, 4, '.', ''),
                        'qty_consumed_posted' => '0.0000',
                        'standard_cost_snapshot' => '2000.00',
                        'subtotal_cost' => number_format($qtyReqJsa * 2000, 2, '.', ''),
                    ];
                    // Non-BOM JASA rows on L3 with 0 qty (meter_start = meter_end when completed)
                    $snapRows[] = [
                        'id' => $snapId++,
                        'work_order_id' => $woId,
                        'item_id' => 10,
                        'item_type_snapshot' => 'JASA',
                        'item_standard_cost_id' => 7,
                        'qty_per_unit_snapshot' => '0.0000',
                        'usage_basis_snapshot' => 'PER_UNIT',
                        'qty_recipe' => '0.0000',
                        'qty_reserve' => '0.0000',
                        'qty_reserve_used' => '0.0000',
                        'qty_required' => '0.0000',
                        'qty_additional' => '0.0000',
                        'qty_from_wh_prod' => '0.0000',
                        'qty_leftover' => '0.0000',
                        'meter_start' => $l3WaterMeter,
                        'meter_end' => $l3WaterMeter,
                        'qty_consumed' => '0.0000',
                        'qty_consumed_posted' => '0.0000',
                        'standard_cost_snapshot' => '10000.00',
                        'subtotal_cost' => '0.00',
                    ];
                    $snapRows[] = [
                        'id' => $snapId++,
                        'work_order_id' => $woId,
                        'item_id' => 11,
                        'item_type_snapshot' => 'JASA',
                        'item_standard_cost_id' => 8,
                        'qty_per_unit_snapshot' => '0.0000',
                        'usage_basis_snapshot' => 'PER_UNIT',
                        'qty_recipe' => '0.0000',
                        'qty_reserve' => '0.0000',
                        'qty_reserve_used' => '0.0000',
                        'qty_required' => '0.0000',
                        'qty_additional' => '0.0000',
                        'qty_from_wh_prod' => '0.0000',
                        'qty_leftover' => '0.0000',
                        'meter_start' => $l3GasMeter,
                        'meter_end' => $l3GasMeter,
                        'qty_consumed' => '0.0000',
                        'qty_consumed_posted' => '0.0000',
                        'standard_cost_snapshot' => '20000.00',
                        'subtotal_cost' => '0.00',
                    ];
                }

                if ($proId >= 6) {
                    // Snapshot Perlengkapan QC dari BOM aktif. Qty terpakai hanya dari inspeksi QC Inspector.
                    [$qcItem, $qcCostId, $qcCost, $qcStd, $qcReserve, $qcBasis, $qcConsumed] = match ($type) {
                        'L1'    => [13, 10, 800.0, 2.0, 2.0, 'PER_INSPECTION', $proId === 19 ? 0.0 : 2.0],
                        'L2'    => [12, 9, 500.0, 2.0, 2.0, 'PER_INSPECTION', in_array($proId, [6, 7, 9, 12, 13, 14, 15, 16, 17, 18], true) ? 2.0 : 0.0],
                        default => [32, 11, 350.0, 1.0, 1.0, 'PER_BATCH', in_array($proId, [6, 7, 12, 13, 14, 15, 16, 17, 18], true) ? 1.0 : 0.0],
                    };
                    $qcAlloc = $qcStd + $qcReserve;
                    $snapRows[] = [
                        'id'                     => $snapId++,
                        'work_order_id'          => $woId,
                        'item_id'                => $qcItem,
                        'item_type_snapshot'     => 'QC_CONSUMABLE',
                        'item_standard_cost_id'  => $qcCostId,
                        'qty_per_unit_snapshot'  => number_format($qcStd, 4, '.', ''),
                        'usage_basis_snapshot'   => $qcBasis,
                        'qty_recipe'             => number_format($qcStd, 4, '.', ''),
                        'qty_reserve'            => number_format($qcReserve, 4, '.', ''),
                        'qty_reserve_used'       => '0.0000',
                        'qty_required'           => number_format($qcAlloc, 4, '.', ''),
                        'qty_additional'         => '0.0000',
                        'qty_from_wh_prod'       => '0.0000',
                        'qty_leftover'           => number_format($qcAlloc - $qcConsumed, 4, '.', ''),
                        'meter_start'            => null,
                        'meter_end'              => null,
                        'qty_consumed'           => number_format($qcConsumed, 4, '.', ''),
                        'qty_consumed_posted'    => '0.0000',
                        'standard_cost_snapshot' => number_format($qcCost, 2, '.', ''),
                        'subtotal_cost'          => number_format($qcConsumed * $qcCost, 2, '.', ''),
                    ];
                }
            }
        }

        $this->db->table('work_orders')->insertBatch($woRows);
        $this->db->table('wo_bom_snapshots')->insertBatch($snapRows);
    }

    private function seedSpbbDocuments(): void
    {
        $wos = $this->db->table('work_orders')
            ->select('work_orders.*, production_orders.pro_number, production_orders.created_at AS pro_created_at')
            ->join('production_orders', 'production_orders.id = work_orders.pro_id', 'inner')
            ->orderBy('work_orders.pro_id', 'ASC')
            ->orderBy('work_orders.id', 'ASC')
            ->get()
            ->getResultArray();

        $allSnaps = $this->db->table('wo_bom_snapshots')
            ->whereIn('item_type_snapshot', ['RM', 'QC_CONSUMABLE'])
            ->orderBy('work_order_id', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $snapsByWo = [];
        foreach ($allSnaps as $s) {
            $snapsByWo[(int) $s['work_order_id']][] = $s;
        }

        $spbbDocs      = [];
        $spbbItems     = [];
        $docId         = 1;
        $itemRowId     = 1;
        $spbbPeriodSeq = ['202610' => 0, '202611' => 0, '202612' => 0];
        $reservedWhProd = [];

        // Batch RM & QC di WH-RM yang dipakai per periode.
        // Batch 17 (Near-Expiry, item 4) dan Batch 18 (Expired, item 6) sengaja dibiarkan utuh di WH-RM.
        // PRO >= 13 mengambil stok segar dari RCV-202612-0003 (batch 32-39) agar batch historis tidak tersentuh.
        $resolveRmSource = static function (int $itemId, string $ym, int $proId): array {
            if ($proId >= 13) {
                return match ($itemId) {
                    4       => [32, 1],
                    5       => [33, 1],
                    6       => [34, 1],
                    7       => [35, 1],
                    8       => [36, 2],
                    12      => [37, 2],
                    13      => [38, 2],
                    32      => [39, 2],
                    default => throw new RuntimeException("Batch sumber demo tidak ditemukan untuk item {$itemId} (PRO {$proId})."),
                };
            }
            if ($ym === '202611') {
                return match ($itemId) {
                    4       => [9, 1],
                    5       => [10, 1],
                    6       => [11, 1],
                    7       => [12, 1],
                    8       => [13, 2],
                    12      => [26, 2],
                    13      => [27, 2],
                    32      => [30, 2],
                    default => throw new RuntimeException("Batch sumber tidak ditemukan untuk item {$itemId} ({$ym})."),
                };
            }
            return match ($itemId) {
                4       => [1, 1],
                5       => [2, 1],
                6       => [3, 1],
                7       => [4, 1],
                8       => [5, 2],
                12      => [26, 2],
                13      => [27, 2],
                32      => [30, 2],
                default => throw new RuntimeException("Batch sumber tidak ditemukan untuk item {$itemId} ({$ym})."),
            };
        };

        foreach ($wos as $wo) {
            $woId     = (int) $wo['id'];
            $proId    = (int) $wo['pro_id'];
            $woType   = (string) $wo['wo_type'];
            $woNumber = (string) $wo['wo_number'];
            $status   = (string) $wo['status'];
            $qcStatus = (string) $wo['qc_status'];
            $snaps    = $snapsByWo[$woId] ?? [];

            // WO Pending Material (PRO 11 L2) gagal rilis, tidak punya SPBB Awal.
            if ($status === 'Pending Material' || $status === 'Draft') {
                continue;
            }

            $dstLoc = match ($woType) {
                'L1'    => 3,
                'L2'    => 4,
                default => 5,
            };

            $baseDate = substr((string) ($wo['released_at'] ?? $wo['created_at']), 0, 10);
            $ym       = substr(str_replace('-', '', $baseDate), 0, 6);
            $spbbTs   = match ($woType) {
                'L1'    => "{$baseDate} 08:15:00+07",
                'L2'    => "{$baseDate} 12:45:00+07",
                default => "{$baseDate} 15:45:00+07",
            };
            if ($proId === 8 && $woType === 'L2') {
                $spbbTs = '2026-12-12 08:15:00+07';
            } elseif ($proId === 9 && $woType === 'L2') {
                $spbbTs = '2026-12-13 12:35:00+07';
            } elseif ($proId === 10 && $woType === 'L2') {
                $spbbTs = '2026-12-14 08:05:00+07';
            }

            $isPosted    = in_array($status, ['Completed', 'In Progress', 'Rework'], true);
            $spbbStatus  = $isPosted ? 'Posted' : 'Requested';
            $spbbLines   = [];
            $woReserved  = [];

            foreach ($snaps as $snap) {
                $snapId   = (int) $snap['id'];
                $itemId   = (int) $snap['item_id'];
                $reqScal  = (int) round(((float) $snap['qty_required']) * 10000);
                $stdCost  = (float) $snap['standard_cost_snapshot'];

                $whProdTotal = $this->getWarehouseItemTotalScaled(2, $itemId);
                $otherRes    = $reservedWhProd[$itemId] ?? 0;
                $freeWhProd  = max(0, $whProdTotal - $otherRes);

                $fromWhProd = min($reqScal, $freeWhProd);
                $nettoSpbb  = $reqScal - $fromWhProd;

                // Simpan qty_from_wh_prod dinamis ke wo_bom_snapshots
                $this->db->table('wo_bom_snapshots')->where('id', $snapId)->update([
                    'qty_from_wh_prod' => number_format($fromWhProd / 10000, 4, '.', ''),
                ]);

                if ($fromWhProd > 0) {
                    $reservedWhProd[$itemId] = ($reservedWhProd[$itemId] ?? 0) + $fromWhProd;
                    $woReserved[$itemId]     = ($woReserved[$itemId] ?? 0) + $fromWhProd;
                }

                if ($nettoSpbb > 0) {
                    $spbbLines[] = [
                        'item_id' => $itemId,
                        'qty_scl' => $nettoSpbb,
                        'cost'    => $stdCost,
                        'dst_loc' => $dstLoc,
                    ];
                }
            }

            $spbbAwalId = null;
            if ($spbbLines !== []) {
                $spbbPeriodSeq[$ym] = ($spbbPeriodSeq[$ym] ?? 0) + 1;
                $spbbNum            = sprintf('SPBB-%s-%04d', $ym, $spbbPeriodSeq[$ym]);
                $spbbAwalId         = $docId++;
                $notes              = null;
                if ($spbbStatus === 'Requested') {
                    $notes = "Menunggu Gudang memposting SPBB Awal {$woType} {$wo['level_name']}";
                } elseif ($proId === 2 && $woType === 'L1') {
                    $notes = 'Sebagian kebutuhan dipotong dari saldo sisa layak pakai WH-PROD PRO sebelumnya';
                }

                $spbbDocs[] = [
                    'id'              => $spbbAwalId,
                    'spbb_number'     => $spbbNum,
                    'spbb_type'       => 'AWAL',
                    'pro_id'          => $proId,
                    'wo_id'           => $woId,
                    'parent_spbb_id'  => null,
                    'status'          => $spbbStatus,
                    'request_notes'   => $notes,
                    'idempotency_key' => 'idem-' . strtolower($spbbNum),
                    'requested_by'    => 5,
                    'posted_by'       => $isPosted ? 6 : null,
                    'posted_at'       => $isPosted ? $spbbTs : null,
                    'created_at'      => $spbbTs,
                    'updated_at'      => $spbbTs,
                ];

                foreach ($spbbLines as $line) {
                    [$batchId, $srcLoc] = $resolveRmSource($line['item_id'], $ym, $proId);
                    $qtyStr             = number_format($line['qty_scl'] / 10000, 4, '.', '');
                    $spbbItems[]        = [
                        'id'                     => $itemRowId++,
                        'spbb_id'                => $spbbAwalId,
                        'item_id'                => $line['item_id'],
                        'batch_id'               => $isPosted ? $batchId : null,
                        'source_location_id'     => $isPosted ? $srcLoc : null,
                        'dest_location_id'       => $line['dst_loc'],
                        'qty_requested'          => $qtyStr,
                        'qty_issued'             => $isPosted ? $qtyStr : '0.0000',
                        'standard_cost_snapshot' => number_format($line['cost'], 2, '.', ''),
                    ];

                    if ($isPosted) {
                        $this->addStockLedgerScaled('OUT', $line['item_id'], 1, $srcLoc, $batchId, null, $line['qty_scl'], 'SPBB_OUT_RM', $spbbAwalId, $spbbNum, "Keluar WH-RM {$spbbNum}", 6, $spbbTs);
                        $this->addStockLedgerScaled('IN', $line['item_id'], 2, $line['dst_loc'], $batchId, null, $line['qty_scl'], 'SPBB_IN_PROD', $spbbAwalId, $spbbNum, "Masuk WH-PROD {$spbbNum}", 6, $spbbTs);
                        $reservedWhProd[$line['item_id']] = ($reservedWhProd[$line['item_id']] ?? 0) + $line['qty_scl'];
                        $woReserved[$line['item_id']]     = ($woReserved[$line['item_id']] ?? 0) + $line['qty_scl'];
                    }
                }
            }

            // Khusus PRO 4 L1 (wo_id=10): terbitkan SPBB LANJUTAN 5 kg Kentang (batch 9)
            if ($proId === 4 && $woType === 'L1' && $spbbAwalId !== null) {
                $spbbPeriodSeq[$ym]++;
                $spbbLjtNum = sprintf('SPBB-%s-%04d', $ym, $spbbPeriodSeq[$ym]);
                $spbbLjtId  = $docId++;
                $ljtTs      = '2026-11-04 10:00:00+07';
                $ljtQtyScl  = 50000; // 5.0000 kg

                $spbbDocs[] = [
                    'id'              => $spbbLjtId,
                    'spbb_number'     => $spbbLjtNum,
                    'spbb_type'       => 'LANJUTAN',
                    'pro_id'          => $proId,
                    'wo_id'           => $woId,
                    'parent_spbb_id'  => $spbbAwalId,
                    'status'          => 'Posted',
                    'request_notes'   => 'Bahan kentang yang sudah dilebihkan di Master BOM sudah habis untuk perbaikan, perlu tambahan 5 kg',
                    'idempotency_key' => 'idem-' . strtolower($spbbLjtNum),
                    'requested_by'    => 5,
                    'posted_by'       => 6,
                    'posted_at'       => $ljtTs,
                    'created_at'      => $ljtTs,
                    'updated_at'      => $ljtTs,
                ];
                $spbbItems[] = [
                    'id'                     => $itemRowId++,
                    'spbb_id'                => $spbbLjtId,
                    'item_id'                => 4,
                    'batch_id'               => 9,
                    'source_location_id'     => 1,
                    'dest_location_id'       => 3,
                    'qty_requested'          => '5.0000',
                    'qty_issued'             => '5.0000',
                    'standard_cost_snapshot' => '16000.00',
                ];
                $this->addStockLedgerScaled('OUT', 4, 1, 1, 9, null, $ljtQtyScl, 'SPBB_OUT_RM', $spbbLjtId, $spbbLjtNum, "Keluar WH-RM {$spbbLjtNum}", 6, $ljtTs);
                $this->addStockLedgerScaled('IN', 4, 2, 3, 9, null, $ljtQtyScl, 'SPBB_IN_PROD', $spbbLjtId, $spbbLjtNum, "Masuk WH-PROD {$spbbLjtNum}", 6, $ljtTs);
                $reservedWhProd[4] = ($reservedWhProd[4] ?? 0) + $ljtQtyScl;
                $woReserved[4]     = ($woReserved[4] ?? 0) + $ljtQtyScl;
            }

            // Pemotongan konsumsi nyata di WH-PROD secara FEFO (PROD_CONSUME & QC_CONSUME)
            $consumeTime = match ($woType) {
                'L1'    => ($proId === 4 ? '12:10:00' : '11:45:00'),
                'L2'    => '15:15:00',
                default => '18:15:00',
            };
            $consumeDate = ($proId === 9 && $woType === 'L2') ? '2026-12-13' : $baseDate;
            $consumeAt   = "{$consumeDate} {$consumeTime}+07";

            foreach ($snaps as $snap) {
                $itemId = (int) $snap['item_id'];
                if ($snap['item_type_snapshot'] === 'RM') {
                    $postedScal = (int) round(((float) $snap['qty_consumed_posted']) * 10000);
                    if ($postedScal > 0) {
                        $this->consumeWhProdFefo(
                            $itemId,
                            $postedScal,
                            'PROD_CONSUME',
                            $woId,
                            $woNumber,
                            "Pemakaian produksi {$woNumber}",
                            5,
                            $consumeAt
                        );
                        $reservedWhProd[$itemId] = max(0, ($reservedWhProd[$itemId] ?? 0) - $postedScal);
                        $woReserved[$itemId]     = max(0, ($woReserved[$itemId] ?? 0) - $postedScal);
                    }
                } else {
                    $qcUsedScal = (int) round(((float) $snap['qty_consumed']) * 10000);
                    if ($qcUsedScal > 0) {
                        $this->consumeWhProdFefo(
                            $itemId,
                            $qcUsedScal,
                            'QC_CONSUME',
                            $woId,
                            $woNumber,
                            "Pemakaian Perlengkapan QC oleh QC Inspector saat inspeksi {$woNumber}",
                            7,
                            $consumeAt
                        );
                        $reservedWhProd[$itemId] = max(0, ($reservedWhProd[$itemId] ?? 0) - $qcUsedScal);
                        $woReserved[$itemId]     = max(0, ($woReserved[$itemId] ?? 0) - $qcUsedScal);
                    }
                }
            }

            // Jika WO selesai & lulus QC, lepaskan sisa reservasi agar bisa dipakai PRO berikutnya (qty_from_wh_prod)
            if ($status === 'Completed' && $qcStatus === 'LULUS') {
                foreach ($woReserved as $itemId => $remRes) {
                    $reservedWhProd[$itemId] = max(0, ($reservedWhProd[$itemId] ?? 0) - $remRes);
                }
            }
        }

        $this->db->table('spbb_documents')->insertBatch($spbbDocs);
        $this->db->table('spbb_items')->insertBatch($spbbItems);
    }

    private function seedWoQcInspections(): void
    {
        $inspections = [];
        $details     = [];
        $qciId       = 1;
        $detId       = 1;

        $proDates = [
            1  => ['202610', '2026-10-04'],
            2  => ['202610', '2026-10-10'],
            3  => ['202610', '2026-10-16'],
            4  => ['202611', '2026-11-04'],
            5  => ['202611', '2026-11-13'],
            6  => ['202612', '2026-12-03'],
            7  => ['202612', '2026-12-07'],
            8  => ['202612', '2026-12-11'],
            9  => ['202612', '2026-12-12'],
            10 => ['202612', '2026-12-13'],
            11 => ['202612', '2026-12-13'],
            12 => ['202612', '2026-12-13'],
            // PRO demo lanjutan (13-18 lulus L1-L3; PRO 19 L1 masih PENDING belum diinspeksi QC)
            13 => ['202612', '2026-12-17'],
            14 => ['202612', '2026-12-19'],
            15 => ['202612', '2026-12-21'],
            16 => ['202612', '2026-12-24'],
            17 => ['202612', '2026-12-26'],
            18 => ['202612', '2026-12-28'],
        ];

        $periodSeq = ['202610' => 1, '202611' => 1, '202612' => 1];

        foreach ($proDates as $proId => [$ym, $dLine]) {
            $baseWoId = ($proId - 1) * 3 + 1;

            // L1: special fail check_sequence=1 then pass check_sequence=2 for PRO 4 (Nov)
            if ($proId === 4) {
                $idFail = $qciId++;
                $inspections[] = [
                    'id'                  => $idFail,
                    'inspection_number'   => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                    'pro_id'              => $proId,
                    'work_order_id'       => $baseWoId,
                    'wo_type'             => 'L1',
                    'check_sequence'      => 1,
                    'result_status'       => 'TIDAK_LULUS',
                    'sample_weight_min_g' => null,
                    'sample_weight_avg_g' => null,
                    'notes'               => 'Suhu minyak penggorengan 184,50 °C melebihi batas maksimum 180,00 °C; turunkan suhu dan cek ulang.',
                    'inspector_id'        => 7,
                    'inspected_at'        => "{$dLine} 11:40:00+07",
                    'created_at'          => "{$dLine} 11:40:00+07",
                    'updated_at'          => "{$dLine} 11:40:00+07",
                ];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idFail, 'qc_parameter_id' => 1, 'measured_value' => '184.50', 'result_label' => 'Di Luar Standar', 'is_passed' => false, 'notes' => 'Overheat 184,50 °C'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idFail, 'qc_parameter_id' => 2, 'measured_value' => '1.75', 'result_label' => 'Memenuhi Standar', 'is_passed' => true, 'notes' => 'Kadar air normal'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idFail, 'qc_parameter_id' => 3, 'measured_value' => null, 'result_label' => 'OK', 'is_passed' => true, 'notes' => 'Warna baik'];

                $idPass = $qciId++;
                $inspections[] = [
                    'id'                  => $idPass,
                    'inspection_number'   => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                    'pro_id'              => $proId,
                    'work_order_id'       => $baseWoId,
                    'wo_type'             => 'L1',
                    'check_sequence'      => 2,
                    'result_status'       => 'LULUS',
                    'sample_weight_min_g' => null,
                    'sample_weight_avg_g' => null,
                    'notes'               => 'Cek ulang L1 lulus: suhu minyak stabil 172,00 °C',
                    'inspector_id'        => 7,
                    'inspected_at'        => "{$dLine} 12:10:00+07",
                    'created_at'          => "{$dLine} 12:10:00+07",
                    'updated_at'          => "{$dLine} 12:10:00+07",
                ];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idPass, 'qc_parameter_id' => 1, 'measured_value' => '172.00', 'result_label' => 'Memenuhi Standar', 'is_passed' => true, 'notes' => 'Suhu stabil 172,00 °C'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idPass, 'qc_parameter_id' => 2, 'measured_value' => '1.70', 'result_label' => 'Memenuhi Standar', 'is_passed' => true, 'notes' => 'Kadar air 1,70%'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idPass, 'qc_parameter_id' => 3, 'measured_value' => null, 'result_label' => 'OK', 'is_passed' => true, 'notes' => 'Warna kuning keemasan'];
            } else {
                $idL1 = $qciId++;
                $inspections[] = [
                    'id'                  => $idL1,
                    'inspection_number'   => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                    'pro_id'              => $proId,
                    'work_order_id'       => $baseWoId,
                    'wo_type'             => 'L1',
                    'check_sequence'      => 1,
                    'result_status'       => 'LULUS',
                    'sample_weight_min_g' => null,
                    'sample_weight_avg_g' => null,
                    'notes'               => 'L1 Penggorengan lulus seluruh parameter',
                    'inspector_id'        => 7,
                    'inspected_at'        => "{$dLine} 11:45:00+07",
                    'created_at'          => "{$dLine} 11:45:00+07",
                    'updated_at'          => "{$dLine} 11:45:00+07",
                ];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL1, 'qc_parameter_id' => 1, 'measured_value' => '171.50', 'result_label' => 'Memenuhi Standar', 'is_passed' => true, 'notes' => 'Suhu stabil'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL1, 'qc_parameter_id' => 2, 'measured_value' => '1.65', 'result_label' => 'Memenuhi Standar', 'is_passed' => true, 'notes' => 'Kadar air memenuhi standar'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL1, 'qc_parameter_id' => 3, 'measured_value' => null, 'result_label' => 'OK', 'is_passed' => true, 'notes' => 'Warna OK'];
            }

            if (in_array($proId, [8, 10, 11], true)) {
                continue; // PRO 8 (L2 In Progress), PRO 10 (L2 Released), PRO 11 (L2 Pending Material) baru selesai L1
            }

            // L2: PRO 9 sedang Rework aktif (check_sequence=1 TIDAK_LULUS, belum ada check_sequence=2)
            if ($proId === 9) {
                $idL2Fail = $qciId++;
                $inspections[] = [
                    'id'                  => $idL2Fail,
                    'inspection_number'   => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                    'pro_id'              => $proId,
                    'work_order_id'       => $baseWoId + 1,
                    'wo_type'             => 'L2',
                    'check_sequence'      => 1,
                    'result_status'       => 'TIDAK_LULUS',
                    'sample_weight_min_g' => null,
                    'sample_weight_avg_g' => null,
                    'notes'               => 'Bumbu Original menggumpal pada sebagian keripik dan kurang merata; WO masuk Rework pembumbuan ulang.',
                    'inspector_id'        => 7,
                    'inspected_at'        => '2026-12-13 15:15:00+07',
                    'created_at'          => '2026-12-13 15:15:00+07',
                    'updated_at'          => '2026-12-13 15:15:00+07',
                ];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL2Fail, 'qc_parameter_id' => 4, 'measured_value' => null, 'result_label' => 'Tidak Merata', 'is_passed' => false, 'notes' => 'Bumbu menggumpal di sebagian batch'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL2Fail, 'qc_parameter_id' => 5, 'measured_value' => null, 'result_label' => 'Lulus', 'is_passed' => true, 'notes' => 'Rasa & kerenyahan sesuai'];
                continue;
            }

            // L2
            $idL2 = $qciId++;
            $inspections[] = [
                'id'                  => $idL2,
                'inspection_number'   => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                'pro_id'              => $proId,
                'work_order_id'       => $baseWoId + 1,
                'wo_type'             => 'L2',
                'check_sequence'      => 1,
                'result_status'       => 'LULUS',
                'sample_weight_min_g' => null,
                'sample_weight_avg_g' => null,
                'notes'               => 'L2 Pembumbuan merata & organoleptik lulus',
                'inspector_id'        => 7,
                'inspected_at'        => "{$dLine} 15:15:00+07",
                'created_at'          => "{$dLine} 15:15:00+07",
                'updated_at'          => "{$dLine} 15:15:00+07",
            ];
            $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL2, 'qc_parameter_id' => 4, 'measured_value' => null, 'result_label' => 'Merata', 'is_passed' => true, 'notes' => 'Bumbu merata'];
            $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL2, 'qc_parameter_id' => 5, 'measured_value' => null, 'result_label' => 'Lulus', 'is_passed' => true, 'notes' => 'Rasa & kerenyahan lulus'];

            // L3
            $sampleMin = ($proId === 12) ? '100.80' : '101.20';
            $sampleAvg = ($proId === 12) ? '103.60' : '104.50';
            $idL3 = $qciId++;
            $inspections[] = [
                'id'                  => $idL3,
                'inspection_number'   => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                'pro_id'              => $proId,
                'work_order_id'       => $baseWoId + 2,
                'wo_type'             => 'L3',
                'check_sequence'      => 1,
                'result_status'       => 'LULUS',
                'sample_weight_min_g' => $sampleMin,
                'sample_weight_avg_g' => $sampleAvg,
                'notes'               => 'L3 Pengemasan lulus segel, berat, & visual',
                'inspector_id'        => 7,
                'inspected_at'        => "{$dLine} 18:15:00+07",
                'created_at'          => "{$dLine} 18:15:00+07",
                'updated_at'          => "{$dLine} 18:15:00+07",
            ];
            $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL3, 'qc_parameter_id' => 6, 'measured_value' => null, 'result_label' => 'Lulus', 'is_passed' => true, 'notes' => 'Segel rapat'];
            $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL3, 'qc_parameter_id' => 7, 'measured_value' => $sampleAvg, 'result_label' => 'Memenuhi Standar', 'is_passed' => true, 'notes' => 'Berat >= 100g'];
            $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL3, 'qc_parameter_id' => 8, 'measured_value' => null, 'result_label' => 'OK', 'is_passed' => true, 'notes' => 'Kemasan & gas OK'];
        }

        $this->db->table('wo_qc_inspections')->insertBatch($inspections);
        $this->db->table('wo_qc_inspection_details')->insertBatch($details);

        // Usage Perlengkapan QC per inspeksi untuk PRO BOM aktif (PRO >= 6).
        $this->db->query(
            "INSERT INTO wo_qc_consumable_usages
                (wo_qc_inspection_id, wo_bom_snapshot_id, work_order_id, item_id,
                 batch_number, usage_basis_snapshot, qty_standard, qty_used,
                 standard_cost_snapshot, subtotal_cost, created_by, created_at)
             SELECT qci.id, wbs.id, qci.work_order_id, wbs.item_id,
                    po.batch_number, wbs.usage_basis_snapshot, wbs.qty_recipe,
                    wbs.qty_consumed, wbs.standard_cost_snapshot,
                    ROUND(wbs.qty_consumed * wbs.standard_cost_snapshot, 2),
                    qci.inspector_id, qci.inspected_at
             FROM wo_qc_inspections qci
             INNER JOIN production_orders po ON po.id = qci.pro_id
             INNER JOIN wo_bom_snapshots wbs
                     ON wbs.work_order_id = qci.work_order_id
                    AND wbs.item_type_snapshot = 'QC_CONSUMABLE'
             WHERE qci.pro_id >= 6 AND wbs.qty_consumed > 0"
        );
    }

    /**
     * Hitung ulang agregasi HPP work_orders dan production_orders secara eksak
     * sesuai rumus PgWorkOrderRepository::recalculateProHpp(), lalu insert pro_results.
     */
    private function recalculateProductionHppAndResults(): void
    {
        // 1. Update hpp_material_snapshot, hpp_overhead_snapshot, hpp_level_total per WO
        $this->db->query(
            "UPDATE work_orders wo
             SET hpp_material_snapshot = COALESCE(agg.mat_total, 0),
                 hpp_overhead_snapshot = COALESCE(agg.ovh_total, 0),
                 hpp_level_total       = COALESCE(agg.mat_total, 0) + COALESCE(agg.ovh_total, 0)
             FROM (
                 SELECT work_order_id,
                        SUM(CASE WHEN item_type_snapshot IN ('RM', 'QC_CONSUMABLE') THEN subtotal_cost ELSE 0 END) AS mat_total,
                        SUM(CASE WHEN item_type_snapshot = 'JASA' THEN subtotal_cost ELSE 0 END) AS ovh_total
                 FROM wo_bom_snapshots
                 GROUP BY work_order_id
             ) agg
             WHERE agg.work_order_id = wo.id"
        );

        // 2. Hitung HPP tiap PRO sesuai rumus PgWorkOrderRepository::recalculateProHpp()
        $pros = $this->db->table('production_orders')->orderBy('id', 'ASC')->get()->getResultArray();
        foreach ($pros as $pro) {
            $proId = (int) $pro['id'];

            $ljtRow = $this->db->query(
                "SELECT COALESCE(SUM(si.qty_issued * si.standard_cost_snapshot), 0) AS total_ljt
                 FROM spbb_documents sd
                 INNER JOIN spbb_items si ON si.spbb_id = sd.id
                 INNER JOIN items i ON i.id = si.item_id
                 WHERE sd.pro_id = ?
                   AND sd.spbb_type = 'LANJUTAN'
                   AND sd.status = 'Posted'
                   AND i.item_type = 'RM'",
                [$proId]
            )->getRowArray();
            $totalSpbbLjt = bcadd((string) ($ljtRow['total_ljt'] ?? '0'), '0', 2);

            $sums = $this->db->query(
                "SELECT
                    COALESCE(SUM(CASE
                        WHEN wbs.item_type_snapshot = 'QC_CONSUMABLE' THEN (wbs.qty_required + wbs.qty_additional) * wbs.standard_cost_snapshot
                        WHEN wbs.item_type_snapshot <> 'JASA' THEN wbs.qty_required * wbs.standard_cost_snapshot
                        ELSE 0 END), 0) AS total_mat,
                    COALESCE(SUM(CASE WHEN wbs.item_type_snapshot <> 'JASA' THEN wbs.qty_leftover * wbs.standard_cost_snapshot ELSE 0 END), 0) AS total_leftover
                 FROM work_orders wo
                 LEFT JOIN wo_bom_snapshots wbs ON wbs.work_order_id = wo.id
                 WHERE wo.pro_id = ?",
                [$proId]
            )->getRowArray();

            $ovhRow = $this->db->query(
                'SELECT COALESCE(SUM(hpp_overhead_snapshot), 0) AS total_overhead FROM work_orders WHERE pro_id = ?',
                [$proId]
            )->getRowArray();

            $totalMat      = bcadd((string) ($sums['total_mat'] ?? '0'), '0', 2);
            $totalLeftover = bcadd((string) ($sums['total_leftover'] ?? '0'), '0', 2);
            $totalOverhead = bcadd((string) ($ovhRow['total_overhead'] ?? '0'), '0', 2);

            $gross    = bcadd(bcadd($totalMat, $totalOverhead, 2), $totalSpbbLjt, 2);
            $totalHpp = bcsub($gross, $totalLeftover, 2);
            if (bccomp($totalHpp, '0.00', 2) < 0) {
                $totalHpp = '0.00';
            }

            $qtyTarget = bcadd((string) ($pro['qty_target'] ?? '0'), '0', 4);
            $goodRow   = $this->db->query(
                "SELECT COALESCE(MAX(qty_output), 0) AS qty_output_l3 FROM work_orders WHERE pro_id = ? AND wo_type = 'L3'",
                [$proId]
            )->getRowArray();
            $qtyGood    = bcadd((string) ($goodRow['qty_output_l3'] ?? '0'), '0', 4);
            $basisQty   = bccomp($qtyGood, '0.0000', 4) > 0 ? $qtyGood : $qtyTarget;
            $hppPerUnit = bccomp($basisQty, '0.0000', 4) > 0 ? bcdiv($totalHpp, $basisQty, 2) : '0.00';

            $this->db->table('production_orders')->where('id', $proId)->update([
                'total_hpp_material'           => $totalMat,
                'total_hpp_overhead'           => $totalOverhead,
                'total_hpp_spbb_lanjutan'      => $totalSpbbLjt,
                'total_hpp_leftover_deduction' => $totalLeftover,
                'total_hpp'                    => $totalHpp,
                'hpp_per_unit'                 => $hppPerUnit,
            ]);
        }

        // 3. Insert PRO Results (for PRO 1..7 historis & PRO 13..18 demo) memakai snapshot HPP aktual & expired_date terkunci dari WO L3 + 6 bulan
        // [pro_result_id, pro_id, qty_produced, status, created_at, shelf_life_months, expired_date]
        $proResMeta = [
            [1, 1, '800.0000', 'Inspected', '2026-10-06 12:00:00+07', 6, '2027-04-04'],
            [2, 2, '800.0000', 'Inspected', '2026-10-12 12:00:00+07', 6, '2027-04-10'],
            [3, 3, '400.0000', 'Inspected', '2026-10-18 12:00:00+07', 6, '2027-04-16'],
            [4, 4, '1000.0000', 'Inspected', '2026-11-08 12:00:00+07', 6, '2027-05-04'],
            [5, 5, '400.0000', 'Inspected', '2026-11-15 12:00:00+07', 6, '2027-05-13'],
            [6, 6, '400.0000', 'Inspected', '2026-12-04 12:00:00+07', 6, '2027-06-03'],
            [7, 7, '20.0000', 'Inspected', '2026-12-08 12:00:00+07', 6, '2027-06-07'],
            // PRO Result demo (8-13)
            [8, 13, '400.0000', 'Inspected', '2026-12-18 09:00:00+07', 6, '2027-06-17'],
            [9, 14, '800.0000', 'Inspected', '2026-12-20 09:00:00+07', 6, '2027-06-19'],
            [10, 15, '400.0000', 'Inspected', '2026-12-21 18:30:00+07', 6, '2027-06-21'],
            [11, 16, '1200.0000', 'Inspected', '2026-12-25 09:00:00+07', 6, '2027-06-24'],
            [12, 17, '1000.0000', 'Inspected', '2026-12-27 09:00:00+07', 6, '2027-06-26'],
            [13, 18, '400.0000', 'Pending QC', '2026-12-29 09:00:00+07', 6, '2027-06-28'],
        ];
        $proResRows = [];
        foreach ($proResMeta as [$resId, $proId, $qtyProduced, $resStatus, $ts, $shelfLifeMonths, $expiredDate]) {
            $pro = $this->db->table('production_orders')
                ->select('total_hpp, hpp_per_unit')
                ->where('id', $proId)
                ->get()
                ->getRowArray();

            $proResRows[] = [
                'id'                         => $resId,
                'pro_id'                     => $proId,
                'qty_produced'               => $qtyProduced,
                'qty_good'                   => $qtyProduced,
                'qty_reject'                 => '0.0000',
                'qty_rework'                 => '0.0000',
                'status'                     => $resStatus,
                'total_hpp_snapshot'         => (string) $pro['total_hpp'],
                'hpp_per_unit_snapshot'      => (string) $pro['hpp_per_unit'],
                'shelf_life_months_snapshot' => $shelfLifeMonths,
                'expired_date'               => $expiredDate,
                'created_by'                 => 5,
                'created_at'                 => $ts,
            ];
        }
        $this->db->table('pro_results')->insertBatch($proResRows);
    }

    private function seedInspectionReportsAndHold(): void
    {
        $this->db->table('inspection_reports')->insertBatch([
            ['id' => 1, 'ir_number' => 'IR-202610-0001', 'pro_result_id' => 1, 'qty_inspected' => '800.0000', 'qty_accepted' => '800.0000', 'qty_hold' => '0.0000', 'hold_notes' => null, 'qty_rejected' => '0.0000', 'qty_hold_remaining' => '0.0000', 'status' => 'Closed', 'inspector_id' => 7, 'inspected_at' => '2026-10-06 14:00:00+07', 'created_at' => '2026-10-06 14:00:00+07', 'updated_at' => '2026-10-06 14:00:00+07'],
            ['id' => 2, 'ir_number' => 'IR-202610-0002', 'pro_result_id' => 2, 'qty_inspected' => '800.0000', 'qty_accepted' => '800.0000', 'qty_hold' => '0.0000', 'hold_notes' => null, 'qty_rejected' => '0.0000', 'qty_hold_remaining' => '0.0000', 'status' => 'Closed', 'inspector_id' => 7, 'inspected_at' => '2026-10-12 14:00:00+07', 'created_at' => '2026-10-12 14:00:00+07', 'updated_at' => '2026-10-12 14:00:00+07'],
            ['id' => 3, 'ir_number' => 'IR-202610-0003', 'pro_result_id' => 3, 'qty_inspected' => '400.0000', 'qty_accepted' => '400.0000', 'qty_hold' => '0.0000', 'hold_notes' => null, 'qty_rejected' => '0.0000', 'qty_hold_remaining' => '0.0000', 'status' => 'Closed', 'inspector_id' => 7, 'inspected_at' => '2026-10-18 14:00:00+07', 'created_at' => '2026-10-18 14:00:00+07', 'updated_at' => '2026-10-18 14:00:00+07'],
            ['id' => 4, 'ir_number' => 'IR-202611-0001', 'pro_result_id' => 4, 'qty_inspected' => '1000.0000', 'qty_accepted' => '920.0000', 'qty_hold' => '40.0000', 'hold_notes' => '40 pcs terindikasi label kode produksi kurang jelas, perlu inspeksi ulang', 'qty_rejected' => '40.0000', 'qty_hold_remaining' => '0.0000', 'status' => 'Closed', 'inspector_id' => 7, 'inspected_at' => '2026-11-08 14:00:00+07', 'created_at' => '2026-11-08 14:00:00+07', 'updated_at' => '2026-11-09 10:00:00+07'],
            ['id' => 5, 'ir_number' => 'IR-202611-0002', 'pro_result_id' => 5, 'qty_inspected' => '400.0000', 'qty_accepted' => '400.0000', 'qty_hold' => '0.0000', 'hold_notes' => null, 'qty_rejected' => '0.0000', 'qty_hold_remaining' => '0.0000', 'status' => 'Closed', 'inspector_id' => 7, 'inspected_at' => '2026-11-15 14:00:00+07', 'created_at' => '2026-11-15 14:00:00+07', 'updated_at' => '2026-11-15 14:00:00+07'],
            ['id' => 6, 'ir_number' => 'IR-202612-0001', 'pro_result_id' => 6, 'qty_inspected' => '400.0000', 'qty_accepted' => '400.0000', 'qty_hold' => '0.0000', 'hold_notes' => null, 'qty_rejected' => '0.0000', 'qty_hold_remaining' => '0.0000', 'status' => 'Closed', 'inspector_id' => 7, 'inspected_at' => '2026-12-04 14:00:00+07', 'created_at' => '2026-12-04 14:00:00+07', 'updated_at' => '2026-12-04 14:00:00+07'],
            ['id' => 7, 'ir_number' => 'IR-202612-0002', 'pro_result_id' => 7, 'qty_inspected' => '20.0000', 'qty_accepted' => '20.0000', 'qty_hold' => '0.0000', 'hold_notes' => null, 'qty_rejected' => '0.0000', 'qty_hold_remaining' => '0.0000', 'status' => 'Closed', 'inspector_id' => 7, 'inspected_at' => '2026-12-08 14:00:00+07', 'created_at' => '2026-12-08 14:00:00+07', 'updated_at' => '2026-12-08 14:00:00+07'],
            // IR demo lanjutan (8-12)
            ['id' => 8, 'ir_number' => 'IR-202612-0003', 'pro_result_id' => 8, 'qty_inspected' => '400.0000', 'qty_accepted' => '360.0000', 'qty_hold' => '20.0000', 'hold_notes' => '20 pcs terindikasi segel kemasan atas kurang rapat; dikarantina untuk inspeksi ulang QC', 'qty_rejected' => '20.0000', 'qty_hold_remaining' => '20.0000', 'status' => 'Hold Pending', 'inspector_id' => 7, 'inspected_at' => '2026-12-18 11:00:00+07', 'created_at' => '2026-12-18 11:00:00+07', 'updated_at' => '2026-12-18 11:00:00+07'],
            ['id' => 9, 'ir_number' => 'IR-202612-0004', 'pro_result_id' => 9, 'qty_inspected' => '800.0000', 'qty_accepted' => '800.0000', 'qty_hold' => '0.0000', 'hold_notes' => null, 'qty_rejected' => '0.0000', 'qty_hold_remaining' => '0.0000', 'status' => 'Closed', 'inspector_id' => 7, 'inspected_at' => '2026-12-20 11:00:00+07', 'created_at' => '2026-12-20 11:00:00+07', 'updated_at' => '2026-12-20 11:00:00+07'],
            ['id' => 10, 'ir_number' => 'IR-202612-0005', 'pro_result_id' => 10, 'qty_inspected' => '400.0000', 'qty_accepted' => '400.0000', 'qty_hold' => '0.0000', 'hold_notes' => null, 'qty_rejected' => '0.0000', 'qty_hold_remaining' => '0.0000', 'status' => 'Closed', 'inspector_id' => 7, 'inspected_at' => '2026-12-21 19:00:00+07', 'created_at' => '2026-12-21 19:00:00+07', 'updated_at' => '2026-12-21 19:00:00+07'],
            ['id' => 11, 'ir_number' => 'IR-202612-0006', 'pro_result_id' => 11, 'qty_inspected' => '1200.0000', 'qty_accepted' => '1200.0000', 'qty_hold' => '0.0000', 'hold_notes' => null, 'qty_rejected' => '0.0000', 'qty_hold_remaining' => '0.0000', 'status' => 'Closed', 'inspector_id' => 7, 'inspected_at' => '2026-12-25 10:00:00+07', 'created_at' => '2026-12-25 10:00:00+07', 'updated_at' => '2026-12-25 10:00:00+07'],
            ['id' => 12, 'ir_number' => 'IR-202612-0007', 'pro_result_id' => 12, 'qty_inspected' => '1000.0000', 'qty_accepted' => '1000.0000', 'qty_hold' => '0.0000', 'hold_notes' => null, 'qty_rejected' => '0.0000', 'qty_hold_remaining' => '0.0000', 'status' => 'Closed', 'inspector_id' => 7, 'inspected_at' => '2026-12-27 10:30:00+07', 'created_at' => '2026-12-27 10:30:00+07', 'updated_at' => '2026-12-27 10:30:00+07'],
        ]);

        $paramRows = [];
        $prId      = 1;
        foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12] as $irId) {
            $paramRows[] = ['id' => $prId++, 'inspection_report_id' => $irId, 'qc_parameter_id' => 9, 'measured_value' => null, 'result_label' => 'Sesuai', 'is_passed' => true, 'notes' => 'Kode batch, tanggal kedaluwarsa, dan label tercetak jelas'];
            $paramRows[] = ['id' => $prId++, 'inspection_report_id' => $irId, 'qc_parameter_id' => 10, 'measured_value' => null, 'result_label' => 'Lulus', 'is_passed' => true, 'notes' => 'Bebas kontaminan logam / benda asing (Metal Detector OK)'];
        }
        $this->db->table('ir_parameter_results')->insertBatch($paramRows);

        $this->db->table('ir_hold_resolutions')->insertBatch([
            ['id' => 1, 'inspection_report_id' => 4, 'resolution_type' => 'RELEASE_ACCEPTED', 'qty_resolved' => '40.0000', 'notes' => 'Uji ulang 40 pcs Hold dinyatakan lulus kerapatan segel & tekanan gas', 'resolved_by' => 7, 'resolved_at' => '2026-11-09 09:00:00+07'],
        ]);
    }

    private function seedIrReceipts(): void
    {
        $this->db->table('ir_receipts')->insertBatch([
            ['id' => 1, 'ir_receipt_number' => 'IRR-RCV-202610-0001', 'inspection_report_id' => 1, 'hold_resolution_id' => null, 'receipt_date' => '2026-10-06', 'idempotency_key' => 'idem-irrcv-202610-01', 'posted_by' => 6, 'created_at' => '2026-10-06 15:00:00+07'],
            ['id' => 2, 'ir_receipt_number' => 'IRR-RCV-202610-0002', 'inspection_report_id' => 2, 'hold_resolution_id' => null, 'receipt_date' => '2026-10-12', 'idempotency_key' => 'idem-irrcv-202610-02', 'posted_by' => 6, 'created_at' => '2026-10-12 15:00:00+07'],
            ['id' => 3, 'ir_receipt_number' => 'IRR-RCV-202610-0003', 'inspection_report_id' => 3, 'hold_resolution_id' => null, 'receipt_date' => '2026-10-18', 'idempotency_key' => 'idem-irrcv-202610-03', 'posted_by' => 6, 'created_at' => '2026-10-18 15:00:00+07'],
            ['id' => 4, 'ir_receipt_number' => 'IRR-RCV-202611-0001', 'inspection_report_id' => 4, 'hold_resolution_id' => null, 'receipt_date' => '2026-11-08', 'idempotency_key' => 'idem-irrcv-202611-01', 'posted_by' => 6, 'created_at' => '2026-11-08 15:00:00+07'],
            ['id' => 5, 'ir_receipt_number' => 'IRR-RCV-202611-0002', 'inspection_report_id' => 4, 'hold_resolution_id' => 1, 'receipt_date' => '2026-11-09', 'idempotency_key' => 'idem-irrcv-202611-02', 'posted_by' => 6, 'created_at' => '2026-11-09 09:30:00+07'],
            ['id' => 6, 'ir_receipt_number' => 'IRR-RCV-202611-0003', 'inspection_report_id' => 5, 'hold_resolution_id' => null, 'receipt_date' => '2026-11-15', 'idempotency_key' => 'idem-irrcv-202611-03', 'posted_by' => 6, 'created_at' => '2026-11-15 15:00:00+07'],
            ['id' => 7, 'ir_receipt_number' => 'IRR-RCV-202612-0001', 'inspection_report_id' => 6, 'hold_resolution_id' => null, 'receipt_date' => '2026-12-04', 'idempotency_key' => 'idem-irrcv-202612-01', 'posted_by' => 6, 'created_at' => '2026-12-04 15:00:00+07'],
            ['id' => 8, 'ir_receipt_number' => 'IRR-RCV-202612-0002', 'inspection_report_id' => 7, 'hold_resolution_id' => null, 'receipt_date' => '2026-12-08', 'idempotency_key' => 'idem-irrcv-202612-02', 'posted_by' => 6, 'created_at' => '2026-12-08 15:00:00+07'],
            // IR Receipt demo lanjutan (9-12; IR-8 sengaja belum diposting agar tampil di antrean Warehouse IR Receipt)
            ['id' => 9, 'ir_receipt_number' => 'IRR-RCV-202612-0003', 'inspection_report_id' => 9, 'hold_resolution_id' => null, 'receipt_date' => '2026-12-20', 'idempotency_key' => 'idem-irrcv-202612-03', 'posted_by' => 6, 'created_at' => '2026-12-20 15:00:00+07'],
            ['id' => 10, 'ir_receipt_number' => 'IRR-RCV-202612-0004', 'inspection_report_id' => 10, 'hold_resolution_id' => null, 'receipt_date' => '2026-12-21', 'idempotency_key' => 'idem-irrcv-202612-04', 'posted_by' => 6, 'created_at' => '2026-12-21 19:30:00+07'],
            ['id' => 11, 'ir_receipt_number' => 'IRR-RCV-202612-0005', 'inspection_report_id' => 11, 'hold_resolution_id' => null, 'receipt_date' => '2026-12-25', 'idempotency_key' => 'idem-irrcv-202612-05', 'posted_by' => 6, 'created_at' => '2026-12-25 11:00:00+07'],
            ['id' => 12, 'ir_receipt_number' => 'IRR-RCV-202612-0006', 'inspection_report_id' => 12, 'hold_resolution_id' => null, 'receipt_date' => '2026-12-27', 'idempotency_key' => 'idem-irrcv-202612-06', 'posted_by' => 6, 'created_at' => '2026-12-27 11:30:00+07'],
        ]);

        $items = [
            [1, 1, 1, 'ACCEPTED', 1, 3, 6, 6, 800.0, '2027-04-04', 'IRR-RCV-202610-0001', '2026-10-06 15:00:00+07'],
            [2, 2, 2, 'ACCEPTED', 2, 3, 6, 7, 800.0, '2027-04-10', 'IRR-RCV-202610-0002', '2026-10-12 15:00:00+07'],
            [3, 3, 3, 'ACCEPTED', 3, 3, 7, 8, 400.0, '2027-04-16', 'IRR-RCV-202610-0003', '2026-10-18 15:00:00+07'],
            [4, 4, 1, 'ACCEPTED', 4, 3, 6, 14, 640.0, '2027-05-04', 'IRR-RCV-202611-0001', '2026-11-08 15:00:00+07'],
            [5, 4, 1, 'ACCEPTED', 5, 3, 6, 14, 280.0, '2027-05-04', 'IRR-RCV-202611-0001', '2026-11-08 15:00:00+07'],
            [6, 4, 1, 'REJECTED', null, 4, 8, 15, 40.0, '2027-05-04', 'IRR-RCV-202611-0001', '2026-11-08 15:00:00+07'],
            [7, 5, 1, 'ACCEPTED', 5, 3, 6, 14, 40.0, '2027-05-04', 'IRR-RCV-202611-0002', '2026-11-09 09:30:00+07'],
            [8, 6, 2, 'ACCEPTED', 6, 3, 6, 16, 400.0, '2027-05-13', 'IRR-RCV-202611-0003', '2026-11-15 15:00:00+07'],
            [9, 7, 1, 'ACCEPTED', 8, 3, 6, 22, 400.0, '2027-06-03', 'IRR-RCV-202612-0001', '2026-12-04 15:00:00+07'],
            [10, 8, 1, 'ACCEPTED', 8, 3, 6, 24, 20.0, '2027-06-07', 'IRR-RCV-202612-0002', '2026-12-08 15:00:00+07'],
            // Item IR Receipt demo lanjutan (11-14)
            [11, 9, 2, 'ACCEPTED', 19, 3, 6, 40, 800.0, '2027-06-19', 'IRR-RCV-202612-0003', '2026-12-20 15:00:00+07'],
            [12, 10, 1, 'ACCEPTED', 20, 3, 6, 41, 400.0, '2027-06-21', 'IRR-RCV-202612-0004', '2026-12-21 19:30:00+07'],
            [13, 11, 1, 'ACCEPTED', 21, 3, 6, 42, 1200.0, '2027-06-24', 'IRR-RCV-202612-0005', '2026-12-25 11:00:00+07'],
            [14, 12, 2, 'ACCEPTED', 22, 3, 6, 43, 1000.0, '2027-06-26', 'IRR-RCV-202612-0006', '2026-12-27 11:30:00+07'],
        ];

        $rows = [];
        foreach ($items as [$id, $rcvId, $itemId, $cat, $soId, $whId, $locId, $batchId, $qty, $exp, $num, $ts]) {
            $rows[] = [
                'id'             => $id,
                'ir_receipt_id'  => $rcvId,
                'item_id'        => $itemId,
                'qc_category'    => $cat,
                'sales_order_id' => $soId,
                'warehouse_id'   => $whId,
                'location_id'    => $locId,
                'batch_id'       => $batchId,
                'qty_received'   => number_format($qty, 4, '.', ''),
                'expired_date'   => $exp,
            ];
            $this->addStockLedger('IN', $itemId, $whId, $locId, $batchId, $soId, $qty, 'IR_RECEIPT', $rcvId, $num, "IR Receipt {$cat}", 6, $ts);
        }
        $this->db->table('ir_receipt_items')->insertBatch($rows);
    }

    private function seedDeliveryOrdersAndAllocations(): void
    {
        $this->db->table('delivery_orders')->insertBatch([
            ['id' => 1, 'do_number' => 'DO-202610-0001', 'do_type' => 'REGULER', 'sales_order_id' => 1, 'sales_return_id' => null, 'is_billable' => true, 'status' => 'Diterima', 'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya', 'delivery_notes' => 'Pengiriman SO-202610-0001', 'dispatched_by' => 6, 'dispatched_at' => '2026-10-07 09:00:00+07', 'received_at' => '2026-10-08 14:00:00+07', 'received_confirmed_by' => 8, 'created_by' => 8, 'created_at' => '2026-10-07 08:00:00+07', 'updated_at' => '2026-10-08 14:00:00+07'],
            ['id' => 2, 'do_number' => 'DO-202610-0002', 'do_type' => 'REGULER', 'sales_order_id' => 2, 'sales_return_id' => null, 'is_billable' => true, 'status' => 'Diterima', 'shipping_address' => 'Jl. Soekarno Hatta No. 88, Malang', 'delivery_notes' => 'Pengiriman SO-202610-0002', 'dispatched_by' => 6, 'dispatched_at' => '2026-10-13 09:00:00+07', 'received_at' => '2026-10-14 14:00:00+07', 'received_confirmed_by' => 8, 'created_by' => 8, 'created_at' => '2026-10-13 08:00:00+07', 'updated_at' => '2026-10-14 14:00:00+07'],
            ['id' => 3, 'do_number' => 'DO-202610-0003', 'do_type' => 'REGULER', 'sales_order_id' => 3, 'sales_return_id' => null, 'is_billable' => true, 'status' => 'Diterima', 'shipping_address' => 'Jl. Diponegoro No. 112, Sidoarjo', 'delivery_notes' => 'Pengiriman SO-202610-0003', 'dispatched_by' => 6, 'dispatched_at' => '2026-10-19 09:00:00+07', 'received_at' => '2026-10-20 14:00:00+07', 'received_confirmed_by' => 8, 'created_by' => 8, 'created_at' => '2026-10-19 08:00:00+07', 'updated_at' => '2026-10-20 14:00:00+07'],
            ['id' => 4, 'do_number' => 'DO-202611-0001', 'do_type' => 'REGULER', 'sales_order_id' => 4, 'sales_return_id' => null, 'is_billable' => true, 'status' => 'Diterima', 'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya', 'delivery_notes' => 'Pengiriman SO-202611-0001', 'dispatched_by' => 6, 'dispatched_at' => '2026-11-09 13:00:00+07', 'received_at' => '2026-11-10 14:00:00+07', 'received_confirmed_by' => 8, 'created_by' => 8, 'created_at' => '2026-11-09 11:00:00+07', 'updated_at' => '2026-11-10 14:00:00+07'],
            ['id' => 5, 'do_number' => 'DO-202611-0002', 'do_type' => 'REGULER', 'sales_order_id' => 5, 'sales_return_id' => null, 'is_billable' => true, 'status' => 'Diterima', 'shipping_address' => 'Jl. Ahmad Yani No. 23, Gresik', 'delivery_notes' => 'Pengiriman parsial 8 dari 9 DUS SO-202611-0002', 'dispatched_by' => 6, 'dispatched_at' => '2026-11-10 09:00:00+07', 'received_at' => '2026-11-11 14:00:00+07', 'received_confirmed_by' => 8, 'created_by' => 8, 'created_at' => '2026-11-10 08:00:00+07', 'updated_at' => '2026-11-11 14:00:00+07'],
            ['id' => 6, 'do_number' => 'DO-REJ-202611-0001', 'do_type' => 'REJECT', 'sales_order_id' => 7, 'sales_return_id' => null, 'is_billable' => true, 'status' => 'Diterima', 'shipping_address' => 'Jl. Raya Krian No. 12, Sidoarjo', 'delivery_notes' => 'Pengiriman Reject Grade B SO-REJ-202611-0001', 'dispatched_by' => 6, 'dispatched_at' => '2026-11-11 10:00:00+07', 'received_at' => '2026-11-11 16:00:00+07', 'received_confirmed_by' => 8, 'created_by' => 8, 'created_at' => '2026-11-11 09:00:00+07', 'updated_at' => '2026-11-11 16:00:00+07'],
            ['id' => 7, 'do_number' => 'DO-202611-0003', 'do_type' => 'REGULER', 'sales_order_id' => 6, 'sales_return_id' => null, 'is_billable' => true, 'status' => 'Diterima', 'shipping_address' => 'Jl. Soekarno Hatta No. 88, Malang', 'delivery_notes' => 'Pengiriman SO-202611-0003', 'dispatched_by' => 6, 'dispatched_at' => '2026-11-16 09:00:00+07', 'received_at' => '2026-11-17 14:00:00+07', 'received_confirmed_by' => 8, 'created_by' => 8, 'created_at' => '2026-11-16 08:00:00+07', 'updated_at' => '2026-11-17 14:00:00+07'],
            ['id' => 8, 'do_number' => 'DO-202612-0001', 'do_type' => 'REGULER', 'sales_order_id' => 8, 'sales_return_id' => null, 'is_billable' => true, 'status' => 'Diterima', 'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya', 'delivery_notes' => 'Pengiriman SO-202612-0001', 'dispatched_by' => 6, 'dispatched_at' => '2026-12-04 16:30:00+07', 'received_at' => '2026-12-05 10:00:00+07', 'received_confirmed_by' => 8, 'created_by' => 8, 'created_at' => '2026-12-04 16:00:00+07', 'updated_at' => '2026-12-05 10:00:00+07'],
            // DO demo lanjutan (10-13; ID 9 dipakai oleh DO-202612-0002 PENGGANTI pada seedSalesReturnsAndReplacements)
            ['id' => 10, 'do_number' => 'DO-202612-0003', 'do_type' => 'REGULER', 'sales_order_id' => 19, 'sales_return_id' => null, 'is_billable' => true, 'status' => 'Siap Kirim', 'shipping_address' => 'Jl. Soekarno Hatta No. 88, Malang', 'delivery_notes' => 'Pengiriman tahap 1 (10 dari 20 DUS) SO-202612-0012 menunggu Goods Issue Gudang', 'dispatched_by' => null, 'dispatched_at' => null, 'received_at' => null, 'received_confirmed_by' => null, 'created_by' => 8, 'created_at' => '2026-12-20 16:00:00+07', 'updated_at' => '2026-12-20 16:00:00+07'],
            ['id' => 11, 'do_number' => 'DO-202612-0004', 'do_type' => 'REGULER', 'sales_order_id' => 20, 'sales_return_id' => null, 'is_billable' => true, 'status' => 'Kirim', 'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya', 'delivery_notes' => 'Pengiriman SO-202612-0013 sedang dalam perjalanan menuju customer', 'dispatched_by' => 6, 'dispatched_at' => '2026-12-22 09:00:00+07', 'received_at' => null, 'received_confirmed_by' => null, 'created_by' => 8, 'created_at' => '2026-12-22 08:00:00+07', 'updated_at' => '2026-12-22 09:00:00+07'],
            ['id' => 12, 'do_number' => 'DO-202612-0005', 'do_type' => 'REGULER', 'sales_order_id' => 21, 'sales_return_id' => null, 'is_billable' => true, 'status' => 'Diterima', 'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya', 'delivery_notes' => 'Pengiriman penuh 30 DUS (1.200 PCS) SO-202612-0014', 'dispatched_by' => 6, 'dispatched_at' => '2026-12-25 14:00:00+07', 'received_at' => '2026-12-26 10:00:00+07', 'received_confirmed_by' => 8, 'created_by' => 8, 'created_at' => '2026-12-25 13:00:00+07', 'updated_at' => '2026-12-26 10:00:00+07'],
            ['id' => 13, 'do_number' => 'DO-202612-0006', 'do_type' => 'REGULER', 'sales_order_id' => 22, 'sales_return_id' => null, 'is_billable' => true, 'status' => 'Diterima', 'shipping_address' => 'Jl. Soekarno Hatta No. 88, Malang', 'delivery_notes' => 'Pengiriman penuh 25 DUS (1.000 PCS) SO-202612-0015', 'dispatched_by' => 6, 'dispatched_at' => '2026-12-27 14:30:00+07', 'received_at' => '2026-12-28 11:00:00+07', 'received_confirmed_by' => 8, 'created_by' => 8, 'created_at' => '2026-12-27 13:30:00+07', 'updated_at' => '2026-12-28 11:00:00+07'],
        ]);

        // DO-10 (Siap Kirim): hanya delivery_order_items (belum di-dispatch -> tanpa do_dispatch_allocations & DO_OUT)
        $doiRows = [
            [
                'id'                         => 10,
                'delivery_order_id'          => 10,
                'sales_order_item_id'        => 19,
                'item_id'                    => 2,
                'unit_id'                    => 3,
                'conversion_factor_snapshot' => '40.0000',
                'qty_delivered'              => '10.0000',
                'qty_delivered_base'         => '400.0000',
            ],
        ];

        $doItems = [
            [1, 1, 1, 1, 1, 3, 40.0, 20.0, 800.0, 3, 6, 6, 1, 'DO-202610-0001', '2026-10-07 09:00:00+07'],
            [2, 2, 2, 2, 2, 5, 800.0, 1.0, 800.0, 3, 6, 7, 2, 'DO-202610-0002', '2026-10-13 09:00:00+07'],
            [3, 3, 3, 3, 3, 2, 10.0, 40.0, 400.0, 3, 7, 8, 3, 'DO-202610-0003', '2026-10-19 09:00:00+07'],
            [4, 4, 4, 4, 1, 3, 40.0, 16.0, 640.0, 3, 6, 14, 4, 'DO-202611-0001', '2026-11-09 13:00:00+07'],
            [5, 5, 5, 5, 1, 3, 40.0, 8.0, 320.0, 3, 6, 14, 5, 'DO-202611-0002', '2026-11-10 09:00:00+07'],
            [6, 6, 6, 7, 1, 3, 40.0, 1.0, 40.0, 4, 8, 15, null, 'DO-REJ-202611-0001', '2026-11-11 10:00:00+07'],
            [7, 7, 7, 6, 2, 3, 40.0, 10.0, 400.0, 3, 6, 16, 6, 'DO-202611-0003', '2026-11-16 09:00:00+07'],
            [8, 8, 8, 8, 1, 3, 40.0, 10.0, 400.0, 3, 6, 22, 8, 'DO-202612-0001', '2026-12-04 16:30:00+07'],
            // DO demo yang sudah di-dispatch (alloc_id 10..12 agar tidak bentrok dengan alloc_id=9 milik DO-9)
            [11, 10, 11, 20, 1, 3, 40.0, 10.0, 400.0, 3, 6, 41, 20, 'DO-202612-0004', '2026-12-22 09:00:00+07'],
            [12, 11, 12, 21, 1, 3, 40.0, 30.0, 1200.0, 3, 6, 42, 21, 'DO-202612-0005', '2026-12-25 14:00:00+07'],
            [13, 12, 13, 22, 2, 3, 40.0, 25.0, 1000.0, 3, 6, 43, 22, 'DO-202612-0006', '2026-12-27 14:30:00+07'],
        ];

        $allocRows = [];
        foreach ($doItems as [$doiId, $allocId, $doId, $soiId, $itemId, $unitId, $conv, $qtyDel, $qtyBase, $whId, $locId, $batchId, $soId, $doNum, $ts]) {
            $doiRows[] = [
                'id'                         => $doiId,
                'delivery_order_id'          => $doId,
                'sales_order_item_id'        => $soiId,
                'item_id'                    => $itemId,
                'unit_id'                    => $unitId,
                'conversion_factor_snapshot' => number_format($conv, 4, '.', ''),
                'qty_delivered'              => number_format($qtyDel, 4, '.', ''),
                'qty_delivered_base'         => number_format($qtyBase, 4, '.', ''),
            ];
            $allocRows[] = [
                'id'                     => $allocId,
                'delivery_order_id'      => $doId,
                'delivery_order_item_id' => $doiId,
                'item_id'                => $itemId,
                'warehouse_id'           => $whId,
                'location_id'            => $locId,
                'batch_id'               => $batchId,
                'sales_order_id'         => $soId,
                'qty_picked'             => number_format($qtyBase, 4, '.', ''),
                'dispatched_by'          => 6,
                'dispatched_at'          => $ts,
            ];
            $this->addStockLedger('OUT', $itemId, $whId, $locId, $batchId, $soId, $qtyBase, 'DO_OUT', $doId, $doNum, "Pengiriman {$doNum}", 6, $ts);
        }

        usort($doiRows, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);

        $this->db->table('delivery_order_items')->insertBatch($doiRows);
        $this->db->table('do_dispatch_allocations')->insertBatch($allocRows);
    }

    private function seedSalesReturnsAndReplacements(): void
    {
        $pro6Batch  = $this->proBatchNumbers[6];
        $pro17Batch = $this->proBatchNumbers[17];

        // Retur atas DO-202612-0001 (historis) & DO-202612-0006 (demo RET-2 Approved + RET-3 Pending QC)
        $this->db->table('sales_returns')->insertBatch([
            ['id' => 1, 'return_number' => 'RET-202612-0001', 'delivery_order_id' => 8, 'sales_order_id' => 8, 'status' => 'Completed', 'do_received_at_snapshot' => '2026-12-05 10:00:00+07', 'submitted_at' => '2026-12-05 16:00:00+07', 'claim_notes' => '20 pcs kemasan bocor & kempis (gas nitrogen keluar)', 'exception_notes' => 'Pesanan item hanya 400 PCS (di bawah minimal 1.000 PCS untuk retur). Defect sudah terverifikasi QC dan disetujui Manager SO sebagai pengecualian.', 'ir_evidence_id' => 6, 'qc_verification_notes' => "Terverifikasi defect kerapatan segel & integritas gas dari batch {$pro6Batch}", 'qc_verified_by' => 7, 'qc_verified_at' => '2026-12-05 17:00:00+07', 'approved_by' => 3, 'approved_at' => '2026-12-05 17:30:00+07', 'created_by' => 2, 'created_at' => '2026-12-05 16:00:00+07', 'updated_at' => '2026-12-09 14:00:00+07'],
            ['id' => 2, 'return_number' => 'RET-202612-0002', 'delivery_order_id' => 13, 'sales_order_id' => 22, 'status' => 'Approved', 'do_received_at_snapshot' => '2026-12-28 11:00:00+07', 'submitted_at' => '2026-12-28 16:00:00+07', 'claim_notes' => '2 DUS (80 PCS) kemasan BBQ sobek & bocor saat penerimaan gudang customer', 'exception_notes' => null, 'ir_evidence_id' => 12, 'qc_verification_notes' => "Terverifikasi defect segel kemasan merujuk IR-202612-0007 (batch {$pro17Batch}); layak ditarik ke WH-DEFECT", 'qc_verified_by' => 7, 'qc_verified_at' => '2026-12-28 17:00:00+07', 'approved_by' => 3, 'approved_at' => '2026-12-28 17:30:00+07', 'created_by' => 2, 'created_at' => '2026-12-28 16:00:00+07', 'updated_at' => '2026-12-28 17:30:00+07'],
            ['id' => 3, 'return_number' => 'RET-202612-0003', 'delivery_order_id' => 13, 'sales_order_id' => 22, 'status' => 'Pending QC', 'do_received_at_snapshot' => '2026-12-28 11:00:00+07', 'submitted_at' => '2026-12-29 10:00:00+07', 'claim_notes' => '1 DUS (40 PCS) bumbu BBQ kurang merata & sebagian keripik remuk', 'exception_notes' => null, 'ir_evidence_id' => null, 'qc_verification_notes' => null, 'qc_verified_by' => null, 'qc_verified_at' => null, 'approved_by' => null, 'approved_at' => null, 'created_by' => 2, 'created_at' => '2026-12-29 10:00:00+07', 'updated_at' => '2026-12-29 10:00:00+07'],
        ]);

        $this->db->table('sales_return_items')->insertBatch([
            ['id' => 1, 'sales_return_id' => 1, 'delivery_order_item_id' => 8, 'sales_order_item_id' => 8, 'item_id' => 1, 'unit_id' => 1, 'conversion_factor_snapshot' => '1.0000', 'qty_return' => '20.0000', 'qty_return_base' => '20.0000', 'exceeds_qty_limit' => false, 'below_min_order_qty' => true, 'qty_received_defect' => '20.0000', 'qty_received_defect_base' => '20.0000', 'qty_replaced' => '20.0000', 'qty_replaced_base' => '20.0000'],
            ['id' => 2, 'sales_return_id' => 2, 'delivery_order_item_id' => 13, 'sales_order_item_id' => 22, 'item_id' => 2, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_return' => '2.0000', 'qty_return_base' => '80.0000', 'exceeds_qty_limit' => false, 'below_min_order_qty' => false, 'qty_received_defect' => '0.0000', 'qty_received_defect_base' => '0.0000', 'qty_replaced' => '0.0000', 'qty_replaced_base' => '0.0000'],
            ['id' => 3, 'sales_return_id' => 3, 'delivery_order_item_id' => 13, 'sales_order_item_id' => 22, 'item_id' => 2, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_return' => '1.0000', 'qty_return_base' => '40.0000', 'exceeds_qty_limit' => false, 'below_min_order_qty' => false, 'qty_received_defect' => '0.0000', 'qty_received_defect_base' => '0.0000', 'qty_replaced' => '0.0000', 'qty_replaced_base' => '0.0000'],
        ]);

        // Return Receipt (RR-202612-0001) -> WH-DEFECT (id=4, loc=8, batch=23)
        $this->db->table('return_receipts')->insertBatch([
            ['id' => 1, 'rr_number' => 'RR-202612-0001', 'sales_return_id' => 1, 'receipt_date' => '2026-12-06', 'warehouse_id' => 4, 'notes' => 'Barang retur defect diterima fisik di WH-DEFECT', 'idempotency_key' => 'idem-rr-202612-01', 'posted_by' => 6, 'created_at' => '2026-12-06 10:00:00+07'],
        ]);

        $this->db->table('return_receipt_items')->insertBatch([
            ['id' => 1, 'return_receipt_id' => 1, 'sales_return_item_id' => 1, 'item_id' => 1, 'location_id' => 8, 'source_batch_id' => 22, 'batch_id' => 23, 'qty_received' => '20.0000', 'expired_date' => '2027-06-03'],
        ]);

        $this->addStockLedger('IN', 1, 4, 8, 23, null, 20.0, 'RETURN_RECEIPT', 1, 'RR-202612-0001', 'Retur defect ke WH-DEFECT', 6, '2026-12-06 10:00:00+07');

        // Return Inspection (IRR-202612-0001)
        $this->db->table('return_inspections')->insertBatch([
            ['id' => 1, 'ir_return_number' => 'IRR-202612-0001', 'sales_return_id' => 1, 'return_receipt_id' => 1, 'defect_classification' => 'Kemasan Bocor & Kempis (Gas Hilang)', 'physical_condition_notes' => '20 pcs segel terbuka dan kemasan kempis saat diterima di WH-DEFECT', 'inspector_id' => 7, 'inspected_at' => '2026-12-06 14:00:00+07', 'created_at' => '2026-12-06 14:00:00+07'],
        ]);

        // DO Pengganti (DO-202612-0002, is_billable = false, from PRO-202612-0002 batch 24)
        $this->db->table('delivery_orders')->insertBatch([
            ['id' => 9, 'do_number' => 'DO-202612-0002', 'do_type' => 'PENGGANTI', 'sales_order_id' => 8, 'sales_return_id' => 1, 'is_billable' => false, 'status' => 'Diterima', 'shipping_address' => 'Jl. Raya Darmo No. 45, Surabaya', 'delivery_notes' => 'Pengiriman DO Pengganti tanpa tagihan baru (RET-202612-0001)', 'dispatched_by' => 6, 'dispatched_at' => '2026-12-09 09:00:00+07', 'received_at' => '2026-12-09 14:00:00+07', 'received_confirmed_by' => 8, 'created_by' => 8, 'created_at' => '2026-12-09 08:00:00+07', 'updated_at' => '2026-12-09 14:00:00+07'],
        ]);

        $this->db->table('delivery_order_items')->insertBatch([
            ['id' => 9, 'delivery_order_id' => 9, 'sales_order_item_id' => 8, 'item_id' => 1, 'unit_id' => 1, 'conversion_factor_snapshot' => '1.0000', 'qty_delivered' => '20.0000', 'qty_delivered_base' => '20.0000'],
        ]);

        $this->db->table('do_dispatch_allocations')->insertBatch([
            ['id' => 9, 'delivery_order_id' => 9, 'delivery_order_item_id' => 9, 'item_id' => 1, 'warehouse_id' => 3, 'location_id' => 6, 'batch_id' => 24, 'sales_order_id' => 8, 'qty_picked' => '20.0000', 'dispatched_by' => 6, 'dispatched_at' => '2026-12-09 09:00:00+07'],
        ]);

        $this->addStockLedger('OUT', 1, 3, 6, 24, 8, 20.0, 'DO_OUT', 9, 'DO-202612-0002', 'Pengiriman DO Pengganti DO-202612-0002', 6, '2026-12-09 09:00:00+07');
    }

    private function seedPaymentAndCreditData(): void
    {
        // DO ditagih: jatuh tempo = received_at + 14 hari. Lunas diisi Sales (user 2). DO-5 sengaja belum lunas dan lewat jatuh tempo.
        $payments = [
            1 => ['2026-10-22', 'LUNAS', '2026-10-20 10:00:00+07', 'TRF-BCA-20261020-001'],
            2 => ['2026-10-28', 'LUNAS', '2026-10-27 11:00:00+07', 'TRF-BCA-20261027-001'],
            3 => ['2026-11-03', 'LUNAS', '2026-11-02 09:30:00+07', 'TRF-BNI-20261102-001'],
            4 => ['2026-11-24', 'LUNAS', '2026-11-22 10:15:00+07', 'TRF-BCA-20261122-001'],
            5 => ['2026-11-25', 'BELUM', null, null],
            6 => ['2026-11-25', 'LUNAS', '2026-11-12 09:00:00+07', 'TRF-MDR-20261112-001'],
            7 => ['2026-12-01', 'LUNAS', '2026-11-30 14:00:00+07', 'TRF-BCA-20261130-001'],
            8 => ['2026-12-19', 'LUNAS', '2026-12-12 10:30:00+07', 'TRF-BCA-20261212-001'],
            // DO demo lanjutan (DO-10 Siap Kirim dibiarkan NULL; DO-11 Kirim = BELUM; DO-12 & DO-13 Diterima = LUNAS)
            11 => [null, 'BELUM', null, null],
            12 => ['2027-01-09', 'LUNAS', '2026-12-27 10:00:00+07', 'TRF-BCA-20261227-001'],
            13 => ['2027-01-11', 'LUNAS', '2026-12-28 14:00:00+07', 'TRF-BCA-20261228-001'],
        ];
        foreach ($payments as $doId => [$due, $status, $paidAt, $ref]) {
            $this->db->table('delivery_orders')->where('id', $doId)->update([
                'payment_status'    => $status,
                'payment_due_date'  => $due,
                'payment_reference' => $ref,
                'paid_at'           => $paidAt,
                'paid_confirmed_by' => $status === 'LUNAS' ? 2 : null,
            ]);
        }
        // DO-9 (DO Pengganti, is_billable = false) dibiarkan NULL.

        // SO-10 (CUST-004): ada tunggakan DO-5 (3.584.000) dan eksposur melebihi batas kredit.
        // Eksposur sebelum SO-10: DO-5 (3.584.000) + sisa SO-5 (448.000) = 4.032.000. Limit 20.000.000, tersedia 15.968.000.
        // Nilai SO-10 24.276.000 -> required_guarantee_amount = 8.308.000.
        // DP 13.000.000 menjadikan SO-10 efektif 11.276.000, sehingga total eksposur CUST-004 sesudah SO-14 (4.480.000)
        // menjadi 19.788.000 <= 20.000.000.
        $this->db->table('sales_orders')->where('id', 10)->update([
            'hpp_zone'                  => 'AMAN',
            'approval_level'            => 'MANAGER_SO',
            'approval_reasons'          => json_encode(['TUNGGAKAN_DO', 'SUBMIT_DENGAN_DP']),
            'credit_limit_snapshot'     => '20000000.00',
            'credit_exposure_snapshot'  => '4032000.00',
            'arrears_amount_snapshot'   => '3584000.00',
            'required_guarantee_amount' => '8308000.00',
            'settlement_option'         => 'JAMINAN',
            'guarantee_type'            => 'DP',
            'guarantee_value'           => '13000000.00',
            'guarantee_doc_number'      => 'DP-BCA-0012345',
            'guarantee_due_date'        => '2026-12-12',
            'guarantee_status'          => 'AKTIF',
            'guarantee_notes'           => 'DP Rp 13.000.000 menutup kelebihan batas kredit; tunggakan DO-202611-0002 masih berjalan',
        ]);

        // Sinkronkan riwayat konfirmasi pembayaran ke tabel payment_confirmations
        $this->db->table('payment_confirmations')->insertBatch([
            ['id' => 1, 'customer_id' => 1, 'sales_order_id' => 1, 'delivery_order_id' => 1, 'payment_type' => 'PELUNASAN_DO', 'payment_method' => 'TRANSFER', 'amount' => '8792000.00', 'payment_date' => '2026-10-20', 'payment_reference' => 'TRF-BCA-20261020-001', 'proof_path' => 'payment_proofs/202610/trf-bca-20261020-001.pdf', 'proof_original_name' => 'bukti-trf-do-202610-0001.pdf', 'proof_mime_type' => 'application/pdf', 'proof_size_bytes' => 24576, 'status' => 'CONFIRMED', 'notes' => 'Pelunasan DO-202610-0001', 'confirmed_by' => 2, 'confirmed_at' => '2026-10-20 10:00:00+07', 'created_at' => '2026-10-20 10:00:00+07', 'updated_at' => '2026-10-20 10:00:00+07'],
            ['id' => 2, 'customer_id' => 2, 'sales_order_id' => 2, 'delivery_order_id' => 2, 'payment_type' => 'PELUNASAN_DO', 'payment_method' => 'TRANSFER', 'amount' => '9011800.00', 'payment_date' => '2026-10-27', 'payment_reference' => 'TRF-BCA-20261027-001', 'proof_path' => 'payment_proofs/202610/trf-bca-20261027-001.pdf', 'proof_original_name' => 'bukti-trf-do-202610-0002.pdf', 'proof_mime_type' => 'application/pdf', 'proof_size_bytes' => 24576, 'status' => 'CONFIRMED', 'notes' => 'Pelunasan DO-202610-0002', 'confirmed_by' => 2, 'confirmed_at' => '2026-10-27 11:00:00+07', 'created_at' => '2026-10-27 11:00:00+07', 'updated_at' => '2026-10-27 11:00:00+07'],
            ['id' => 3, 'customer_id' => 3, 'sales_order_id' => 3, 'delivery_order_id' => 3, 'payment_type' => 'PELUNASAN_DO', 'payment_method' => 'TRANSFER', 'amount' => '4760000.00', 'payment_date' => '2026-11-02', 'payment_reference' => 'TRF-BNI-20261102-001', 'proof_path' => 'payment_proofs/202611/trf-bni-20261102-001.pdf', 'proof_original_name' => 'bukti-trf-do-202610-0003.pdf', 'proof_mime_type' => 'application/pdf', 'proof_size_bytes' => 24576, 'status' => 'CONFIRMED', 'notes' => 'Pelunasan DO-202610-0003', 'confirmed_by' => 2, 'confirmed_at' => '2026-11-02 09:30:00+07', 'created_at' => '2026-11-02 09:30:00+07', 'updated_at' => '2026-11-02 09:30:00+07'],
            ['id' => 4, 'customer_id' => 1, 'sales_order_id' => 4, 'delivery_order_id' => 4, 'payment_type' => 'PELUNASAN_DO', 'payment_method' => 'TRANSFER', 'amount' => '7089600.00', 'payment_date' => '2026-11-22', 'payment_reference' => 'TRF-BCA-20261122-001', 'proof_path' => 'payment_proofs/202611/trf-bca-20261122-001.pdf', 'proof_original_name' => 'bukti-trf-do-202611-0001.pdf', 'proof_mime_type' => 'application/pdf', 'proof_size_bytes' => 24576, 'status' => 'CONFIRMED', 'notes' => 'Pelunasan DO-202611-0001', 'confirmed_by' => 2, 'confirmed_at' => '2026-11-22 10:15:00+07', 'created_at' => '2026-11-22 10:15:00+07', 'updated_at' => '2026-11-22 10:15:00+07'],
            ['id' => 5, 'customer_id' => 5, 'sales_order_id' => 7, 'delivery_order_id' => 6, 'payment_type' => 'PELUNASAN_DO', 'payment_method' => 'TRANSFER', 'amount' => '140000.00', 'payment_date' => '2026-11-12', 'payment_reference' => 'TRF-MDR-20261112-001', 'proof_path' => 'payment_proofs/202611/trf-mdr-20261112-001.pdf', 'proof_original_name' => 'bukti-trf-do-rej-202611-0001.pdf', 'proof_mime_type' => 'application/pdf', 'proof_size_bytes' => 24576, 'status' => 'CONFIRMED', 'notes' => 'Pelunasan DO-REJ-202611-0001', 'confirmed_by' => 2, 'confirmed_at' => '2026-11-12 09:00:00+07', 'created_at' => '2026-11-12 09:00:00+07', 'updated_at' => '2026-11-12 09:00:00+07'],
            ['id' => 6, 'customer_id' => 2, 'sales_order_id' => 6, 'delivery_order_id' => 7, 'payment_type' => 'PELUNASAN_DO', 'payment_method' => 'TRANSFER', 'amount' => '4592000.00', 'payment_date' => '2026-11-30', 'payment_reference' => 'TRF-BCA-20261130-001', 'proof_path' => 'payment_proofs/202611/trf-bca-20261130-001.pdf', 'proof_original_name' => 'bukti-trf-do-202611-0003.pdf', 'proof_mime_type' => 'application/pdf', 'proof_size_bytes' => 24576, 'status' => 'CONFIRMED', 'notes' => 'Pelunasan DO-202611-0003', 'confirmed_by' => 2, 'confirmed_at' => '2026-11-30 14:00:00+07', 'created_at' => '2026-11-30 14:00:00+07', 'updated_at' => '2026-11-30 14:00:00+07'],
            ['id' => 7, 'customer_id' => 1, 'sales_order_id' => 8, 'delivery_order_id' => 8, 'payment_type' => 'PELUNASAN_DO', 'payment_method' => 'TRANSFER', 'amount' => '4480000.00', 'payment_date' => '2026-12-12', 'payment_reference' => 'TRF-BCA-20261212-001', 'proof_path' => 'payment_proofs/202612/trf-bca-20261212-001.pdf', 'proof_original_name' => 'bukti-trf-do-202612-0001.pdf', 'proof_mime_type' => 'application/pdf', 'proof_size_bytes' => 24576, 'status' => 'CONFIRMED', 'notes' => 'Pelunasan DO-202612-0001', 'confirmed_by' => 2, 'confirmed_at' => '2026-12-12 10:30:00+07', 'created_at' => '2026-12-12 10:30:00+07', 'updated_at' => '2026-12-12 10:30:00+07'],
            ['id' => 8, 'customer_id' => 4, 'sales_order_id' => 10, 'delivery_order_id' => null, 'payment_type' => 'DP', 'payment_method' => 'TRANSFER', 'amount' => '13000000.00', 'payment_date' => '2026-12-12', 'payment_reference' => 'DP-BCA-0012345', 'proof_path' => 'payment_proofs/202612/dp-bca-0012345.pdf', 'proof_original_name' => 'bukti-dp-so-202612-0003.pdf', 'proof_mime_type' => 'application/pdf', 'proof_size_bytes' => 24576, 'status' => 'CONFIRMED', 'notes' => 'DP pembayaran awal SO-202612-0003', 'confirmed_by' => 2, 'confirmed_at' => '2026-12-12 09:50:00+07', 'created_at' => '2026-12-12 09:50:00+07', 'updated_at' => '2026-12-12 09:50:00+07'],
            // Pelunasan DO demo lanjutan agar tidak membebani eksposur kredit customer
            ['id' => 9, 'customer_id' => 1, 'sales_order_id' => 21, 'delivery_order_id' => 12, 'payment_type' => 'PELUNASAN_DO', 'payment_method' => 'TRANSFER', 'amount' => '13048000.00', 'payment_date' => '2026-12-27', 'payment_reference' => 'TRF-BCA-20261227-001', 'proof_path' => 'payment_proofs/202612/trf-bca-20261227-001.pdf', 'proof_original_name' => 'bukti-trf-do-202612-0005.pdf', 'proof_mime_type' => 'application/pdf', 'proof_size_bytes' => 24576, 'status' => 'CONFIRMED', 'notes' => 'Pelunasan DO-202612-0005 (SO-202612-0014)', 'confirmed_by' => 2, 'confirmed_at' => '2026-12-27 10:00:00+07', 'created_at' => '2026-12-27 10:00:00+07', 'updated_at' => '2026-12-27 10:00:00+07'],
            ['id' => 10, 'customer_id' => 2, 'sales_order_id' => 22, 'delivery_order_id' => 13, 'payment_type' => 'PELUNASAN_DO', 'payment_method' => 'TRANSFER', 'amount' => '11193000.00', 'payment_date' => '2026-12-28', 'payment_reference' => 'TRF-BCA-20261228-001', 'proof_path' => 'payment_proofs/202612/trf-bca-20261228-001.pdf', 'proof_original_name' => 'bukti-trf-do-202612-0006.pdf', 'proof_mime_type' => 'application/pdf', 'proof_size_bytes' => 24576, 'status' => 'CONFIRMED', 'notes' => 'Pelunasan DO-202612-0006 (SO-202612-0015)', 'confirmed_by' => 2, 'confirmed_at' => '2026-12-28 14:00:00+07', 'created_at' => '2026-12-28 14:00:00+07', 'updated_at' => '2026-12-28 14:00:00+07'],
        ]);
    }

    private function seedRejectDispositionsAndRejectSales(): void
    {
        $this->db->table('reject_dispositions')->insertBatch([
            ['id' => 1, 'inspection_report_id' => 4, 'return_inspection_id' => null, 'batch_id' => 15, 'item_id' => 1, 'qty_disposed' => '40.0000', 'disposition_type' => 'DIJUAL_KEMBALI', 'disposition_notes' => 'Grade B / Pakan Ternak (dari IR-202611-0001)', 'decided_by' => 7, 'decided_at' => '2026-11-09 10:00:00+07'],
            ['id' => 2, 'inspection_report_id' => null, 'return_inspection_id' => 1, 'batch_id' => 23, 'item_id' => 1, 'qty_disposed' => '20.0000', 'disposition_type' => 'DIJUAL_KEMBALI', 'disposition_notes' => 'Grade B hasil retur defect (siap jual reject)', 'decided_by' => 7, 'decided_at' => '2026-12-06 15:00:00+07'],
        ]);
    }

    private function seedStockBalancesAndLedger(): void
    {
        $this->db->table('stock_ledger')->insertBatch($this->ledgerRows);

        $balanceRows = [];
        $balId       = 1;
        foreach ($this->balanceMap as $row) {
            $balanceRows[] = [
                'id'             => $balId++,
                'item_id'        => $row['item_id'],
                'warehouse_id'   => $row['warehouse_id'],
                'location_id'    => $row['location_id'],
                'batch_id'       => $row['batch_id'],
                'sales_order_id' => $row['sales_order_id'],
                'qty_on_hand'    => number_format($row['qty_scaled'] / 10000, 4, '.', ''),
                'updated_at'     => $row['updated_at'],
            ];
        }
        $this->db->table('stock_balances')->insertBatch($balanceRows);
    }

    /**
     * Hitung otomatis last_number document_sequences berdasarkan nomor dokumen
     * tertinggi yang benar-benar ada di seluruh tabel per (doc_type, period_ym).
     */
    private function seedDocumentSequences(): void
    {
        $sources = [
            ['RCV', 'rm_receivings', 'receiving_number', '^RCV-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['SO', 'sales_orders', 'so_number', '^SO-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['SO-REJ', 'sales_orders', 'so_number', '^SO-REJ-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['RET', 'sales_returns', 'return_number', '^RET-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['RR', 'return_receipts', 'rr_number', '^RR-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['PRO', 'production_orders', 'pro_number', '^PRO-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['WO', 'work_orders', 'wo_number', '^WO-([0-9]{6})-([0-9]+)-L[123]$', 'created_at'],
            ['SPBB', 'spbb_documents', 'spbb_number', '^SPBB-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['QCI', 'wo_qc_inspections', 'inspection_number', '^QCI-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['IR', 'inspection_reports', 'ir_number', '^IR-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['IRR', 'return_inspections', 'ir_return_number', '^IRR-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['IRR-RCV', 'ir_receipts', 'ir_receipt_number', '^IRR-RCV-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['DO', 'delivery_orders', 'do_number', '^DO-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['DO-REJ', 'delivery_orders', 'do_number', '^DO-REJ-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['BTH-RM', 'batches', 'batch_number', '^BTH-RM-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['BTH-RET', 'batches', 'batch_number', '^BTH-RET-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['BTH-FG', 'batches', 'batch_number', '^BTH-FG-([0-9]{6})-([0-9]+)$', 'created_at'],
            ['BTH-DEF', 'batches', 'batch_number', '^BTH-DEF-([0-9]{6})-([0-9]+)$', 'created_at'],
        ];

        $seqRows = [];
        foreach ($sources as [$docType, $table, $col, $regex, $tsCol]) {
            $rows = $this->db->query(
                "SELECT (regexp_match(\"{$col}\", ?))[1] AS period_ym,
                        MAX(((regexp_match(\"{$col}\", ?))[2])::int) AS last_number,
                        MAX(\"{$tsCol}\") AS updated_at
                 FROM \"{$table}\"
                 WHERE \"{$col}\" ~ ?
                 GROUP BY 1
                 ORDER BY 1",
                [$regex, $regex, $regex]
            )->getResultArray();

            foreach ($rows as $row) {
                if (empty($row['period_ym']) || (int) $row['last_number'] <= 0) {
                    continue;
                }
                $seqRows[] = [
                    'doc_type'    => $docType,
                    'period_ym'   => (string) $row['period_ym'],
                    'last_number' => (int) $row['last_number'],
                    'updated_at'  => (string) $row['updated_at'],
                ];
            }
        }

        usort($seqRows, static function (array $a, array $b): int {
            $cmp = strcmp($a['period_ym'], $b['period_ym']);
            return $cmp !== 0 ? $cmp : strcmp($a['doc_type'], $b['doc_type']);
        });

        $id = 1;
        foreach ($seqRows as &$sr) {
            $sr['id'] = $id++;
        }
        unset($sr);

        if ($seqRows !== []) {
            $this->db->table('document_sequences')->insertBatch($seqRows);
        }
    }

    private function seedMasterLogActivities(): void
    {
        $spbbLjt = $this->db->table('spbb_documents')
            ->select('id, spbb_number, parent_spbb_id')
            ->where('spbb_number', 'SPBB-202611-0002')
            ->get()
            ->getRowArray();

        $qciNovFail = $this->db->table('wo_qc_inspections')
            ->select('id, inspection_number')
            ->where('inspection_number', 'QCI-202611-0001')
            ->get()
            ->getRowArray();

        $qciNovPass = $this->db->table('wo_qc_inspections')
            ->select('id, inspection_number')
            ->where('inspection_number', 'QCI-202611-0002')
            ->get()
            ->getRowArray();

        $qciReworkFail = $this->db->table('wo_qc_inspections')
            ->select('id, inspection_number')
            ->where('work_order_id', 26)
            ->where('result_status', 'TIDAK_LULUS')
            ->orderBy('check_sequence', 'DESC')
            ->get()
            ->getRowArray();

        $this->db->table('master_log_activities')->insertBatch([
            ['id' => 1, 'event_category' => 'AUTH', 'domain_code' => 'SYS', 'action' => 'PIN_SETUP', 'status' => 'SUCCESS', 'entity_type' => 'users', 'entity_id' => 2, 'entity_label' => 'sales_jfn', 'document_number' => null, 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => null, 'payload' => json_encode(['method' => 'FIRST_LOGIN', 'mfa_enabled' => true]), 'source' => 'app', 'user_id' => 2, 'actor_username' => 'sales_jfn', 'role_code' => 'sales', 'ip_address' => '192.168.1.10', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-10-01 07:35:00+07'],
            ['id' => 2, 'event_category' => 'MASTER', 'domain_code' => 'SYS', 'action' => 'CREATE', 'status' => 'SUCCESS', 'entity_type' => 'items', 'entity_id' => 1, 'entity_label' => 'FG-KTG-ORI - Keripik Kentang Original 100g', 'document_number' => null, 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => json_encode(['code' => 'FG-KTG-ORI', 'item_type' => 'FG']), 'payload' => json_encode(['unit' => 'PCS']), 'source' => 'app', 'user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master', 'ip_address' => '192.168.1.5', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-10-01 08:00:00+07'],
            ['id' => 3, 'event_category' => 'TRANSACTION', 'domain_code' => 'D1', 'action' => 'APPROVE', 'status' => 'SUCCESS', 'entity_type' => 'sales_orders', 'entity_id' => 1, 'entity_label' => 'SO-202610-0001', 'document_number' => 'SO-202610-0001', 'parent_spbb_id' => null, 'old_values' => json_encode(['status' => 'Submitted']), 'new_values' => json_encode(['status' => 'Approved', 'net_amount' => 8792000]), 'payload' => json_encode(['hpp_zone' => 'AMAN']), 'source' => 'app', 'user_id' => 3, 'actor_username' => 'mgr_sales', 'role_code' => 'manager_sales', 'ip_address' => '192.168.1.12', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-10-03 10:00:00+07'],
            ['id' => 4, 'event_category' => 'TRANSACTION', 'domain_code' => 'D3', 'action' => 'RECORD_LEFTOVER', 'status' => 'SUCCESS', 'entity_type' => 'work_orders', 'entity_id' => 1, 'entity_label' => 'WO-202610-0001-L1', 'document_number' => 'WO-202610-0001-L1', 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => json_encode(['qty_leftover' => 25, 'qty_consumed' => 195, 'hpp_deduction' => 400000]), 'payload' => json_encode(['warehouse' => 'WH-PROD', 'batch' => 'BTH-RM-202610-001']), 'source' => 'app', 'user_id' => 5, 'actor_username' => 'prod_jfn', 'role_code' => 'production', 'ip_address' => '192.168.1.20', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-10-04 11:35:00+07'],
            ['id' => 5, 'event_category' => 'TRANSACTION', 'domain_code' => 'D2', 'action' => 'POST', 'status' => 'SUCCESS', 'entity_type' => 'spbb_documents', 'entity_id' => (int) $spbbLjt['id'], 'entity_label' => (string) $spbbLjt['spbb_number'], 'document_number' => (string) $spbbLjt['spbb_number'], 'parent_spbb_id' => (int) $spbbLjt['parent_spbb_id'], 'old_values' => json_encode(['status' => 'Requested']), 'new_values' => json_encode(['status' => 'Posted', 'spbb_type' => 'LANJUTAN']), 'payload' => json_encode(['qty_issued' => 5, 'item_code' => 'RM-KTG-01']), 'source' => 'app', 'user_id' => 6, 'actor_username' => 'wh_jfn', 'role_code' => 'warehouse', 'ip_address' => '192.168.1.25', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-11-04 10:00:00+07'],
            ['id' => 6, 'event_category' => 'TRANSACTION', 'domain_code' => 'D4', 'action' => 'QC_FAIL', 'status' => 'SUCCESS', 'entity_type' => 'wo_qc_inspections', 'entity_id' => (int) $qciNovFail['id'], 'entity_label' => (string) $qciNovFail['inspection_number'], 'document_number' => (string) $qciNovFail['inspection_number'], 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => json_encode(['result_status' => 'TIDAK_LULUS', 'check_sequence' => 1]), 'payload' => json_encode(['wo_number' => 'WO-202611-0001-L1', 'failed_param' => 'QCP-L1-01']), 'source' => 'app', 'user_id' => 7, 'actor_username' => 'qc_jfn', 'role_code' => 'qc_inspector', 'ip_address' => '192.168.1.30', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-11-04 11:40:00+07'],
            ['id' => 7, 'event_category' => 'TRANSACTION', 'domain_code' => 'D4', 'action' => 'QC_PASS', 'status' => 'SUCCESS', 'entity_type' => 'wo_qc_inspections', 'entity_id' => (int) $qciNovPass['id'], 'entity_label' => (string) $qciNovPass['inspection_number'], 'document_number' => (string) $qciNovPass['inspection_number'], 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => json_encode(['result_status' => 'LULUS', 'check_sequence' => 2]), 'payload' => json_encode(['wo_number' => 'WO-202611-0001-L1']), 'source' => 'app', 'user_id' => 7, 'actor_username' => 'qc_jfn', 'role_code' => 'qc_inspector', 'ip_address' => '192.168.1.30', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-11-04 12:10:00+07'],
            ['id' => 8, 'event_category' => 'TRANSACTION', 'domain_code' => 'D4', 'action' => 'CONFIRM_RECEIVED', 'status' => 'SUCCESS', 'entity_type' => 'delivery_orders', 'entity_id' => 9, 'entity_label' => 'DO-202612-0002', 'document_number' => 'DO-202612-0002', 'parent_spbb_id' => null, 'old_values' => json_encode(['status' => 'Kirim']), 'new_values' => json_encode(['status' => 'Diterima', 'is_billable' => false]), 'payload' => json_encode(['do_type' => 'PENGGANTI']), 'source' => 'app', 'user_id' => 8, 'actor_username' => 'log_jfn', 'role_code' => 'logistics', 'ip_address' => '192.168.1.35', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-12-09 14:00:00+07'],
            ['id' => 9, 'event_category' => 'EXPORT', 'domain_code' => 'D1', 'action' => 'EXPORT', 'status' => 'SUCCESS', 'entity_type' => 'report_export', 'entity_id' => null, 'entity_label' => 'Laporan Laba Rugi Q4 2026 (Okt-Des)', 'document_number' => null, 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => null, 'payload' => json_encode(['format' => 'PDF', 'from' => '2026-10-01', 'to' => '2026-12-13']), 'source' => 'app', 'user_id' => 9, 'actor_username' => 'mgmt_jfn', 'role_code' => 'manajemen', 'ip_address' => '192.168.1.40', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-12-13 09:15:00+07'],
            ['id' => 10, 'event_category' => 'MASTER', 'domain_code' => 'D3', 'action' => 'UPDATE', 'status' => 'SUCCESS', 'entity_type' => 'item_standard_costs', 'entity_id' => 12, 'entity_label' => 'RM-BMB-KJU - Bumbu Keju Cheddar Bubuk', 'document_number' => null, 'parent_spbb_id' => null, 'old_values' => json_encode(['standard_cost' => 60000]), 'new_values' => json_encode(['standard_cost' => 65000, 'effective_date' => '2026-11-15']), 'payload' => json_encode(['reason' => 'Penyesuaian harga standar supplier November 2026']), 'source' => 'app', 'user_id' => 4, 'actor_username' => 'ppic_jfn', 'role_code' => 'ppic_manager', 'ip_address' => '192.168.1.18', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-11-15 08:00:00+07'],
            ['id' => 11, 'event_category' => 'MASTER', 'domain_code' => 'D3', 'action' => 'UPDATE', 'status' => 'SUCCESS', 'entity_type' => 'bom_headers', 'entity_id' => 4, 'entity_label' => 'FG-KTG-ORI v2 (L1-L3)', 'document_number' => null, 'parent_spbb_id' => null, 'old_values' => json_encode(['version' => 1, 'is_active' => false]), 'new_values' => json_encode(['version' => 2, 'is_active' => true]), 'payload' => json_encode(['levels' => 'L1-L3']), 'source' => 'app', 'user_id' => 4, 'actor_username' => 'ppic_jfn', 'role_code' => 'ppic_manager', 'ip_address' => '192.168.1.18', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-11-25 09:00:00+07'],
            ['id' => 12, 'event_category' => 'TRANSACTION', 'domain_code' => 'D4', 'action' => 'QC_FAIL', 'status' => 'SUCCESS', 'entity_type' => 'wo_qc_inspections', 'entity_id' => (int) $qciReworkFail['id'], 'entity_label' => (string) $qciReworkFail['inspection_number'], 'document_number' => (string) $qciReworkFail['inspection_number'], 'parent_spbb_id' => null, 'old_values' => json_encode(['status' => 'Completed', 'qc_status' => 'PENDING']), 'new_values' => json_encode(['status' => 'Rework', 'qc_status' => 'TIDAK_LULUS']), 'payload' => json_encode(['wo_number' => 'WO-202612-0004-L2', 'failed_param' => 'QCP-L2-01']), 'source' => 'app', 'user_id' => 7, 'actor_username' => 'qc_jfn', 'role_code' => 'qc_inspector', 'ip_address' => '192.168.1.30', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-12-13 15:15:00+07'],
            ['id' => 13, 'event_category' => 'TRANSACTION', 'domain_code' => 'D3', 'action' => 'RELEASE', 'status' => 'FAILED', 'entity_type' => 'work_orders', 'entity_id' => 32, 'entity_label' => 'WO-202612-0006-L2', 'document_number' => 'WO-202612-0006-L2', 'parent_spbb_id' => null, 'old_values' => json_encode(['status' => 'Draft']), 'new_values' => json_encode(['status' => 'Pending Material']), 'payload' => json_encode(['item_code' => 'RM-BMB-KJU', 'qty_required' => 17.6, 'qty_available' => 6]), 'source' => 'app', 'user_id' => 5, 'actor_username' => 'prod_jfn', 'role_code' => 'production', 'ip_address' => '192.168.1.20', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-12-14 09:00:00+07'],
            ['id' => 14, 'event_category' => 'AUTH', 'domain_code' => 'SYS', 'action' => 'LOGIN_SUCCESS', 'status' => 'SUCCESS', 'entity_type' => 'auth_session', 'entity_id' => 1, 'entity_label' => 'admin_jfn', 'document_number' => null, 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => null, 'payload' => json_encode(['method' => 'TOTP']), 'source' => 'app', 'user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master', 'ip_address' => '192.168.1.5', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-12-13 08:00:00+07'],
            ['id' => 15, 'event_category' => 'TRANSACTION', 'domain_code' => 'D1', 'action' => 'PAYMENT_PAID', 'status' => 'SUCCESS', 'entity_type' => 'delivery_orders', 'entity_id' => 4, 'entity_label' => 'DO-202611-0001', 'document_number' => 'DO-202611-0001', 'parent_spbb_id' => null, 'old_values' => json_encode(['payment_status' => 'BELUM']), 'new_values' => json_encode(['payment_status' => 'LUNAS', 'payment_reference' => 'TRF-BCA-20261122-001']), 'payload' => json_encode(['payment_due_date' => '2026-11-24']), 'source' => 'app', 'user_id' => 2, 'actor_username' => 'sales_jfn', 'role_code' => 'sales', 'ip_address' => '192.168.1.10', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-11-22 10:15:00+07'],
            ['id' => 16, 'event_category' => 'TRANSACTION', 'domain_code' => 'D1', 'action' => 'SUBMIT_WITH_GUARANTEE', 'status' => 'SUCCESS', 'entity_type' => 'sales_orders', 'entity_id' => 10, 'entity_label' => 'SO-202612-0003', 'document_number' => 'SO-202612-0003', 'parent_spbb_id' => null, 'old_values' => json_encode(['status' => 'Draft']), 'new_values' => json_encode(['status' => 'Pending Approval', 'approval_level' => 'MANAGER_SO']), 'payload' => json_encode(['guarantee_type' => 'DP', 'guarantee_value' => 13000000, 'required_guarantee_amount' => 8308000]), 'source' => 'app', 'user_id' => 2, 'actor_username' => 'sales_jfn', 'role_code' => 'sales', 'ip_address' => '192.168.1.10', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-12-12 10:05:00+07'],
        ]);

        // Log kronologis lengkap seluruh transaksi demo baru (Skenario 1-5, periode 15-30 Des 2026, id >= 17)
        $actors = [
            2 => ['sales_jfn', 'sales', '192.168.1.10'],
            3 => ['mgr_sales', 'manager_sales', '192.168.1.12'],
            5 => ['prod_jfn', 'production', '192.168.1.20'],
            6 => ['wh_jfn', 'warehouse', '192.168.1.25'],
            7 => ['qc_jfn', 'qc_inspector', '192.168.1.30'],
            8 => ['log_jfn', 'logistics', '192.168.1.35'],
        ];

        $makeLog = static function (
            string $domain,
            string $action,
            string $entityType,
            int $entityId,
            string $docNum,
            int $userId,
            string $createdAt,
            ?array $oldValues = null,
            ?array $newValues = null,
            array $payload = [],
            ?int $parentSpbbId = null,
            ?string $entityLabel = null
        ) use ($actors): array {
            [$username, $roleCode, $ip] = $actors[$userId];

            return [
                'event_category'  => 'TRANSACTION',
                'domain_code'     => $domain,
                'action'          => $action,
                'status'          => 'SUCCESS',
                'entity_type'     => $entityType,
                'entity_id'       => $entityId,
                'entity_label'    => $entityLabel ?? $docNum,
                'document_number' => $docNum,
                'parent_spbb_id'  => $parentSpbbId,
                'old_values'      => $oldValues !== null ? json_encode($oldValues) : null,
                'new_values'      => $newValues !== null ? json_encode($newValues) : null,
                'payload'         => json_encode($payload),
                'source'          => 'app',
                'user_id'         => $userId,
                'actor_username'  => $username,
                'role_code'       => $roleCode,
                'ip_address'      => $ip,
                'user_agent'      => 'Mozilla/5.0',
                'created_at'      => $createdAt,
            ];
        };

        $demoLogs = [];

        // 1. Receiving RM segar (RCV-202612-0003)
        $demoLogs[] = $makeLog(
            'D2',
            'RECEIVING_RM',
            'rm_receivings',
            5,
            'RCV-202612-0003',
            6,
            '2026-12-15 08:30:00+07',
            null,
            ['receiving_number' => 'RCV-202612-0003', 'supplier_type' => 'PERUSAHAAN', 'supplier_doc_ref' => 'SJ-SUP-20261215'],
            ['warehouse' => 'WH-RM', 'item_count' => 8, 'receipt_date' => '2026-12-15']
        );

        // 2. Pembuatan & Approval SO (SO-18 s.d. SO-25)
        $demoSoRows = $this->db->table('sales_orders')
            ->where('id >=', 18)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($demoSoRows as $so) {
            $soId  = (int) $so['id'];
            $soNum = (string) $so['so_number'];
            $isPending = (string) $so['status'] === 'Pending Approval';
            $demoLogs[] = $makeLog(
                'D1',
                $isPending ? 'SUBMIT_NON_PROFIT' : 'CREATE',
                'sales_orders',
                $soId,
                $soNum,
                2,
                (string) $so['created_at'],
                $isPending ? ['status' => 'Draft'] : null,
                [
                    'so_number'      => $soNum,
                    'status'         => $isPending ? 'Pending Approval' : 'Submitted',
                    'hpp_zone'       => $so['hpp_zone'],
                    'net_amount'     => (float) $so['net_amount'],
                    'approval_level' => $so['approval_level'],
                ],
                array_filter([
                    'customer_id'       => (int) $so['customer_id'],
                    'non_profit_reason' => $so['non_profit_reason'],
                ], static fn ($v): bool => $v !== null)
            );
            if (! empty($so['approved_by']) && ! empty($so['approved_at'])) {
                $demoLogs[] = $makeLog(
                    'D1',
                    'APPROVE',
                    'sales_orders',
                    $soId,
                    $soNum,
                    (int) $so['approved_by'],
                    (string) $so['approved_at'],
                    ['status' => 'Submitted'],
                    ['status' => 'Approved', 'net_amount' => (float) $so['net_amount']],
                    ['hpp_zone' => $so['hpp_zone'], 'approval_level' => $so['approval_level']]
                );
            }
        }

        // 3. Pembuatan PRO (PRO-13 s.d. PRO-19)
        $demoPros = $this->db->table('production_orders')
            ->where('id >=', 13)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($demoPros as $pro) {
            $demoLogs[] = $makeLog(
                'D3',
                'CREATE',
                'production_orders',
                (int) $pro['id'],
                (string) $pro['pro_number'],
                5,
                (string) $pro['created_at'],
                null,
                [
                    'pro_number'   => $pro['pro_number'],
                    'pro_type'     => $pro['pro_type'],
                    'batch_number' => $pro['batch_number'],
                    'qty_target'   => (float) $pro['qty_target'],
                ],
                ['item_fg_id' => (int) $pro['item_fg_id'], 'bom_header_id' => (int) $pro['bom_header_id']]
            );
        }

        // 4. Posting SPBB Awal untuk PRO-13 s.d. PRO-19 (yang sudah Posted)
        $demoSpbbs = $this->db->table('spbb_documents sd')
            ->select('sd.id, sd.spbb_number, sd.spbb_type, sd.pro_id, sd.wo_id, sd.parent_spbb_id, sd.posted_at, wo.wo_number')
            ->join('work_orders wo', 'wo.id = sd.wo_id', 'inner')
            ->where('sd.pro_id >=', 13)
            ->where('sd.status', 'Posted')
            ->orderBy('sd.posted_at', 'ASC')
            ->orderBy('sd.id', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($demoSpbbs as $spbb) {
            $demoLogs[] = $makeLog(
                'D2',
                'POST',
                'spbb_documents',
                (int) $spbb['id'],
                (string) $spbb['spbb_number'],
                6,
                (string) $spbb['posted_at'],
                ['status' => 'Requested'],
                ['status' => 'Posted', 'spbb_type' => $spbb['spbb_type']],
                ['wo_number' => $spbb['wo_number'], 'pro_id' => (int) $spbb['pro_id']],
                $spbb['parent_spbb_id'] !== null ? (int) $spbb['parent_spbb_id'] : null
            );
        }

        // 5. Inspeksi QC Lini (QC_PASS) untuk PRO-13 s.d. PRO-18
        $demoQcis = $this->db->table('wo_qc_inspections qci')
            ->select('qci.id, qci.inspection_number, qci.pro_id, qci.work_order_id, qci.wo_type, qci.check_sequence, qci.result_status, qci.inspected_at, wo.wo_number')
            ->join('work_orders wo', 'wo.id = qci.work_order_id', 'inner')
            ->where('qci.pro_id >=', 13)
            ->orderBy('qci.inspected_at', 'ASC')
            ->orderBy('qci.id', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($demoQcis as $qci) {
            $demoLogs[] = $makeLog(
                'D4',
                'QC_PASS',
                'wo_qc_inspections',
                (int) $qci['id'],
                (string) $qci['inspection_number'],
                7,
                (string) $qci['inspected_at'],
                ['qc_status' => 'PENDING'],
                ['result_status' => $qci['result_status'], 'check_sequence' => (int) $qci['check_sequence']],
                ['wo_number' => $qci['wo_number'], 'wo_type' => $qci['wo_type']]
            );
        }

        // 6. Input PRO Result (PRO Result 8 s.d. 13 untuk PRO-13 s.d. PRO-18)
        $demoProResults = $this->db->table('pro_results pr')
            ->select('pr.id, pr.pro_id, pr.qty_produced, pr.status, pr.expired_date, pr.shelf_life_months_snapshot, pr.created_at, po.pro_number, po.batch_number')
            ->join('production_orders po', 'po.id = pr.pro_id', 'inner')
            ->where('pr.id >=', 8)
            ->orderBy('pr.created_at', 'ASC')
            ->orderBy('pr.id', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($demoProResults as $pr) {
            $demoLogs[] = $makeLog(
                'D3',
                'CREATE_PRO_RESULT',
                'pro_results',
                (int) $pr['id'],
                (string) $pr['pro_number'],
                5,
                (string) $pr['created_at'],
                null,
                [
                    'qty_produced'               => (float) $pr['qty_produced'],
                    'status'                     => 'Pending QC',
                    'batch_number'               => $pr['batch_number'],
                    'shelf_life_months_snapshot' => (int) $pr['shelf_life_months_snapshot'],
                    'expired_date'               => $pr['expired_date'],
                ],
                ['pro_id' => (int) $pr['pro_id']]
            );
        }

        // 7. Posting Final IR (IR-8 s.d. IR-12)
        $demoIrs = $this->db->table('inspection_reports')
            ->where('id >=', 8)
            ->orderBy('inspected_at', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($demoIrs as $ir) {
            $demoLogs[] = $makeLog(
                'D4',
                'POST_IR',
                'inspection_reports',
                (int) $ir['id'],
                (string) $ir['ir_number'],
                7,
                (string) $ir['inspected_at'],
                null,
                [
                    'ir_number'          => $ir['ir_number'],
                    'qty_inspected'      => (float) $ir['qty_inspected'],
                    'qty_accepted'       => (float) $ir['qty_accepted'],
                    'qty_hold'           => (float) $ir['qty_hold'],
                    'qty_rejected'       => (float) $ir['qty_rejected'],
                    'qty_hold_remaining' => (float) $ir['qty_hold_remaining'],
                    'status'             => $ir['status'],
                ],
                ['pro_result_id' => (int) $ir['pro_result_id']]
            );
        }

        // 8. Posting IR Receipt (IRR-RCV-202612-0003 s.d. 0006)
        $demoIrReceipts = $this->db->table('ir_receipts irr')
            ->select('irr.id, irr.ir_receipt_number, irr.inspection_report_id, irr.receipt_date, irr.created_at, ir.ir_number')
            ->join('inspection_reports ir', 'ir.id = irr.inspection_report_id', 'inner')
            ->where('irr.id >=', 9)
            ->orderBy('irr.created_at', 'ASC')
            ->orderBy('irr.id', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($demoIrReceipts as $irr) {
            $demoLogs[] = $makeLog(
                'D2',
                'POST_IR_RECEIPT',
                'ir_receipts',
                (int) $irr['id'],
                (string) $irr['ir_receipt_number'],
                6,
                (string) $irr['created_at'],
                null,
                ['ir_receipt_number' => $irr['ir_receipt_number'], 'receipt_date' => $irr['receipt_date']],
                ['inspection_report_id' => (int) $irr['inspection_report_id'], 'ir_number' => $irr['ir_number']]
            );
        }

        // 9. Penerbitan DO (DO-10 s.d. DO-13), Dispatch DO (DO-11 s.d. DO-13), Konfirmasi Diterima & Pelunasan (DO-12, DO-13)
        $demoDos = $this->db->table('delivery_orders')
            ->where('id >=', 10)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($demoDos as $do) {
            $doId  = (int) $do['id'];
            $doNum = (string) $do['do_number'];
            $demoLogs[] = $makeLog(
                'D4',
                'DO_CREATED',
                'delivery_orders',
                $doId,
                $doNum,
                8,
                (string) $do['created_at'],
                null,
                ['do_number' => $doNum, 'do_type' => $do['do_type'], 'status' => 'Siap Kirim'],
                ['sales_order_id' => (int) $do['sales_order_id']]
            );
            if (! empty($do['dispatched_at'])) {
                $demoLogs[] = $makeLog(
                    'D2',
                    'DO_DISPATCH',
                    'delivery_orders',
                    $doId,
                    $doNum,
                    6,
                    (string) $do['dispatched_at'],
                    ['status' => 'Siap Kirim'],
                    ['status' => 'Kirim'],
                    ['sales_order_id' => (int) $do['sales_order_id'], 'warehouse' => 'WH-FG']
                );
            }
            if (! empty($do['received_at'])) {
                $demoLogs[] = $makeLog(
                    'D4',
                    'CONFIRM_RECEIVED',
                    'delivery_orders',
                    $doId,
                    $doNum,
                    8,
                    (string) $do['received_at'],
                    ['status' => 'Kirim'],
                    ['status' => 'Diterima', 'received_at' => $do['received_at']],
                    ['sales_order_id' => (int) $do['sales_order_id'], 'payment_due_date' => $do['payment_due_date']]
                );
            }
            if ((string) ($do['payment_status'] ?? '') === 'LUNAS' && ! empty($do['paid_at'])) {
                $demoLogs[] = $makeLog(
                    'D1',
                    'PAYMENT_PAID',
                    'delivery_orders',
                    $doId,
                    $doNum,
                    2,
                    (string) $do['paid_at'],
                    ['payment_status' => 'BELUM'],
                    ['payment_status' => 'LUNAS', 'payment_reference' => $do['payment_reference']],
                    ['sales_order_id' => (int) $do['sales_order_id'], 'payment_due_date' => $do['payment_due_date']]
                );
            }
        }

        // 10. Pengajuan Retur (RET-2, RET-3), Verifikasi QC & Approval Manager Sales pada RET-2
        $demoReturns = $this->db->table('sales_returns')
            ->where('id >=', 2)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
        foreach ($demoReturns as $ret) {
            $retId  = (int) $ret['id'];
            $retNum = (string) $ret['return_number'];
            $demoLogs[] = $makeLog(
                'D1',
                'CREATE',
                'sales_returns',
                $retId,
                $retNum,
                2,
                (string) $ret['submitted_at'],
                null,
                ['return_number' => $retNum, 'status' => 'Pending QC'],
                ['delivery_order_id' => (int) $ret['delivery_order_id'], 'sales_order_id' => (int) $ret['sales_order_id']]
            );
            if (! empty($ret['qc_verified_by']) && ! empty($ret['qc_verified_at'])) {
                $demoLogs[] = $makeLog(
                    'D4',
                    'RETURN_QC_VERIFY',
                    'sales_returns',
                    $retId,
                    $retNum,
                    (int) $ret['qc_verified_by'],
                    (string) $ret['qc_verified_at'],
                    ['status' => 'Pending QC'],
                    ['status' => 'Verified Defect', 'ir_evidence_id' => (int) $ret['ir_evidence_id']],
                    ['delivery_order_id' => (int) $ret['delivery_order_id']]
                );
            }
            if (! empty($ret['approved_by']) && ! empty($ret['approved_at'])) {
                $demoLogs[] = $makeLog(
                    'D1',
                    'APPROVE',
                    'sales_returns',
                    $retId,
                    $retNum,
                    (int) $ret['approved_by'],
                    (string) $ret['approved_at'],
                    ['status' => 'Verified Defect'],
                    ['status' => 'Approved'],
                    ['delivery_order_id' => (int) $ret['delivery_order_id'], 'sales_order_id' => (int) $ret['sales_order_id']]
                );
            }
        }

        // Urutkan seluruh entri log baru secara kronologis (created_at ASC) lalu beri id >= 17
        usort($demoLogs, static function (array $a, array $b): int {
            $cmp = strcmp((string) $a['created_at'], (string) $b['created_at']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcmp((string) $a['domain_code'], (string) $b['domain_code']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcmp((string) $a['document_number'], (string) $b['document_number']);
        });

        $nextLogId = 17;
        foreach ($demoLogs as &$logRow) {
            $logRow['id'] = $nextLogId++;
        }
        unset($logRow);

        if ($demoLogs !== []) {
            $this->db->table('master_log_activities')->insertBatch($demoLogs);
        }
    }
}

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

    private int $ledgerId = 1;

    /** @var array<string, int> */
    private array $spbbSeqByPeriod = ['202610' => 0, '202611' => 0, '202612' => 0];

    /** @var array<string, int> */
    private array $qciSeqByPeriod = ['202610' => 0, '202611' => 0, '202612' => 0];

    public function run()
    {
        $this->seedBatches();
        $this->seedRmReceivings();
        $this->seedSalesOrders();
        $this->seedProductionAndWorkOrders();
        $this->seedSpbbDocuments();
        $this->seedWoQcInspections();
        $this->seedInspectionReportsAndHold();
        $this->seedIrReceipts();
        $this->seedDeliveryOrdersAndAllocations();
        $this->seedSalesReturnsAndReplacements();
        $this->seedPaymentAndCreditData();
        $this->seedRejectDispositionsAndRejectSales();
        $this->seedStockBalancesAndLedger();
        $this->seedDocumentSequences();
        $this->seedMasterLogActivities();
        $this->seedBatchVarianceDemo();
    }

    /**
     * Batch produksi, disposition QC, variansi, dan cadangan WH-PROD untuk
     * data demo. Keadaan aktif yang ditampilkan ke PPIC dan Production:
     * PRO 6 selesai, PRO 8 sedang L2, PRO 9 rework L2 memakai cadangan,
     * PRO 11 menunggu bahan, PRO 12 siap PRO Result dengan variansi kecil,
     * dan SO Approved lain siap dibuat PRO. WO-QC PRO aktif yang belum
     * sampai L3 tampil Menunggu L3 Pengemasan.
     */
    private function seedBatchVarianceDemo(): void
    {
        // Satu nomor batch induk sejak PRO mulai, sama sampai gudang.
        $this->db->query(
            "UPDATE production_orders
             SET batch_number = 'BTH-PRO-' || TO_CHAR(created_at, 'YYYYMM') || '-' || LPAD(id::text, 6, '0'),
                 batch_started_at = created_at"
        );

        // Batch FG gudang memakai nomor batch produksi yang sama, reject
        // memakai sub-batch turunan yang tertelusur ke batch induk.
        $batchMap = [
            6 => [1, 'GOOD', null], 7 => [2, 'GOOD', null], 8 => [3, 'GOOD', null],
            14 => [4, 'GOOD', null], 15 => [4, 'REJECT', 14], 16 => [5, 'GOOD', null],
            22 => [6, 'GOOD', null], 24 => [7, 'GOOD', null],
        ];
        foreach ($batchMap as $batchId => [$proId, $kind, $parentId]) {
            $pro = $this->db->table('production_orders')->select('batch_number')->where('id', $proId)->get()->getRowArray();
            $number = (string) $pro['batch_number'] . ($kind === 'REJECT' ? '-RJ' : '');
            $this->db->table('batches')->where('id', $batchId)->update([
                'batch_number' => $number,
                'pro_id' => $proId,
                'parent_batch_id' => $parentId,
                'batch_kind' => $kind,
            ]);
        }

        // Disposition dasar dari hasil QC yang sudah ada.
        $this->db->query(
            "UPDATE work_orders
             SET qty_good = CASE WHEN qc_status = 'LULUS' THEN qty_output ELSE 0 END,
                 qty_reject = 0,
                 qty_rework = CASE WHEN status = 'Rework' THEN qty_output ELSE 0 END"
        );
        $this->db->query(
            "UPDATE wo_qc_inspections qci
             SET qty_inspected = wo.qty_output,
                 qty_good = CASE WHEN qci.result_status = 'LULUS' THEN wo.qty_output ELSE 0 END,
                 qty_reject = 0,
                 qty_rework = CASE WHEN qci.result_status = 'TIDAK_LULUS' THEN wo.qty_output ELSE 0 END,
                 sample_weight_min_g = CASE WHEN qci.wo_type IN ('L3', 'QC') THEN 101.20 ELSE NULL END,
                 sample_weight_avg_g = CASE WHEN qci.wo_type IN ('L3', 'QC') THEN 104.50 ELSE NULL END
             FROM work_orders wo
             WHERE wo.id = qci.work_order_id"
        );
        $this->db->query('UPDATE pro_results SET qty_good = qty_produced, qty_reject = 0, qty_rework = 0');

        // Cadangan rework 5 persen takaran resep untuk bahan fisik, lalu
        // cadangan terpakai dari konsumsi di atas takaran resep.
        $this->db->query(
            "UPDATE wo_bom_snapshots
             SET qty_reserve = ROUND(qty_recipe * 0.05, 4),
                 qty_required = qty_recipe + ROUND(qty_recipe * 0.05, 4)
             WHERE item_type_snapshot = 'RM' AND qty_recipe > 0"
        );
        $this->db->query(
            'UPDATE wo_bom_snapshots
             SET qty_reserve_used = LEAST(GREATEST(qty_consumed - qty_recipe, 0), qty_reserve)'
        );

        // PRO 9 rework L2: sebagian bagus, sebagian rework memakai cadangan.
        $this->db->query(
            "UPDATE work_orders
             SET qty_good = 40.0000, qty_reject = 0, qty_rework = 8.0000,
                 variance_reason = 'Bumbu menggumpal, 8 kg pembumbuan ulang memakai cadangan WH-PROD'
             WHERE pro_id = 9 AND wo_type = 'L2'"
        );
        $this->db->query(
            "UPDATE wo_qc_inspections
             SET qty_inspected = 48.0000, qty_good = 40.0000, qty_reject = 0, qty_rework = 8.0000,
                 variance_reason = 'Bumbu menggumpal, rework memakai cadangan WH-PROD'
             WHERE pro_id = 9 AND wo_type = 'L2' AND result_status = 'TIDAK_LULUS'"
        );
        $this->db->query(
            "UPDATE wo_bom_snapshots wbs
             SET qty_reserve_used = ROUND(wbs.qty_reserve * 0.6, 4)
             FROM work_orders wo
             WHERE wo.id = wbs.work_order_id AND wo.pro_id = 9 AND wo.wo_type = 'L2'
               AND wbs.item_type_snapshot = 'RM'"
        );

        // PRO 12 siap PRO Result: target 400, L3 hasil jadi 398, bagus 396,
        // reject 2, lalu WO-QC bagus akhir 392 dan reject 4.
        $this->db->query(
            "UPDATE work_orders
             SET qty_output = 398.0000, qty_good = 396.0000, qty_reject = 2.0000, qty_rework = 0,
                 variance_reason = 'Dua pcs segel kemasan tidak rapat, hasil jadi 398 dari target 400'
             WHERE pro_id = 12 AND wo_type = 'L3'"
        );
        $this->db->query(
            "UPDATE work_orders
             SET status = 'Completed', qc_status = 'LULUS',
                 qty_target = 396.0000, qty_output = 396.0000,
                 qty_good = 392.0000, qty_reject = 4.0000, qty_rework = 0,
                 variance_reason = 'Empat pcs label buram ditolak QC, qty bagus akhir 392 dari target PRO 400',
                 completed_at = '2026-12-14 10:30:00+07',
                 execution_notes = 'Inspeksi WO-QC selesai, qty bagus akhir 392 pcs siap PRO Result'
             WHERE pro_id = 12 AND wo_type = 'QC'"
        );
        $this->db->query(
            "UPDATE wo_qc_inspections
             SET qty_inspected = 398.0000, qty_good = 396.0000, qty_reject = 2.0000, qty_rework = 0,
                 sample_weight_min_g = 100.80, sample_weight_avg_g = 103.60,
                 variance_reason = 'Dua pcs segel kemasan tidak rapat'
             WHERE pro_id = 12 AND wo_type = 'L3'"
        );
        // Inspeksi WO-QC PRO 12 belum ada di seed lama karena sebelumnya
        // masih berjalan, tambahkan hasil akhirnya.
        $qcWo = $this->db->table('work_orders')->where('pro_id', 12)->where('wo_type', 'QC')->get()->getRowArray();
        if ($qcWo !== null) {
            $exists = $this->db->table('wo_qc_inspections')->where('work_order_id', (int) $qcWo['id'])->countAllResults();
            if ($exists === 0) {
                $maxId = (int) ($this->db->query('SELECT COALESCE(MAX(id), 0) AS m FROM wo_qc_inspections')->getRowArray()['m'] ?? 0);
                $this->db->table('wo_qc_inspections')->insert([
                    'id' => $maxId + 1,
                    'inspection_number' => 'QCI-202612-0099',
                    'pro_id' => 12,
                    'work_order_id' => (int) $qcWo['id'],
                    'wo_type' => 'QC',
                    'check_sequence' => 1,
                    'result_status' => 'LULUS',
                    'qty_inspected' => '396.0000',
                    'qty_good' => '392.0000',
                    'qty_reject' => '4.0000',
                    'qty_rework' => '0.0000',
                    'sample_weight_min_g' => '101.10',
                    'sample_weight_avg_g' => '104.20',
                    'variance_reason' => 'Empat pcs label buram ditolak QC',
                    'notes' => 'Label buram dipisahkan sebagai reject, sisanya lulus metal detector',
                    'inspector_id' => 7,
                    'inspected_at' => '2026-12-14 10:30:00+07',
                    'created_at' => '2026-12-14 10:30:00+07',
                    'updated_at' => '2026-12-14 10:30:00+07',
                ]);
            }
        }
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

    private function seedBatches(): void
    {
        $this->db->table('batches')->insertBatch([
            // Oktober 2026 RM (1-5)
            ['id' => 1, 'batch_number' => 'BTH-RM-202610-001', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-04-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            ['id' => 2, 'batch_number' => 'BTH-RM-202610-002', 'item_id' => 5, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-10-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            ['id' => 3, 'batch_number' => 'BTH-RM-202610-003', 'item_id' => 6, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-10-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            ['id' => 4, 'batch_number' => 'BTH-RM-202610-004', 'item_id' => 7, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-10-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            ['id' => 5, 'batch_number' => 'BTH-RM-202610-005', 'item_id' => 8, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-10-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            // Oktober 2026 FG (6-8)
            ['id' => 6, 'batch_number' => 'BTH-FG-202610-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-04-06', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-06 15:00:00+07', 'updated_at' => '2026-10-06 15:00:00+07'],
            ['id' => 7, 'batch_number' => 'BTH-FG-202610-002', 'item_id' => 2, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-04-12', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-12 15:00:00+07', 'updated_at' => '2026-10-12 15:00:00+07'],
            ['id' => 8, 'batch_number' => 'BTH-FG-202610-003', 'item_id' => 3, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-04-18', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-18 15:00:00+07', 'updated_at' => '2026-10-18 15:00:00+07'],
            // November 2026 RM (9-13)
            ['id' => 9, 'batch_number' => 'BTH-RM-202611-001', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-05-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-02 08:00:00+07', 'updated_at' => '2026-11-02 08:00:00+07'],
            ['id' => 10, 'batch_number' => 'BTH-RM-202611-002', 'item_id' => 5, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-11-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-02 08:00:00+07', 'updated_at' => '2026-11-02 08:00:00+07'],
            ['id' => 11, 'batch_number' => 'BTH-RM-202611-003', 'item_id' => 6, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-11-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-02 08:00:00+07', 'updated_at' => '2026-11-02 08:00:00+07'],
            ['id' => 12, 'batch_number' => 'BTH-RM-202611-004', 'item_id' => 7, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-11-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-02 08:00:00+07', 'updated_at' => '2026-11-02 08:00:00+07'],
            ['id' => 13, 'batch_number' => 'BTH-RM-202611-005', 'item_id' => 8, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-11-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-02 08:00:00+07', 'updated_at' => '2026-11-02 08:00:00+07'],
            // November 2026 FG & DEFECT (14-16)
            ['id' => 14, 'batch_number' => 'BTH-FG-202611-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-05-08', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-08 15:00:00+07', 'updated_at' => '2026-11-08 15:00:00+07'],
            ['id' => 15, 'batch_number' => 'BTH-DEF-202611-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-05-08', 'reject_disposition' => 'SIAP_JUAL_REJECT', 'created_at' => '2026-11-08 15:00:00+07', 'updated_at' => '2026-11-09 10:00:00+07'],
            ['id' => 16, 'batch_number' => 'BTH-FG-202611-002', 'item_id' => 2, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-05-15', 'reject_disposition' => 'NONE', 'created_at' => '2026-11-15 15:00:00+07', 'updated_at' => '2026-11-15 15:00:00+07'],
            // Desember 2026 RM: Near-Expiry (17: 2026-12-22) & Expired (18: 2026-12-10) & Fresh (19-21)
            ['id' => 17, 'batch_number' => 'BTH-RM-202612-001', 'item_id' => 4, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2026-12-22', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 18, 'batch_number' => 'BTH-RM-202612-002', 'item_id' => 6, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2026-12-10', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 19, 'batch_number' => 'BTH-RM-202612-003', 'item_id' => 5, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 20, 'batch_number' => 'BTH-RM-202612-004', 'item_id' => 7, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 21, 'batch_number' => 'BTH-RM-202612-005', 'item_id' => 8, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            // Desember 2026 FG & Return (22-24)
            ['id' => 22, 'batch_number' => 'BTH-FG-202612-001', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-04', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-04 15:00:00+07', 'updated_at' => '2026-12-04 15:00:00+07'],
            ['id' => 23, 'batch_number' => 'BTH-RET-202612-001', 'item_id' => 1, 'source_type' => 'RETURN_RECEIPT', 'expired_date' => '2027-06-04', 'reject_disposition' => 'SIAP_JUAL_REJECT', 'created_at' => '2026-12-06 10:00:00+07', 'updated_at' => '2026-12-06 15:00:00+07'],
            ['id' => 24, 'batch_number' => 'BTH-FG-202612-002', 'item_id' => 1, 'source_type' => 'IR_RECEIPT', 'expired_date' => '2027-06-08', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-08 15:00:00+07', 'updated_at' => '2026-12-08 15:00:00+07'],
            ['id' => 25, 'batch_number' => 'BTH-QC-202612-001', 'item_id' => 12, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            // Tambahan Batch QC Consumable & RM Bumbu baru (26-30)
            ['id' => 26, 'batch_number' => 'BTH-QC-202610-001', 'item_id' => 12, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-10-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            ['id' => 27, 'batch_number' => 'BTH-QC-202610-002', 'item_id' => 13, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-10-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-10-02 08:00:00+07', 'updated_at' => '2026-10-02 08:00:00+07'],
            ['id' => 28, 'batch_number' => 'BTH-RM-202612-006', 'item_id' => 25, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 29, 'batch_number' => 'BTH-QC-202612-002', 'item_id' => 13, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 30, 'batch_number' => 'BTH-QC-202612-003', 'item_id' => 32, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2028-12-01', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-01 08:00:00+07', 'updated_at' => '2026-12-01 08:00:00+07'],
            ['id' => 31, 'batch_number' => 'BTH-RM-202612-007', 'item_id' => 6, 'source_type' => 'RECEIVING_RM', 'expired_date' => '2027-12-15', 'reject_disposition' => 'NONE', 'created_at' => '2026-12-05 09:00:00+07', 'updated_at' => '2026-12-05 09:00:00+07'],
        ]);
    }

    private function seedRmReceivings(): void
    {
        $this->db->table('rm_receivings')->insertBatch([
            ['id' => 1, 'receiving_number' => 'RCV-202610-0001', 'supplier_type' => 'PERUSAHAAN', 'supplier_doc_ref' => 'SJ-SUP-20261002', 'receipt_date' => '2026-10-02', 'warehouse_id' => 1, 'notes' => 'Penerimaan bahan baku awal Oktober 2026', 'idempotency_key' => 'idem-rcv-202610-01', 'created_by' => 6, 'created_at' => '2026-10-02 08:30:00+07'],
            ['id' => 2, 'receiving_number' => 'RCV-202611-0001', 'supplier_type' => 'PERUSAHAAN', 'supplier_doc_ref' => 'SJ-SUP-20261102', 'receipt_date' => '2026-11-02', 'warehouse_id' => 1, 'notes' => 'Penerimaan bahan baku November 2026', 'idempotency_key' => 'idem-rcv-202611-01', 'created_by' => 6, 'created_at' => '2026-11-02 08:30:00+07'],
            ['id' => 3, 'receiving_number' => 'RCV-202612-0001', 'supplier_type' => 'PERUSAHAAN', 'supplier_doc_ref' => 'SJ-SUP-20261201', 'receipt_date' => '2026-12-01', 'warehouse_id' => 1, 'notes' => 'Penerimaan bahan baku Desember 2026 (termasuk batch near-expiry & short-expiry)', 'idempotency_key' => 'idem-rcv-202612-01', 'created_by' => 6, 'created_at' => '2026-12-01 08:30:00+07'],
            ['id' => 4, 'receiving_number' => 'RCV-202612-0002', 'supplier_type' => 'UMKM', 'supplier_doc_ref' => null, 'receipt_date' => '2026-12-05', 'warehouse_id' => 1, 'notes' => 'Pembelian bahan tambahan dari UMKM / Toko Kelontong tanpa surat jalan', 'idempotency_key' => 'idem-rcv-202612-02', 'created_by' => 6, 'created_at' => '2026-12-05 09:00:00+07'],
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
            ['id' => 1, 'so_number' => 'SO-202610-0001', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-10-03', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '8960000.00', 'total_discount_amount' => '168000.00', 'net_amount' => '8792000.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-10-03 10:00:00+07', 'created_at' => '2026-10-03 09:00:00+07', 'updated_at' => '2026-10-08 14:00:00+07'],
            ['id' => 2, 'so_number' => 'SO-202610-0002', 'so_type' => 'REGULER', 'customer_id' => 2, 'so_date' => '2026-10-09', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '9184000.00', 'total_discount_amount' => '172200.00', 'net_amount' => '9011800.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-10-09 10:00:00+07', 'created_at' => '2026-10-09 09:00:00+07', 'updated_at' => '2026-10-14 14:00:00+07'],
            ['id' => 3, 'so_number' => 'SO-202610-0003', 'so_type' => 'REGULER', 'customer_id' => 3, 'so_date' => '2026-10-15', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '4760000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4760000.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-10-15 10:00:00+07', 'created_at' => '2026-10-15 09:00:00+07', 'updated_at' => '2026-10-20 14:00:00+07'],
            // Nov
            ['id' => 4, 'so_number' => 'SO-202611-0001', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-11-03', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '7168000.00', 'total_discount_amount' => '78400.00', 'net_amount' => '7089600.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-11-03 10:00:00+07', 'created_at' => '2026-11-03 09:00:00+07', 'updated_at' => '2026-11-10 14:00:00+07'],
            ['id' => 5, 'so_number' => 'SO-202611-0002', 'so_type' => 'REGULER', 'customer_id' => 4, 'so_date' => '2026-11-03', 'status' => 'Partially Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '4032000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4032000.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-11-03 11:00:00+07', 'created_at' => '2026-11-03 10:15:00+07', 'updated_at' => '2026-11-11 14:00:00+07'],
            ['id' => 6, 'so_number' => 'SO-202611-0003', 'so_type' => 'REGULER', 'customer_id' => 2, 'so_date' => '2026-11-12', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '4592000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4592000.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-11-12 10:00:00+07', 'created_at' => '2026-11-12 09:00:00+07', 'updated_at' => '2026-11-17 14:00:00+07'],
            ['id' => 7, 'so_number' => 'SO-REJ-202611-0001', 'so_type' => 'REJECT', 'customer_id' => 5, 'so_date' => '2026-11-10', 'status' => 'Fully Delivered', 'hpp_zone' => null, 'gross_amount' => '140000.00', 'total_discount_amount' => '0.00', 'net_amount' => '140000.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-11-10 11:00:00+07', 'created_at' => '2026-11-10 10:00:00+07', 'updated_at' => '2026-11-11 16:00:00+07'],
            // Des
            ['id' => 8, 'so_number' => 'SO-202612-0001', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-12-02', 'status' => 'Fully Delivered', 'hpp_zone' => 'AMAN', 'gross_amount' => '4480000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4480000.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-02 10:00:00+07', 'created_at' => '2026-12-02 09:00:00+07', 'updated_at' => '2026-12-09 14:00:00+07'],
            ['id' => 9, 'so_number' => 'SO-202612-0002', 'so_type' => 'REGULER', 'customer_id' => 3, 'so_date' => '2026-12-10', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '7347200.00', 'total_discount_amount' => '80360.00', 'net_amount' => '7266840.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-10 11:00:00+07', 'created_at' => '2026-12-10 09:30:00+07', 'updated_at' => '2026-12-10 11:00:00+07'],
            ['id' => 10, 'so_number' => 'SO-202612-0003', 'so_type' => 'REGULER', 'customer_id' => 4, 'so_date' => '2026-12-12', 'status' => 'Pending Approval', 'hpp_zone' => 'PERINGATAN', 'gross_amount' => '28560000.00', 'total_discount_amount' => '4284000.00', 'net_amount' => '24276000.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => null, 'approved_at' => null, 'created_at' => '2026-12-12 10:00:00+07', 'updated_at' => '2026-12-12 10:05:00+07'],
            // SO Approved untuk PRO aktif baru (11-14)
            ['id' => 11, 'so_number' => 'SO-202612-0004', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-12-11', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '5376000.00', 'total_discount_amount' => '0.00', 'net_amount' => '5376000.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-11 11:00:00+07', 'created_at' => '2026-12-11 09:00:00+07', 'updated_at' => '2026-12-11 11:00:00+07'],
            ['id' => 12, 'so_number' => 'SO-202612-0005', 'so_type' => 'REGULER', 'customer_id' => 2, 'so_date' => '2026-12-12', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '4760000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4760000.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-12 11:00:00+07', 'created_at' => '2026-12-12 09:00:00+07', 'updated_at' => '2026-12-12 11:00:00+07'],
            ['id' => 13, 'so_number' => 'SO-202612-0006', 'so_type' => 'REGULER', 'customer_id' => 3, 'so_date' => '2026-12-12', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '9296000.00', 'total_discount_amount' => '174300.00', 'net_amount' => '9121700.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-12 14:00:00+07', 'created_at' => '2026-12-12 12:30:00+07', 'updated_at' => '2026-12-12 14:00:00+07'],
            ['id' => 14, 'so_number' => 'SO-202612-0007', 'so_type' => 'REGULER', 'customer_id' => 4, 'so_date' => '2026-12-13', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '4480000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4480000.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-13 09:30:00+07', 'created_at' => '2026-12-13 08:30:00+07', 'updated_at' => '2026-12-13 09:30:00+07'],
            // 3 SO Approved BERSIH (belum dialokasikan ke PRO manapun) untuk demo Buat PRO Tunggal/Konsolidasi (15-17)
            ['id' => 15, 'so_number' => 'SO-202612-0008', 'so_type' => 'REGULER', 'customer_id' => 1, 'so_date' => '2026-12-14', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '4480000.00', 'total_discount_amount' => '0.00', 'net_amount' => '4480000.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-14 10:00:00+07', 'created_at' => '2026-12-14 09:00:00+07', 'updated_at' => '2026-12-14 10:00:00+07'],
            ['id' => 16, 'so_number' => 'SO-202612-0009', 'so_type' => 'REGULER', 'customer_id' => 2, 'so_date' => '2026-12-14', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '3584000.00', 'total_discount_amount' => '0.00', 'net_amount' => '3584000.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-14 11:00:00+07', 'created_at' => '2026-12-14 10:15:00+07', 'updated_at' => '2026-12-14 11:00:00+07'],
            ['id' => 17, 'so_number' => 'SO-202612-0010', 'so_type' => 'REGULER', 'customer_id' => 3, 'so_date' => '2026-12-15', 'status' => 'Approved', 'hpp_zone' => 'AMAN', 'gross_amount' => '5510400.00', 'total_discount_amount' => '0.00', 'net_amount' => '5510400.00', 'revision_notes' => null, 'created_by' => 2, 'approved_by' => 3, 'approved_at' => '2026-12-15 09:30:00+07', 'created_at' => '2026-12-15 08:30:00+07', 'updated_at' => '2026-12-15 09:30:00+07'],
        ]);

        $this->db->table('sales_order_items')->insertBatch([
            ['id' => 1, 'sales_order_id' => 1, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '20.0000', 'qty_ordered_base' => '800.0000', 'qty_delivered' => '20.0000', 'qty_delivered_base' => '800.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '168000.00', 'net_unit_price' => '439600.00', 'subtotal_net' => '8792000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 2, 'sales_order_id' => 2, 'item_id' => 2, 'unit_id' => 5, 'conversion_factor_snapshot' => '800.0000', 'qty_ordered' => '1.0000', 'qty_ordered_base' => '800.0000', 'qty_delivered' => '1.0000', 'qty_delivered_base' => '800.0000', 'base_unit_price' => '9184000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '172200.00', 'net_unit_price' => '9011800.00', 'subtotal_net' => '9011800.00', 'estimated_hpp_unit_snapshot' => '6560000.00', 'floor_price_snapshot' => '7544000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 2, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 3, 'sales_order_id' => 3, 'item_id' => 3, 'unit_id' => 2, 'conversion_factor_snapshot' => '10.0000', 'qty_ordered' => '40.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '40.0000', 'qty_delivered_base' => '400.0000', 'base_unit_price' => '119000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '119000.00', 'subtotal_net' => '4760000.00', 'estimated_hpp_unit_snapshot' => '85000.00', 'floor_price_snapshot' => '97750.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 3, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 4, 'sales_order_id' => 4, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '16.0000', 'qty_ordered_base' => '640.0000', 'qty_delivered' => '16.0000', 'qty_delivered_base' => '640.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '78400.00', 'net_unit_price' => '443100.00', 'subtotal_net' => '7089600.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 5, 'sales_order_id' => 5, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '9.0000', 'qty_ordered_base' => '360.0000', 'qty_delivered' => '8.0000', 'qty_delivered_base' => '320.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '4032000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 6, 'sales_order_id' => 6, 'item_id' => 2, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '10.0000', 'qty_delivered_base' => '400.0000', 'base_unit_price' => '459200.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '459200.00', 'subtotal_net' => '4592000.00', 'estimated_hpp_unit_snapshot' => '328000.00', 'floor_price_snapshot' => '377200.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 2, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 7, 'sales_order_id' => 7, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '1.0000', 'qty_ordered_base' => '40.0000', 'qty_delivered' => '1.0000', 'qty_delivered_base' => '40.0000', 'base_unit_price' => '140000.00', 'standard_margin_pct_snapshot' => null, 'tiered_discount_amount' => '0.00', 'net_unit_price' => '140000.00', 'subtotal_net' => '140000.00', 'estimated_hpp_unit_snapshot' => null, 'floor_price_snapshot' => null, 'hpp_zone' => null, 'selling_price_id' => null, 'discount_scheme_id' => null, 'reject_price_scheme_id' => 1],
            ['id' => 8, 'sales_order_id' => 8, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '10.0000', 'qty_delivered_base' => '400.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '4480000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 9, 'sales_order_id' => 9, 'item_id' => 2, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '16.0000', 'qty_ordered_base' => '640.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '459200.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '80360.00', 'net_unit_price' => '454177.50', 'subtotal_net' => '7266840.00', 'estimated_hpp_unit_snapshot' => '328000.00', 'floor_price_snapshot' => '377200.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 2, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 10, 'sales_order_id' => 10, 'item_id' => 3, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '60.0000', 'qty_ordered_base' => '2400.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '476000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '4284000.00', 'net_unit_price' => '404600.00', 'subtotal_net' => '24276000.00', 'estimated_hpp_unit_snapshot' => '340000.00', 'floor_price_snapshot' => '391000.00', 'hpp_zone' => 'PERINGATAN', 'selling_price_id' => 3, 'discount_scheme_id' => 2, 'reject_price_scheme_id' => null],
            ['id' => 11, 'sales_order_id' => 11, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '12.0000', 'qty_ordered_base' => '480.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '5376000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 12, 'sales_order_id' => 12, 'item_id' => 3, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '476000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '476000.00', 'subtotal_net' => '4760000.00', 'estimated_hpp_unit_snapshot' => '340000.00', 'floor_price_snapshot' => '391000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 3, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 13, 'sales_order_id' => 13, 'item_id' => 14, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '20.0000', 'qty_ordered_base' => '800.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '464800.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '174300.00', 'net_unit_price' => '456085.00', 'subtotal_net' => '9121700.00', 'estimated_hpp_unit_snapshot' => '332000.00', 'floor_price_snapshot' => '381800.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 4, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 14, 'sales_order_id' => 14, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '4480000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 15, 'sales_order_id' => 15, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '10.0000', 'qty_ordered_base' => '400.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '4480000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 16, 'sales_order_id' => 16, 'item_id' => 1, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '8.0000', 'qty_ordered_base' => '320.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '448000.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '448000.00', 'subtotal_net' => '3584000.00', 'estimated_hpp_unit_snapshot' => '320000.00', 'floor_price_snapshot' => '368000.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 1, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
            ['id' => 17, 'sales_order_id' => 17, 'item_id' => 2, 'unit_id' => 3, 'conversion_factor_snapshot' => '40.0000', 'qty_ordered' => '12.0000', 'qty_ordered_base' => '480.0000', 'qty_delivered' => '0.0000', 'qty_delivered_base' => '0.0000', 'base_unit_price' => '459200.00', 'standard_margin_pct_snapshot' => '40.00', 'tiered_discount_amount' => '0.00', 'net_unit_price' => '459200.00', 'subtotal_net' => '5510400.00', 'estimated_hpp_unit_snapshot' => '328000.00', 'floor_price_snapshot' => '377200.00', 'hpp_zone' => 'AMAN', 'selling_price_id' => 2, 'discount_scheme_id' => 1, 'reject_price_scheme_id' => null],
        ]);
    }

    private function seedProductionAndWorkOrders(): void
    {
        $this->db->table('production_orders')->insertBatch([
            // Okt: PRO 1 (FG1 800, leftover 5kg=80k), PRO 2 (FG2 800, pakai leftover 5kg), PRO 3 (FG3 400)
            ['id' => 1, 'pro_number' => 'PRO-202610-0001', 'pro_type' => 'TUNGGAL', 'item_fg_id' => 1, 'bom_header_id' => 1, 'qty_target' => '800.0000', 'status' => 'Completed', 'total_hpp_material' => '5600000.00', 'total_hpp_overhead' => '800000.00', 'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '80000.00', 'total_hpp' => '6320000.00', 'hpp_per_unit' => '7900.00', 'created_by' => 5, 'created_at' => '2026-10-03 11:00:00+07', 'updated_at' => '2026-10-06 14:00:00+07'],
            ['id' => 2, 'pro_number' => 'PRO-202610-0002', 'pro_type' => 'TUNGGAL', 'item_fg_id' => 2, 'bom_header_id' => 2, 'qty_target' => '800.0000', 'status' => 'Completed', 'total_hpp_material' => '5760000.00', 'total_hpp_overhead' => '800000.00', 'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '0.00', 'total_hpp' => '6560000.00', 'hpp_per_unit' => '8200.00', 'created_by' => 5, 'created_at' => '2026-10-09 11:00:00+07', 'updated_at' => '2026-10-12 14:00:00+07'],
            ['id' => 3, 'pro_number' => 'PRO-202610-0003', 'pro_type' => 'TUNGGAL', 'item_fg_id' => 3, 'bom_header_id' => 3, 'qty_target' => '400.0000', 'status' => 'Completed', 'total_hpp_material' => '3000000.00', 'total_hpp_overhead' => '400000.00', 'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '0.00', 'total_hpp' => '3400000.00', 'hpp_per_unit' => '8500.00', 'created_by' => 5, 'created_at' => '2026-10-15 11:00:00+07', 'updated_at' => '2026-10-18 14:00:00+07'],
            // Nov: PRO 4 (KONSOLIDASI SO-4 & SO-5, 1000 PCS, SPBB Lanjutan 5kg=80k), PRO 5 (FG2 400)
            ['id' => 4, 'pro_number' => 'PRO-202611-0001', 'pro_type' => 'KONSOLIDASI', 'item_fg_id' => 1, 'bom_header_id' => 1, 'qty_target' => '1000.0000', 'status' => 'Completed', 'total_hpp_material' => '7000000.00', 'total_hpp_overhead' => '1000000.00', 'total_hpp_spbb_lanjutan' => '80000.00', 'total_hpp_leftover_deduction' => '0.00', 'total_hpp' => '8080000.00', 'hpp_per_unit' => '8080.00', 'created_by' => 5, 'created_at' => '2026-11-03 13:00:00+07', 'updated_at' => '2026-11-08 14:00:00+07'],
            ['id' => 5, 'pro_number' => 'PRO-202611-0002', 'pro_type' => 'TUNGGAL', 'item_fg_id' => 2, 'bom_header_id' => 2, 'qty_target' => '400.0000', 'status' => 'Completed', 'total_hpp_material' => '2880000.00', 'total_hpp_overhead' => '400000.00', 'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '0.00', 'total_hpp' => '3280000.00', 'hpp_per_unit' => '8200.00', 'created_by' => 5, 'created_at' => '2026-11-12 11:00:00+07', 'updated_at' => '2026-11-15 14:00:00+07'],
            // Des: PRO 6 (FG1 400), PRO 7 (TAMBAHAN_RETUR FG1 20), PRO 8..12 (In Progress mencakup seluruh status WO)
            ['id' => 6, 'pro_number' => 'PRO-202612-0001', 'pro_type' => 'TUNGGAL', 'item_fg_id' => 1, 'bom_header_id' => 4, 'qty_target' => '400.0000', 'status' => 'Completed', 'total_hpp_material' => '2800000.00', 'total_hpp_overhead' => '400000.00', 'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '0.00', 'total_hpp' => '3200000.00', 'hpp_per_unit' => '8000.00', 'created_by' => 5, 'created_at' => '2026-12-02 11:00:00+07', 'updated_at' => '2026-12-04 14:00:00+07'],
            ['id' => 7, 'pro_number' => 'PRO-202612-0002', 'pro_type' => 'TAMBAHAN_RETUR', 'item_fg_id' => 1, 'bom_header_id' => 4, 'qty_target' => '20.0000', 'status' => 'Completed', 'total_hpp_material' => '140000.00', 'total_hpp_overhead' => '20000.00', 'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '0.00', 'total_hpp' => '160000.00', 'hpp_per_unit' => '8000.00', 'created_by' => 5, 'created_at' => '2026-12-07 08:00:00+07', 'updated_at' => '2026-12-08 14:00:00+07'],
            ['id' => 8, 'pro_number' => 'PRO-202612-0003', 'pro_type' => 'TUNGGAL', 'item_fg_id' => 2, 'bom_header_id' => 5, 'qty_target' => '640.0000', 'status' => 'In Progress', 'total_hpp_material' => '4608000.00', 'total_hpp_overhead' => '640000.00', 'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '0.00', 'total_hpp' => '5248000.00', 'hpp_per_unit' => '8200.00', 'created_by' => 5, 'created_at' => '2026-12-10 13:00:00+07', 'updated_at' => '2026-12-12 14:00:00+07'],
            ['id' => 9, 'pro_number' => 'PRO-202612-0004', 'pro_type' => 'TUNGGAL', 'item_fg_id' => 1, 'bom_header_id' => 4, 'qty_target' => '480.0000', 'status' => 'In Progress', 'total_hpp_material' => '3360000.00', 'total_hpp_overhead' => '480000.00', 'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '0.00', 'total_hpp' => '3840000.00', 'hpp_per_unit' => '8000.00', 'created_by' => 5, 'created_at' => '2026-12-11 13:00:00+07', 'updated_at' => '2026-12-13 15:30:00+07'],
            ['id' => 10, 'pro_number' => 'PRO-202612-0005', 'pro_type' => 'TUNGGAL', 'item_fg_id' => 3, 'bom_header_id' => 6, 'qty_target' => '400.0000', 'status' => 'In Progress', 'total_hpp_material' => '3000000.00', 'total_hpp_overhead' => '400000.00', 'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '0.00', 'total_hpp' => '3400000.00', 'hpp_per_unit' => '8500.00', 'created_by' => 5, 'created_at' => '2026-12-12 13:00:00+07', 'updated_at' => '2026-12-14 08:00:00+07'],
            ['id' => 11, 'pro_number' => 'PRO-202612-0006', 'pro_type' => 'TUNGGAL', 'item_fg_id' => 14, 'bom_header_id' => 8, 'qty_target' => '800.0000', 'status' => 'In Progress', 'total_hpp_material' => '5840000.00', 'total_hpp_overhead' => '800000.00', 'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '0.00', 'total_hpp' => '6640000.00', 'hpp_per_unit' => '8300.00', 'created_by' => 5, 'created_at' => '2026-12-12 15:00:00+07', 'updated_at' => '2026-12-14 09:00:00+07'],
            ['id' => 12, 'pro_number' => 'PRO-202612-0007', 'pro_type' => 'TUNGGAL', 'item_fg_id' => 1, 'bom_header_id' => 4, 'qty_target' => '400.0000', 'status' => 'In Progress', 'total_hpp_material' => '2800000.00', 'total_hpp_overhead' => '400000.00', 'total_hpp_spbb_lanjutan' => '0.00', 'total_hpp_leftover_deduction' => '0.00', 'total_hpp' => '3200000.00', 'hpp_per_unit' => '8000.00', 'created_by' => 5, 'created_at' => '2026-12-13 10:00:00+07', 'updated_at' => '2026-12-14 09:00:00+07'],
        ]);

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
        ]);

        // Work Orders (4 WOs per PRO = 48 WOs)
        $proMeta = [
            1  => ['PRO-202610-0001', 1, 800, '2026-10-04', 'Completed', 'LULUS'],
            2  => ['PRO-202610-0002', 2, 800, '2026-10-10', 'Completed', 'LULUS'],
            3  => ['PRO-202610-0003', 3, 400, '2026-10-16', 'Completed', 'LULUS'],
            4  => ['PRO-202611-0001', 1, 1000, '2026-11-04', 'Completed', 'LULUS'],
            5  => ['PRO-202611-0002', 2, 400, '2026-11-13', 'Completed', 'LULUS'],
            6  => ['PRO-202612-0001', 1, 400, '2026-12-03', 'Completed', 'LULUS'],
            7  => ['PRO-202612-0002', 1, 20, '2026-12-07', 'Completed', 'LULUS'],
            8  => ['PRO-202612-0003', 2, 640, '2026-12-11', 'In Progress', 'PENDING'],
            9  => ['PRO-202612-0004', 1, 480, '2026-12-12', 'In Progress', 'PENDING'],
            10 => ['PRO-202612-0005', 3, 400, '2026-12-13', 'In Progress', 'PENDING'],
            11 => ['PRO-202612-0006', 14, 800, '2026-12-13', 'In Progress', 'PENDING'],
            12 => ['PRO-202612-0007', 1, 400, '2026-12-13', 'In Progress', 'PENDING'],
        ];

        $bomCosts = [
            // fgId => [l1RmUnit, l1OhUnit, l2RmUnit, l2OhUnit, l3RmUnit, l3OhUnit]
            1  => [5000, 500, 1000, 300, 1000, 200],
            2  => [5000, 500, 1200, 300, 1000, 200],
            3  => [5000, 500, 1500, 300, 1000, 200],
            14 => [5000, 500, 1300, 300, 1000, 200],
        ];

        $woRows   = [];
        $snapRows = [];
        $woId     = 1;
        $snapId   = 1;

        // Running utility meter counters for JASA items
        $meterElectric = 1000.0;
        $meterWater    = 300.0;
        $meterGas      = 50.0;

        foreach ($proMeta as $proId => [$proNum, $fgId, $qty, $baseDate, $proStatus, $finalQc]) {
            [$l1Rm, $l1Oh, $l2Rm, $l2Oh, $l3Rm, $l3Oh] = $bomCosts[$fgId];
            $numPart = substr($proNum, 4); // YYYYMM-XXXX

            $levels = [
                ['L1', 'Penggorengan', $l1Rm, $l1Oh, '08:00:00', '08:30:00', '11:30:00'],
                ['L2', 'Pembumbuan', $l2Rm, $l2Oh, '12:30:00', '13:00:00', '15:00:00'],
                ['L3', 'Pengemasan', $l3Rm, $l3Oh, '15:30:00', '16:00:00', '18:00:00'],
                ['QC', 'Inspeksi Mutu', 0, 0, '08:00:00', '08:30:00', '09:30:00'],
            ];

            foreach ($levels as $idx => [$type, $lvlName, $rmRate, $ohRate, $relT, $startT, $endT]) {
                $status    = 'Completed';
                $qcStatus  = 'LULUS';
                $qtyOut    = $qty;
                $woDate    = $type === 'QC' ? \App\Libraries\AppClock::parseWib($baseDate)->modify('+1 day')->format('Y-m-d') : $baseDate;
                $relAt     = "{$woDate} {$relT}+07";
                $startAt   = "{$woDate} {$startT}+07";
                $endAt     = "{$woDate} {$endT}+07";
                $relBy     = 5;
                $execNotes = null;

                if ($type === 'QC' && $proId <= 7) {
                    $execNotes = $proId === 6
                        ? 'Label batch sempat buram pada inspeksi awal, sudah cetak ulang dan lulus metal detector'
                        : 'Inspeksi label kemasan, kode batch, dan uji metal detector selesai lulus';
                }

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
                        // Dirilis lebih awal untuk persiapan bahan dan SPBB.
                        // WO-QC tetap Menunggu L3 Pengemasan sampai L3 lulus.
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
                        // Dirilis lebih awal untuk persiapan bahan dan SPBB.
                        // WO-QC tetap Menunggu L3 Pengemasan sampai L3 lulus.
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
                        // Dirilis lebih awal untuk persiapan bahan dan SPBB.
                        // WO-QC tetap Menunggu L3 Pengemasan sampai L3 lulus.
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
                        $execNotes = 'Pending Material: stok RM-BMB-KJU aktif di WH-RM hanya 6 kg, kurang 10 kg dari kebutuhan 16 kg';
                    } else {
                        // Dirilis lebih awal untuk persiapan bahan dan SPBB.
                        // WO-QC tetap Menunggu L3 Pengemasan sampai L3 lulus.
                        $status   = 'Released';
                        $qcStatus = 'PENDING';
                        $qtyOut   = 0;
                        $startAt  = null;
                        $endAt    = null;
                    }
                } elseif ($proId === 12) {
                    if ($type === 'QC') {
                        $status    = 'In Progress';
                        $qcStatus  = 'PENDING';
                        $qtyOut    = 0;
                        $relAt     = '2026-12-14 08:30:00+07';
                        $startAt   = '2026-12-14 09:00:00+07';
                        $endAt     = null;
                        $execNotes = 'Sedang berlangsung pengecekan kode batch, label kemasan, dan uji metal detector untuk 400 PCS';
                    }
                }

                $matSnap = $rmRate * $qty;
                $ohSnap  = $ohRate * $qty;
                $lvlTot  = $matSnap + $ohSnap;

                $isWipKg    = in_array($type, ['L1', 'L2'], true);
                $woUom      = $isWipKg ? 'KG' : 'PCS';
                $woOutName  = match ($type) {
                    'L1'    => 'WIP-L1 Keripik Kentang Tawar',
                    'L2'    => 'WIP-L2 Keripik Kentang Berbumbu',
                    default => null,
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
                    'overhead_rate_snapshot' => number_format($ohRate, 2, '.', ''),
                    'hpp_material_snapshot'  => number_format($matSnap, 2, '.', ''),
                    'hpp_overhead_snapshot'  => number_format($ohSnap, 2, '.', ''),
                    'hpp_level_total'        => number_format($lvlTot, 2, '.', ''),
                    'started_at'             => $startAt,
                    'completed_at'           => $endAt,
                    'operator_name'          => $type === 'QC' ? 'Rina QC' : 'Budi Produksi',
                    'execution_notes'        => $execNotes,
                    'released_by'            => $relBy,
                    'released_at'            => $relAt,
                    'created_at'             => "{$baseDate} 07:30:00+07",
                    'updated_at'             => $endAt ?? $startAt ?? $relAt ?? "{$baseDate} 07:30:00+07",
                ];

                $isDoneL1ToL3 = ($status === 'Completed' && $qcStatus === 'LULUS');

                // Build wo_bom_snapshots for L1, L2, L3, and QC
                if ($type === 'L1') {
                    // Kentang (4)
                    $qtyReqKtg = 0.25 * $qty;
                    $fromProd  = ($proId === 2) ? 5.0 : 0.0;
                    $leftover  = ($proId === 1) ? 5.0 : 0.0;
                    $spbbExtra = ($proId === 4) ? 5.0 : 0.0;
                    $consumed  = $qtyReqKtg + $spbbExtra - $leftover;
                    $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => 4, 'item_type_snapshot' => 'RM', 'item_standard_cost_id' => 1, 'qty_per_unit_snapshot' => '0.2500', 'qty_required' => number_format($qtyReqKtg, 4, '.', ''), 'qty_from_wh_prod' => number_format($fromProd, 4, '.', ''), 'qty_leftover' => number_format($leftover, 4, '.', ''), 'meter_start' => null, 'meter_end' => null, 'qty_consumed' => number_format($consumed, 4, '.', ''), 'standard_cost_snapshot' => '16000.00', 'subtotal_cost' => number_format($qtyReqKtg * 16000, 2, '.', '')];
                    // Minyak (5)
                    $qtyReqMyk = 0.05 * $qty;
                    $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => 5, 'item_type_snapshot' => 'RM', 'item_standard_cost_id' => 2, 'qty_per_unit_snapshot' => '0.0500', 'qty_required' => number_format($qtyReqMyk, 4, '.', ''), 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => null, 'meter_end' => null, 'qty_consumed' => number_format($qtyReqMyk, 4, '.', ''), 'standard_cost_snapshot' => '20000.00', 'subtotal_cost' => number_format($qtyReqMyk * 20000, 2, '.', '')];
                    // JASA: Listrik (9), Air (10), Gas (11)
                    $useElec = 0.05 * $qty;
                    $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => 9, 'item_type_snapshot' => 'JASA', 'item_standard_cost_id' => 6, 'qty_per_unit_snapshot' => '0.0500', 'qty_required' => number_format($useElec, 4, '.', ''), 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => number_format($meterElectric, 4, '.', ''), 'meter_end' => number_format($meterElectric + $useElec, 4, '.', ''), 'qty_consumed' => number_format($useElec, 4, '.', ''), 'standard_cost_snapshot' => '2000.00', 'subtotal_cost' => number_format($useElec * 2000, 2, '.', '')];
                    $meterElectric += $useElec;

                    $useWater = 0.01 * $qty;
                    $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => 10, 'item_type_snapshot' => 'JASA', 'item_standard_cost_id' => 7, 'qty_per_unit_snapshot' => '0.0100', 'qty_required' => number_format($useWater, 4, '.', ''), 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => number_format($meterWater, 4, '.', ''), 'meter_end' => number_format($meterWater + $useWater, 4, '.', ''), 'qty_consumed' => number_format($useWater, 4, '.', ''), 'standard_cost_snapshot' => '10000.00', 'subtotal_cost' => number_format($useWater * 10000, 2, '.', '')];
                    $meterWater += $useWater;

                    $useGas = 0.015 * $qty;
                    $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => 11, 'item_type_snapshot' => 'JASA', 'item_standard_cost_id' => 8, 'qty_per_unit_snapshot' => '0.0150', 'qty_required' => number_format($useGas, 4, '.', ''), 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => number_format($meterGas, 4, '.', ''), 'meter_end' => number_format($meterGas + $useGas, 4, '.', ''), 'qty_consumed' => number_format($useGas, 4, '.', ''), 'standard_cost_snapshot' => '20000.00', 'subtotal_cost' => number_format($useGas * 20000, 2, '.', '')];
                    $meterGas += $useGas;
                } elseif ($type === 'L2') {
                    if ($fgId === 1) {
                        $bmbItem = 6;
                        $bmbCostId = 3;
                        $bmbCost = 50000;
                        $bmbPerUnit = 0.02;
                    } elseif ($fgId === 14) {
                        $bmbItem = 25;
                        $bmbCostId = 12;
                        $bmbCost = 65000;
                        $bmbPerUnit = 0.02;
                    } else {
                        $bmbItem = 7;
                        $bmbCostId = 4;
                        $bmbCost = 60000;
                        $bmbPerUnit = $fgId === 3 ? 0.025 : 0.02;
                    }
                    $qtyReqBmb  = $bmbPerUnit * $qty;
                    $qtyConsBmb = $isDoneL1ToL3 ? $qtyReqBmb : 0.0;
                    $qtyConsJsa = $isDoneL1ToL3 ? 0.15 * $qty : 0.0;
                    if ($isDoneL1ToL3) {
                        $l2ElecStart = number_format($meterElectric, 4, '.', '');
                        $l2ElecEnd   = number_format($meterElectric + $qtyConsJsa, 4, '.', '');
                        $meterElectric += $qtyConsJsa;
                    } elseif (in_array($status, ['In Progress', 'Rework'], true)) {
                        $l2ElecStart = number_format($meterElectric, 4, '.', '');
                        $l2ElecEnd   = null;
                    } else {
                        $l2ElecStart = null;
                        $l2ElecEnd   = null;
                    }
                    $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => $bmbItem, 'item_type_snapshot' => 'RM', 'item_standard_cost_id' => $bmbCostId, 'qty_per_unit_snapshot' => number_format($bmbPerUnit, 4, '.', ''), 'qty_required' => number_format($qtyReqBmb, 4, '.', ''), 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => null, 'meter_end' => null, 'qty_consumed' => number_format($qtyConsBmb, 4, '.', ''), 'standard_cost_snapshot' => number_format($bmbCost, 2, '.', ''), 'subtotal_cost' => number_format($qtyReqBmb * $bmbCost, 2, '.', '')];
                    $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => 9, 'item_type_snapshot' => 'JASA', 'item_standard_cost_id' => 6, 'qty_per_unit_snapshot' => '0.1500', 'qty_required' => number_format(0.15 * $qty, 4, '.', ''), 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => $l2ElecStart, 'meter_end' => $l2ElecEnd, 'qty_consumed' => number_format($qtyConsJsa, 4, '.', ''), 'standard_cost_snapshot' => '2000.00', 'subtotal_cost' => number_format(0.15 * $qty * 2000, 2, '.', '')];
                } elseif ($type === 'L3') {
                    $qtyReqKms  = 1.0 * $qty;
                    $qtyConsKms = $isDoneL1ToL3 ? $qtyReqKms : 0.0;
                    $qtyConsJsa = $isDoneL1ToL3 ? 0.10 * $qty : 0.0;
                    if ($isDoneL1ToL3) {
                        $l3ElecStart = number_format($meterElectric, 4, '.', '');
                        $l3ElecEnd   = number_format($meterElectric + $qtyConsJsa, 4, '.', '');
                        $meterElectric += $qtyConsJsa;
                        $l3WaterMeter = number_format($meterWater, 4, '.', '');
                        $l3GasMeter   = number_format($meterGas, 4, '.', '');
                    } else {
                        $l3ElecStart  = null;
                        $l3ElecEnd    = null;
                        $l3WaterMeter = null;
                        $l3GasMeter   = null;
                    }
                    $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => 8, 'item_type_snapshot' => 'RM', 'item_standard_cost_id' => 5, 'qty_per_unit_snapshot' => '1.0000', 'qty_required' => number_format($qtyReqKms, 4, '.', ''), 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => null, 'meter_end' => null, 'qty_consumed' => number_format($qtyConsKms, 4, '.', ''), 'standard_cost_snapshot' => '1000.00', 'subtotal_cost' => number_format($qtyReqKms * 1000, 2, '.', '')];
                    $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => 9, 'item_type_snapshot' => 'JASA', 'item_standard_cost_id' => 6, 'qty_per_unit_snapshot' => '0.1000', 'qty_required' => number_format(0.10 * $qty, 4, '.', ''), 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => $l3ElecStart, 'meter_end' => $l3ElecEnd, 'qty_consumed' => number_format($qtyConsJsa, 4, '.', ''), 'standard_cost_snapshot' => '2000.00', 'subtotal_cost' => number_format(0.10 * $qty * 2000, 2, '.', '')];
                    // Non-BOM JASA rows on L3 with 0 qty (meter_start = meter_end when completed)
                    $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => 10, 'item_type_snapshot' => 'JASA', 'item_standard_cost_id' => 7, 'qty_per_unit_snapshot' => '0.0000', 'qty_required' => '0.0000', 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => $l3WaterMeter, 'meter_end' => $l3WaterMeter, 'qty_consumed' => '0.0000', 'standard_cost_snapshot' => '10000.00', 'subtotal_cost' => '0.00'];
                    $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => 11, 'item_type_snapshot' => 'JASA', 'item_standard_cost_id' => 8, 'qty_per_unit_snapshot' => '0.0000', 'qty_required' => '0.0000', 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => $l3GasMeter, 'meter_end' => $l3GasMeter, 'qty_consumed' => '0.0000', 'standard_cost_snapshot' => '20000.00', 'subtotal_cost' => '0.00'];
                } else {
                    // WO-QC (L4 Master BOM): QC_CONSUMABLE
                    $qtyReqQc  = 0.05 * $qty;
                    $qtyConsQc = $isDoneL1ToL3 ? $qtyReqQc : 0.0;
                    $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => 12, 'item_type_snapshot' => 'QC_CONSUMABLE', 'item_standard_cost_id' => 9, 'qty_per_unit_snapshot' => '0.0500', 'qty_required' => number_format($qtyReqQc, 4, '.', ''), 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => null, 'meter_end' => null, 'qty_consumed' => number_format($qtyConsQc, 4, '.', ''), 'standard_cost_snapshot' => '500.00', 'subtotal_cost' => number_format($qtyReqQc * 500, 2, '.', '')];
                    if ($proId >= 6) {
                        $snapRows[] = ['id' => $snapId++, 'work_order_id' => $woId, 'item_id' => 13, 'item_type_snapshot' => 'QC_CONSUMABLE', 'item_standard_cost_id' => 10, 'qty_per_unit_snapshot' => '0.0500', 'qty_required' => number_format($qtyReqQc, 4, '.', ''), 'qty_from_wh_prod' => '0.0000', 'qty_leftover' => '0.0000', 'meter_start' => null, 'meter_end' => null, 'qty_consumed' => number_format($qtyConsQc, 4, '.', ''), 'standard_cost_snapshot' => '800.00', 'subtotal_cost' => number_format($qtyReqQc * 800, 2, '.', '')];
                    }
                }

                $woId++;
            }
        }

        foreach ($snapRows as &$snapRow) {
            $snapRow['qty_recipe']  = $snapRow['qty_required'];
            $snapRow['qty_reserve'] = '0.0000';
        }
        unset($snapRow);

        $this->db->table('work_orders')->insertBatch($woRows);
        $this->db->table('wo_bom_snapshots')->insertBatch($snapRows);

        // PRO Results (for PRO 1..7)
        $this->db->table('pro_results')->insertBatch([
            ['id' => 1, 'pro_id' => 1, 'qty_produced' => '800.0000', 'status' => 'Inspected', 'total_hpp_snapshot' => '6320000.00', 'hpp_per_unit_snapshot' => '7900.00', 'created_by' => 5, 'created_at' => '2026-10-06 12:00:00+07'],
            ['id' => 2, 'pro_id' => 2, 'qty_produced' => '800.0000', 'status' => 'Inspected', 'total_hpp_snapshot' => '6560000.00', 'hpp_per_unit_snapshot' => '8200.00', 'created_by' => 5, 'created_at' => '2026-10-12 12:00:00+07'],
            ['id' => 3, 'pro_id' => 3, 'qty_produced' => '400.0000', 'status' => 'Inspected', 'total_hpp_snapshot' => '3400000.00', 'hpp_per_unit_snapshot' => '8500.00', 'created_by' => 5, 'created_at' => '2026-10-18 12:00:00+07'],
            ['id' => 4, 'pro_id' => 4, 'qty_produced' => '1000.0000', 'status' => 'Inspected', 'total_hpp_snapshot' => '8080000.00', 'hpp_per_unit_snapshot' => '8080.00', 'created_by' => 5, 'created_at' => '2026-11-08 12:00:00+07'],
            ['id' => 5, 'pro_id' => 5, 'qty_produced' => '400.0000', 'status' => 'Inspected', 'total_hpp_snapshot' => '3280000.00', 'hpp_per_unit_snapshot' => '8200.00', 'created_by' => 5, 'created_at' => '2026-11-15 12:00:00+07'],
            ['id' => 6, 'pro_id' => 6, 'qty_produced' => '400.0000', 'status' => 'Inspected', 'total_hpp_snapshot' => '3200000.00', 'hpp_per_unit_snapshot' => '8000.00', 'created_by' => 5, 'created_at' => '2026-12-04 12:00:00+07'],
            ['id' => 7, 'pro_id' => 7, 'qty_produced' => '20.0000', 'status' => 'Inspected', 'total_hpp_snapshot' => '160000.00', 'hpp_per_unit_snapshot' => '8000.00', 'created_by' => 5, 'created_at' => '2026-12-08 12:00:00+07'],
        ]);

        // WO-QC requirements sinkron dengan BOM Level 4 (PRO 1..7 & PRO 12 aktif)
        $qcReqSpecs = [
            [4, '2026-10-05 08:00:00+07', [[12, '40.0000']]],
            [8, '2026-10-11 08:00:00+07', [[12, '40.0000']]],
            [12, '2026-10-17 08:00:00+07', [[12, '20.0000']]],
            [16, '2026-11-05 08:00:00+07', [[12, '50.0000']]],
            [20, '2026-11-14 08:00:00+07', [[12, '20.0000']]],
            [24, '2026-12-04 08:00:00+07', [[12, '20.0000'], [13, '20.0000']]],
            [28, '2026-12-08 08:00:00+07', [[12, '1.0000'], [13, '1.0000']]],
            [48, '2026-12-14 08:00:00+07', [[12, '20.0000'], [13, '20.0000']]],
        ];
        $qcReqRows = [];
        $reqId     = 1;
        foreach ($qcReqSpecs as [$woQcId, $reqTs, $qcItems]) {
            foreach ($qcItems as [$qcItemId, $qcQty]) {
                $qcReqRows[] = ['id' => $reqId++, 'work_order_id' => $woQcId, 'item_id' => $qcItemId, 'qty_required' => $qcQty, 'created_by' => 7, 'created_at' => $reqTs, 'updated_at' => $reqTs];
            }
        }
        $this->db->table('wo_qc_requirements')->insertBatch($qcReqRows);
    }

    private function seedSpbbDocuments(): void
    {
        // Helper SPBB. PROD_CONSUME dicatat setelah WO Completed dan lulus QC, bukan saat SPBB diterbitkan.
        $spbbDocs  = [];
        $spbbItems = [];
        $docId     = 1;
        $itemRowId = 1;

        $addSpbb = function (
            string $spbbNum,
            string $type,
            int $proId,
            int $woId,
            ?int $parentId,
            ?string $notes,
            int $reqBy,
            string $ts,
            array $lines, // [itemId, batchId, srcLoc, dstLoc, qty, cost, consumeQty]
            bool $consume = true,
            string $status = 'Posted'
        ) use (&$spbbDocs, &$spbbItems, &$docId, &$itemRowId): int {
            $id = $docId++;
            $ym = substr(str_replace('-', '', $ts), 0, 6);
            $this->spbbSeqByPeriod[$ym] = ($this->spbbSeqByPeriod[$ym] ?? 0) + 1;
            $isPosted = ($status === 'Posted');

            $spbbDocs[] = [
                'id'              => $id,
                'spbb_number'     => $spbbNum,
                'spbb_type'       => $type,
                'pro_id'          => $proId,
                'wo_id'           => $woId,
                'parent_spbb_id'  => $parentId,
                'status'          => $status,
                'request_notes'   => $notes,
                'idempotency_key' => 'idem-' . strtolower($spbbNum),
                'requested_by'    => $reqBy,
                'posted_by'       => $isPosted ? 6 : null,
                'posted_at'       => $isPosted ? $ts : null,
                'created_at'      => $ts,
                'updated_at'      => $ts,
            ];

            foreach ($lines as [$itemId, $batchId, $srcLoc, $dstLoc, $qty, $cost, $consumeQty]) {
                $spbbItems[] = [
                    'id'                     => $itemRowId++,
                    'spbb_id'                => $id,
                    'item_id'                => $itemId,
                    'batch_id'               => $isPosted ? $batchId : null,
                    'source_location_id'     => $isPosted ? $srcLoc : null,
                    'dest_location_id'       => $type === 'WO_QC' ? null : $dstLoc,
                    'qty_requested'          => number_format($qty, 4, '.', ''),
                    'qty_issued'             => $isPosted ? number_format($qty, 4, '.', '') : '0.0000',
                    'standard_cost_snapshot' => number_format($cost, 2, '.', ''),
                ];

                if (! $isPosted) {
                    continue;
                }

                if ($type === 'WO_QC') {
                    $this->addStockLedger('OUT', $itemId, 1, $srcLoc, $batchId, null, $qty, 'SPBB_WO_QC', $id, $spbbNum, "Consumable inspeksi keluar WH-RM {$spbbNum}", 6, $ts);
                    continue;
                }
                $this->addStockLedger('OUT', $itemId, 1, $srcLoc, $batchId, null, $qty, 'SPBB_OUT_RM', $id, $spbbNum, "Keluar WH-RM {$spbbNum}", 6, $ts);
                $this->addStockLedger('IN', $itemId, 2, $dstLoc, $batchId, null, $qty, 'SPBB_IN_PROD', $id, $spbbNum, "Masuk WH-PROD {$spbbNum}", 6, $ts);
                if ($consume && $consumeQty > 0) {
                    $woLevel = (($woId - 1) % 4) + 1;
                    $consumeTime = [1 => '11:45:00', 2 => '15:15:00', 3 => '18:15:00'][$woLevel] ?? '18:15:00';
                    if ($proId === 4 && $woLevel === 1) {
                        $consumeTime = '12:10:00'; // sesudah inspeksi ulang L1 lulus
                    }
                    $consumeAt = substr($ts, 0, 10) . ' ' . $consumeTime . '+07';
                    $this->addStockLedger('OUT', $itemId, 2, $dstLoc, $batchId, null, $consumeQty, 'PROD_CONSUME', $woId, $spbbNum, "Pemakaian produksi WO #{$woId} setelah Completed dan lulus QC", 5, $consumeAt);
                }
            }

            return $id;
        };

        // --- OKTOBER 2026 ---
        // PRO 1 (WO 1=L1, 2=L2, 3=L3): 800 PCS FG1. L1 Kentang leftover 5kg di WH-PROD!
        $addSpbb('SPBB-202610-0001', 'AWAL', 1, 1, null, null, 5, '2026-10-04 08:15:00+07', [
            [4, 1, 1, 3, 200.0, 16000.0, 195.0], // 5kg sisa di WH-PROD!
            [5, 2, 1, 3, 40.0, 20000.0, 40.0],
        ]);
        $addSpbb('SPBB-202610-0002', 'AWAL', 1, 2, null, null, 5, '2026-10-04 12:45:00+07', [
            [6, 3, 1, 4, 16.0, 50000.0, 16.0],
        ]);
        $addSpbb('SPBB-202610-0003', 'AWAL', 1, 3, null, null, 5, '2026-10-04 15:45:00+07', [
            [8, 5, 2, 5, 800.0, 1000.0, 800.0],
        ]);
        $addSpbb('SPBB-202610-0004', 'WO_QC', 1, 4, null, 'Consumable inspeksi WO-QC PRO-202610-0001', 5, '2026-10-05 08:15:00+07', [
            [12, 26, 2, 5, 40.0, 500.0, 0.0],
        ], false);

        // PRO 2 (WO 5=L1, 6=L2, 7=L3): 800 PCS FG2. L1 butuh 200kg, potong 5kg sisa WH-PROD -> netto 195kg!
        $addSpbb('SPBB-202610-0005', 'AWAL', 2, 5, null, 'Kebutuhan 200kg dipotong saldo sisa WH-PROD 5kg -> netto 195kg', 5, '2026-10-10 08:15:00+07', [
            [4, 1, 1, 3, 195.0, 16000.0, 200.0], // 5kg sisa + 195kg baru = 200kg terpakai!
            [5, 2, 1, 3, 40.0, 20000.0, 40.0],
        ]);
        $addSpbb('SPBB-202610-0006', 'AWAL', 2, 6, null, null, 5, '2026-10-10 12:45:00+07', [
            [7, 4, 1, 4, 16.0, 60000.0, 16.0],
        ]);
        $addSpbb('SPBB-202610-0007', 'AWAL', 2, 7, null, null, 5, '2026-10-10 15:45:00+07', [
            [8, 5, 2, 5, 800.0, 1000.0, 800.0],
        ]);
        $addSpbb('SPBB-202610-0008', 'WO_QC', 2, 8, null, 'Consumable inspeksi WO-QC PRO-202610-0002', 5, '2026-10-11 08:15:00+07', [
            [12, 26, 2, 5, 40.0, 500.0, 0.0],
        ], false);

        // PRO 3 (WO 9=L1, 10=L2, 11=L3): 400 PCS FG3
        $addSpbb('SPBB-202610-0009', 'AWAL', 3, 9, null, null, 5, '2026-10-16 08:15:00+07', [
            [4, 1, 1, 3, 100.0, 16000.0, 100.0],
            [5, 2, 1, 3, 20.0, 20000.0, 20.0],
        ]);
        $addSpbb('SPBB-202610-0010', 'AWAL', 3, 10, null, null, 5, '2026-10-16 12:45:00+07', [
            [7, 4, 1, 4, 10.0, 60000.0, 10.0],
        ]);
        $addSpbb('SPBB-202610-0011', 'AWAL', 3, 11, null, null, 5, '2026-10-16 15:45:00+07', [
            [8, 5, 2, 5, 400.0, 1000.0, 400.0],
        ]);
        $addSpbb('SPBB-202610-0012', 'WO_QC', 3, 12, null, 'Consumable inspeksi WO-QC PRO-202610-0003', 5, '2026-10-17 08:15:00+07', [
            [12, 26, 2, 5, 20.0, 500.0, 0.0],
        ], false);

        // --- NOVEMBER 2026 ---
        // PRO 4 (KONSOLIDASI 1000 PCS: WO 13=L1, 14=L2, 15=L3) + SPBB Lanjutan 5kg Kentang
        $spbb4AwalId = $addSpbb('SPBB-202611-0001', 'AWAL', 4, 13, null, null, 5, '2026-11-04 08:15:00+07', [
            [4, 9, 1, 3, 250.0, 16000.0, 250.0],
            [5, 10, 1, 3, 50.0, 20000.0, 50.0],
        ]);
        $addSpbb('SPBB-202611-0002', 'LANJUTAN', 4, 13, $spbb4AwalId, 'Bahan kentang yang sudah dilebihkan di Master BOM sudah habis untuk perbaikan, perlu tambahan 5 kg', 5, '2026-11-04 10:00:00+07', [
            [4, 9, 1, 3, 5.0, 16000.0, 5.0],
        ]);
        $addSpbb('SPBB-202611-0003', 'AWAL', 4, 14, null, null, 5, '2026-11-04 12:45:00+07', [
            [6, 11, 1, 4, 20.0, 50000.0, 20.0],
        ]);
        $addSpbb('SPBB-202611-0004', 'AWAL', 4, 15, null, null, 5, '2026-11-04 15:45:00+07', [
            [8, 13, 2, 5, 1000.0, 1000.0, 1000.0],
        ]);
        $addSpbb('SPBB-202611-0005', 'WO_QC', 4, 16, null, 'Consumable inspeksi WO-QC PRO-202611-0001', 5, '2026-11-05 08:15:00+07', [
            [12, 26, 2, 5, 50.0, 500.0, 0.0],
        ], false);

        // PRO 5 (400 PCS FG2: WO 17=L1, 18=L2, 19=L3)
        $addSpbb('SPBB-202611-0006', 'AWAL', 5, 17, null, null, 5, '2026-11-13 08:15:00+07', [
            [4, 9, 1, 3, 100.0, 16000.0, 100.0],
            [5, 10, 1, 3, 20.0, 20000.0, 20.0],
        ]);
        $addSpbb('SPBB-202611-0007', 'AWAL', 5, 18, null, null, 5, '2026-11-13 12:45:00+07', [
            [7, 12, 1, 4, 8.0, 60000.0, 8.0],
        ]);
        $addSpbb('SPBB-202611-0008', 'AWAL', 5, 19, null, null, 5, '2026-11-13 15:45:00+07', [
            [8, 13, 2, 5, 400.0, 1000.0, 400.0],
        ]);
        $addSpbb('SPBB-202611-0009', 'WO_QC', 5, 20, null, 'Consumable inspeksi WO-QC PRO-202611-0002', 5, '2026-11-14 08:15:00+07', [
            [12, 26, 2, 5, 20.0, 500.0, 0.0],
        ], false);

        // --- DESEMBER 2026 ---
        // PRO 6 (400 PCS FG1: WO 21=L1, 22=L2, 23=L3, 24=QC)
        $addSpbb('SPBB-202612-0001', 'AWAL', 6, 21, null, null, 5, '2026-12-03 08:15:00+07', [
            [4, 1, 1, 3, 100.0, 16000.0, 100.0],
            [5, 2, 1, 3, 20.0, 20000.0, 20.0],
        ]);
        $addSpbb('SPBB-202612-0002', 'AWAL', 6, 22, null, null, 5, '2026-12-03 12:45:00+07', [
            [6, 3, 1, 4, 8.0, 50000.0, 8.0],
        ]);
        $addSpbb('SPBB-202612-0003', 'AWAL', 6, 23, null, null, 5, '2026-12-03 15:45:00+07', [
            [8, 5, 2, 5, 400.0, 1000.0, 400.0],
        ]);
        $addSpbb('SPBB-202612-0004', 'WO_QC', 6, 24, null, 'Consumable inspeksi WO-QC PRO-202612-0001', 5, '2026-12-04 08:15:00+07', [
            [12, 25, 2, 5, 20.0, 500.0, 0.0],
            [13, 27, 2, 5, 20.0, 800.0, 0.0],
        ], false);

        // PRO 7 (TAMBAHAN_RETUR 20 PCS FG1: WO 25=L1, 26=L2, 27=L3, 28=QC)
        $addSpbb('SPBB-202612-0005', 'AWAL', 7, 25, null, null, 5, '2026-12-07 08:15:00+07', [
            [4, 1, 1, 3, 5.0, 16000.0, 5.0],
            [5, 2, 1, 3, 1.0, 20000.0, 1.0],
        ]);
        $addSpbb('SPBB-202612-0006', 'AWAL', 7, 26, null, null, 5, '2026-12-07 12:45:00+07', [
            [6, 3, 1, 4, 0.4, 50000.0, 0.4],
        ]);
        $addSpbb('SPBB-202612-0007', 'AWAL', 7, 27, null, null, 5, '2026-12-07 15:45:00+07', [
            [8, 5, 2, 5, 20.0, 1000.0, 20.0],
        ]);
        $addSpbb('SPBB-202612-0008', 'WO_QC', 7, 28, null, 'Consumable inspeksi WO-QC PRO Tambahan Retur', 5, '2026-12-08 08:15:00+07', [
            [12, 25, 2, 5, 1.0, 500.0, 0.0],
            [13, 27, 2, 5, 1.0, 800.0, 0.0],
        ], false);

        // PRO 8 (In Progress 640 PCS FG2: WO 29=L1 Completed, WO 30=L2 In Progress -> SPBB posted belum di-consume)
        $addSpbb('SPBB-202612-0009', 'AWAL', 8, 29, null, null, 5, '2026-12-11 08:15:00+07', [
            [4, 1, 1, 3, 160.0, 16000.0, 160.0],
            [5, 2, 1, 3, 32.0, 20000.0, 32.0],
        ]);
        $addSpbb('SPBB-202612-0010', 'AWAL', 8, 30, null, null, 5, '2026-12-12 08:15:00+07', [
            [7, 4, 1, 4, 12.8, 60000.0, 0.0], // masih In Progress di WH-PROD
        ], false);

        // PRO 9 (Rework 480 PCS FG1: WO 33=L1 Completed, WO 34=L2 Rework -> SPBB posted belum di-consume)
        $addSpbb('SPBB-202612-0011', 'AWAL', 9, 33, null, null, 5, '2026-12-12 08:15:00+07', [
            [4, 1, 1, 3, 120.0, 16000.0, 120.0],
            [5, 2, 1, 3, 24.0, 20000.0, 24.0],
        ]);
        $addSpbb('SPBB-202612-0012', 'AWAL', 9, 34, null, null, 5, '2026-12-13 12:35:00+07', [
            [6, 3, 1, 4, 9.6, 50000.0, 0.0], // masih Rework di WH-PROD
        ], false);

        // PRO 10 (Released 400 PCS FG3: WO 37=L1 Completed, WO 38=L2 Released -> SPBB Requested menunggu Gudang)
        $addSpbb('SPBB-202612-0013', 'AWAL', 10, 37, null, null, 5, '2026-12-13 08:15:00+07', [
            [4, 1, 1, 3, 100.0, 16000.0, 100.0],
            [5, 2, 1, 3, 20.0, 20000.0, 20.0],
        ]);
        $addSpbb('SPBB-202612-0014', 'AWAL', 10, 38, null, 'Menunggu Gudang memposting SPBB Awal L2 Pembumbuan', 5, '2026-12-14 08:05:00+07', [
            [7, 4, 1, 4, 10.0, 60000.0, 0.0],
        ], false, 'Requested');

        // PRO 11 (Pending Material 800 PCS FG14: WO 41=L1 Completed, WO 42=L2 Pending Material -> belum ada SPBB L2)
        $addSpbb('SPBB-202612-0015', 'AWAL', 11, 41, null, null, 5, '2026-12-13 08:15:00+07', [
            [4, 1, 1, 3, 200.0, 16000.0, 200.0],
            [5, 2, 1, 3, 40.0, 20000.0, 40.0],
        ]);

        // PRO 12 (WO-QC In Progress 400 PCS FG1: WO 45..47 Completed, WO 48=QC In Progress)
        $addSpbb('SPBB-202612-0016', 'AWAL', 12, 45, null, null, 5, '2026-12-13 08:15:00+07', [
            [4, 1, 1, 3, 100.0, 16000.0, 100.0],
            [5, 2, 1, 3, 20.0, 20000.0, 20.0],
        ]);
        $addSpbb('SPBB-202612-0017', 'AWAL', 12, 46, null, null, 5, '2026-12-13 12:45:00+07', [
            [6, 3, 1, 4, 8.0, 50000.0, 8.0],
        ]);
        $addSpbb('SPBB-202612-0018', 'AWAL', 12, 47, null, null, 5, '2026-12-13 15:45:00+07', [
            [8, 5, 2, 5, 400.0, 1000.0, 400.0],
        ]);
        $addSpbb('SPBB-202612-0019', 'WO_QC', 12, 48, null, 'Consumable inspeksi WO-QC aktif PRO-202612-0007', 5, '2026-12-14 08:35:00+07', [
            [12, 25, 2, 5, 20.0, 500.0, 0.0],
            [13, 27, 2, 5, 20.0, 800.0, 0.0],
        ], false);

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
            1  => ['202610', '2026-10-04', '2026-10-05'],
            2  => ['202610', '2026-10-10', '2026-10-11'],
            3  => ['202610', '2026-10-16', '2026-10-17'],
            4  => ['202611', '2026-11-04', '2026-11-05'],
            5  => ['202611', '2026-11-13', '2026-11-14'],
            6  => ['202612', '2026-12-03', '2026-12-04'],
            7  => ['202612', '2026-12-07', '2026-12-08'],
            8  => ['202612', '2026-12-11', '2026-12-12'],
            9  => ['202612', '2026-12-12', '2026-12-13'],
            10 => ['202612', '2026-12-13', '2026-12-14'],
            11 => ['202612', '2026-12-13', '2026-12-14'],
            12 => ['202612', '2026-12-13', '2026-12-14'],
        ];

        $periodSeq = ['202610' => 1, '202611' => 1, '202612' => 1];

        foreach ($proDates as $proId => [$ym, $dLine, $dQc]) {
            $baseWoId = ($proId - 1) * 4 + 1;

            // L1: special fail check_sequence=1 then pass check_sequence=2 for PRO 4 (Nov)
            if ($proId === 4) {
                $idFail = $qciId++;
                $inspections[] = [
                    'id'                => $idFail,
                    'inspection_number' => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                    'pro_id'            => $proId,
                    'work_order_id'     => $baseWoId,
                    'wo_type'           => 'L1',
                    'check_sequence'    => 1,
                    'result_status'     => 'TIDAK_LULUS',
                    'notes'             => 'Suhu minyak penggorengan 184,50 °C melebihi batas maksimum 180,00 °C; turunkan suhu dan cek ulang.',
                    'inspector_id'      => 7,
                    'inspected_at'      => "{$dLine} 11:40:00+07",
                    'created_at'        => "{$dLine} 11:40:00+07",
                    'updated_at'        => "{$dLine} 11:40:00+07",
                ];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idFail, 'qc_parameter_id' => 1, 'measured_value' => '184.50', 'result_label' => 'Di Luar Standar', 'is_passed' => false, 'notes' => 'Overheat 184,50 °C'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idFail, 'qc_parameter_id' => 2, 'measured_value' => '1.75', 'result_label' => 'Memenuhi Standar', 'is_passed' => true, 'notes' => 'Kadar air normal'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idFail, 'qc_parameter_id' => 3, 'measured_value' => null, 'result_label' => 'OK', 'is_passed' => true, 'notes' => 'Warna baik'];

                $idPass = $qciId++;
                $inspections[] = [
                    'id'                => $idPass,
                    'inspection_number' => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                    'pro_id'            => $proId,
                    'work_order_id'     => $baseWoId,
                    'wo_type'           => 'L1',
                    'check_sequence'    => 2,
                    'result_status'     => 'LULUS',
                    'notes'             => 'Cek ulang L1 lulus: suhu minyak stabil 172,00 °C',
                    'inspector_id'      => 7,
                    'inspected_at'      => "{$dLine} 12:10:00+07",
                    'created_at'        => "{$dLine} 12:10:00+07",
                    'updated_at'        => "{$dLine} 12:10:00+07",
                ];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idPass, 'qc_parameter_id' => 1, 'measured_value' => '172.00', 'result_label' => 'Memenuhi Standar', 'is_passed' => true, 'notes' => 'Suhu stabil 172,00 °C'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idPass, 'qc_parameter_id' => 2, 'measured_value' => '1.70', 'result_label' => 'Memenuhi Standar', 'is_passed' => true, 'notes' => 'Kadar air 1,70%'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idPass, 'qc_parameter_id' => 3, 'measured_value' => null, 'result_label' => 'OK', 'is_passed' => true, 'notes' => 'Warna kuning keemasan'];
            } else {
                $idL1 = $qciId++;
                $inspections[] = [
                    'id'                => $idL1,
                    'inspection_number' => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                    'pro_id'            => $proId,
                    'work_order_id'     => $baseWoId,
                    'wo_type'           => 'L1',
                    'check_sequence'    => 1,
                    'result_status'     => 'LULUS',
                    'notes'             => 'L1 Penggorengan lulus seluruh parameter',
                    'inspector_id'      => 7,
                    'inspected_at'      => "{$dLine} 11:45:00+07",
                    'created_at'        => "{$dLine} 11:45:00+07",
                    'updated_at'        => "{$dLine} 11:45:00+07",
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
                    'id'                => $idL2Fail,
                    'inspection_number' => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                    'pro_id'            => $proId,
                    'work_order_id'     => $baseWoId + 1,
                    'wo_type'           => 'L2',
                    'check_sequence'    => 1,
                    'result_status'     => 'TIDAK_LULUS',
                    'notes'             => 'Bumbu Original menggumpal pada sebagian keripik dan kurang merata; WO masuk Rework pembumbuan ulang.',
                    'inspector_id'      => 7,
                    'inspected_at'      => '2026-12-13 15:15:00+07',
                    'created_at'        => '2026-12-13 15:15:00+07',
                    'updated_at'        => '2026-12-13 15:15:00+07',
                ];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL2Fail, 'qc_parameter_id' => 4, 'measured_value' => null, 'result_label' => 'Tidak Merata', 'is_passed' => false, 'notes' => 'Bumbu menggumpal di sebagian batch'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL2Fail, 'qc_parameter_id' => 5, 'measured_value' => null, 'result_label' => 'Lulus', 'is_passed' => true, 'notes' => 'Rasa & kerenyahan sesuai'];
                continue;
            }

            // L2
            $idL2 = $qciId++;
            $inspections[] = [
                'id'                => $idL2,
                'inspection_number' => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                'pro_id'            => $proId,
                'work_order_id'     => $baseWoId + 1,
                'wo_type'           => 'L2',
                'check_sequence'    => 1,
                'result_status'     => 'LULUS',
                'notes'             => 'L2 Pembumbuan merata & organoleptik lulus',
                'inspector_id'      => 7,
                'inspected_at'      => "{$dLine} 15:15:00+07",
                'created_at'        => "{$dLine} 15:15:00+07",
                'updated_at'        => "{$dLine} 15:15:00+07",
            ];
            $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL2, 'qc_parameter_id' => 4, 'measured_value' => null, 'result_label' => 'Merata', 'is_passed' => true, 'notes' => 'Bumbu merata'];
            $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL2, 'qc_parameter_id' => 5, 'measured_value' => null, 'result_label' => 'Lulus', 'is_passed' => true, 'notes' => 'Rasa & kerenyahan lulus'];

            // L3
            $idL3 = $qciId++;
            $inspections[] = [
                'id'                => $idL3,
                'inspection_number' => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                'pro_id'            => $proId,
                'work_order_id'     => $baseWoId + 2,
                'wo_type'           => 'L3',
                'check_sequence'    => 1,
                'result_status'     => 'LULUS',
                'notes'             => 'L3 Pengemasan lulus segel, berat, & visual',
                'inspector_id'      => 7,
                'inspected_at'      => "{$dLine} 18:15:00+07",
                'created_at'        => "{$dLine} 18:15:00+07",
                'updated_at'        => "{$dLine} 18:15:00+07",
            ];
            $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL3, 'qc_parameter_id' => 6, 'measured_value' => null, 'result_label' => 'Lulus', 'is_passed' => true, 'notes' => 'Segel rapat'];
            $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL3, 'qc_parameter_id' => 7, 'measured_value' => '102.50', 'result_label' => 'Memenuhi Standar', 'is_passed' => true, 'notes' => 'Berat >= 100g'];
            $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idL3, 'qc_parameter_id' => 8, 'measured_value' => null, 'result_label' => 'OK', 'is_passed' => true, 'notes' => 'Kemasan & gas OK'];

            if ($proId === 12) {
                continue; // PRO 12 WO-QC masih In Progress
            }

            // WO_QC: PRO 6 memiliki riwayat gagal label lalu lulus cek ulang
            if ($proId === 6) {
                $idQcFail = $qciId++;
                $inspections[] = [
                    'id'                => $idQcFail,
                    'inspection_number' => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                    'pro_id'            => $proId,
                    'work_order_id'     => $baseWoId + 3,
                    'wo_type'           => 'QC',
                    'check_sequence'    => 1,
                    'result_status'     => 'TIDAK_LULUS',
                    'notes'             => 'Cetakan kode batch & tanggal kedaluwarsa buram pada 12 kemasan; cetak ulang label dan inspeksi ulang.',
                    'inspector_id'      => 7,
                    'inspected_at'      => "{$dQc} 09:15:00+07",
                    'created_at'        => "{$dQc} 09:15:00+07",
                    'updated_at'        => "{$dQc} 09:15:00+07",
                ];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idQcFail, 'qc_parameter_id' => 9, 'measured_value' => null, 'result_label' => 'Tidak Sesuai', 'is_passed' => false, 'notes' => 'Kode batch buram di 12 pcs'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idQcFail, 'qc_parameter_id' => 10, 'measured_value' => null, 'result_label' => 'Lulus', 'is_passed' => true, 'notes' => 'Bebas kontaminan logam'];

                $idQcPass = $qciId++;
                $inspections[] = [
                    'id'                => $idQcPass,
                    'inspection_number' => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                    'pro_id'            => $proId,
                    'work_order_id'     => $baseWoId + 3,
                    'wo_type'           => 'QC',
                    'check_sequence'    => 2,
                    'result_status'     => 'LULUS',
                    'notes'             => 'Cek ulang WO-QC lulus: label kode batch tercetak jelas & bebas kontaminan logam',
                    'inspector_id'      => 7,
                    'inspected_at'      => "{$dQc} 09:50:00+07",
                    'created_at'        => "{$dQc} 09:50:00+07",
                    'updated_at'        => "{$dQc} 09:50:00+07",
                ];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idQcPass, 'qc_parameter_id' => 9, 'measured_value' => null, 'result_label' => 'Sesuai', 'is_passed' => true, 'notes' => 'Label & kode batch jelas'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idQcPass, 'qc_parameter_id' => 10, 'measured_value' => null, 'result_label' => 'Lulus', 'is_passed' => true, 'notes' => 'Bebas kontaminan logam'];
            } else {
                $idQc = $qciId++;
                $inspections[] = [
                    'id'                => $idQc,
                    'inspection_number' => sprintf('QCI-%s-%04d', $ym, $periodSeq[$ym]++),
                    'pro_id'            => $proId,
                    'work_order_id'     => $baseWoId + 3,
                    'wo_type'           => 'QC',
                    'check_sequence'    => 1,
                    'result_status'     => 'LULUS',
                    'notes'             => 'WO-QC lulus label & metal detector',
                    'inspector_id'      => 7,
                    'inspected_at'      => "{$dQc} 09:45:00+07",
                    'created_at'        => "{$dQc} 09:45:00+07",
                    'updated_at'        => "{$dQc} 09:45:00+07",
                ];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idQc, 'qc_parameter_id' => 9, 'measured_value' => null, 'result_label' => 'Sesuai', 'is_passed' => true, 'notes' => 'Label & kode produksi sesuai'];
                $details[] = ['id' => $detId++, 'wo_qc_inspection_id' => $idQc, 'qc_parameter_id' => 10, 'measured_value' => null, 'result_label' => 'Lulus', 'is_passed' => true, 'notes' => 'Bebas kontaminan logam'];
            }
        }

        $this->qciSeqByPeriod = [
            '202610' => $periodSeq['202610'] - 1,
            '202611' => $periodSeq['202611'] - 1,
            '202612' => $periodSeq['202612'] - 1,
        ];

        $this->db->table('wo_qc_inspections')->insertBatch($inspections);
        $this->db->table('wo_qc_inspection_details')->insertBatch($details);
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
        ]);

        $paramRows = [];
        $prId      = 1;
        foreach ([1, 2, 3, 4, 5, 6, 7] as $irId) {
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
        ]);

        $items = [
            [1, 1, 1, 'ACCEPTED', 1, 3, 6, 6, 800.0, '2027-04-06', 'IRR-RCV-202610-0001', '2026-10-06 15:00:00+07'],
            [2, 2, 2, 'ACCEPTED', 2, 3, 6, 7, 800.0, '2027-04-12', 'IRR-RCV-202610-0002', '2026-10-12 15:00:00+07'],
            [3, 3, 3, 'ACCEPTED', 3, 3, 7, 8, 400.0, '2027-04-18', 'IRR-RCV-202610-0003', '2026-10-18 15:00:00+07'],
            [4, 4, 1, 'ACCEPTED', 4, 3, 6, 14, 640.0, '2027-05-08', 'IRR-RCV-202611-0001', '2026-11-08 15:00:00+07'],
            [5, 4, 1, 'ACCEPTED', 5, 3, 6, 14, 280.0, '2027-05-08', 'IRR-RCV-202611-0001', '2026-11-08 15:00:00+07'],
            [6, 4, 1, 'REJECTED', null, 4, 8, 15, 40.0, '2027-05-08', 'IRR-RCV-202611-0001', '2026-11-08 15:00:00+07'],
            [7, 5, 1, 'ACCEPTED', 5, 3, 6, 14, 40.0, '2027-05-08', 'IRR-RCV-202611-0002', '2026-11-09 09:30:00+07'],
            [8, 6, 2, 'ACCEPTED', 6, 3, 6, 16, 400.0, '2027-05-15', 'IRR-RCV-202611-0003', '2026-11-15 15:00:00+07'],
            [9, 7, 1, 'ACCEPTED', 8, 3, 6, 22, 400.0, '2027-06-04', 'IRR-RCV-202612-0001', '2026-12-04 15:00:00+07'],
            [10, 8, 1, 'ACCEPTED', 8, 3, 6, 24, 20.0, '2027-06-08', 'IRR-RCV-202612-0002', '2026-12-08 15:00:00+07'],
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
        ]);

        $doItems = [
            [1, 1, 1, 1, 3, 40.0, 20.0, 800.0, 3, 6, 6, 1, 'DO-202610-0001', '2026-10-07 09:00:00+07'],
            [2, 2, 2, 2, 5, 800.0, 1.0, 800.0, 3, 6, 7, 2, 'DO-202610-0002', '2026-10-13 09:00:00+07'],
            [3, 3, 3, 3, 2, 10.0, 40.0, 400.0, 3, 7, 8, 3, 'DO-202610-0003', '2026-10-19 09:00:00+07'],
            [4, 4, 4, 1, 3, 40.0, 16.0, 640.0, 3, 6, 14, 4, 'DO-202611-0001', '2026-11-09 13:00:00+07'],
            [5, 5, 5, 1, 3, 40.0, 8.0, 320.0, 3, 6, 14, 5, 'DO-202611-0002', '2026-11-10 09:00:00+07'],
            [6, 6, 7, 1, 3, 40.0, 1.0, 40.0, 4, 8, 15, null, 'DO-REJ-202611-0001', '2026-11-11 10:00:00+07'],
            [7, 7, 6, 2, 3, 40.0, 10.0, 400.0, 3, 6, 16, 6, 'DO-202611-0003', '2026-11-16 09:00:00+07'],
            [8, 8, 8, 1, 3, 40.0, 10.0, 400.0, 3, 6, 22, 8, 'DO-202612-0001', '2026-12-04 16:30:00+07'],
        ];

        $doiRows   = [];
        $allocRows = [];
        foreach ($doItems as [$id, $doId, $soiId, $itemId, $unitId, $conv, $qtyDel, $qtyBase, $whId, $locId, $batchId, $soId, $doNum, $ts]) {
            $doiRows[] = [
                'id'                         => $id,
                'delivery_order_id'          => $doId,
                'sales_order_item_id'        => $soiId,
                'item_id'                    => $itemId,
                'unit_id'                    => $unitId,
                'conversion_factor_snapshot' => number_format($conv, 4, '.', ''),
                'qty_delivered'              => number_format($qtyDel, 4, '.', ''),
                'qty_delivered_base'         => number_format($qtyBase, 4, '.', ''),
            ];
            $allocRows[] = [
                'id'                     => $id,
                'delivery_order_id'      => $doId,
                'delivery_order_item_id' => $id,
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

        $this->db->table('delivery_order_items')->insertBatch($doiRows);
        $this->db->table('do_dispatch_allocations')->insertBatch($allocRows);
    }

    private function seedSalesReturnsAndReplacements(): void
    {
        // Retur atas DO-202612-0001 (informasi: diajukan 6 jam setelah diterima, tanpa batas waktu)
        $this->db->table('sales_returns')->insertBatch([
            ['id' => 1, 'return_number' => 'RET-202612-0001', 'delivery_order_id' => 8, 'sales_order_id' => 8, 'status' => 'Completed', 'do_received_at_snapshot' => '2026-12-05 10:00:00+07', 'submitted_at' => '2026-12-05 16:00:00+07', 'claim_notes' => '20 pcs kemasan bocor & kempis (gas nitrogen keluar)', 'exception_notes' => 'Pesanan item hanya 400 PCS (di bawah minimal 1.000 PCS untuk retur). Defect sudah terverifikasi QC dan disetujui Manager SO sebagai pengecualian.', 'ir_evidence_id' => 6, 'qc_verification_notes' => 'Terverifikasi defect kerapatan segel & integritas gas dari batch BTH-FG-202612-001', 'qc_verified_by' => 7, 'qc_verified_at' => '2026-12-05 17:00:00+07', 'approved_by' => 3, 'approved_at' => '2026-12-05 17:30:00+07', 'created_by' => 2, 'created_at' => '2026-12-05 16:00:00+07', 'updated_at' => '2026-12-09 14:00:00+07'],
        ]);

        $this->db->table('sales_return_items')->insertBatch([
            ['id' => 1, 'sales_return_id' => 1, 'delivery_order_item_id' => 8, 'sales_order_item_id' => 8, 'item_id' => 1, 'unit_id' => 1, 'conversion_factor_snapshot' => '1.0000', 'qty_return' => '20.0000', 'qty_return_base' => '20.0000', 'exceeds_qty_limit' => false, 'below_min_order_qty' => true, 'qty_received_defect' => '20.0000', 'qty_received_defect_base' => '20.0000', 'qty_replaced' => '20.0000', 'qty_replaced_base' => '20.0000'],
        ]);

        // Return Receipt (RR-202612-0001) -> WH-DEFECT (id=4, loc=8, batch=23)
        $this->db->table('return_receipts')->insertBatch([
            ['id' => 1, 'rr_number' => 'RR-202612-0001', 'sales_return_id' => 1, 'receipt_date' => '2026-12-06', 'warehouse_id' => 4, 'notes' => 'Barang retur defect diterima fisik di WH-DEFECT', 'idempotency_key' => 'idem-rr-202612-01', 'posted_by' => 6, 'created_at' => '2026-12-06 10:00:00+07'],
        ]);

        $this->db->table('return_receipt_items')->insertBatch([
            ['id' => 1, 'return_receipt_id' => 1, 'sales_return_item_id' => 1, 'item_id' => 1, 'location_id' => 8, 'source_batch_id' => 22, 'batch_id' => 23, 'qty_received' => '20.0000', 'expired_date' => '2027-06-04'],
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

        // SO-10 (CUST-004): ada tunggakan DO-5 dan eksposur melebihi batas kredit, maka wajib approval Direksi dengan jaminan giro.
        // Eksposur saat submit: DO-5 3.584.000 + sisa SO-5 448.000 + SO-10 24.276.000 = 28.308.000. Limit 20.000.000, kelebihan 8.308.000.
        $this->db->table('sales_orders')->where('id', 10)->update([
            'approval_level'            => 'DIREKSI',
            'approval_reasons'          => json_encode(['ZONA_PERINGATAN', 'TUNGGAKAN', 'LEBIH_BATAS_KREDIT']),
            'credit_limit_snapshot'     => '20000000.00',
            'credit_exposure_snapshot'  => '28308000.00',
            'arrears_amount_snapshot'   => '3584000.00',
            'required_guarantee_amount' => '8308000.00',
            'settlement_option'         => 'JAMINAN',
            'guarantee_type'            => 'DP',
            'guarantee_value'           => '10000000.00',
            'guarantee_doc_number'      => 'DP-BCA-0012345',
            'guarantee_due_date'        => '2026-12-30',
            'guarantee_status'          => 'AKTIF',
            'guarantee_notes'           => 'DP menutup kelebihan batas kredit; tunggakan DO-202611-0002 masih berjalan',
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

    private function seedDocumentSequences(): void
    {
        $this->db->table('document_sequences')->insertBatch([
            // 202610
            ['id' => 1, 'doc_type' => 'RCV', 'period_ym' => '202610', 'last_number' => 1, 'updated_at' => '2026-10-02 08:30:00+07'],
            ['id' => 2, 'doc_type' => 'SO', 'period_ym' => '202610', 'last_number' => 3, 'updated_at' => '2026-10-15 09:00:00+07'],
            ['id' => 3, 'doc_type' => 'PRO', 'period_ym' => '202610', 'last_number' => 3, 'updated_at' => '2026-10-15 11:00:00+07'],
            ['id' => 4, 'doc_type' => 'WO', 'period_ym' => '202610', 'last_number' => 3, 'updated_at' => '2026-10-15 11:00:00+07'],
            ['id' => 5, 'doc_type' => 'SPBB', 'period_ym' => '202610', 'last_number' => $this->spbbSeqByPeriod['202610'], 'updated_at' => '2026-10-17 08:15:00+07'],
            ['id' => 6, 'doc_type' => 'QCI', 'period_ym' => '202610', 'last_number' => $this->qciSeqByPeriod['202610'], 'updated_at' => '2026-10-17 09:45:00+07'],
            ['id' => 7, 'doc_type' => 'IR', 'period_ym' => '202610', 'last_number' => 3, 'updated_at' => '2026-10-18 14:00:00+07'],
            ['id' => 8, 'doc_type' => 'IRR-RCV', 'period_ym' => '202610', 'last_number' => 3, 'updated_at' => '2026-10-18 15:00:00+07'],
            ['id' => 9, 'doc_type' => 'DO', 'period_ym' => '202610', 'last_number' => 3, 'updated_at' => '2026-10-19 08:00:00+07'],
            // 202611
            ['id' => 10, 'doc_type' => 'RCV', 'period_ym' => '202611', 'last_number' => 1, 'updated_at' => '2026-11-02 08:30:00+07'],
            ['id' => 11, 'doc_type' => 'SO', 'period_ym' => '202611', 'last_number' => 3, 'updated_at' => '2026-11-12 09:00:00+07'],
            ['id' => 12, 'doc_type' => 'SO-REJ', 'period_ym' => '202611', 'last_number' => 1, 'updated_at' => '2026-11-10 10:00:00+07'],
            ['id' => 13, 'doc_type' => 'PRO', 'period_ym' => '202611', 'last_number' => 2, 'updated_at' => '2026-11-12 11:00:00+07'],
            ['id' => 14, 'doc_type' => 'WO', 'period_ym' => '202611', 'last_number' => 2, 'updated_at' => '2026-11-12 11:00:00+07'],
            ['id' => 15, 'doc_type' => 'SPBB', 'period_ym' => '202611', 'last_number' => $this->spbbSeqByPeriod['202611'], 'updated_at' => '2026-11-14 08:15:00+07'],
            ['id' => 16, 'doc_type' => 'QCI', 'period_ym' => '202611', 'last_number' => $this->qciSeqByPeriod['202611'], 'updated_at' => '2026-11-14 09:45:00+07'],
            ['id' => 17, 'doc_type' => 'IR', 'period_ym' => '202611', 'last_number' => 2, 'updated_at' => '2026-11-15 14:00:00+07'],
            ['id' => 18, 'doc_type' => 'IRR-RCV', 'period_ym' => '202611', 'last_number' => 3, 'updated_at' => '2026-11-15 15:00:00+07'],
            ['id' => 19, 'doc_type' => 'DO', 'period_ym' => '202611', 'last_number' => 3, 'updated_at' => '2026-11-16 08:00:00+07'],
            ['id' => 20, 'doc_type' => 'DO-REJ', 'period_ym' => '202611', 'last_number' => 1, 'updated_at' => '2026-11-11 09:00:00+07'],
            // 202612
            ['id' => 21, 'doc_type' => 'RCV', 'period_ym' => '202612', 'last_number' => 2, 'updated_at' => '2026-12-05 09:00:00+07'],
            ['id' => 22, 'doc_type' => 'SO', 'period_ym' => '202612', 'last_number' => 10, 'updated_at' => '2026-12-15 08:30:00+07'],
            ['id' => 23, 'doc_type' => 'RET', 'period_ym' => '202612', 'last_number' => 1, 'updated_at' => '2026-12-05 16:00:00+07'],
            ['id' => 24, 'doc_type' => 'RR', 'period_ym' => '202612', 'last_number' => 1, 'updated_at' => '2026-12-06 10:00:00+07'],
            ['id' => 25, 'doc_type' => 'IRR', 'period_ym' => '202612', 'last_number' => 1, 'updated_at' => '2026-12-06 14:00:00+07'],
            ['id' => 26, 'doc_type' => 'PRO', 'period_ym' => '202612', 'last_number' => 7, 'updated_at' => '2026-12-13 10:00:00+07'],
            ['id' => 27, 'doc_type' => 'WO', 'period_ym' => '202612', 'last_number' => 7, 'updated_at' => '2026-12-13 10:00:00+07'],
            ['id' => 28, 'doc_type' => 'SPBB', 'period_ym' => '202612', 'last_number' => $this->spbbSeqByPeriod['202612'], 'updated_at' => '2026-12-14 08:35:00+07'],
            ['id' => 29, 'doc_type' => 'QCI', 'period_ym' => '202612', 'last_number' => $this->qciSeqByPeriod['202612'], 'updated_at' => '2026-12-13 18:15:00+07'],
            ['id' => 30, 'doc_type' => 'IR', 'period_ym' => '202612', 'last_number' => 2, 'updated_at' => '2026-12-08 14:00:00+07'],
            ['id' => 31, 'doc_type' => 'IRR-RCV', 'period_ym' => '202612', 'last_number' => 2, 'updated_at' => '2026-12-08 15:00:00+07'],
            ['id' => 32, 'doc_type' => 'DO', 'period_ym' => '202612', 'last_number' => 2, 'updated_at' => '2026-12-09 08:00:00+07'],
        ]);
    }

    private function seedMasterLogActivities(): void
    {
        $this->db->table('master_log_activities')->insertBatch([
            ['id' => 1, 'event_category' => 'AUTH', 'domain_code' => 'SYS', 'action' => 'PIN_SETUP', 'status' => 'SUCCESS', 'entity_type' => 'users', 'entity_id' => 2, 'entity_label' => 'sales_jfn', 'document_number' => null, 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => null, 'payload' => json_encode(['method' => 'FIRST_LOGIN', 'mfa_enabled' => true]), 'source' => 'app', 'user_id' => 2, 'actor_username' => 'sales_jfn', 'role_code' => 'sales', 'ip_address' => '192.168.1.10', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-10-01 07:35:00+07'],
            ['id' => 2, 'event_category' => 'MASTER', 'domain_code' => 'SYS', 'action' => 'CREATE', 'status' => 'SUCCESS', 'entity_type' => 'items', 'entity_id' => 1, 'entity_label' => 'FG-KTG-ORI - Keripik Kentang Original 100g', 'document_number' => null, 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => json_encode(['code' => 'FG-KTG-ORI', 'item_type' => 'FG']), 'payload' => json_encode(['unit' => 'PCS']), 'source' => 'app', 'user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master', 'ip_address' => '192.168.1.5', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-10-01 08:00:00+07'],
            ['id' => 3, 'event_category' => 'TRANSACTION', 'domain_code' => 'D1', 'action' => 'APPROVE', 'status' => 'SUCCESS', 'entity_type' => 'sales_orders', 'entity_id' => 1, 'entity_label' => 'SO-202610-0001', 'document_number' => 'SO-202610-0001', 'parent_spbb_id' => null, 'old_values' => json_encode(['status' => 'Submitted']), 'new_values' => json_encode(['status' => 'Approved', 'net_amount' => 8792000]), 'payload' => json_encode(['hpp_zone' => 'AMAN']), 'source' => 'app', 'user_id' => 3, 'actor_username' => 'mgr_so', 'role_code' => 'manager_so', 'ip_address' => '192.168.1.12', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-10-03 10:00:00+07'],
            ['id' => 4, 'event_category' => 'TRANSACTION', 'domain_code' => 'D3', 'action' => 'RECORD_LEFTOVER', 'status' => 'SUCCESS', 'entity_type' => 'work_orders', 'entity_id' => 1, 'entity_label' => 'WO-202610-0001-L1', 'document_number' => 'WO-202610-0001-L1', 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => json_encode(['qty_leftover' => 5, 'qty_consumed' => 195, 'hpp_deduction' => 80000]), 'payload' => json_encode(['warehouse' => 'WH-PROD', 'batch' => 'BTH-RM-202610-001']), 'source' => 'app', 'user_id' => 5, 'actor_username' => 'prod_jfn', 'role_code' => 'production', 'ip_address' => '192.168.1.20', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-10-04 11:35:00+07'],
            ['id' => 5, 'event_category' => 'TRANSACTION', 'domain_code' => 'D2', 'action' => 'POST', 'status' => 'SUCCESS', 'entity_type' => 'spbb_documents', 'entity_id' => 11, 'entity_label' => 'SPBB-202611-0002', 'document_number' => 'SPBB-202611-0002', 'parent_spbb_id' => 10, 'old_values' => json_encode(['status' => 'Requested']), 'new_values' => json_encode(['status' => 'Posted', 'spbb_type' => 'LANJUTAN']), 'payload' => json_encode(['qty_issued' => 5, 'item_code' => 'RM-KTG-01']), 'source' => 'app', 'user_id' => 6, 'actor_username' => 'wh_jfn', 'role_code' => 'warehouse', 'ip_address' => '192.168.1.25', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-11-04 10:00:00+07'],
            ['id' => 6, 'event_category' => 'TRANSACTION', 'domain_code' => 'D4', 'action' => 'QC_FAIL', 'status' => 'SUCCESS', 'entity_type' => 'wo_qc_inspections', 'entity_id' => 13, 'entity_label' => 'QCI-202611-0001', 'document_number' => 'QCI-202611-0001', 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => json_encode(['result_status' => 'TIDAK_LULUS', 'check_sequence' => 1]), 'payload' => json_encode(['wo_number' => 'WO-202611-0001-L1', 'failed_param' => 'QCP-L1-01']), 'source' => 'app', 'user_id' => 7, 'actor_username' => 'qc_jfn', 'role_code' => 'qc_inspector', 'ip_address' => '192.168.1.30', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-11-04 11:40:00+07'],
            ['id' => 7, 'event_category' => 'TRANSACTION', 'domain_code' => 'D4', 'action' => 'QC_PASS', 'status' => 'SUCCESS', 'entity_type' => 'wo_qc_inspections', 'entity_id' => 14, 'entity_label' => 'QCI-202611-0002', 'document_number' => 'QCI-202611-0002', 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => json_encode(['result_status' => 'LULUS', 'check_sequence' => 2]), 'payload' => json_encode(['wo_number' => 'WO-202611-0001-L1']), 'source' => 'app', 'user_id' => 7, 'actor_username' => 'qc_jfn', 'role_code' => 'qc_inspector', 'ip_address' => '192.168.1.30', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-11-04 12:10:00+07'],
            ['id' => 8, 'event_category' => 'TRANSACTION', 'domain_code' => 'D4', 'action' => 'CONFIRM_RECEIVED', 'status' => 'SUCCESS', 'entity_type' => 'delivery_orders', 'entity_id' => 9, 'entity_label' => 'DO-202612-0002', 'document_number' => 'DO-202612-0002', 'parent_spbb_id' => null, 'old_values' => json_encode(['status' => 'Kirim']), 'new_values' => json_encode(['status' => 'Diterima', 'is_billable' => false]), 'payload' => json_encode(['do_type' => 'PENGGANTI']), 'source' => 'app', 'user_id' => 8, 'actor_username' => 'log_jfn', 'role_code' => 'logistics', 'ip_address' => '192.168.1.35', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-12-09 14:00:00+07'],
            ['id' => 9, 'event_category' => 'EXPORT', 'domain_code' => 'D1', 'action' => 'EXPORT', 'status' => 'SUCCESS', 'entity_type' => 'report_export', 'entity_id' => null, 'entity_label' => 'Laporan Laba Rugi Q4 2026 (Okt-Des)', 'document_number' => null, 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => null, 'payload' => json_encode(['format' => 'PDF', 'from' => '2026-10-01', 'to' => '2026-12-13']), 'source' => 'app', 'user_id' => 9, 'actor_username' => 'mgmt_jfn', 'role_code' => 'manajemen', 'ip_address' => '192.168.1.40', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-12-13 09:15:00+07'],
            ['id' => 10, 'event_category' => 'MASTER', 'domain_code' => 'D3', 'action' => 'UPDATE', 'status' => 'SUCCESS', 'entity_type' => 'item_standard_costs', 'entity_id' => 12, 'entity_label' => 'RM-BMB-KJU - Bumbu Keju Cheddar Bubuk', 'document_number' => null, 'parent_spbb_id' => null, 'old_values' => json_encode(['standard_cost' => 60000]), 'new_values' => json_encode(['standard_cost' => 65000, 'effective_date' => '2026-11-15']), 'payload' => json_encode(['reason' => 'Penyesuaian harga standar supplier November 2026']), 'source' => 'app', 'user_id' => 4, 'actor_username' => 'ppic_jfn', 'role_code' => 'ppic_manager', 'ip_address' => '192.168.1.18', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-11-15 08:00:00+07'],
            ['id' => 11, 'event_category' => 'MASTER', 'domain_code' => 'D3', 'action' => 'UPDATE', 'status' => 'SUCCESS', 'entity_type' => 'bom_headers', 'entity_id' => 4, 'entity_label' => 'FG-KTG-ORI v2 (L1-L4 WO-QC)', 'document_number' => null, 'parent_spbb_id' => null, 'old_values' => json_encode(['version' => 1, 'is_active' => false]), 'new_values' => json_encode(['version' => 2, 'is_active' => true]), 'payload' => json_encode(['added_level' => 'L4 Inspeksi Mutu (WO-QC)']), 'source' => 'app', 'user_id' => 4, 'actor_username' => 'ppic_jfn', 'role_code' => 'ppic_manager', 'ip_address' => '192.168.1.18', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-11-25 09:00:00+07'],
            ['id' => 12, 'event_category' => 'TRANSACTION', 'domain_code' => 'D4', 'action' => 'QC_FAIL', 'status' => 'SUCCESS', 'entity_type' => 'wo_qc_inspections', 'entity_id' => 31, 'entity_label' => 'QCI-202612-0012', 'document_number' => 'QCI-202612-0012', 'parent_spbb_id' => null, 'old_values' => json_encode(['status' => 'Completed', 'qc_status' => 'PENDING']), 'new_values' => json_encode(['status' => 'Rework', 'qc_status' => 'TIDAK_LULUS']), 'payload' => json_encode(['wo_number' => 'WO-202612-0004-L2', 'failed_param' => 'QCP-L2-01']), 'source' => 'app', 'user_id' => 7, 'actor_username' => 'qc_jfn', 'role_code' => 'qc_inspector', 'ip_address' => '192.168.1.30', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-12-13 15:15:00+07'],
            ['id' => 13, 'event_category' => 'TRANSACTION', 'domain_code' => 'D3', 'action' => 'RELEASE', 'status' => 'FAILED', 'entity_type' => 'work_orders', 'entity_id' => 42, 'entity_label' => 'WO-202612-0006-L2', 'document_number' => 'WO-202612-0006-L2', 'parent_spbb_id' => null, 'old_values' => json_encode(['status' => 'Draft']), 'new_values' => json_encode(['status' => 'Pending Material']), 'payload' => json_encode(['item_code' => 'RM-BMB-KJU', 'qty_required' => 16, 'qty_available' => 6]), 'source' => 'app', 'user_id' => 5, 'actor_username' => 'prod_jfn', 'role_code' => 'production', 'ip_address' => '192.168.1.20', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-12-14 09:00:00+07'],
            ['id' => 14, 'event_category' => 'AUTH', 'domain_code' => 'SYS', 'action' => 'LOGIN_SUCCESS', 'status' => 'SUCCESS', 'entity_type' => 'auth_session', 'entity_id' => 1, 'entity_label' => 'admin_jfn', 'document_number' => null, 'parent_spbb_id' => null, 'old_values' => null, 'new_values' => null, 'payload' => json_encode(['method' => 'TOTP']), 'source' => 'app', 'user_id' => 1, 'actor_username' => 'admin_jfn', 'role_code' => 'admin_master', 'ip_address' => '192.168.1.5', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-12-13 08:00:00+07'],
            ['id' => 15, 'event_category' => 'TRANSACTION', 'domain_code' => 'D1', 'action' => 'PAYMENT_PAID', 'status' => 'SUCCESS', 'entity_type' => 'delivery_orders', 'entity_id' => 4, 'entity_label' => 'DO-202611-0001', 'document_number' => 'DO-202611-0001', 'parent_spbb_id' => null, 'old_values' => json_encode(['payment_status' => 'BELUM']), 'new_values' => json_encode(['payment_status' => 'LUNAS', 'payment_reference' => 'TRF-BCA-20261122-001']), 'payload' => json_encode(['payment_due_date' => '2026-11-24']), 'source' => 'app', 'user_id' => 2, 'actor_username' => 'sales_jfn', 'role_code' => 'sales', 'ip_address' => '192.168.1.10', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-11-22 10:15:00+07'],
            ['id' => 16, 'event_category' => 'TRANSACTION', 'domain_code' => 'D1', 'action' => 'SUBMIT_WITH_GUARANTEE', 'status' => 'SUCCESS', 'entity_type' => 'sales_orders', 'entity_id' => 10, 'entity_label' => 'SO-202612-0003', 'document_number' => 'SO-202612-0003', 'parent_spbb_id' => null, 'old_values' => json_encode(['status' => 'Draft']), 'new_values' => json_encode(['status' => 'Pending Approval', 'approval_level' => 'DIREKSI']), 'payload' => json_encode(['guarantee_type' => 'DP', 'guarantee_value' => 10000000, 'required_guarantee_amount' => 8308000]), 'source' => 'app', 'user_id' => 2, 'actor_username' => 'sales_jfn', 'role_code' => 'sales', 'ip_address' => '192.168.1.10', 'user_agent' => 'Mozilla/5.0', 'created_at' => '2026-12-12 10:05:00+07'],
        ]);
    }
}

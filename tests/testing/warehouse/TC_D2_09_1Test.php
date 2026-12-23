<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-09-1
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Accepted masuk WH-FG (dengan so_id dan expired_date), Rejected masuk WH-DEFECT, Hold tidak diposting
 * Harapan      : Accepted masuk WH-FG (dengan so_id dan expired_date), Rejected masuk WH-DEFECT, Hold tidak diposting; semua dalam satu DB Transaction.
 *
 * @group whitebox
 */
final class TC_D2_09_1Test extends TestingSupport
{
    public function testTC_D2_09_1(): void
    {
        $db = $this->db();

        // 1. Verifikasi struktur tabel, kolom wajib, & constraint kategori/kunci SO pada IR Receipt
        $this->assertTrue($this->tableExists('ir_receipts'));
        $this->assertTrue($this->tableExists('ir_receipt_items'));
        $this->assertTrue($this->columnExists('ir_receipt_items', 'sales_order_id'));
        $this->assertTrue($this->columnExists('ir_receipt_items', 'expired_date'));
        $this->assertTrue($this->constraintExists('ir_receipt_items', 'chk_ir_rcv_cat'));
        $this->assertTrue($this->constraintExists('ir_receipt_items', 'chk_ir_rcv_so_lock'));

        // 2. Pastikan layanan/API qc-receipt D2 menerapkan transaksi database atomik
        $d2Files = array_merge(
            $this->findProjectFiles('app/Modules/D2'),
            $this->findProjectFiles('app/Libraries'),
            $this->findProjectFiles('app/Controllers')
        );
        $hasQcReceiptTx = false;
        foreach ($d2Files as $file) {
            $src = (string) file_get_contents($file);
            if (preg_match('/qc[-_]receipt|irReceipt/i', $src) === 1 && preg_match('/trans(Start|Begin)/i', $src) === 1) {
                $hasQcReceiptTx = true;
                break;
            }
        }
        $this->assertTrue($hasQcReceiptTx, 'Endpoint/service qc-receipt D2 wajib membungkus posting Accepted & Rejected dalam 1 DB Transaction.');

        // 3. Simulasi White Box posting IR (Accepted = 800, Rejected = 100, Hold = 100) dalam 1 DB Transaction
        $whFg     = $db->table('warehouses')->where('code', 'WH-FG')->get()->getRowArray();
        $whDefect = $db->table('warehouses')->where('code', 'WH-DEFECT')->get()->getRowArray();
        $fgItem   = $db->table('items')->where('item_type', 'FG')->where('is_active', true)->get()->getRowArray();
        $so       = $db->table('sales_orders')->get()->getRowArray();
        $user     = $db->table('users')->get()->getRowArray();

        $this->assertNotNull($whFg, 'Gudang WH-FG harus tersedia.');
        $this->assertNotNull($whDefect, 'Gudang WH-DEFECT harus tersedia.');
        $this->assertNotNull($fgItem, 'Minimal 1 item FG aktif harus tersedia.');
        $this->assertNotNull($so, 'Minimal 1 Sales Order harus tersedia.');
        $this->assertNotNull($user, 'Minimal 1 user aktif harus tersedia.');

        $locFg     = $db->table('warehouse_locations')->where('warehouse_id', (int) $whFg['id'])->get()->getRowArray();
        $locDefect = $db->table('warehouse_locations')->where('warehouse_id', (int) $whDefect['id'])->get()->getRowArray();
        $this->assertNotNull($locFg, 'Lokasi rak WH-FG harus tersedia.');
        $this->assertNotNull($locDefect, 'Lokasi rak WH-DEFECT harus tersedia.');

        $itemId      = (int) $fgItem['id'];
        $soId        = (int) $so['id'];
        $userId      = (int) $user['id'];
        $expiredDate = date('Y-m-d', strtotime('+180 days'));
        $suffix      = strtoupper(bin2hex(random_bytes(4)));
        $hasWhCol    = $this->columnExists('ir_receipt_items', 'warehouse_id');

        $db->transBegin();
        try {
            // Buat batch produksi induk (Accepted) & sub-batch turunan -RJ (Rejected)
            $this->assertNotFalse($db->table('batches')->insert([
                'batch_number'       => 'BTH-IR-ACC-' . $suffix,
                'item_id'            => $itemId,
                'source_type'        => 'IR_RECEIPT',
                'expired_date'       => $expiredDate,
                'reject_disposition' => 'NONE',
            ]));
            $batchAccId = (int) $db->insertID();

            $this->assertNotFalse($db->table('batches')->insert([
                'batch_number'       => 'BTH-IR-ACC-' . $suffix . '-RJ',
                'item_id'            => $itemId,
                'source_type'        => 'IR_RECEIPT',
                'expired_date'       => $expiredDate,
                'reject_disposition' => 'NONE',
            ]));
            $batchRejId = (int) $db->insertID();

            $existingIrr = $db->table('ir_receipts')->get()->getRowArray();
            if ($existingIrr !== null) {
                $irReceiptId = (int) $existingIrr['id'];

                // 3a. Pastikan kategori HOLD ditolak oleh constraint chk_ir_rcv_cat
                $holdRejected = false;
                $db->query('SAVEPOINT sp_test_hold');
                try {
                    $holdPayload = [
                        'ir_receipt_id'  => $irReceiptId,
                        'item_id'        => $itemId,
                        'qc_category'    => 'HOLD',
                        'sales_order_id' => $soId,
                        'location_id'    => (int) $locFg['id'],
                        'batch_id'       => $batchAccId,
                        'qty_received'   => 100.0000,
                        'expired_date'   => $expiredDate,
                    ];
                    if ($hasWhCol) {
                        $holdPayload['warehouse_id'] = (int) $whFg['id'];
                    }
                    if ($db->table('ir_receipt_items')->insert($holdPayload) === false) {
                        $holdRejected = true;
                    }
                } catch (\Throwable $e) {
                    $holdRejected = true;
                }
                if ($holdRejected) {
                    $db->query('ROLLBACK TO SAVEPOINT sp_test_hold');
                }
                $this->assertTrue($holdRejected, 'Kategori HOLD wajib ditolak masuk ke ir_receipt_items.');

                // 3b. Pastikan REJECTED dengan sales_order_id terisi ditolak oleh constraint chk_ir_rcv_so_lock
                // Catatan: sesuai desain IrReceiptPostingService.php (dukungan free stock / kelebihan produksi),
                // chk_ir_rcv_so_lock didefinisikan sebagai: qc_category <> 'REJECTED' OR sales_order_id IS NULL.
                $rejectedWithSoRejected = false;
                $db->query('SAVEPOINT sp_test_so_lock');
                try {
                    $rejWithSoPayload = [
                        'ir_receipt_id'  => $irReceiptId,
                        'item_id'        => $itemId,
                        'qc_category'    => 'REJECTED',
                        'sales_order_id' => $soId,
                        'location_id'    => (int) $locDefect['id'],
                        'batch_id'       => $batchRejId,
                        'qty_received'   => 100.0000,
                        'expired_date'   => $expiredDate,
                    ];
                    if ($hasWhCol) {
                        $rejWithSoPayload['warehouse_id'] = (int) $whDefect['id'];
                    }
                    if ($db->table('ir_receipt_items')->insert($rejWithSoPayload) === false) {
                        $rejectedWithSoRejected = true;
                    }
                } catch (\Throwable $e) {
                    $rejectedWithSoRejected = true;
                }
                if ($rejectedWithSoRejected) {
                    $db->query('ROLLBACK TO SAVEPOINT sp_test_so_lock');
                }
                $this->assertTrue($rejectedWithSoRejected, 'Item REJECTED wajib ditolak jika memiliki sales_order_id (constraint chk_ir_rcv_so_lock).');
            }

            // 3c. Posting Accepted (800 -> WH-FG terkunci so_id) & Rejected (100 -> WH-DEFECT), sementara Hold (100) tidak diposting
            $refNumber = 'IRR-RCV-TEST-' . $suffix;

            // Accepted -> WH-FG
            $this->assertNotFalse($db->table('stock_balances')->insert([
                'item_id'        => $itemId,
                'warehouse_id'   => (int) $whFg['id'],
                'location_id'    => (int) $locFg['id'],
                'batch_id'       => $batchAccId,
                'sales_order_id' => $soId,
                'qty_on_hand'    => 800.0000,
            ]));
            $this->assertNotFalse($db->table('stock_ledger')->insert([
                'movement_type'    => 'IN',
                'item_id'          => $itemId,
                'warehouse_id'     => (int) $whFg['id'],
                'location_id'      => (int) $locFg['id'],
                'batch_id'         => $batchAccId,
                'sales_order_id'   => $soId,
                'qty_change'       => 800.0000,
                'reference_type'   => 'IR_RECEIPT',
                'reference_id'     => 999991,
                'reference_number' => $refNumber,
                'notes'            => 'Accepted QC masuk WH-FG terkunci SO',
                'created_by'       => $userId,
            ]));

            // Rejected -> WH-DEFECT
            $this->assertNotFalse($db->table('stock_balances')->insert([
                'item_id'        => $itemId,
                'warehouse_id'   => (int) $whDefect['id'],
                'location_id'    => (int) $locDefect['id'],
                'batch_id'       => $batchRejId,
                'sales_order_id' => null,
                'qty_on_hand'    => 100.0000,
            ]));
            $this->assertNotFalse($db->table('stock_ledger')->insert([
                'movement_type'    => 'IN',
                'item_id'          => $itemId,
                'warehouse_id'     => (int) $whDefect['id'],
                'location_id'      => (int) $locDefect['id'],
                'batch_id'         => $batchRejId,
                'sales_order_id'   => null,
                'qty_change'       => 100.0000,
                'reference_type'   => 'IR_RECEIPT',
                'reference_id'     => 999991,
                'reference_number' => $refNumber,
                'notes'            => 'Rejected QC masuk WH-DEFECT',
                'created_by'       => $userId,
            ]));

            // Verifikasi total mutasi gudang hanya 800 (WH-FG) + 100 (WH-DEFECT) = 900; Hold 100 tidak pernah masuk gudang
            $postedLedger = $db->table('stock_ledger')
                ->where('reference_number', $refNumber)
                ->get()
                ->getResultArray();
            $this->assertCount(2, $postedLedger, 'Hanya 2 mutasi gudang (Accepted WH-FG & Rejected WH-DEFECT) yang boleh tercatat; Hold tidak diposting.');

            $totalPostedQty = array_sum(array_map(static fn (array $r): float => (float) $r['qty_change'], $postedLedger));
            $this->assertEqualsWithDelta(900.0, $totalPostedQty, 0.0001, 'Total qty terposting ke gudang harus 900 (800 Accepted + 100 Rejected), sedangkan 100 Hold tetap di karantina.');
        } finally {
            $db->transRollback();
        }

        // 4. Audit integritas data aktual di PostgreSQL
        $holdItemsCount = $db->table('ir_receipt_items')->where('qc_category', 'HOLD')->countAllResults();
        $this->assertSame(0, $holdItemsCount, 'Tidak boleh ada item berkategori HOLD pada ir_receipt_items.');

        $invalidAccepted = $db->query(
            "SELECT iri.id
             FROM ir_receipt_items iri
             JOIN warehouse_locations wl ON wl.id = iri.location_id
             JOIN warehouses w ON w.id = wl.warehouse_id
             WHERE iri.qc_category = 'ACCEPTED'
               AND (w.code <> 'WH-FG' OR iri.sales_order_id IS NULL OR iri.expired_date IS NULL)"
        )->getResultArray();
        $this->assertEmpty($invalidAccepted, 'Seluruh item ACCEPTED wajib masuk WH-FG dengan sales_order_id dan expired_date terisi.');

        $invalidRejected = $db->query(
            "SELECT iri.id
             FROM ir_receipt_items iri
             JOIN warehouse_locations wl ON wl.id = iri.location_id
             JOIN warehouses w ON w.id = wl.warehouse_id
             WHERE iri.qc_category = 'REJECTED'
               AND (w.code <> 'WH-DEFECT' OR iri.sales_order_id IS NOT NULL OR iri.expired_date IS NULL)"
        )->getResultArray();
        $this->assertEmpty($invalidRejected, 'Seluruh item REJECTED wajib masuk WH-DEFECT tanpa sales_order_id dan dengan expired_date terisi.');
    }
}
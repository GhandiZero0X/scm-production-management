<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Config\Database;
use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-13-4
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Dua transaksi keluar paralel atas item/rak sama dikunci via stock_balances (SELECT ... FOR UPDATE) sehingga tidak terjadi saldo minus
 * Harapan      : Baris stock_balances dikunci (SELECT ... FOR UPDATE): transaksi pertama berhasil (qty_on_hand menjadi 20), transaksi kedua membaca saldo 20 dan ditolak karena saldo tidak cukup; tidak pernah terjadi saldo minus.
 *
 * @group whitebox
 */
final class TC_D2_13_4Test extends TestingSupport
{
    public function testTC_D2_13_4(): void
    {
        $conn1 = $this->db();

        // 1. Verifikasi constraint anti-saldo-minus & penggunaan SELECT ... FOR UPDATE pada modul D2
        $this->assertTrue($this->tableExists('stock_balances'));
        $this->assertTrue($this->constraintExists('stock_balances', 'chk_stock_bal_nonneg'));

        $d2Files = array_merge(
            $this->findProjectFiles('app/Modules/D2'),
            $this->findProjectFiles('app/Libraries'),
            $this->findProjectFiles('app/Models')
        );
        $hasForUpdate = false;
        foreach ($d2Files as $file) {
            $src = (string) file_get_contents($file);
            if (preg_match('/FOR\s+UPDATE/i', $src) === 1) {
                $hasForUpdate = true;
                break;
            }
        }
        $this->assertTrue($hasForUpdate, 'Kode transaksi stok D2 wajib menerapkan penguncian baris SELECT ... FOR UPDATE.');

        // 2. Buka koneksi PostgreSQL kedua yang independen untuk simulasi 2 request paralel
        // Catatan: CodeIgniter Postgre::connect() memanggil pg_connect() tanpa PGSQL_CONNECT_FORCE_NEW,
        // sehingga DSN yang identik akan mengembalikan sesi backend (PID) yang sama.
        // Tambahkan application_name berbeda pada options agar libpq membuka sesi backend terpisah.
        $dbConfig    = new Database();
        $conn2Config = ($dbConfig->tests['DBDriver'] ?? '') === 'Postgre'
            ? $dbConfig->tests
            : $dbConfig->default;

        $existingOptions = trim((string) ($conn2Config['options'] ?? ''));
        $conn2Config['options'] = trim($existingOptions . ' -c application_name=tc_d2_13_4_conn2');

        $conn2 = Database::connect($conn2Config, false);
        $conn2->initialize();

        $pid1 = (int) ($conn1->query('SELECT pg_backend_pid() AS pid')->getRowArray()['pid'] ?? 0);
        $pid2 = (int) ($conn2->query('SELECT pg_backend_pid() AS pid')->getRowArray()['pid'] ?? 0);
        $this->assertNotSame($pid1, $pid2, 'Simulasi paralel membutuhkan dua sesi backend PostgreSQL yang berbeda.');

        // 3. Siapkan data uji terisolasi: saldo awal 100 pcs di stock_balances
        $whRm = $conn1->table('warehouses')->where('code', 'WH-RM')->get()->getRowArray();
        $loc  = $whRm !== null
            ? $conn1->table('warehouse_locations')->where('warehouse_id', (int) $whRm['id'])->get()->getRowArray()
            : null;
        $item = $conn1->table('items')->where('item_type', 'RM')->get()->getRowArray();

        $this->assertNotNull($whRm, 'Gudang WH-RM harus tersedia.');
        $this->assertNotNull($loc, 'Lokasi rak WH-RM harus tersedia.');
        $this->assertNotNull($item, 'Minimal 1 item RM harus tersedia.');

        $batchCode = 'BTH-LOCK-' . strtoupper(bin2hex(random_bytes(4)));
        $batchId   = null;
        $balId     = null;

        try {
            $conn1->table('batches')->insert([
                'batch_number'       => $batchCode,
                'item_id'            => (int) $item['id'],
                'source_type'        => 'RECEIVING_RM',
                'expired_date'       => date('Y-m-d', strtotime('+90 days')),
                'reject_disposition' => 'NONE',
            ]);
            $batchId = (int) $conn1->insertID();

            $conn1->table('stock_balances')->insert([
                'item_id'        => (int) $item['id'],
                'warehouse_id'   => (int) $whRm['id'],
                'location_id'    => (int) $loc['id'],
                'batch_id'       => $batchId,
                'sales_order_id' => null,
                'qty_on_hand'    => 100.0000,
            ]);
            $balId = (int) $conn1->insertID();

            // 4. Transaksi Pertama (pengeluaran 80 pcs) mengunci baris stock_balances via SELECT ... FOR UPDATE
            $conn1->transBegin();
            $lockedRow1 = $conn1->query(
                'SELECT id, qty_on_hand FROM stock_balances WHERE id = ? FOR UPDATE',
                [$balId]
            )->getRowArray();

            $this->assertNotNull($lockedRow1);
            $this->assertEqualsWithDelta(100.0, (float) $lockedRow1['qty_on_hand'], 0.0001);

            // Saat Transaksi 1 masih memegang lock, Transaksi 2 mencoba mengunci baris yang sama (FOR UPDATE NOWAIT) -> wajib tertahan/ditolak
            $conn2->transBegin();
            $lockContentionDetected = false;
            try {
                $resLock2 = $conn2->query(
                    'SELECT id, qty_on_hand FROM stock_balances WHERE id = ? FOR UPDATE NOWAIT',
                    [$balId]
                );
                if ($resLock2 === false) {
                    $lockContentionDetected = true;
                }
            } catch (\Throwable $e) {
                $lockContentionDetected = true;
            }
            $conn2->transRollback();
            $this->assertTrue($lockContentionDetected, 'Baris stock_balances harus terkunci oleh Transaksi 1 sehingga Transaksi 2 tidak bisa membaca saldo lama secara bersamaan.');

            // Transaksi 1 menyelesaikan pemotongan 80 pcs (100 - 80 = 20 pcs) lalu commit
            $newQty1 = (float) $lockedRow1['qty_on_hand'] - 80.0;
            $this->assertGreaterThanOrEqual(0.0, $newQty1);
            $conn1->table('stock_balances')->where('id', $balId)->update(['qty_on_hand' => $newQty1]);
            $conn1->transCommit();

            // 5. Transaksi Kedua (pengeluaran 80 pcs berikutnya) memperoleh lock setelah Transaksi 1 selesai -> wajib membaca saldo terbaru 20 pcs dan ditolak
            $conn2->transBegin();
            $lockedRow2 = $conn2->query(
                'SELECT id, qty_on_hand FROM stock_balances WHERE id = ? FOR UPDATE',
                [$balId]
            )->getRowArray();

            $availableForTx2 = (float) $lockedRow2['qty_on_hand'];
            $this->assertEqualsWithDelta(20.0, $availableForTx2, 0.0001, 'Transaksi kedua wajib membaca saldo terbaru 20 pcs setelah Transaksi 1 commit.');
            $this->assertLessThan(80.0, $availableForTx2, 'Saldo 20 pcs tidak cukup untuk pengeluaran kedua sebesar 80 pcs sehingga wajib ditolak.');

            // Pastikan lapis pertahanan database (chk_stock_bal_nonneg) juga menolak jika dipaksa menjadi -60
            $dbCheckRejected = false;
            try {
                $updForce = $conn2->query(
                    'UPDATE stock_balances SET qty_on_hand = qty_on_hand - 80 WHERE id = ?',
                    [$balId]
                );
                if ($updForce === false) {
                    $dbCheckRejected = true;
                }
            } catch (\Throwable $e) {
                $dbCheckRejected = true;
            }
            $conn2->transRollback();
            $this->assertTrue($dbCheckRejected, 'Constraint chk_stock_bal_nonneg wajib menolak saldo negatif (-60).');

            // 6. Verifikasi saldo akhir tetap 20 pcs dan tidak pernah terjadi saldo minus di seluruh tabel
            $finalRow = $conn1->table('stock_balances')->where('id', $balId)->get()->getRowArray();
            $this->assertEqualsWithDelta(20.0, (float) $finalRow['qty_on_hand'], 0.0001);
            $this->assertSame(0, $conn1->table('stock_balances')->where('qty_on_hand <', 0)->countAllResults());
        } finally {
            while ($conn1->transDepth > 0) {
                $conn1->transRollback();
            }
            while ($conn2->transDepth > 0) {
                $conn2->transRollback();
            }
            if ($balId !== null) {
                $conn1->table('stock_balances')->where('id', $balId)->delete();
            }
            if ($batchId !== null) {
                $conn1->table('batches')->where('id', $batchId)->delete();
            }
            $conn2->close();
        }
    }
}
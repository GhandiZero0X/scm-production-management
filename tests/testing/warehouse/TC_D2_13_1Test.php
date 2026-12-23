<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-13-1
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Kegagalan di tengah posting membatalkan seluruh perubahan (rollback penuh)
 * Harapan      : Seluruh perubahan dibatalkan (rollback penuh); tidak ada data setengah jalan dan muncul pesan kegagalan.
 *
 * @group whitebox
 */
final class TC_D2_13_1Test extends TestingSupport
{
    public function testTC_D2_13_1(): void
    {
        // 1. Verifikasi tabel inti transaksi & ledger tersedia
        $this->assertTrue($this->tableExists('stock_balances'));
        $this->assertTrue($this->tableExists('stock_ledger'));
        $this->assertTrue($this->tableExists('delivery_orders'));

        $db         = $this->db();
        $sampleBal  = $db->table('stock_balances')->where('qty_on_hand >=', 1)->get()->getRowArray();
        $sampleUser = $db->table('users')->get()->getRowArray();
        $sampleDo   = $db->table('delivery_orders')->get()->getRowArray();

        $this->assertNotNull($sampleBal, 'Minimal 1 baris stock_balances dengan saldo >= 1 diperlukan untuk simulasi rollback.');
        $this->assertNotNull($sampleUser, 'Minimal 1 user aktif diperlukan untuk simulasi rollback.');

        $balId          = (int) $sampleBal['id'];
        $originalQty    = (float) $sampleBal['qty_on_hand'];
        $ledgerCountBefore = $db->table('stock_ledger')->countAllResults();
        $originalDoNotes   = $sampleDo !== null ? $sampleDo['delivery_notes'] : null;

        // 2. Simulasi White Box: mutasi saldo + insert ledger + ubah dokumen, lalu paksa gagal di tengah transaksi
        $caughtError = '';
        $db->transBegin();
        try {
            // Langkah A: Kurangi saldo di stock_balances
            $db->table('stock_balances')
                ->where('id', $balId)
                ->update(['qty_on_hand' => $originalQty - 1.0]);

            // Langkah B: Catat mutasi OUT di stock_ledger
            $db->table('stock_ledger')->insert([
                'movement_type'    => 'OUT',
                'item_id'          => (int) $sampleBal['item_id'],
                'warehouse_id'     => (int) $sampleBal['warehouse_id'],
                'location_id'      => (int) $sampleBal['location_id'],
                'batch_id'         => (int) $sampleBal['batch_id'],
                'sales_order_id'   => $sampleBal['sales_order_id'] !== null ? (int) $sampleBal['sales_order_id'] : null,
                'qty_change'       => -1.0000,
                'reference_type'   => 'DO_OUT',
                'reference_id'     => 999999,
                'reference_number' => 'DO-ROLLBACK-TEST',
                'notes'            => 'Simulasi kegagalan di tengah posting',
                'created_by'       => (int) $sampleUser['id'],
            ]);

            // Langkah C: Ubah catatan dokumen DO (jika ada) sebelum commit
            if ($sampleDo !== null) {
                $db->table('delivery_orders')
                    ->where('id', (int) $sampleDo['id'])
                    ->update(['delivery_notes' => 'UNCOMMITTED_MID_POSTING_STATE']);
            }

            // Paksa kegagalan di tengah posting (mis. layanan D1 gagal merespons sebelum commit)
            throw new \RuntimeException('Kegagalan layanan lintas domain saat posting transaksi: seluruh perubahan dibatalkan.');
        } catch (\Throwable $e) {
            $caughtError = $e->getMessage();
            $db->transRollback();
        }

        // 3. Verifikasi pesan kegagalan muncul & seluruh perubahan dibatalkan 100% (rollback penuh)
        $this->assertNotEmpty($caughtError, 'Pesan kegagalan transaksi wajib muncul saat posting gagal.');

        $rollbackLedgerRows = $db->table('stock_ledger')
            ->where('reference_number', 'DO-ROLLBACK-TEST')
            ->countAllResults();
        $this->assertSame(0, $rollbackLedgerRows, 'Tidak boleh ada baris stock_ledger yang tersisa setelah rollback.');
        $this->assertSame($ledgerCountBefore, $db->table('stock_ledger')->countAllResults(), 'Total baris stock_ledger harus kembali seperti semula.');

        $afterBal = $db->table('stock_balances')->where('id', $balId)->get()->getRowArray();
        $this->assertEqualsWithDelta($originalQty, (float) $afterBal['qty_on_hand'], 0.0001, 'Saldo stock_balances wajib kembali ke nilai awal.');

        if ($sampleDo !== null) {
            $afterDo = $db->table('delivery_orders')->where('id', (int) $sampleDo['id'])->get()->getRowArray();
            $this->assertSame($originalDoNotes, $afterDo['delivery_notes'], 'Status/data dokumen DO wajib kembali ke kondisi sebelum posting.');
        }

        // 4. Audit integritas DB: pastikan tidak ada dokumen DO setengah jalan (Siap Kirim tapi sudah ada DO_OUT, atau Kirim/Diterima tanpa DO_OUT)
        $halfwayDraftDo = $db->query(
            "SELECT d.do_number
             FROM delivery_orders d
             JOIN stock_ledger sl ON sl.reference_type = 'DO_OUT' AND sl.reference_id = d.id
             WHERE d.status = 'Siap Kirim'"
        )->getResultArray();
        $this->assertEmpty($halfwayDraftDo, 'DO berstatus Siap Kirim tidak boleh memiliki mutasi DO_OUT di stock_ledger.');

        $halfwaySentDo = $db->query(
            "SELECT d.do_number
             FROM delivery_orders d
             LEFT JOIN stock_ledger sl ON sl.reference_type = 'DO_OUT' AND sl.reference_id = d.id
             WHERE d.status IN ('Kirim', 'Diterima') AND sl.id IS NULL"
        )->getResultArray();
        $this->assertEmpty($halfwaySentDo, 'DO berstatus Kirim/Diterima wajib memiliki mutasi DO_OUT lengkap di stock_ledger.');
    }
}
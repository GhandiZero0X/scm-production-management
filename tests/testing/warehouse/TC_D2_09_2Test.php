<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-09-2
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Dokumen IR tidak valid ditolak dan dikembalikan ke QC
 * Harapan      : Ditolak dan dikembalikan ke QC dengan pesan yang sesuai (mis. “Dokumen IR atau RET ini sudah pernah diposting sebelumnya.”); stok tidak berubah.
 *
 * @group whitebox
 */
final class TC_D2_09_2Test extends TestingSupport
{
    public function testTC_D2_09_2(): void
    {
        $db = $this->db();

        // 1. Verifikasi kolom, NOT NULL expired_date, & unique index anti double-posting pada IR Receipt
        $this->assertTrue($this->tableExists('ir_receipts'));
        $this->assertTrue($this->tableExists('ir_receipt_items'));
        $this->assertTrue($this->columnExists('ir_receipts', 'idempotency_key'));
        $this->assertTrue($this->columnExists('ir_receipt_items', 'expired_date'));

        $notNullChecks = [
            ['table' => 'batches', 'column' => 'expired_date'],
            ['table' => 'ir_receipt_items', 'column' => 'expired_date'],
        ];
        foreach ($notNullChecks as $chk) {
            $colMeta = $db->query(
                "SELECT is_nullable
                 FROM information_schema.columns
                 WHERE table_schema = 'public' AND table_name = ? AND column_name = ?",
                [$chk['table'], $chk['column']]
            )->getRowArray();
            $this->assertNotNull($colMeta, "Kolom {$chk['table']}.{$chk['column']} harus ditemukan.");
            $this->assertSame('NO', $colMeta['is_nullable'], "Kolom {$chk['table']}.{$chk['column']} wajib NOT NULL.");
        }

        $idempUnique = $db->query(
            "SELECT 1
             FROM pg_index i
             JOIN pg_class t ON t.oid = i.indrelid
             JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = ANY(i.indkey)
             WHERE t.relname = 'ir_receipts'
               AND a.attname = 'idempotency_key'
               AND i.indisunique = true"
        )->getRowArray();
        $this->assertNotNull($idempUnique, 'Kolom ir_receipts.idempotency_key wajib memiliki unique constraint/index.');

        $irUniqueIdx = $db->query(
            "SELECT 1
             FROM pg_index i
             JOIN pg_class t ON t.oid = i.indrelid
             JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = ANY(i.indkey)
             WHERE t.relname = 'ir_receipts'
               AND a.attname = 'inspection_report_id'
               AND i.indisunique = true"
        )->getRowArray();
        $this->assertNotNull($irUniqueIdx, 'Tabel ir_receipts wajib memiliki partial unique index pada inspection_report_id untuk mencegah posting awal ganda.');

        // 2. Simulasi White Box penolakan dokumen IR tidak valid & memastikan stok tidak berubah
        $fgItem  = $db->table('items')->where('item_type', 'FG')->where('is_active', true)->get()->getRowArray();
        $user    = $db->table('users')->get()->getRowArray();
        $irRow   = $db->table('inspection_reports')->get()->getRowArray();
        $this->assertNotNull($fgItem, 'Minimal 1 item FG aktif harus tersedia.');
        $this->assertNotNull($user, 'Minimal 1 user aktif harus tersedia.');

        $balanceCountBefore = $db->table('stock_balances')->countAllResults();
        $ledgerCountBefore  = $db->table('stock_ledger')->countAllResults();
        $totalQtyBefore     = (float) ($db->query('SELECT COALESCE(SUM(qty_on_hand), 0) AS total FROM stock_balances')->getRowArray()['total'] ?? 0);

        $suffix = strtoupper(bin2hex(random_bytes(4)));

        $db->transBegin();
        try {
            // 2a. Uji penolakan saat expired_date kosong (NULL)
            $nullExpRejected = false;
            $db->query('SAVEPOINT sp_ir_null_exp');
            try {
                $resBatch = $db->table('batches')->insert([
                    'batch_number'       => 'BTH-IR-NULLEXP-' . $suffix,
                    'item_id'            => (int) $fgItem['id'],
                    'source_type'        => 'IR_RECEIPT',
                    'expired_date'       => null,
                    'reject_disposition' => 'NONE',
                ]);
                if ($resBatch === false) {
                    $nullExpRejected = true;
                }
            } catch (\Throwable $e) {
                $nullExpRejected = true;
            }
            if ($nullExpRejected) {
                $db->query('ROLLBACK TO SAVEPOINT sp_ir_null_exp');
            }
            $this->assertTrue($nullExpRejected, 'Dokumen IR dengan expired_date kosong wajib ditolak.');

            // 2b. Uji penolakan saat dokumen IR sudah pernah diposting sebelumnya
            if ($irRow !== null) {
                $irId       = (int) $irRow['id'];
                $alreadyIrr = $db->table('ir_receipts')
                    ->where('inspection_report_id', $irId)
                    ->where('hold_resolution_id IS NULL')
                    ->get()
                    ->getRowArray();

                if ($alreadyIrr === null) {
                    $this->assertNotFalse($db->table('ir_receipts')->insert([
                        'ir_receipt_number'    => 'IRR-RCV-DUP1-' . $suffix,
                        'inspection_report_id' => $irId,
                        'hold_resolution_id'   => null,
                        'receipt_date'         => date('Y-m-d'),
                        'idempotency_key'      => 'IDEMP-IR-1-' . $suffix,
                        'posted_by'            => (int) $user['id'],
                    ]));
                }

                // Percobaan posting ulang untuk inspection_report_id yang sama -> wajib ditolak
                $dupIrRejected = false;
                $db->query('SAVEPOINT sp_ir_dup_post');
                try {
                    $resDup = $db->table('ir_receipts')->insert([
                        'ir_receipt_number'    => 'IRR-RCV-DUP2-' . $suffix,
                        'inspection_report_id' => $irId,
                        'hold_resolution_id'   => null,
                        'receipt_date'         => date('Y-m-d'),
                        'idempotency_key'      => 'IDEMP-IR-2-' . $suffix,
                        'posted_by'            => (int) $user['id'],
                    ]);
                    if ($resDup === false) {
                        $dupIrRejected = true;
                    }
                } catch (\Throwable $e) {
                    $dupIrRejected = true;
                }
                if ($dupIrRejected) {
                    $db->query('ROLLBACK TO SAVEPOINT sp_ir_dup_post');
                }
                $this->assertTrue($dupIrRejected, 'Dokumen IR yang sudah pernah diposting sebelumnya wajib ditolak.');
            }

            // Pastikan stok di stock_balances dan stock_ledger sama sekali tidak berubah
            $this->assertSame($balanceCountBefore, $db->table('stock_balances')->countAllResults(), 'Jumlah baris stock_balances tidak boleh berubah saat IR ditolak.');
            $this->assertSame($ledgerCountBefore, $db->table('stock_ledger')->countAllResults(), 'Jumlah baris stock_ledger tidak boleh berubah saat IR ditolak.');
            $totalQtyAfter = (float) ($db->query('SELECT COALESCE(SUM(qty_on_hand), 0) AS total FROM stock_balances')->getRowArray()['total'] ?? 0);
            $this->assertEqualsWithDelta($totalQtyBefore, $totalQtyAfter, 0.0001, 'Total saldo stok tidak boleh berubah saat dokumen IR ditolak.');
        } finally {
            $db->transRollback();
        }

        // 3. Audit integritas data aktual di PostgreSQL
        $this->assertSame(0, $db->table('ir_receipt_items')->where('expired_date IS NULL')->countAllResults());
        $dupInitialIr = $db->query(
            "SELECT inspection_report_id, COUNT(*) AS cnt
             FROM ir_receipts
             WHERE hold_resolution_id IS NULL
             GROUP BY inspection_report_id
             HAVING COUNT(*) > 1"
        )->getResultArray();
        $this->assertEmpty($dupInitialIr, 'Tidak boleh ada dokumen IR awal yang diposting lebih dari sekali.');
    }
}
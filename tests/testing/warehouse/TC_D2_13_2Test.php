<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-13-2
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : Kirim ganda (double submit) tidak menggandakan stok atau dokumen
 * Harapan      : Hanya satu posting yang diproses; stok dan dokumen tidak ganda, request kedua ditolak.
 *
 * @group whitebox
 */
final class TC_D2_13_2Test extends TestingSupport
{
    public function testTC_D2_13_2(): void
    {
        $db = $this->db();

        // 1. Verifikasi kolom & unique index idempotency_key aktif pada seluruh tabel posting D2
        foreach (['rm_receivings', 'spbb_documents', 'ir_receipts', 'return_receipts'] as $tbl) {
            $this->assertTrue($this->columnExists($tbl, 'idempotency_key'), "Tabel {$tbl} wajib memiliki kolom idempotency_key.");

            $uniqIdx = $db->query(
                "SELECT 1
                 FROM pg_index i
                 JOIN pg_class t ON t.oid = i.indrelid
                 JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = ANY(i.indkey)
                 WHERE t.relname = ?
                   AND a.attname = 'idempotency_key'
                   AND i.indisunique = true",
                [$tbl]
            )->getRowArray();
            $this->assertNotNull($uniqIdx, "Kolom idempotency_key pada tabel {$tbl} wajib memiliki unique constraint/index.");
        }

        // 2. Simulasi White Box kirim ganda (double submit) dengan idempotency_key sama di dalam transaksi terisolasi
        $whRm = $db->table('warehouses')->where('code', 'WH-RM')->get()->getRowArray();
        $user = $db->table('users')->get()->getRowArray();
        $this->assertNotNull($whRm, 'Gudang WH-RM harus tersedia di database.');
        $this->assertNotNull($user, 'User aktif harus tersedia di database.');

        $idempotencyKey    = 'IDEMP-TEST-D2-13-2-' . bin2hex(random_bytes(4));
        $duplicateRejected = false;

        $db->transBegin();
        try {
            // Request pertama: berhasil tersimpan
            $firstInserted = $db->table('rm_receivings')->insert([
                'receiving_number' => 'RCV-IDEMP-0001',
                'supplier_type'    => 'PERUSAHAAN',
                'supplier_doc_ref' => 'SJ-IDEMP-0001',
                'receipt_date'     => date('Y-m-d'),
                'warehouse_id'     => (int) $whRm['id'],
                'notes'            => 'Request pertama valid',
                'idempotency_key'  => $idempotencyKey,
                'created_by'       => (int) $user['id'],
            ]);
            $this->assertTrue($firstInserted !== false, 'Request pertama dengan idempotency_key baru wajib berhasil tersimpan.');

            // Request kedua (double submit cepat dengan idempotency_key identik): wajib ditolak DB
            // Catatan: Di CodeIgniter 4, di dalam transaksi dengan transException = false (default),
            // query yang gagal tidak melempar exception melainkan mengembalikan false.
            $db->query('SAVEPOINT sp_double_submit');
            try {
                $secondInserted = $db->table('rm_receivings')->insert([
                    'receiving_number' => 'RCV-IDEMP-0002',
                    'supplier_type'    => 'PERUSAHAAN',
                    'supplier_doc_ref' => 'SJ-IDEMP-0001',
                    'receipt_date'     => date('Y-m-d'),
                    'warehouse_id'     => (int) $whRm['id'],
                    'notes'            => 'Request kedua duplikat',
                    'idempotency_key'  => $idempotencyKey,
                    'created_by'       => (int) $user['id'],
                ]);
                if ($secondInserted === false) {
                    $duplicateRejected = true;
                    $db->query('ROLLBACK TO SAVEPOINT sp_double_submit');
                }
            } catch (\Throwable $e) {
                $duplicateRejected = true;
                $db->query('ROLLBACK TO SAVEPOINT sp_double_submit');
            }

            $this->assertTrue($duplicateRejected, 'Request kedua dengan idempotency_key yang sama wajib ditolak.');

            $savedCount = $db->table('rm_receivings')
                ->where('idempotency_key', $idempotencyKey)
                ->countAllResults();
            $this->assertSame(1, $savedCount, 'Hanya boleh ada 1 dokumen tersimpan untuk idempotency_key yang sama.');
        } finally {
            $db->transRollback();
        }

        // 3. Audit integritas DB: pastikan tidak ada posting awal IR atau Return Receipt ganda
        $dupInitialIr = $db->query(
            "SELECT inspection_report_id, COUNT(*) AS cnt
             FROM ir_receipts
             WHERE hold_resolution_id IS NULL
             GROUP BY inspection_report_id
             HAVING COUNT(*) > 1"
        )->getResultArray();
        $this->assertEmpty($dupInitialIr, 'Tidak boleh ada posting awal IR Receipt ganda untuk inspection_report_id yang sama.');

        $dupReturnReceipt = $db->query(
            "SELECT sales_return_id, COUNT(*) AS cnt
             FROM return_receipts
             GROUP BY sales_return_id
             HAVING COUNT(*) > 1"
        )->getResultArray();
        $this->assertEmpty($dupReturnReceipt, 'Tidak boleh ada Return Receipt ganda untuk sales_return_id yang sama.');
    }
}
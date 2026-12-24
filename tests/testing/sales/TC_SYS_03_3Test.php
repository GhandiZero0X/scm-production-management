<?php

declare(strict_types=1);

namespace Tests\Testing\Sales;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-SYS-03-3
 * Tipe Uji     : White Box
 * Alat Uji     : Postman & pgAdmin (PostgreSQL)
 * Skenario     : Log tidak dapat diubah atau dihapus (append-only)
 * Langkah Uji  :
 *   1) Coba ubah atau hapus satu baris log melalui antarmuka atau API.
 *   2) Coba UPDATE/DELETE langsung pada tabel log di database development.
 * Harapan      : Operasi ditolak: “Operasi ditolak: Master Log Activity bersifat append-only dan tidak dapat diubah atau dihapus.” Data log tetap utuh.
 *
 * @group whitebox
 */
final class TC_SYS_03_3Test extends TestingSupport
{
    public function testTC_SYS_03_3(): void
    {
        $this->assertTrue($this->tableExists('master_log_activities'));
        $this->assertTrue($this->columnExists('master_log_activities', 'id'), 'Kolom master_log_activities.id tidak ditemukan.');
        $this->assertTrue($this->columnExists('master_log_activities', 'action'), 'Kolom master_log_activities.action tidak ditemukan.');

        $log = $this->db()->table('master_log_activities')->orderBy('id', 'DESC')->limit(1)
            ->get()->getResultArray();
        if ($log === []) {
            $this->markTestSkipped('Data uji belum ada: lakukan satu aksi transaksi.');
        }

        $id = $log[0]['id'];

        foreach (['UPDATE master_log_activities SET action = action WHERE id = ?', 'DELETE FROM master_log_activities WHERE id = ?'] as $sql) {
            $this->db()->transBegin();
            $ditolak = false;

            try {
                $ditolak = $this->db()->query($sql, [$id]) === false;
            } catch (\Throwable $e) {
                $ditolak = true;
            } finally {
                $this->db()->transRollback();
            }

            $this->assertTrue($ditolak, 'Log harus append-only: ' . $sql);
        }
    }
}

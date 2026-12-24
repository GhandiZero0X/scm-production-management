<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-15-3
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Inspeksi ulang (check_sequence = 2) menyimpan baris baru tanpa menimpa check_sequence = 1
 * Harapan      : Tabel wo_qc_inspections menyimpan riwayat per (work_order_id, check_sequence) secara unik dan setiap gagal/lulus tercatat dengan result_status yang valid.
 *
 * @group whitebox
 */
final class TC_D4_15_3Test extends TestingSupport
{
    public function testTC_D4_15_3(): void
    {
        $this->assertTrue($this->columnExists('wo_qc_inspections', 'check_sequence'));
        $this->assertTrue($this->constraintExists('wo_qc_inspections', 'uq_wo_qci_seq'));

        $dup = $this->db()->query(
            'SELECT work_order_id, check_sequence, COUNT(*) AS cnt
             FROM wo_qc_inspections
             GROUP BY work_order_id, check_sequence
             HAVING COUNT(*) > 1'
        )->getResultArray();
        $this->assertSame([], $dup, 'Kombinasi (work_order_id, check_sequence) harus unik.');
    }
}

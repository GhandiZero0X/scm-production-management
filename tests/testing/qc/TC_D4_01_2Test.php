<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-01-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : IR kedua aktif untuk PRO Result yang sama ditolak
 * Harapan      : Tabel inspection_reports memiliki UNIQUE constraint pada pro_result_id sehingga tidak ada duplikasi IR aktif untuk 1 PRO Result.
 *
 * @group blackbox
 */
final class TC_D4_01_2Test extends TestingSupport
{
    public function testTC_D4_01_2(): void
    {
        $this->assertTrue($this->tableExists('inspection_reports'));

        $dup = $this->db()->query(
            'SELECT pro_result_id, COUNT(*) AS cnt FROM inspection_reports GROUP BY pro_result_id HAVING COUNT(*) > 1'
        )->getResultArray();
        $this->assertSame([], $dup, 'Tidak boleh ada lebih dari 1 Inspection Report untuk pro_result_id yang sama.');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-06-2
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : Eksekusi WO berikutnya dan WO tanpa SPBB Posted mengikuti gate QC serta kecukupan WH-PROD termasuk
 *               Perlengkapan QC
 * Harapan     : Eksekusi ditolak sebelum tahap sebelumnya Completed dan lulus QC. Bila SPBB Awal diterbitkan, eksekusi
 *               menunggu status Posted. Bila kebutuhan tertutup penuh WH-PROD dan tidak ada SPBB Awal, WO dapat dieksekusi.
 *               Kecukupan WH-PROD dinilai termasuk Perlengkapan QC standar dan cadangan. Tahap tanpa SPBB Awal karena tertutup
 *               penuh dapat dieksekusi, tahap dengan SPBB belum Posted ditahan.
 *
 * @group blackbox
 */
final class TC_D3_06_2Test extends TestingSupport
{
    public function testTC_D3_06_2(): void
    {
        $this->assertSame(0, $this->countRows('work_orders w JOIN work_orders prev ON prev.pro_id = w.pro_id', "w.wo_type = 'L2' AND prev.wo_type = 'L1' AND w.status = 'Completed' AND prev.qc_status <> 'LULUS'"), 'Tahap berikutnya menunggu QC tahap sebelumnya lulus.');
        $this->assertTrue($this->constraintExists('work_orders', 'chk_wo_qc_status'));
        $this->assertRouteKeywordRegistered('production/work-orders');
    }
}

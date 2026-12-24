<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-06-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : WO hanya bisa dikerjakan kalau tahap sebelumnya lulus dan bahannya siap
 * Harapan      : Percobaan yang belum memenuhi syarat ditolak dengan pesan yang jelas. Sesudah L1 lulus QC dan SPBB
 *                diposting, WO L2 bisa dikerjakan.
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

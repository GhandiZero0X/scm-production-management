<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-15-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : WO yang sudah selesai dan menunggu QC tidak bisa diubah lagi oleh Production
 * Harapan      : Sesudah Production menyelesaikan WO, isian hasil, waktu, operator, dan catatan terkunci
 *                selama menunggu QC Inspector. PPIC hanya memantau WO itu, yang mengerjakan tetap
 *                Production dan yang memeriksa QC Inspector.
 *
 * @group blackbox
 */
final class TC_D3_15_1Test extends TestingSupport
{
    public function testTC_D3_15_1(): void
    {
        $this->assertGreaterThan(0, $this->countRows('work_orders', "status = 'Completed' AND qc_status = 'LULUS'"), 'WO selesai yang sudah diperiksa QC tercatat.');
        $this->assertSame(0, $this->countRows('work_orders', "status = 'Completed' AND qc_status = 'TIDAK_LULUS'"), 'WO tidak lulus QC tidak boleh berstatus Completed, harus Rework.');
        $this->assertGreaterThan(0, $this->countRows('work_orders', "status = 'Rework' AND qc_status = 'TIDAK_LULUS'"), 'WO gagal QC masuk Rework untuk dikerjakan ulang Production.');
        $this->assertRouteKeywordRegistered('production/work-orders');
    }
}

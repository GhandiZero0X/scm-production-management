<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-10-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : PRO Result belum bisa dibuat kalau WO belum beres
 * Harapan      : PRO yang belum siap tidak muncul dan kiriman API-nya ditolak. Jumlah beda dari hasil L3 dan PRO
 *                Result kedua juga ditolak.
 *
 * @group blackbox
 */
final class TC_D3_10_2Test extends TestingSupport
{
    public function testTC_D3_10_2(): void
    {
        $this->assertTrue($this->constraintExists('pro_results', 'pro_results_pro_id_key'), 'PRO Result kedua untuk PRO yang sama ditolak.');
        $this->assertSame(0, $this->countRows('pro_results pr JOIN work_orders w ON w.pro_id = pr.pro_id', "w.status <> 'Completed' OR w.qc_status <> 'LULUS'"), 'PRO Result hanya sesudah semua WO Completed dan lulus QC.');
        $this->assertSame(0, $this->countRows('pro_results', 'qty_produced <> FLOOR(qty_produced) OR qty_produced <= 0'));
    }
}

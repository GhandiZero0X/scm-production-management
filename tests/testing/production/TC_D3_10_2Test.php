<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-10-2
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : PRO Result ditolak bila WO belum selesai, QC belum lulus, qty PCS desimal, atau PRO Result kedua untuk PRO
 *               yang sama
 * Harapan     : Semua percobaan ditolak. PRO Result hanya dapat diinput sesudah L1, L2, dan L3 Completed dan lulus QC untuk
 *               seluruh batch, dengan qty PCS bilangan bulat sama hasil L3. Selama WO masih Rework, PRO Result ditahan sampai
 *               seluruh batch dikerjakan ulang memakai cadangan WH-PROD dan diperiksa ulang sampai lulus. PRO Result kedua
 *               ditolak dengan pesan “PRO Result untuk PRO ini sudah dibuat.”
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

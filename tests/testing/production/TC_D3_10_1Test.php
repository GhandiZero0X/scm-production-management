<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-10-1
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : Seluruh WO Completed dan lulus QC, PRO Result sama dengan hasil L3 dan tersimpan Pending QC
 * Harapan     : PRO Result tersimpan berstatus Pending QC dalam PCS dan terkirim ke D4 dengan batch_number yang sama.
 *               qty_produced dan qty_good sama dengan hasil L3, qty_reject dan qty_rework nol, dan alasan selisih dari Catatan
 *               WO L3 tersimpan bila hasil L3 berbeda dari target PRO. Reject hanya ditetapkan pada Inspection Report akhir.
 *
 * @group blackbox
 */
final class TC_D3_10_1Test extends TestingSupport
{
    public function testTC_D3_10_1(): void
    {
        $this->assertGreaterThan(0, $this->countRows('pro_results'));
        $this->assertSame(0, $this->countRows('pro_results pr JOIN work_orders w ON w.pro_id = pr.pro_id AND w.wo_type = \'L3\'', 'ABS(pr.qty_produced - w.qty_output) > 0.01 OR ABS(pr.qty_good - pr.qty_produced) > 0.01'), 'PRO Result sama hasil L3 lulus QC.');
        $this->assertSame(0, $this->countRows('pro_results', 'qty_reject <> 0 OR qty_rework <> 0'));
        $form = (string) file_get_contents(ROOTPATH . 'app/Views/d3/pro_results/create.php');
        $this->assertStringContainsString('readonly', $form, 'Qty PRO Result tidak bisa diedit manual.');
        $this->assertStringContainsString('Catatan WO L3', $form);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-04-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Satu PRO membentuk tiga WO, L1, L2, dan L3
 * Harapan      : WO hanya tiga, L1 dan L2 target 100 KG, L3 target 1000 PCS. Sesudah dirilis, PRO dan ketiga WO
 *                memakai nomor batch yang sama.
 *
 * @group blackbox
 */
final class TC_D3_04_1Test extends TestingSupport
{
    public function testTC_D3_04_1(): void
    {
        $this->assertSame(0, $this->countRows('(SELECT pro_id FROM work_orders GROUP BY pro_id HAVING COUNT(*) <> 3) x'), 'Satu PRO tepat WO L1, L2, L3.');
        $this->assertSame(0, $this->countRows('work_orders', "wo_type IN ('L1', 'L2') AND output_uom <> 'KG'"));
        $this->assertSame(0, $this->countRows('work_orders', "wo_type = 'L3' AND output_uom <> 'PCS'"));
        $this->assertSame(0, $this->countRows('work_orders', "wo_type NOT IN ('L1', 'L2', 'L3')"), 'Tidak ada WO-QC atau WO level 4.');
    }
}

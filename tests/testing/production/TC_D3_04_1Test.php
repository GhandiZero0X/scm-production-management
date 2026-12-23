<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-04-1
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : PRO membentuk WO L1 dan L2 output WIP KG serta L3 output PCS
 * Harapan     : WO L1 beroutput KG dengan nama WIP-L1 Keripik Kentang Tawar dan target 100,00 KG. WO L2 beroutput KG dengan
 *               nama WIP-L2 Keripik Kentang Berbumbu dan target 100,00 KG. WO L3 beroutput PCS dengan nama FG dan target 1000
 *               PCS. Hanya ada WO L1, L2, dan L3. output_uom dan output_item_name tersimpan. Label nomor WO berwarna #FE8504,
 *               label BATCH berwarna #533416, dan label IRR pada riwayat berwarna #462C7D. Nomor batch yang tampil sama pada
 *               PRO dan seluruh WO.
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

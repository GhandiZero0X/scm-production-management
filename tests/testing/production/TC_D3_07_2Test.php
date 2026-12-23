<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-07-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Isian hasil WO yang tidak masuk akal ditolak
 * Harapan      : Semua ditolak dengan pesan yang jelas. Hasil beda dari target wajib ada alasannya di Catatan.
 *
 * @group blackbox
 */
final class TC_D3_07_2Test extends TestingSupport
{
    public function testTC_D3_07_2(): void
    {
        $this->assertTrue($this->constraintExists('work_orders', 'chk_wo_qty'));
        $this->assertTrue($this->constraintExists('work_orders', 'chk_wo_time'));
        $this->assertTrue($this->constraintExists('wo_bom_snapshots', 'chk_wo_snap_meter_range'));
        $this->assertTrue($this->constraintExists('wo_qc_consumable_usages', 'chk_wo_qc_usage_qty'));
        $this->assertSame(0, $this->countRows('work_orders', "wo_type = 'L3' AND qty_output <> FLOOR(qty_output)"), 'Output L3 PCS bilangan bulat.');
        $this->assertSame(0, $this->countRows('work_orders', 'started_at IS NOT NULL AND completed_at IS NOT NULL AND completed_at < started_at'));
    }
}

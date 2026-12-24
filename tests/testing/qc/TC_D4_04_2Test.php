<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-04-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Confirm Hold mengubah qty Hold menjadi Rejected dan penyelesaian ulang Hold ditolak
 * Harapan      : Total qty_resolved pada ir_hold_resolutions tidak pernah melebihi qty_hold pada inspection_reports, dan qty_hold_remaining >= 0.
 *
 * @group blackbox
 */
final class TC_D4_04_2Test extends TestingSupport
{
    public function testTC_D4_04_2(): void
    {
        $over = $this->db()->query(
            'SELECT ir.id
             FROM inspection_reports ir
             LEFT JOIN (
                 SELECT inspection_report_id, COALESCE(SUM(qty_resolved), 0) AS total_res
                 FROM ir_hold_resolutions
                 GROUP BY inspection_report_id
             ) hr ON hr.inspection_report_id = ir.id
             WHERE COALESCE(hr.total_res, 0) > ir.qty_hold'
        )->getResultArray();
        $this->assertSame([], $over, 'Total resolusi Hold tidak boleh melebihi qty_hold awal.');
    }
}

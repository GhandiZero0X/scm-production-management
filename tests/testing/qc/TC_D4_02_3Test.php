<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-02-3
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Barang berstatus Hold (qty_hold > 0) wajib disertai catatan alasan Hold (hold_notes)
 * Harapan      : Kolom hold_notes tersedia di inspection_reports dan setiap baris dengan qty_hold > 0 memiliki hold_notes tidak kosong.
 *
 * @group blackbox
 */
final class TC_D4_02_3Test extends TestingSupport
{
    public function testTC_D4_02_3(): void
    {
        $this->assertTrue($this->columnExists('inspection_reports', 'hold_notes'));

        $missing = $this->db()->query(
            "SELECT id FROM inspection_reports WHERE qty_hold > 0 AND (hold_notes IS NULL OR btrim(hold_notes) = '')"
        )->getResultArray();
        $this->assertSame([], $missing, 'Setiap IR dengan qty_hold > 0 wajib memiliki hold_notes.');
    }
}

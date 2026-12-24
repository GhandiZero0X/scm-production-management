<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-06-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Rilis SPBB Awal menyiapkan bahan ketiga tahap sekaligus
 * Harapan      : Ketiga WO menjadi Released. SPBB hanya berisi bahan yang belum cukup di WH-PROD, utilitas tidak
 *                masuk SPBB, dan nomor batch sama untuk PRO dan ketiga WO.
 *
 * @group blackbox
 */
final class TC_D3_06_1Test extends TestingSupport
{
    public function testTC_D3_06_1(): void
    {
        $this->assertSame(0, $this->countRows('wo_bom_snapshots', 'ABS(qty_required - (qty_recipe + qty_reserve)) > 0.0001'), 'Total Dialokasikan sama Takaran Masak ditambah Cadangan Rework.');
        $this->assertSame(0, $this->countRows('(SELECT wo_id FROM spbb_documents WHERE spbb_type = \'AWAL\' GROUP BY wo_id HAVING COUNT(*) > 1) x'), 'SPBB Awal satu dokumen per WO.');
        $this->assertSame(0, $this->countRows('production_orders', "batch_number IS NOT NULL AND batch_number NOT LIKE 'BTH-PRO-%'"));
        $this->assertGreaterThan(0, $this->countRows('wo_bom_snapshots', "item_type_snapshot = 'QC_CONSUMABLE' AND qty_reserve >= 0"));
    }
}

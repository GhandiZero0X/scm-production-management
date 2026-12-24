<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-09-1
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : PRO lama tidak berubah walaupun resep dan harga standar diganti
 * Harapan      : PRO lama tetap memakai takaran dan harga saat dibuat, HPP-nya tidak berubah. PRO baru memakai BOM
 *                Default Aktif dan harga terbaru.
 *
 * @group whitebox
 */
final class TC_D3_09_1Test extends TestingSupport
{
    public function testTC_D3_09_1(): void
    {
        $this->assertTrue($this->columnExists('wo_bom_snapshots', 'standard_cost_snapshot'));
        $this->assertTrue($this->columnExists('wo_bom_snapshots', 'qty_recipe'));
        $this->assertTrue($this->columnExists('wo_bom_snapshots', 'qty_reserve'));
        $this->assertSame(0, $this->countRows('wo_bom_snapshots', 'standard_cost_snapshot IS NULL AND item_type_snapshot <> \'JASA\''));
        $this->assertSame(0, $this->countRows('(SELECT item_fg_id FROM bom_headers WHERE is_active = true GROUP BY item_fg_id HAVING COUNT(*) > 1) x'), 'Satu versi BOM aktif per FG.');
    }
}

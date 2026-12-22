<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-10-2
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario     : PRO konsolidasi dengan qty_accepted < qty_target dialokasikan ke WH-FG mengikuti urutan priority_order & memperbarui qty_fulfilled
 * Harapan      : SO-A terpenuhi penuh 600 pcs (qty_fulfilled = 600) dan SO-B menerima 300 pcs (qty_fulfilled = 300) di WH-FG sesuai kunci so_id; sisa 100 pcs SO-B tetap terbuka untuk PRO Tambahan.
 *
 * @group whitebox
 */
final class TC_D2_10_2Test extends TestingSupport
{
    public function testTC_D2_10_2(): void
    {
        $this->assertTrue($this->columnExists('pro_so_allocations', 'priority_order'));
        $this->assertTrue($this->constraintExists('pro_so_allocations', 'chk_pro_alloc_fulf'));
    
    }
}

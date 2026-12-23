<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-16-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : QC Inspector mengaktifkan Master BOM WAITING_QC dan versi lama menjadi INACTIVE
 * Harapan      : Kolom bom_headers.status tersedia (default WAITING_QC) dan setiap produk FG memiliki maksimal 1 versi BOM aktif (is_active = true).
 *
 * @group blackbox
 */
final class TC_D4_16_1Test extends TestingSupport
{
    public function testTC_D4_16_1(): void
    {
        $this->assertTrue($this->columnExists('bom_headers', 'status'));

        $dupActive = $this->db()->query(
            'SELECT item_fg_id, COUNT(*) AS cnt
             FROM bom_headers
             WHERE is_active = true
             GROUP BY item_fg_id
             HAVING COUNT(*) > 1'
        )->getResultArray();
        $this->assertSame([], $dupActive, 'Setiap item FG hanya boleh memiliki 1 BOM aktif.');
    }
}

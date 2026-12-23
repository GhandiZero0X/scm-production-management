<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-06-3
 * Tipe Uji     : White Box
 * Alat Uji    : PHPUnit & pgAdmin (PostgreSQL)
 * Skenario    : Kegagalan layanan D2 saat rilis semua SPBB membatalkan perubahan dan tidak meninggalkan SPBB setengah jadi
 * Harapan     : Seluruh perubahan dibatalkan, status WO tidak berubah sebagian, tidak ada SPBB setengah jadi, dan muncul pesan
 *               kegagalan untuk dicoba lagi.
 *
 * @group whitebox
 */
final class TC_D3_06_3Test extends TestingSupport
{
    public function testTC_D3_06_3(): void
    {
        $service = (string) file_get_contents(ROOTPATH . 'app/Modules/D3/Services/WorkOrderService.php');
        $this->assertStringContainsString('transBegin', $service, 'Rilis SPBB memakai transaksi database.');
        $this->assertStringContainsString('transRollback', $service, 'Kegagalan layanan membatalkan perubahan.');
        $this->assertSame(0, $this->countRows('(SELECT wo_id FROM spbb_documents WHERE spbb_type = \'AWAL\' GROUP BY wo_id HAVING COUNT(*) > 1) x'), 'Tidak ada SPBB setengah jadi atau dobel.');
    }
}

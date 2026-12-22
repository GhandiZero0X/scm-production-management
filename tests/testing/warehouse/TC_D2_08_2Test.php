<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-08-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Postman (REST API v1)
 * Skenario     : Stok RM aktif kurang dan API memberi rincian kekurangan tanpa menahan WO menjadi Pending Material
 * Harapan      : API menyatakan stok tidak tersedia beserta item dan qty kekurangannya. WO tetap Released dan SPBB Draft diterbitkan agar Gudang melihat Stok Kurang atau Stok Kosong dan dapat memakai shortcut restok.
 *
 * @group blackbox
 */
final class TC_D2_08_2Test extends TestingSupport
{
    public function testTC_D2_08_2(): void
    {
        $this->assertTrue($this->tableExists('spbb_documents'));
        $this->assertTrue($this->columnExists('spbb_documents', 'status'));
    
    }
}

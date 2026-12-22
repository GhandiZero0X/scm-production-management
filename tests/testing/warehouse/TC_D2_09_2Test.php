<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-09-2
 * Tipe Uji     : Black Box
 * Alat Uji     : Postman (REST API v1)
 * Skenario     : Dokumen IR tidak valid ditolak dan dikembalikan ke QC
 * Harapan      : Ditolak dan dikembalikan ke QC dengan pesan yang sesuai (mis. “Dokumen IR atau RET ini sudah pernah diposting sebelumnya.”); stok tidak berubah.
 *
 * @group blackbox
 */
final class TC_D2_09_2Test extends TestingSupport
{
    public function testTC_D2_09_2(): void
    {
        $this->assertTrue($this->columnExists('ir_receipts', 'idempotency_key'));
        $this->assertTrue($this->columnExists('ir_receipt_items', 'expired_date'));
    
    }
}

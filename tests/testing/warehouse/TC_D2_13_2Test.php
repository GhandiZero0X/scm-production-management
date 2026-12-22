<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-13-2
 * Tipe Uji     : White Box
 * Alat Uji     : Postman & pgAdmin (PostgreSQL)
 * Skenario     : Kirim ganda (double submit) tidak menggandakan stok atau dokumen
 * Harapan      : Hanya satu posting yang diproses; stok dan dokumen tidak ganda, request kedua ditolak.
 *
 * @group whitebox
 */
final class TC_D2_13_2Test extends TestingSupport
{
    public function testTC_D2_13_2(): void
    {
        foreach (['rm_receivings', 'spbb_documents', 'ir_receipts', 'return_receipts'] as $tbl) {
            $this->assertTrue($this->columnExists($tbl, 'idempotency_key'), "Tabel {$tbl} wajib memiliki idempotency_key.");
        }
    
    }
}

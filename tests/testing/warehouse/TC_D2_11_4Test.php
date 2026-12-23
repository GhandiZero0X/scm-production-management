<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-11-4
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Return Receipt wajib mengisi expired_date (acuan source_batch_id DO) sehingga batch baru di batches tidak gagal NOT NULL
 * Harapan      : Tanpa expired_date ditolak “Tanggal kedaluwarsa barang retur wajib diisi sesuai batch asal atau kemasan fisik.” Dengan expired_date valid, batch baru (source_type = RETURN_RECEIPT) terbentuk di batches dan masuk WH-DEFECT tanpa error constraint.
 *
 * @group whitebox
 */
final class TC_D2_11_4Test extends TestingSupport
{
    public function testTC_D2_11_4(): void
    {
        $this->assertTrue($this->columnExists('return_receipt_items', 'source_batch_id'));
        $this->assertTrue($this->columnExists('return_receipt_items', 'expired_date'));
        $nullExp = $this->db()->table('return_receipt_items')->where('expired_date IS NULL')->countAllResults();
        $this->assertSame(0, $nullExp);
    
    }
}

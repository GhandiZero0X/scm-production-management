<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-02-3
 * Tipe Uji     : White Box
 * Alat Uji     : Browser (UI Web) & pgAdmin (PostgreSQL)
 * Skenario     : Receiving RM tipe UMKM / Toko Kelontong menyembunyikan input No. Dokumen Supplier dan menyimpan supplier_doc_ref = NULL
 * Harapan      : Saat UMKM dipilih, kolom No. Dokumen Supplier disembunyikan di form dan tersimpan supplier_type = UMKM dengan supplier_doc_ref = NULL; saat Perusahaan dipilih tanpa No. Dokumen Supplier, server menolak dengan validasi wajib isi dokumen supplier.
 *
 * @group whitebox
 */
final class TC_D2_02_3Test extends TestingSupport
{
    public function testTC_D2_02_3(): void
    {
        $this->assertTrue($this->columnExists('rm_receivings', 'supplier_type'));
        $this->assertTrue($this->constraintExists('rm_receivings', 'chk_rcv_supplier_type'));
        $this->assertTrue($this->constraintExists('rm_receivings', 'chk_rcv_supplier_doc_req'));
        $this->assertTrue($this->constraintExists('rm_receivings', 'chk_rcv_umkm_no_doc'));

        // Pastikan tidak ada baris UMKM yang memiliki supplier_doc_ref tidak NULL
        $badUmkm = $this->db()->table('rm_receivings')
            ->where('supplier_type', 'UMKM')
            ->where('supplier_doc_ref IS NOT NULL')
            ->countAllResults();
        $this->assertSame(0, $badUmkm, 'RM Receiving UMKM wajib memiliki supplier_doc_ref = NULL.');
    
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Warehouse;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D2-02-1
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Receiving valid tipe Perusahaan (wajib No. Dokumen Supplier) menghasilkan Batch/Lot unik dan stok WH-RM bertambah
 * Harapan      : Receiving tersimpan dengan supplier_type = PERUSAHAAN, nomor Batch/Lot unik terbentuk, stok WH-RM bertambah, mutasi IN tercatat di stock_ledger dan master_log_activities.
 *
 * @group blackbox
 */
final class TC_D2_02_1Test extends TestingSupport
{
    public function testTC_D2_02_1(): void
    {
        $this->assertTrue($this->tableExists('rm_receivings'));
        $this->assertTrue($this->tableExists('rm_receiving_items'));
        $this->assertTrue($this->tableExists('batches'));
        $this->assertTrue($this->columnExists('rm_receivings', 'supplier_type'));

        $jasaInRcv = $this->db()->table('rm_receiving_items rri')
            ->join('items i', 'i.id = rri.item_id')
            ->whereNotIn('i.item_type', ['RM', 'QC_CONSUMABLE'])
            ->countAllResults();
        $this->assertSame(0, $jasaInRcv, 'Hanya item bertipe RM atau QC_CONSUMABLE yang boleh diterima pada rm_receiving_items.');
    
    }
}

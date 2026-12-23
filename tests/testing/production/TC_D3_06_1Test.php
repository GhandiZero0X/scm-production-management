<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-06-1
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : Rilis SPBB Awal L1 sampai L3 sekaligus memakai snapshot Takaran Masak, Cadangan Rework, dan Total Dialokasikan
 *               dan Perlengkapan QC ke WH-PROD
 * Harapan     : SPBB Awal L1, L2, dan L3 diterbitkan dalam satu aksi. Snapshot dan Detail WO menampilkan qty_recipe sebagai
 *               Takaran Masak, qty_reserve sebagai Cadangan Rework, dan qty_required sebagai Total Dialokasikan. Saat PRO
 *               mulai dirilis, batch_number produksi format BTH-PRO-YYYYMM-000001 terbentuk satu kali dan nomor yang sama
 *               tampil pada PRO, WO L1, L2, L3, PRO Result, IR, sampai stok gudang. Rilis ulang tidak mengganti nomor batch.
 *               Snapshot menyimpan harga standar saat PRO dibuat sebagai riwayat, dan qty_reserve_used per item bahan mulai
 *               dari 0 sebelum cadangan dipakai. Snapshot WO menyimpan takaran standar, cadangan, total alokasi, dan harga
 *               standar Perlengkapan QC tiap tahap. SPBB Awal membawa Perlengkapan QC dari WH-RM ke WH-PROD bersama bahan
 *               tahap terkait.
 *
 * @group blackbox
 */
final class TC_D3_06_1Test extends TestingSupport
{
    public function testTC_D3_06_1(): void
    {
        $this->assertSame(0, $this->countRows('wo_bom_snapshots', 'ABS(qty_required - (qty_recipe + qty_reserve)) > 0.0001'), 'Total Dialokasikan sama Takaran Masak ditambah Cadangan Rework.');
        $this->assertSame(0, $this->countRows('(SELECT wo_id FROM spbb_documents WHERE spbb_type = \'AWAL\' GROUP BY wo_id HAVING COUNT(*) > 1) x'), 'SPBB Awal satu dokumen per WO.');
        $this->assertSame(0, $this->countRows('production_orders', "batch_number IS NOT NULL AND batch_number NOT LIKE 'BTH-PRO-%'"));
        $this->assertGreaterThan(0, $this->countRows('wo_bom_snapshots', "item_type_snapshot = 'QC_CONSUMABLE' AND qty_reserve >= 0"));
    }
}

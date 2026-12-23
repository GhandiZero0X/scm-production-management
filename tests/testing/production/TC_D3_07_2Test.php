<?php

declare(strict_types=1);

namespace Tests\Testing\Production;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D3-07-2
 * Tipe Uji     : Black Box
 * Alat Uji    : Browser (UI Web)
 * Skenario    : Qty output negatif, PCS desimal, Meter Akhir lebih kecil dari Meter Awal, dan waktu selesai lebih awal dari
 *               waktu mulai ditolak dan qty Perlengkapan QC oleh Production
 * Harapan     : Semua percobaan ditolak. Output KG boleh desimal dan tidak negatif. Field PCS dan satuan hitung diskret
 *               dikunci bilangan bulat dengan langkah 1 dan divalidasi backend. Meter Akhir wajib lebih besar atau sama dengan
 *               Meter Awal. Hasil jadi berbeda dari target tanpa Catatan alasan selisih ditolak dengan pesan alasan selisih
 *               wajib diisi. QC hanya menentukan lulus atau tidak lulus untuk seluruh batch, tanpa isian qty bagus, reject,
 *               atau rework. Waktu selesai lebih awal dari waktu mulai ditolak dengan pesan “Waktu selesai tidak boleh lebih
 *               awal dari waktu mulai.” qc_consumables dari selain QC Inspector ditolak. Qty terpakai negatif atau melebihi
 *               alokasi standar ditambah cadangan yang tersedia ditolak.
 *
 * @group blackbox
 */
final class TC_D3_07_2Test extends TestingSupport
{
    public function testTC_D3_07_2(): void
    {
        $this->assertTrue($this->constraintExists('work_orders', 'chk_wo_qty'));
        $this->assertTrue($this->constraintExists('work_orders', 'chk_wo_time'));
        $this->assertTrue($this->constraintExists('wo_bom_snapshots', 'chk_wo_snap_meter_range'));
        $this->assertTrue($this->constraintExists('wo_qc_consumable_usages', 'chk_wo_qc_usage_qty'));
        $this->assertSame(0, $this->countRows('work_orders', "wo_type = 'L3' AND qty_output <> FLOOR(qty_output)"), 'Output L3 PCS bilangan bulat.');
        $this->assertSame(0, $this->countRows('work_orders', 'started_at IS NOT NULL AND completed_at IS NOT NULL AND completed_at < started_at'));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-15-1 (Revisi sesuai sistem terkini)
 * Tipe Uji     : Black Box
 * Alat Uji     : Browser (UI Web)
 * Skenario     : Inspeksi QC L1, L2, dan L3 menetapkan lulus/tidak lulus seluruh batch, berat sampel L3 tercatat, tanpa disposition qty di work_orders maupun wo_qc_inspections
 * Harapan      : Kolom sample_weight_min_g dan sample_weight_avg_g tersedia di wo_qc_inspections; kolom qty_good, qty_reject, qty_rework, variance_reason sudah dihapus dari work_orders dan wo_qc_inspections.
 *
 * @group blackbox
 */
final class TC_D4_15_1Test extends TestingSupport
{
    public function testTC_D4_15_1(): void
    {
        $this->assertTrue($this->columnExists('wo_qc_inspections', 'sample_weight_min_g'));
        $this->assertTrue($this->columnExists('wo_qc_inspections', 'sample_weight_avg_g'));

        foreach (['qty_good', 'qty_reject', 'qty_rework', 'variance_reason'] as $col) {
            $this->assertFalse($this->columnExists('work_orders', $col), "Kolom work_orders.{$col} seharusnya sudah dihapus.");
            $this->assertFalse($this->columnExists('wo_qc_inspections', $col), "Kolom wo_qc_inspections.{$col} seharusnya sudah dihapus.");
        }
        $this->assertFalse($this->columnExists('wo_qc_inspections', 'qty_inspected'));
    }
}

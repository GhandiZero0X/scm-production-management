<?php

declare(strict_types=1);

namespace Tests\Testing\Qc;

use Tests\Testing\TestingSupport;

/**
 * Test Case ID : TC-D4-21-3
 * Tipe Uji     : White Box
 * Alat Uji     : PHPUnit & Inspeksi Kode Service
 * Skenario     : WorkOrderService tidak menulis kolom disposition yang sudah dihapus ke tabel work_orders
 * Harapan      : Array $updateWo dan seluruh pemanggilan $this->repo->updateWorkOrder() pada WorkOrderService tidak memuat qty_good, qty_reject, qty_rework, maupun variance_reason.
 *
 * @group whitebox
 */
final class TC_D4_21_3Test extends TestingSupport
{
    public function testTC_D4_21_3(): void
    {
        $source = (string) file_get_contents(APPPATH . 'Modules/D3/Services/WorkOrderService.php');

        preg_match_all('/\$updateWo\s*=\s*\[(.*?)\];/s', $source, $assignMatches);
        preg_match_all('/->updateWorkOrder\([^,]+,\s*\[(.*?)\]\s*\);/s', $source, $callMatches);

        $blocks = array_merge($assignMatches[1] ?? [], $callMatches[1] ?? []);
        $this->assertNotEmpty($blocks, 'Harus ada blok updateWorkOrder pada WorkOrderService.php.');

        foreach ($blocks as $block) {
            foreach (['qty_good', 'qty_reject', 'qty_rework', 'variance_reason'] as $col) {
                $this->assertStringNotContainsString(
                    "'{$col}'",
                    $block,
                    "Kolom {$col} tidak boleh ditulis ke work_orders karena sudah dihapus dari skema."
                );
            }
        }
    }
}

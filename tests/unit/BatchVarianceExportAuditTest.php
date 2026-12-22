<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Audit batch produksi, disposition QC, variansi, gate WO-QC, cadangan
 * WH-PROD, dan penempatan export. Export hanya di Laporan, halaman
 * operasional D3 tidak punya tombol CSV atau PDF.
 */
final class BatchVarianceExportAuditTest extends CIUnitTestCase
{
    private function source(string $path): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/' . $path);
        $this->assertIsString($source, $path);

        return $source;
    }

    public function testOperationalD3PagesHaveNoExportButtons(): void
    {
        $operational = [
            'app/Views/d3/pro/index.php',
            'app/Views/d3/pro/detail.php',
            'app/Views/d3/wo/index.php',
            'app/Views/d3/wo/detail.php',
            'app/Views/d3/pro_results/index.php',
            'app/Views/d3/pro_results/detail.php',
            'app/Views/ppic/bom/index.php',
            'app/Views/ppic/standard_costs/index.php',
            'app/Views/dashboard/ppic.php',
            'app/Views/dashboard/production.php',
        ];
        foreach ($operational as $path) {
            $view = $this->source($path);
            $this->assertStringNotContainsString('Unduh CSV', $view, $path);
            $this->assertStringNotContainsString('Unduh PDF', $view, $path);
        }

        $routes = $this->source('app/Modules/D3/Config/Routes.php');
        $this->assertStringNotContainsString('production/orders/export', $routes);
        $this->assertStringNotContainsString('production/work-orders/export', $routes);
        $this->assertStringNotContainsString('production/results/export', $routes);
        $this->assertStringNotContainsString('production/bom/export', $routes);
        $this->assertStringNotContainsString('master/standard-costs/export', $routes);
        // Export tetap ada di Laporan rekap periode.
        $this->assertStringContainsString('reports/production-hpp/export.csv', $routes);
        $this->assertStringContainsString('reports/material-usage/export.pdf', $routes);
        $this->assertStringContainsString('Unduh CSV', $this->source('app/Views/d3/reports/production_hpp.php'));
        $this->assertStringContainsString('Unduh PDF', $this->source('app/Views/d3/reports/material_usage.php'));
    }

    public function testReportFilenameAndContentLookLikeCompanyDocument(): void
    {
        $controller = $this->source('app/Modules/D3/Controllers/ProductionReports.php');
        $this->assertStringContainsString('Laporan_Produksi_Hpp', $controller);
        $this->assertStringContainsString('Laporan_Pemakaian_Bahan_Baku', $controller);
        $this->assertStringContainsString('_Dibuat_', $controller);
        $this->assertStringContainsString('_WIB.', $controller);
        $this->assertStringContainsString('PT Jatim Food Nusantara', $controller);
        $this->assertStringContainsString("'Periode: '", $controller);
        $this->assertStringContainsString("'Pembuat: '", $controller);
        $this->assertStringContainsString("'Batch'", $controller);
        $this->assertStringContainsString('Selisih Variansi', $controller);
        $this->assertStringContainsString('Cadangan Sisa', $controller);
    }

    public function testWoQcWaitsForL3Everywhere(): void
    {
        foreach ([
            'app/Views/d3/wo/index.php',
            'app/Views/d3/wo/detail.php',
            'app/Views/d3/pro/detail.php',
            'app/Views/dashboard/production.php',
        ] as $path) {
            $this->assertStringContainsString('Menunggu L3 Pengemasan', $this->source($path), $path);
            $this->assertStringNotContainsString('Siap Diinspeksi QC', $this->source($path), $path);
        }

        $gate = $this->source('app/Modules/D3/Services/WorkOrderService.php');
        $this->assertStringContainsString("qc_status'] ?? '') !== 'LULUS'", $gate);
        $this->assertStringContainsString('Menunggu L3 Pengemasan', $gate);

        $qc = $this->source('app/Modules/D4/Services/QcLineInspectionService.php');
        $this->assertStringContainsString('isInspectable', $qc);
        $inspectView = $this->source('app/Views/qc/line_inspections/inspect.php');
        $this->assertStringContainsString('Menunggu L3 Pengemasan', $inspectView);
        $this->assertStringContainsString('input-qty-good', $inspectView);
        $this->assertStringContainsString('input-sample-min', $inspectView);
    }

    public function testBatchDispositionAndReserveFlow(): void
    {
        $migration = $this->source('app/Database/Migrations/2026-12-22-000010_AddProductionBatchAndQcDisposition.php');
        $this->assertStringContainsString('batch_number', $migration);
        $this->assertStringContainsString('qty_reserve_used', $migration);
        $this->assertStringContainsString('parent_batch_id', $migration);
        $this->assertStringNotContainsString('createTable', $migration);
        $this->assertStringNotContainsString('ppic_approval', $migration);

        $ir = $this->source('app/Modules/D2/Services/IrReceiptPostingService.php');
        $this->assertStringContainsString('production_batch_number', $ir);
        $this->assertStringContainsString("'-RJ'", $ir);
        $this->assertStringContainsString('allow_free_stock', $ir);
        $this->assertStringContainsString('stok bebas', $ir);

        $spbb = $this->source('app/Modules/D3/Services/SpbbLanjutanService.php');
        $this->assertStringContainsString('qty_reserve_remaining', $spbb);
        $this->assertStringContainsString('SPBB Lanjutan ditolak selama cadangan masih ada', $spbb);

        $result = $this->source('app/Modules/D3/Services/ProResultService.php');
        $this->assertStringContainsString('qty bagus akhir QC', $result);
        $this->assertStringContainsString('bcdiv($totalHpp, $qtyGood, 2)', $result);

        $woDetail = $this->source('app/Views/d3/wo/detail.php');
        $this->assertStringContainsString('Cadangan Awal', $woDetail);
        $this->assertStringContainsString('Cadangan Terpakai', $woDetail);
        $this->assertStringContainsString('Cadangan Sisa', $woDetail);
        $this->assertStringContainsString('Hasil Jadi Aktual', $woDetail);
        $this->assertStringContainsString('variance_reason', $woDetail);
    }

    public function testSeederHasRealisticBatchStates(): void
    {
        $seeder = $this->source('app/Database/Seeds/TransactionHistorySeeder.php');
        $this->assertStringContainsString('seedBatchVarianceDemo', $seeder);
        $this->assertStringContainsString('Menunggu L3 Pengemasan', $seeder);
        $this->assertStringContainsString('siap PRO Result', $seeder);
        $this->assertStringContainsString('qty_reserve_used', $seeder);
    }
}

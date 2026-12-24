<?php

declare(strict_types=1);

use App\Modules\D3\Support\FinancialVisibility;
use CodeIgniter\Test\CIUnitTestCase;

final class D3UiAuditTest extends CIUnitTestCase
{
    private function source(string $path): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/' . $path);
        $this->assertIsString($source);

        return $source;
    }

    public function testStoredValuesAreNotRenderedWithInnerHtmlInStandardCostAndSpbbForms(): void
    {
        $this->assertStringNotContainsString('innerHTML', $this->source('app/Views/ppic/standard_costs/form.php'));
        $this->assertStringNotContainsString('innerHTML', $this->source('app/Views/d3/spbb_requests/create.php'));
        $this->assertStringContainsString('textContent', $this->source('public/assets/js/d3/d3-standard-cost-form.js'));
        $this->assertStringContainsString('oldQtyByItem', $this->source('public/assets/js/d3/d3-spbb-create.js'));
    }

    public function testBomFormHasOnlyThreeLevelsAndCountsOverheadWithoutJasa(): void
    {
        $form = $this->source('app/Views/ppic/bom/form.php');

        $this->assertStringNotContainsString('preserve_level_4', $form);
        $this->assertStringNotContainsString('levels[4]', $form);
        $this->assertStringNotContainsString('data-l4-total', $this->source('app/Views/ppic/bom/_hpp_summary.php'));
        $bomScript = $this->source('public/assets/js/d3/d3-bom-form.js');
        $this->assertStringContainsString("opt.dataset.type === 'JASA'", $bomScript);
        $this->assertStringContainsString('if (!hasJasa && overhead > 0)', $bomScript);
    }

    public function testPermissionGatesAndFiltersArePresent(): void
    {
        $proDetail = $this->source('app/Views/d3/pro/detail.php');
        $this->assertStringContainsString('! empty($canManage)', $proDetail);
        $this->assertStringNotContainsString("=== 'production'", $proDetail);

        $proResults = $this->source('app/Views/d3/pro_results/index.php');
        $this->assertStringContainsString('name="status"', $proResults);
        $this->assertStringContainsString('value="Pending QC"', $proResults);
        $this->assertStringNotContainsString('Unduh CSV', $proResults);
        $this->assertStringContainsString('$canView', $proResults);

        $materialUsage = $this->source('app/Views/d3/reports/material_usage.php');
        $this->assertStringNotContainsString('value="QC">', $materialUsage);
        $this->assertStringContainsString('value="QC_CONSUMABLE"', $materialUsage);
        $this->assertStringContainsString('$canExportMaterial', $materialUsage);
    }

    public function testNotificationsRenderNearExpiryAndIncludeItInTotal(): void
    {
        $notifications = $this->source('app/Views/d3/notifications/index.php');

        $this->assertStringContainsString('count($pendingWos) + count($spbbLanjutan) + count($nearExpiry)', $notifications);
        $this->assertStringContainsString('Sisa WH-PROD Mendekati Kedaluwarsa', $notifications);
        $this->assertStringContainsString("\$batch['batch_number']", $notifications);
    }

    public function testDataTableSortUsesDataOrderAndWoBatchPanelIsFiltered(): void
    {
        $this->assertStringContainsString('cell.dataset.order', $this->source('public/assets/js/d3/d3-table.js'));

        $woDetail = $this->source('app/Views/d3/wo/detail.php');
        $this->assertStringContainsString('$woBatches = array_values(array_filter($whProdBatches', $woDetail);
        $this->assertStringContainsString('foreach ($woBatches as $b)', $woDetail);
        $this->assertStringContainsString("\$old['qty_output']", $woDetail);
    }

    public function testOldAllocationsAreRestoredInProForm(): void
    {
        $proForm = $this->source('app/Views/d3/pro/create.php');

        $this->assertStringContainsString('$oldAllocations', $proForm);
        $this->assertStringContainsString("\$oldAllocation['priority_order']", $proForm);
        $this->assertStringContainsString("\$oldAllocation['qty_allocated']", $proForm);
        $this->assertStringContainsString("\$oldAllocation['sales_return_id']", $proForm);
    }

    public function testWoDetailHasNoWoQcBranchAndQcInspectAction(): void
    {
        $detail = $this->source('app/Views/d3/wo/detail.php');
        $this->assertStringContainsString('$canExecute', $detail);
        $this->assertStringNotContainsString('$isQcWo', $detail);
        $this->assertStringNotContainsString('WO-QC', $detail);
        $this->assertStringContainsString('Status QC', $detail);
        $this->assertStringNotContainsString('Hanya Pantau', $detail);
        $this->assertStringNotContainsString('Halaman ini menampilkan kebutuhan, status, dan riwayat hasil WO-QC.', $detail);
        $this->assertStringNotContainsString('PPIC hanya memantau', $detail);
        $this->assertStringContainsString('$canInspectNow', $detail);
        $this->assertStringContainsString("site_url('qc/line-inspections/inspect/'", $detail);
        $this->assertStringContainsString('Isi QC', $detail);

        $controller = $this->source('app/Modules/D3/Controllers/WorkOrders.php');
        $this->assertStringContainsString('d4.qc.inspect', $controller);
    }

    public function testHeaderActionsRightLatestSoPickerAndWoCopy(): void
    {
        $css = $this->source('public/assets/css/ppic.css');
        $this->assertStringContainsString('.jfn-page-header>.jfn-page-actions{margin-left:auto;justify-content:flex-end', $css);

        $proIndex = $this->source('app/Views/d3/pro/index.php');
        $this->assertStringNotContainsString('Buat PRO dari SO Terbaru', $proIndex);
        $this->assertStringContainsString('+ Buat PRO', $proIndex);
        $this->assertStringContainsString('SO Siap Produksi', $proIndex);
        $this->assertStringContainsString('Dibuat', $proIndex);

        $proForm = $this->source('app/Views/d3/pro/create.php');
        $this->assertStringNotContainsString('id="latest_so_picker"', $proForm);
        $this->assertStringContainsString('so-prio-col', $proForm);
        $this->assertStringContainsString('Dibuat', $proForm);
        $this->assertStringContainsString('fgSelect.value = row.dataset.fgId', $this->source('public/assets/js/d3/d3-pro-create.js'));
        $this->assertStringContainsString('data-so-item-id', $proForm);

        $woDetail = $this->source('app/Views/d3/wo/detail.php');
        $this->assertStringContainsString('L1 bisa langsung dirilis.', $woDetail);
        $this->assertStringNotContainsString('WO-QC jalur paralel', $woDetail);
        $this->assertStringNotContainsString('WO-QC', $woDetail);
    }

    public function testDashboardWoAndProResultButtonsFollowQcOwnership(): void
    {
        $woIndex = $this->source('app/Views/d3/wo/index.php');
        $this->assertStringNotContainsString('WO-QC', $woIndex);
        $this->assertStringContainsString("'Lihat WO'", $woIndex);
        $this->assertStringContainsString("'Isi QC'", $woIndex);

        $productionDashboard = $this->source('app/Views/dashboard/production.php');
        $this->assertStringNotContainsString('WO Perlu Dikerjakan', $productionDashboard);
        $this->assertStringNotContainsString('Hasil QC ditentukan QC Inspector', $productionDashboard);

        $ppicDashboard = $this->source('app/Views/dashboard/ppic.php');
        $this->assertStringNotContainsString('PPIC hanya memantau', $ppicDashboard);
        $this->assertStringContainsString('Lihat PRO', $ppicDashboard);
        $this->assertStringContainsString('dashboard/partials/ppic_charts', $ppicDashboard);
        $this->assertStringContainsString('dashboard/partials/production_charts', $productionDashboard);

        $ppicCharts = $this->source('app/Views/dashboard/partials/ppic_charts.php');
        foreach (['Produk mana HPP-nya paling tinggi?', 'BOM mana yang belum bisa dipakai?', 'dashboard/partials/trend_line_chart', 'dashboard/partials/status_bars'] as $title) {
            $this->assertStringContainsString($title, $ppicCharts);
        }
        $periodSelector = $this->source('app/Views/dashboard/partials/period_selector.php');
        foreach (['Minggu Ini', 'Bulan Ini', 'Tahun Ini', '14 Hari Terakhir', 'name="period"', '<select'] as $label) {
            $this->assertStringContainsString($label, $periodSelector);
        }
        $this->assertStringNotContainsString('Bottleneck', $ppicCharts);
        $productionCharts = $this->source('app/Views/dashboard/partials/production_charts.php');
        $this->assertStringNotContainsString('Snapshot Sekarang', $productionCharts);
        foreach (['WO menumpuk di tahap mana?', 'Apa yang harus dibereskan dulu?', 'Produk mana belum mencapai target?', 'dashboard/partials/trend_line_chart', 'd3-stage-bars', 'd3-priority-list', 'd3-bullet-chart'] as $title) {
            $this->assertStringContainsString($title, $productionCharts);
        }

        $trendLine = $this->source('app/Views/dashboard/partials/trend_line_chart.php');
        $this->assertStringContainsString('Hasil produksi mengejar target?', $trendLine);
        $this->assertStringContainsString('d3-chart-line--target', $trendLine);
        $this->assertStringContainsString('d3-chart-line--result', $trendLine);
        // Garis tren halus monotone, bukan garis lurus patah antar titik.
        $this->assertStringContainsString('monotone', $trendLine);
        $this->assertStringContainsString("'C '", $trendLine);
        $css = $this->source('public/assets/css/ppic.css');
        $this->assertStringContainsString('stroke-linejoin: round', $css);
        $this->assertStringContainsString('stroke-linecap: round', $css);
        // Label tren tidak bertumpuk: tick terbatas, label nilai selektif.
        $this->assertStringContainsString('tickIndexes', $trendLine);
        $proCreate = $this->source('app/Views/d3/pro/create.php');
        $this->assertStringContainsString('$isFocusedCreate = $preselectedReturn !== null', $proCreate);
        $this->assertStringNotContainsString('($preselectedSo !== null || $preselectedReturn !== null)', $proCreate);
        $this->assertStringContainsString('endLabels', $trendLine);
        $this->assertStringContainsString('Garis putus-putus adalah target. Garis penuh adalah hasil.', $trendLine);
        $this->assertStringNotContainsString('donut_chart', $ppicCharts);
        $this->assertStringNotContainsString('donut_chart', $productionCharts);
        $this->assertFileDoesNotExist(dirname(__DIR__, 2) . '/app/Views/dashboard/partials/donut_chart.php');

        $proResult = $this->source('app/Views/d3/pro_results/detail.php');
        $this->assertStringContainsString('canQcInspect', $proResult);
        $this->assertStringContainsString('Isi QC Akhir', $proResult);
        $this->assertStringNotContainsString('Production dan PPIC hanya memantau', $proResult);
    }

    public function testBomVersionFiltersDefaultActionAndProVersionPicker(): void
    {
        $bomIndex = $this->source('app/Views/ppic/bom/index.php');
        $this->assertStringContainsString('Semua versi', $bomIndex);
        $this->assertStringContainsString('value="belum_default"', $bomIndex);
        $this->assertStringContainsString('Default Aktif', $bomIndex);
        $this->assertStringNotContainsString('Jadikan Default', $bomIndex);
        $this->assertStringNotContainsString('eligible_for_default', $bomIndex);
        $this->assertStringNotContainsString('type="number" min="1" value="<?= esc($filters', $bomIndex);

        $bomDetail = $this->source('app/Views/ppic/bom/detail.php');
        $this->assertStringContainsString('Jadikan Default', $bomDetail);
        $this->assertStringContainsString('PRO lama tidak berubah', $bomDetail);
        $this->assertStringContainsString('eligible_for_default', $bomDetail);
        $this->assertStringNotContainsString('Nonaktifkan</button>', $bomDetail);

        $proForm = $this->source('app/Views/d3/pro/create.php');
        $this->assertStringContainsString('id="bom_header_id"', $proForm);
        $this->assertStringContainsString('name="bom_header_id"', $proForm);
        $this->assertStringContainsString('data-bom-version-single', $proForm);
        $this->assertStringContainsString('name="bom_exception_reason"', $proForm);
        $this->assertStringContainsString('Versi nonaktif hanya untuk PRO ini.', $proForm);
        $this->assertStringContainsString('bomOptionsData', $proForm);

        $proScript = $this->source('public/assets/js/d3/d3-pro-create.js');
        $this->assertStringContainsString('syncBomVersions', $proScript);
        $this->assertStringContainsString("versions.length <= 1", $proScript);
        $this->assertStringContainsString("'BOM v' + chosen.version", $proScript);
        $this->assertStringContainsString('bomReasonInput.required', $proScript);
    }

    public function testDataTablesAndKpiCardsHaveNoDecorativeFrameOrSideLine(): void
    {
        $css = $this->source('public/assets/css/ppic.css');
        $this->assertStringContainsString('.jfn-table-wrap,', $css);
        $this->assertStringContainsString('border-radius: 0;', $css);
        $this->assertStringContainsString('background: transparent; box-shadow: none;', $css);
        $this->assertStringNotContainsString('data-status-rail', $css);
        $this->assertStringContainsString('.jfn-kpi-card::after { content: none; }', $css);

        foreach ([
            'app/Views/ppic/bom/index.php',
            'app/Views/ppic/bom/detail.php',
            'app/Views/d3/pro/index.php',
            'app/Views/d3/pro/detail.php',
            'app/Views/d3/wo/index.php',
        ] as $view) {
            $this->assertStringNotContainsString('data-status-rail', $this->source($view), $view);
        }
    }

    public function testFilterActionsSitSideBySideInTheirOwnGridColumn(): void
    {
        $css = $this->source('public/assets/css/ppic.css');

        // The action group is a nowrap flex row with 40px desktop targets, and
        // the grid column count follows the field count so Terapkan and
        // Reset never squeeze into a field column and stack.
        $this->assertStringContainsString('.jfn-main .ppic-filter-actions,', $css);
        $this->assertStringContainsString('display: flex; flex-wrap: nowrap; align-items: center;', $css);
        $this->assertStringContainsString('min-height: 40px;', $css);
        $this->assertStringContainsString('body[data-jfn-domain] .jfn-main .ppic-filter-actions > *,', $css);
        $this->assertStringContainsString('.ppic-filter-grid--fields-4', $css);
        $this->assertStringContainsString('.ppic-filter-grid--fields-2', $css);
        $this->assertStringNotContainsString('.ppic-filter-actions,\n\n/* Status badges', $css);

        $this->assertStringContainsString(
            'ppic-filter-grid--fields-4',
            $this->source('app/Views/d3/wo/index.php')
        );
        $this->assertStringContainsString(
            'ppic-filter-grid--fields-4',
            $this->source('app/Views/d3/pro_results/index.php')
        );

        // Standard costs use the shared partial
        // instead of narrow Bootstrap button columns or inline buttons.
        foreach ([
            'app/Views/ppic/standard_costs/index.php',
        ] as $view) {
            $this->assertStringContainsString('d3/partials/ui/filter_actions', $this->source($view), $view);
        }
        $this->assertStringNotContainsString(
            'col-lg-1 d-grid',
            $this->source('app/Views/ppic/standard_costs/index.php')
        );
    }

    public function testUxPackagePresaveDrilldownWithoutCopyChecklistOrCompare(): void
    {
        $css = $this->source('public/assets/css/ppic.css');
        $this->assertStringNotContainsString('d3-chart-line--prev', $css);

        $ux = $this->source('public/assets/js/d3/d3-ux.js');
        $this->assertStringNotContainsString('d3-copy-btn', $ux);
        $this->assertStringNotContainsString('navigator.clipboard', $ux);
        $this->assertStringNotContainsString('d3-copy-btn', $css);
        $this->assertStringContainsString('proPresaveSummary', $ux);
        $this->assertStringContainsString('data-d3-toast-link', $ux);

        $this->assertStringContainsString('Ringkasan', $this->source('app/Views/d3/pro/create.php'));
        $this->assertStringContainsString('data-presave-bom="product"', $this->source('app/Views/ppic/bom/_hpp_summary.php'));
        $this->assertStringContainsString('data-row-perpcs', $this->source('public/assets/js/d3/d3-bom-form.js'));
        $this->assertStringNotContainsString('Checklist Eksekusi WO', $this->source('app/Views/d3/wo/detail.php'));
        $trendLine = $this->source('app/Views/dashboard/partials/trend_line_chart.php');
        $this->assertStringContainsString('production/orders?date_from=', $trendLine);
        $this->assertStringContainsString('production/results?date_from=', $trendLine);
        $this->assertStringContainsString('Dicatat dari', $this->source('app/Views/d3/pro_results/index.php'));
        $this->assertStringContainsString('d3-table-cards', $this->source('app/Views/d3/pro_results/index.php'));
        $this->assertStringContainsString('jfn-num d3-money', $this->source('app/Views/d3/pro_results/index.php'));
        $this->assertStringContainsString('min-width: 608px;', $this->source('public/assets/css/ppic.css'));
        $this->assertStringContainsString('td.d3-money', $this->source('public/assets/css/ppic.css'));
        $this->assertStringContainsString("(pr.created_at AT TIME ZONE 'Asia/Jakarta')::date >= DATE ?", $this->source('app/Modules/D3/Repositories/PgProResultRepository.php'));
        $this->assertStringNotContainsString('previous_label', $this->source('app/Modules/D3/Services/D3DashboardService.php'));
        $this->assertStringNotContainsString('prev_target', $this->source('app/Views/dashboard/partials/trend_line_chart.php'));
        $this->assertStringContainsString('success_link', $this->source('app/Modules/D3/Controllers/ProductionOrders.php'));
        // Peringatan perubahan belum disimpan memakai mekanisme global.
        foreach (['app/Views/d3/pro/create.php', 'app/Views/ppic/bom/form.php', 'app/Views/d3/wo/detail.php'] as $view) {
            $this->assertStringContainsString('data-jfn-dirty-warn', $this->source($view), $view);
        }
    }

    public function testCardGridsDoNotDependOnBootstrapCdnAndWoStaysCompact(): void
    {
        $css = $this->source('public/assets/css/ppic.css');
        foreach (['.d3-kpi-grid', '.d3-chart-grid--7-5', '.d3-chart-grid--5-7', '.d3-wo-exec-grid', '.d3-wo-table'] as $selector) {
            $this->assertStringContainsString($selector, $css);
        }
        $this->assertStringContainsString('grid-template-columns: repeat(4, minmax(0, 1fr));', $css);

        foreach (['app/Views/dashboard/ppic.php', 'app/Views/dashboard/production.php'] as $view) {
            $this->assertStringContainsString('d3-kpi-grid', $this->source($view), $view);
        }
        $this->assertStringContainsString('d3-chart-grid--7-5', $this->source('app/Views/dashboard/partials/ppic_charts.php'));
        $this->assertStringContainsString('d3-chart-grid--7-5', $this->source('app/Views/dashboard/partials/production_charts.php'));
        $this->assertStringContainsString('d3-wo-table', $this->source('app/Views/d3/wo/index.php'));
        $woIndex = $this->source('app/Views/d3/wo/index.php');
        $this->assertLessThan(strpos($woIndex, '<th scope="col">Selesai</th>'), strpos($woIndex, '<th scope="col">Status WO</th>'));
        $this->assertLessThan(strpos($woIndex, 'HPP Tahap</th>'), strpos($woIndex, '<th scope="col">Selesai</th>'));
        $woDetail = $this->source('app/Views/d3/wo/detail.php');
        $this->assertStringContainsString('woDetailTabs', $woDetail);
        $this->assertStringContainsString('d3-stat-grid', $woDetail);
    }

    public function testWoMaterialMaxValidationIsSingleMaksMessage(): void
    {
        $woDetail = $this->source('app/Views/d3/wo/detail.php');
        // Satu sumber batas: data-max-consumed. Atribut min/max HTML
        // dihilangkan supaya validasi generik dan bubble bawaan browser
        // tidak menambah pesan maksimal kedua.
        $this->assertStringContainsString('data-d3-skip-validate data-max-consumed=', $woDetail);
        $this->assertStringNotContainsString('max="<?= esc($rmMaxAlloc', $woDetail);
        $forms = $this->source('public/assets/js/d3/d3-forms.js');
        $this->assertStringContainsString('field.dataset.d3SkipValidate !== undefined', $forms);
        $woJs = $this->source('public/assets/js/d3/d3-wo-detail.js');
        $this->assertStringContainsString("err = 'Maks. '", $woJs);
        $this->assertStringNotContainsString('tidak boleh melebihi total alokasi', $woJs);
        $service = $this->source('app/Modules/D3/Services/WorkOrderService.php');
        $this->assertStringContainsString("' Maks. '", $service);
        $this->assertStringNotContainsString('tidak boleh melebihi total alokasi', $service);
    }

    public function testD3FormValidationMessagesAreNotDoubled(): void
    {
        // Validasi generik cukup pesan inline per field, tanpa ringkasan
        // yang mengulang pesan yang sama di atas form.
        $forms = $this->source('public/assets/js/d3/d3-forms.js');
        $this->assertStringNotContainsString('showSummary', $forms);

        // Hasil produksi WO divalidasi khusus dengan pesan inline sendiri,
        // generik dan bubble bawaan browser tidak ikut menambah pesan.
        $woDetail = $this->source('app/Views/d3/wo/detail.php');
        $this->assertStringContainsString('id="qty_output" name="qty_output" type="number" data-d3-skip-validate', $woDetail);
        $woJs = $this->source('public/assets/js/d3/d3-wo-detail.js');
        $this->assertStringNotContainsString('reportValidity', $woJs);
        $this->assertStringNotContainsString("errToast = qtyOutputErr", $woJs);

        // Toast khusus yang aturannya sudah divalidasi inline generik
        // tidak dipertahankan sebagai lapisan kedua.
        $proJs = $this->source('public/assets/js/d3/d3-pro-create.js');
        $this->assertStringNotContainsString('Qty alokasi harus >= 1', $proJs);
        $this->assertStringNotContainsString('Alasan wajib diisi bila memakai versi BOM Nonaktif.', $proJs);
        $costJs = $this->source('public/assets/js/d3/d3-standard-cost-form.js');
        $this->assertStringNotContainsString("toast('Harga standar tidak boleh diisi 0.'", $costJs);

        // Error backend yang sudah tampil inline per field tidak diulang
        // di ringkasan, dan flash error tidak mengulang ringkasan harga standar.
        foreach (['app/Views/d3/pro_results/create.php', 'app/Views/d3/spbb_requests/create.php'] as $view) {
            $this->assertStringContainsString('$summaryErrors', $this->source($view), $view);
        }
        $costController = $this->source('app/Modules/D3/Controllers/StandardCosts.php');
        $this->assertSame(2, substr_count($costController, "with('error', \$this->safeErrorMessage(\$e))"));

        // Helper cadangan BOM opsional tidak ikut memblokir submit form.
        $bomForm = $this->source('app/Views/ppic/bom/form.php');
        $this->assertStringContainsString('data-reserve-pct data-d3-skip-validate', $bomForm);
    }

    public function testHppLevelIsItsOwnColumnNotMergedIntoStageCell(): void
    {
        foreach (['app/Views/d3/pro/detail.php', 'app/Views/d3/wo/index.php'] as $view) {
            $source = $this->source($view);
            // HPP Tahap has its own header and its own money cell.
            $this->assertStringContainsString('class="jfn-num d3-money">HPP Tahap</th>', $source, $view);
            $this->assertStringContainsString('class="jfn-num d3-money"', $source, $view);
            $this->assertStringContainsString('d3-hpp-level-value', $source, $view);
            // Never merged into the stage cell again.
            $this->assertStringNotContainsString('d3-hpp-level-line', $source, $view);
        }
        // PRO Result breakdown is the original table again, one row per
        // WO, HPP Bahan, HPP Utilitas, and HPP Level each own column.
        $resultDetail = $this->source('app/Views/d3/pro_results/detail.php');
        $this->assertStringContainsString('d3-result-hpp-table', $resultDetail);
        $this->assertStringContainsString('class="jfn-num d3-money">HPP Bahan</th>', $resultDetail);
        $this->assertStringContainsString('class="jfn-num d3-money">HPP Utilitas</th>', $resultDetail);
        $this->assertStringContainsString('class="jfn-num d3-money">HPP Tahap</th>', $resultDetail);
        $this->assertStringNotContainsString('d3-hpp-wo-block', $resultDetail);
        $this->assertStringNotContainsString('d3-hpp-levels', $resultDetail);
        $css = $this->source('public/assets/css/ppic.css');
        $this->assertStringNotContainsString('.d3-hpp-level-line', $css);
        // HPP Level column is wide enough for a full Rupiah figure.
        $this->assertStringContainsString('.d3-wo-table th:nth-child(9) { width: 12%; }', $css);
        $this->assertStringContainsString('.d3-pro-wo-table th:nth-child(7) { width: 17%; }', $css);
        $this->assertStringContainsString('.d3-result-hpp-table th:nth-child(7) { width: 15%; }', $css);
        $this->assertStringNotContainsString('.d3-hpp-wo-amounts', $css);
        // Table action buttons grow with wrapped labels, stay in row.
        $this->assertStringContainsString('.jfn-table td .btn-jfn-primary', $css);
        $this->assertStringContainsString('max-width: 100%; height: auto;', $css);
    }

    public function testProductionStaffCannotSeeFinancialFigures(): void
    {
        $data = [
            'qty_target' => '400',
            'hpp_per_unit' => '8665',
            'nested' => [
                'standard_cost_snapshot' => '1200',
                'subtotal_per_unit' => '300',
                'qty_required' => '10',
            ],
        ];
        $production = FinancialVisibility::sanitize($data, 'production');
        $this->assertSame('400', $production['qty_target']);
        $this->assertArrayNotHasKey('hpp_per_unit', $production);
        $this->assertSame(['qty_required' => '10'], $production['nested']);
        $this->assertSame($data, FinancialVisibility::sanitize($data, 'ppic_manager'));
        $this->assertFalse(FinancialVisibility::canView('production'));
        $this->assertTrue(FinancialVisibility::canView('ppic_manager'));
        $this->assertNotSame([], FinancialVisibility::financialInputKeys(['standard_cost' => '1']));
        $this->assertSame([], FinancialVisibility::financialInputKeys(['qty_output' => '10']));

        $routes = $this->source('app/Modules/D3/Config/Routes.php');
        $this->assertStringContainsString("admin_master,ppic_manager';", $routes);
        $this->assertStringNotContainsString('admin_master,ppic_manager,production', $routes);
        $this->assertStringContainsString("reports/production-hpp', '\\App\\Modules\\D3\\Controllers\\ProductionReports::productionHpp', ['filter' => 'auth:any,d3.ppic.manage,d1.so.approve,d1.report.laba_rugi']", $routes);
        $this->assertStringContainsString("api/v1/production/hpp-estimate', '\\App\\Modules\\D3\\Controllers\\Api\\ProductionContractController::hppEstimate', ['filter' => 'auth:any,d1.so.create,d1.so.approve,d3.ppic.manage']", $routes);

        foreach ([
            'app/Views/ppic/bom/index.php',
            'app/Views/ppic/bom/detail.php',
            'app/Views/d3/pro/index.php',
            'app/Views/d3/pro/detail.php',
            'app/Views/d3/wo/index.php',
            'app/Views/d3/wo/detail.php',
            'app/Views/d3/pro_results/index.php',
            'app/Views/d3/pro_results/detail.php',
            'app/Views/d3/reports/material_usage.php',
        ] as $view) {
            $this->assertStringContainsString('canViewFinancials', $this->source($view), $view);
        }
        $this->assertStringNotContainsString('hpp_per_unit', $this->source('app/Views/dashboard/production.php'));
        $this->assertStringNotContainsString('data-hpp', $this->source('app/Views/d3/pro/create.php'));
        $this->assertStringNotContainsString('data-mat', $this->source('app/Views/d3/pro_results/create.php'));
        $this->assertStringNotContainsString('Harga Std', $this->source('app/Views/d3/spbb_requests/create.php'));
    }

    public function testWorkOrderDetailIsMasterWithTabbedDetail(): void
    {
        $detail = $this->source('app/Views/d3/wo/detail.php');
        $this->assertStringNotContainsString('Data WO', $detail);
        foreach (['Bahan', 'Utilitas', 'Pelaksanaan', 'Status QC'] as $tab) {
            $this->assertStringContainsString('>' . $tab . '</button>', $detail);
        }
        $this->assertStringContainsString('Riwayat PRO', $detail);
        $this->assertStringContainsString('#riwayat-pro', $detail);
        $this->assertStringNotContainsString('wo-tab-riwayat', $detail);
        $this->assertStringContainsString('Hasil Produksi:', $detail);
        $this->assertStringContainsString('Operator:', $detail);
        $this->assertStringContainsString('disabled aria-disabled="true">Menunggu QC Inspector</button>', $detail);
        $this->assertStringContainsString('Sedang Diperiksa QC', $detail);
        $this->assertStringContainsString('Hasil sudah tersimpan dan tidak bisa diubah selama diperiksa QC.', $detail);
        $this->assertStringContainsString('$lockedAttrs', $detail);
        $this->assertStringContainsString('disabled aria-disabled="true" tabindex="-1"', $detail);
        $this->assertStringNotContainsString("'readonly'", $detail);
        $css = $this->source('public/assets/css/ppic.css');
        $this->assertStringContainsString('.d3-locked-control', $css);
        $this->assertStringContainsString('cursor: not-allowed;', $css);
        $proDetail = $this->source('app/Views/d3/pro/detail.php');
        $this->assertStringContainsString('id="riwayat-pro"', $proDetail);
        $this->assertStringContainsString('Riwayat PRO', $proDetail);
        $this->assertStringContainsString('id="wo-tab-hpp-btn"', $detail);
        $this->assertStringNotContainsString('Khusus PPIC', $detail);
        $this->assertStringNotContainsString('Diisi QC Inspector', $detail);
        $this->assertStringNotContainsString('Halaman ini menampilkan status dan hasil QC.', $detail);
        $this->assertLessThan(strpos($detail, 'Rincian WO'), strpos($detail, 'Langkah berikutnya'));
    }

    public function testNormalReadableScaleAndNoRoleLabelsInD3Content(): void
    {
        $css = $this->source('public/assets/css/ppic.css');

        // Skala ERP sekitar 80 persen dari sebelumnya: isi 14,5px, bantuan 13px, aksi desktop 40px, tabel 13,5px.
        $this->assertStringContainsString('Skala normal antislop', $css);
        $this->assertStringContainsString('--d3-text: #17202b;', $css);
        $this->assertStringContainsString('font-size: 14.5px;', $css);
        $this->assertStringContainsString('--d3-muted: #46536a;', $css);
        $this->assertStringContainsString('font-size: 13px;', $css);
        $this->assertStringContainsString('--d3-control-height: 40px;', $css);
        $this->assertStringContainsString('font-size: 13.5px;', $css);
        $this->assertStringContainsString('font-size: clamp(20px, 1.76vw, 24px);', $css);
        $this->assertStringContainsString('display: none !important;', $css);
        $this->assertStringContainsString('@media (max-width: 991.98px)', $css);
        $this->assertStringNotContainsString('Redesign keterbacaan orang tua', $css);
        $this->assertStringContainsString('Terapkan', $this->source('app/Views/d3/partials/ui/filter_actions.php'));
        $this->assertStringContainsString('Reset', $this->source('app/Views/d3/partials/ui/filter_actions.php'));
        // No. WO dan No. PRO kolom terpisah, bukan satu kolom gabungan.
        $woIndex = $this->source('app/Views/d3/wo/index.php');
        $this->assertStringContainsString('>No. WO<', $woIndex);
        $this->assertStringContainsString('>No. PRO<', $woIndex);
        $this->assertStringNotContainsString('No. WO / No. PRO</th>', $woIndex);
        // Status QC tidak jadi kolom daftar WO dan tabel WO di detail PRO.
        // Filter Status QC dan tab Status QC di detail WO tetap ada.
        $this->assertStringNotContainsString('<th scope="col">Status QC</th>', $woIndex);
        $this->assertStringContainsString('for="qc_status">Status QC</label>', $woIndex);
        $this->assertStringNotContainsString('<th scope="col">Status QC</th>', $this->source('app/Views/d3/pro/detail.php'));
        $this->assertStringContainsString('>Status QC</button>', $this->source('app/Views/d3/wo/detail.php'));
        // Tombol utama kembali gradasi oranye awal, bukan coklat D3.
        $ppicCss = $this->source('public/assets/css/ppic.css');
        $this->assertStringContainsString('--d3-primary-gradient: linear-gradient(135deg, #F9B115 0%, #E07A15 100%);', $ppicCss);
        $this->assertStringNotContainsString('background: var(--d3-primary); color: #ffffff;', $ppicCss);
        $this->assertStringContainsString('background: linear-gradient(135deg, #f9b115, #e07a15);', $this->source('public/assets/css/auth.css'));
        $this->assertStringContainsString('md5_file', $this->source('app/Views/auth/layout.php'));
        $this->assertStringContainsString('md5_file', $this->source('app/Modules/D3/Support/D3Presenter.php'));
        // Satu versi Master BOM tidak diedit di tempat, jadi daftar PPIC
        // hanya menampilkan Dibuat, tanpa Diperbarui.
        foreach (['app/Views/ppic/bom/index.php'] as $bomIndex) {
            $bomSource = $this->source($bomIndex);
            $this->assertStringContainsString('Dibuat', $bomSource);
            $this->assertStringNotContainsString('Diperbarui', $bomSource);
            $this->assertStringContainsString("dateTimeSeconds(\$row['created_at']", $bomSource);
            $this->assertStringNotContainsString("dateTimeSeconds(\$row['updated_at']", $bomSource);
        }
        // Buat Versi Baru hanya dari detail, tidak ada di daftar Master BOM.
        $this->assertStringNotContainsString('Buat Versi Baru', $this->source('app/Views/ppic/bom/index.php'));
        $this->assertStringContainsString('Buat Versi Baru', $this->source('app/Views/ppic/bom/detail.php'));
        $this->assertStringContainsString('Buat Versi Baru Master BOM', $this->source('app/Views/ppic/bom/form.php'));
        foreach (['app/Views/ppic/bom/detail.php'] as $bomDetail) {
            $this->assertStringNotContainsString('Diperbarui', $this->source($bomDetail));
        }
        $ppicMaster = $this->source('app/Modules/D3/Services/PpicMasterService.php');
        $this->assertStringContainsString('Satu versi BOM tidak pernah diedit di tempat', $ppicMaster);
        $this->assertStringNotContainsString('saveBomQcItems', $ppicMaster);

        foreach ([
            'app/Views/d3/pro/create.php',
            'app/Views/d3/pro/detail.php',
            'app/Views/d3/pro/index.php',
            'app/Views/d3/wo/detail.php',
            'app/Views/d3/wo/index.php',
            'app/Views/d3/pro_results/index.php',
            'app/Views/d3/pro_results/detail.php',
            'app/Views/d3/spbb_requests/create.php',
            'app/Views/d3/spbb_requests/index.php',
            'app/Views/ppic/bom/detail.php',
            'app/Views/ppic/bom/form.php',
            'app/Views/ppic/bom/index.php',
            'app/Views/ppic/bom/_hpp_summary.php',
            'app/Views/ppic/standard_costs/index.php',
            'app/Views/ppic/standard_costs/form.php',
            'app/Views/dashboard/production.php',
            'app/Views/dashboard/ppic.php',
        ] as $view) {
            $source = $this->source($view);
            foreach (['Khusus Production', 'Khusus PPIC', 'Khusus QC', 'Hanya Baca', 'Hanya Pantau', 'Production Staff', 'PPIC Manager', 'Operator Production'] as $label) {
                $this->assertStringNotContainsString($label, $source, $view . ' masih memuat ' . $label);
            }
        }
    }

    public function testProStatusSoQueueNotificationsAndCopyStayCurrent(): void
    {
        $presenter = $this->source('app/Modules/D3/Support/D3Presenter.php');
        $this->assertStringContainsString("'Rework, Menunggu Bahan'", $presenter);
        foreach ([
            'app/Views/dashboard/ppic.php',
            'app/Views/dashboard/production.php',
            'app/Views/d3/pro/index.php',
            'app/Views/d3/pro/detail.php',
        ] as $view) {
            $this->assertStringContainsString('proDisplayStatus', $this->source($view), $view);
        }
        foreach ([
            'app/Views/dashboard/ppic.php',
            'app/Views/dashboard/production.php',
            'app/Views/d3/pro/index.php',
        ] as $view) {
            $source = $this->source($view);
            $this->assertStringNotContainsString('chip-red\">Rework', $source, $view);
            $this->assertStringNotContainsString('chip-amber\">Menunggu Bahan', $source, $view);
        }

        $soQueue = $this->source('app/Views/dashboard/partials/so_queue.php');
        $this->assertStringContainsString('name="so_limit"', $soQueue);
        $this->assertStringContainsString('[5, 10, 20, 50]', $soQueue);
        $this->assertStringContainsString('dateTimeSeconds', $soQueue);
        $dashboardService = $this->source('app/Modules/D3/Services/D3DashboardService.php');
        $this->assertStringContainsString('ORDER BY so.created_at DESC, so.id DESC', $dashboardService);
        $this->assertStringContainsString('normalizeSoLimit', $dashboardService);

        foreach ([
            'app/Views/d3/pro/index.php',
            'app/Views/d3/pro/detail.php',
            'app/Views/d3/pro/create.php',
        ] as $view) {
            $this->assertStringContainsString('dateTimeSeconds', $this->source($view), $view);
        }

        // Notifikasi D3 hanya di topbar, ikut pola D2 dengan env sendiri.
        $this->assertFileDoesNotExist(dirname(__DIR__, 2) . '/app/Views/d3/partials/notification_bar.php');
        $this->assertStringNotContainsString('notification_bar', $this->source('app/Views/d3/partials/toast_link.php'));
        $layout = $this->source('app/Views/layouts/main.php');
        $this->assertStringContainsString("env('NOTIF_POLL_INTERVAL_SECONDS', 10)", $layout);
        $this->assertStringContainsString("env('NOTIF_POPUP_DURATION_SECONDS', 15)", $layout);
        $this->assertStringContainsString('data-d3-notif-poll-url', $layout);
        $this->assertStringContainsString('data-d3-notif-poll-interval', $layout);
        $this->assertStringContainsString('data-d3-notif-popup-duration', $layout);
        $this->assertStringContainsString('assets/js/d3/d3-notifications.js', $layout);
        $this->assertStringContainsString('NOTIF_POLL_INTERVAL_SECONDS = 10', $this->source('env'));
        $this->assertStringContainsString('NOTIF_POPUP_DURATION_SECONDS = 15', $this->source('env'));

        $notificationJs = $this->source('public/assets/js/d3/d3-notifications.js');
        $this->assertStringContainsString('d3NotifPollInterval', $notificationJs);
        $this->assertStringContainsString('d3NotifPopupDuration', $notificationJs);
        $this->assertStringContainsString('jfnNotifBadge', $notificationJs);
        $this->assertStringContainsString('jfnNotifList', $notificationJs);
        $this->assertStringContainsString('d3NotifToastStack', $notificationJs);
        $this->assertStringContainsString("event.type === 'qc_fail'", $notificationJs);
        $this->assertStringContainsString("event.type === 'pending_material'", $notificationJs);
        $this->assertStringNotContainsString('12000', $notificationJs);
        // Badge Production dan PPIC satu sumber dari backend D3. Poller
        // terpusat tidak boleh menimpa badge atau daftar lonceng D3, dan
        // toast kategori yang sudah dicakup D3 tidak tampil dua kali.
        $centralJs = $this->source('public/assets/js/notifications.js');
        $this->assertStringContainsString('d3OwnsBell', $centralJs);
        $this->assertStringContainsString('d3CoveredCategories', $centralJs);
        $this->assertStringContainsString('if (!d3OwnsBell)', $centralJs);
        // Respons poll lama tidak boleh menimpa badge yang lebih baru.
        $this->assertStringContainsString('appliedSeq', $notificationJs);
        // Badge hanya pekerjaan belum selesai. Klik hanya membuka dokumen,
        // tidak ada tanda dibaca di browser atau tabel baru.
        $this->assertStringContainsString('pending_count', $notificationJs);
        $this->assertStringContainsString('Perlu ditindaklanjuti', $notificationJs);
        $this->assertStringNotContainsString('markRead', $notificationJs);
        $this->assertStringNotContainsString('Tandai Semua Dibaca', $this->source('app/Views/d3/notifications/index.php'));
        // Tabel utama memakai kolom waktu eksplisit, bukan hanya caption
        // kecil di bawah nomor dokumen.
        foreach ([
            'app/Views/d3/wo/index.php',
            'app/Views/dashboard/ppic.php',
            'app/Views/dashboard/production.php',
            'app/Views/d3/pro/detail.php',
            'app/Views/d3/pro_results/detail.php',
        ] as $view) {
            $this->assertStringContainsString('<th scope="col">Dibuat</th>', $this->source($view), $view);
        }
        $this->assertStringContainsString('<th scope="col">Diperbarui</th>', $this->source('app/Views/d3/notifications/index.php'));
        // Badge awal dari server memakai hitungan D3 yang sama.
        $topbar = $this->source('app/Views/layouts/partials/topbar.php');
        $this->assertStringContainsString('D3NotificationService', $topbar);
        $this->assertStringNotContainsString('30000', $notificationJs);

        $notificationService = $this->source('app/Modules/D3/Services/D3NotificationService.php');
        $this->assertStringContainsString('fg.name AS product_name', $notificationService);
        $this->assertStringNotContainsString('fg.item_name', $notificationService);
        $this->assertStringContainsString('Langkah berikutnya: lanjut WO', $notificationService);
        $css = $this->source('public/assets/css/ppic.css');
        $this->assertStringContainsString('#jfnNotifPopover:not(.is-open)', $css);
        $mainJs = $this->source('public/assets/js/main.js');
        $this->assertStringContainsString('Sesi hampir berakhir', $mainJs);
        $this->assertStringContainsString('showSessionExpiredModal', $mainJs);
        $this->assertStringContainsString('Sesi login berakhir sekitar 5 menit lagi', $mainJs);

        $routes = $this->source('app/Modules/D3/Config/Routes.php');
        $this->assertStringContainsString('production/notifications/poll', $routes);
        $this->assertStringNotContainsString('production/notifications/read', $routes);

        foreach ([
            'app/Views/dashboard/ppic.php',
            'app/Views/dashboard/production.php',
            'app/Views/d3/pro/index.php',
            'app/Views/d3/pro/detail.php',
            'app/Views/d3/pro/create.php',
            'app/Views/d3/wo/index.php',
            'app/Views/d3/wo/detail.php',
            'app/Views/d3/pro_results/index.php',
            'app/Views/d3/pro_results/detail.php',
            'app/Views/d3/notifications/index.php',
            'app/Views/ppic/bom/index.php',
            'app/Views/ppic/bom/detail.php',
            'app/Views/ppic/bom/form.php',
            'app/Views/ppic/standard_costs/index.php',
            'app/Views/ppic/standard_costs/detail.php',
            'app/Views/ppic/standard_costs/form.php',
        ] as $view) {
            $source = $this->source($view);
            foreach (['Pantau PRO', 'Pantau WO', 'API-29', 'service stok', 'Request SPBB', 'Menunggu Bahan Gudang'] as $copy) {
                $this->assertStringNotContainsString($copy, $source, $view . ' masih memuat ' . $copy);
            }
        }
    }
}

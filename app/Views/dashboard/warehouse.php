<?php
/**
 * Dashboard Gudang & Monitoring Umur Stok (Domain D2)
 * Lokasi: app/Views/dashboard/warehouse.php
 */

$kpis          = $dashboard['kpis'] ?? [];
$mutationTrend = $dashboard['mutation_trend'] ?? [];
$ageProp       = $dashboard['age_proportion'] ?? [];
$rejectComp    = $dashboard['reject_composition'] ?? [];
$monitoring    = $dashboard['monitoring_rows'] ?? [];
$monCounts     = $dashboard['monitoring_counts'] ?? ['all' => 0, 'NEAR_EXPIRY' => 0, 'EXPIRED' => 0, 'AKTIF' => 0];
$queues        = $dashboard['queues'] ?? [];
$fgAlloc       = $dashboard['fg_allocations'] ?? ['total_qty_locked' => '0.0000', 'so_count' => 0, 'rows' => []];
$whSummary     = $dashboard['warehouse_summary'] ?? [];
$activeFilter  = $ageFilter ?? 'all';

$fmtQty = static function (?string $raw): string {
    $val = bcadd((string) ($raw ?? '0'), '0', 4);
    if (bccomp($val, '0.0000', 4) === 0) {
        return '0';
    }
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');
    $dec   = rtrim($parts[1] ?? '', '0');

    return $dec === '' ? $int : $int . ',' . $dec;
};

$fmtQtyTwo = static function (?string $raw): string {
    $val   = bcadd((string) ($raw ?? '0'), '0', 2);
    $parts = explode('.', $val);
    $int   = number_format((int) $parts[0], 0, ',', '.');

    return $int . ',' . ($parts[1] ?? '00');
};

$whRmBreakdownParts = [];
foreach (($kpis['wh_rm_unit_breakdown'] ?? []) as $uCode => $uQty) {
    $whRmBreakdownParts[] = $fmtQty($uQty) . ' ' . $uCode;
}
$whRmBreakdownText = $whRmBreakdownParts !== [] ? implode(' • ', $whRmBreakdownParts) : '';

$initialChartPayload = [
    'mutation_trend' => $mutationTrend,
    'age_proportion' => $ageProp,
    'trend_endpoint' => site_url('warehouse/dashboard/mutation-trend'),
];
?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<style>
  .jfn-wh-tabs-box {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px;
    background-color: #F1F5F9;
    padding: 4px;
    border-radius: 4px;
    border: 1px solid var(--jfn-border);
  }

  .jfn-wh-tab-btn {
    min-height: 40px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--jfn-text-secondary);
    font-size: 14px;
    font-weight: 600;
    padding: 6px 14px;
    border-radius: 4px;
    cursor: pointer;
    white-space: nowrap;
    transition: background-color 0.12s ease, border-color 0.12s ease, color 0.12s ease;
  }

  .jfn-wh-tab-btn:hover {
    color: var(--jfn-text-primary);
    background-color: #E5E7EB;
  }

  .jfn-wh-tab-btn.is-active {
    background-color: #FFFFFF;
    border-color: var(--jfn-primary);
    color: var(--jfn-amber-text);
    font-weight: 700;
  }

  .jfn-wh-legend-sq {
    width: 12px;
    height: 12px;
    border-radius: 2px;
    display: inline-block;
    flex-shrink: 0;
  }

  .jfn-wh-stacked-bar {
    width: 100%;
    height: 16px;
    border-radius: 3px;
    overflow: hidden;
    display: flex;
    background-color: #E5E7EB;
    border: 1px solid var(--jfn-border);
  }

  .jfn-wh-queue-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 16px 18px;
    min-height: 76px;
    border: 1px solid var(--jfn-border-input);
    border-radius: 4px;
    background-color: #FFFFFF;
    color: var(--jfn-text-primary);
    text-decoration: none;
    transition: background-color 0.12s ease, border-color 0.12s ease;
  }

  .jfn-wh-queue-card:hover {
    background-color: var(--jfn-row-hover);
    border-color: var(--jfn-primary);
    color: var(--jfn-text-primary);
  }

  .jfn-wh-queue-count {
    min-width: 52px;
    height: 44px;
    padding: 0 10px;
    border-radius: 4px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    flex-shrink: 0;
    border: 1px solid var(--jfn-border);
    background-color: #F1F5F9;
    color: var(--jfn-text-primary);
  }

  .jfn-wh-queue-count--amber {
    background-color: var(--jfn-amber-bg);
    border-color: var(--jfn-amber-border);
    color: var(--jfn-amber-text);
  }

  .jfn-wh-queue-count--blue {
    background-color: var(--jfn-blue-bg);
    border-color: var(--jfn-blue-bar);
    color: var(--jfn-blue-text);
  }

  .jfn-wh-queue-count--green {
    background-color: var(--jfn-green-bg);
    border-color: var(--jfn-green-bar);
    color: var(--jfn-green-text);
  }

  .jfn-wh-queue-label {
    font-size: 16px;
    font-weight: 700;
    color: var(--jfn-text-primary);
    line-height: 1.3;
  }

  .jfn-wh-queue-action {
    font-size: 14px;
    font-weight: 700;
    color: var(--jfn-amber-text);
    white-space: nowrap;
    flex-shrink: 0;
    padding: 6px 12px;
    border: 1px solid var(--jfn-primary);
    border-radius: 4px;
    background-color: var(--jfn-row-selected);
  }

  .jfn-wh-strip {
    background-color: #F8FAFC;
    border: 1px solid var(--jfn-border);
    border-radius: 4px;
    padding: 12px 14px;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px 16px;
    font-size: 14px;
    font-variant-numeric: tabular-nums;
  }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- 1. Header + 2 Tombol Aksi Cepat Besar -->
<div class="jfn-page-header">
  <div>
    <h1 class="jfn-h1">Dashboard Gudang</h1>
    <p class="jfn-caption mt-1 mb-0">
      Ringkasan stok gudang, antrean kerja harian, dan umur bahan baku
    </p>
  </div>
  <div class="jfn-page-actions">
    <a href="<?= site_url('warehouse/stock-card') ?>" class="btn-jfn-secondary">Kartu Stok</a>
    <a href="<?= site_url('warehouse/receiving/create') ?>" class="btn-jfn-primary" id="btnQuickReceivingRm">
      + Catat Receiving RM
    </a>
  </div>
</div>

<?php if (! empty($error)): ?>
  <div class="jfn-alert jfn-alert-warning" role="alert">
    <span><?= esc($error) ?></span>
  </div>
<?php endif; ?>

<?php if (! empty($infoMessage)): ?>
  <div class="jfn-alert jfn-alert-info" role="status">
    <span><?= esc($infoMessage) ?></span>
  </div>
<?php endif; ?>

<!-- 2. 4 Kotak Ringkasan Angka (KPI Datar Ber-border) -->
<section aria-label="Ringkasan KPI Gudang" data-live-refresh-zone="d2-wh-dash-kpi" data-live-domain="D2">
  <div class="row g-3">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--gold">
        <div class="jfn-kpi-title">Bahan Baku (WH-RM)</div>
        <div class="jfn-kpi-value"><?= esc($fmtQty($kpis['wh_rm_total_qty'] ?? '0') . ' ' . ($kpis['wh_rm_unit_label'] ?? 'KG')) ?></div>
        <div class="jfn-kpi-caption">
          <?= (int) ($kpis['wh_rm_usable_batches'] ?? 0) ?> Batch Aktif<?php if (($kpis['wh_rm_unit_label'] ?? '') === 'Unit' && $whRmBreakdownText !== ''): ?> &bull; <?= esc($whRmBreakdownText) ?><?php endif; ?>
        </div>
      </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--green">
        <div class="jfn-kpi-title">Barang Jadi (WH-FG)</div>
        <div class="jfn-kpi-value"><?= esc($fmtQty($kpis['wh_fg_total_qty'] ?? '0')) ?> PCS</div>
        <div class="jfn-kpi-caption">Teralokasi <?= (int) ($kpis['wh_fg_allocated_so_count'] ?? 0) ?> Sales Order</div>
      </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--amber">
        <div class="jfn-kpi-title">Mendekati Kedaluwarsa</div>
        <div class="jfn-kpi-value"><?= (int) ($kpis['near_expiry_batches'] ?? 0) ?> Batch</div>
        <div class="jfn-kpi-caption">
          <span class="jfn-chip jfn-chip-amber">&le; 14 Hari &bull; Prioritas FEFO</span>
        </div>
      </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
      <div class="jfn-kpi-card jfn-kpi-card--red">
        <div class="jfn-kpi-title">Kedaluwarsa &amp; Reject</div>
        <div class="jfn-kpi-value"><?= esc($fmtQty($kpis['wh_defect_total_qty'] ?? '0')) ?> PCS</div>
        <div class="jfn-kpi-caption">
          <?= (int) ($kpis['expired_blocked_batches'] ?? 0) ?> Expired Diblokir &bull; <?= esc($fmtQty($kpis['wh_defect_siap_jual_qty'] ?? '0')) ?> Siap Jual
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 3. Antrean Operasional Harian (DI ATAS, tepat di bawah KPI) -->
<section class="jfn-card" aria-label="Antrean Operasional Harian" data-jfn-realtime-queue="5000" data-jfn-realtime-section="op_queues" data-live-refresh-zone="d2-wh-dash-queues" data-live-domain="D2">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h2">Antrean Operasional Harian</h2>
      <div class="jfn-caption">Daftar tugas gudang yang menunggu diproses hari ini</div>
    </div>
    <div class="d-flex align-items-center gap-2">
      <span class="jfn-chip jfn-chip-green" title="Antrean diperbarui otomatis setiap 5 detik">
        <span class="jfn-live-dot" aria-hidden="true"></span>
        <span>Otomatis</span>
      </span>
      <span class="jfn-chip jfn-chip-bluegray"><?= (int) ($queues['total_queue'] ?? 0) ?> Total Tugas</span>
    </div>
  </div>

  <div class="row g-3">
    <div class="col-12 col-md-6">
      <a href="<?= site_url('warehouse/spbb') ?>" class="jfn-wh-queue-card">
        <span class="d-flex align-items-center gap-3 min-w-0">
          <span class="jfn-wh-queue-count jfn-wh-queue-count--amber"><?= (int) ($queues['pending_spbb'] ?? 0) ?></span>
          <span class="min-w-0">
            <span class="d-block jfn-wh-queue-label">Antrean SPBB FEFO</span>
            <span class="d-block jfn-caption">Permintaan bahan baku dari produksi &amp; QC</span>
          </span>
        </span>
        <span class="jfn-wh-queue-action">Proses &rarr;</span>
      </a>
    </div>

    <div class="col-12 col-md-6">
      <a href="<?= site_url('warehouse/receipts?tab=ir_queue') ?>" class="jfn-wh-queue-card">
        <span class="d-flex align-items-center gap-3 min-w-0">
          <span class="jfn-wh-queue-count jfn-wh-queue-count--blue"><?= (int) ($queues['pending_ir_receipt'] ?? 0) ?></span>
          <span class="min-w-0">
            <span class="d-block jfn-wh-queue-label">Hasil QC Menunggu IR Receipt</span>
            <span class="d-block jfn-caption">Terima barang jadi ke WH-FG / WH-DEFECT</span>
          </span>
        </span>
        <span class="jfn-wh-queue-action">Proses &rarr;</span>
      </a>
    </div>

    <div class="col-12 col-md-6">
      <a href="<?= site_url('warehouse/do-dispatch') ?>" class="jfn-wh-queue-card">
        <span class="d-flex align-items-center gap-3 min-w-0">
          <span class="jfn-wh-queue-count jfn-wh-queue-count--green"><?= (int) ($queues['ready_dispatch'] ?? 0) ?></span>
          <span class="min-w-0">
            <span class="d-block jfn-wh-queue-label">DO Siap Kirim</span>
            <span class="d-block jfn-caption">Picking &amp; pencatatan barang keluar gudang</span>
          </span>
        </span>
        <span class="jfn-wh-queue-action">Proses &rarr;</span>
      </a>
    </div>

    <div class="col-12 col-md-6">
      <a href="<?= site_url('warehouse/receipts?tab=return_queue') ?>" class="jfn-wh-queue-card">
        <span class="d-flex align-items-center gap-3 min-w-0">
          <span class="jfn-wh-queue-count"><?= (int) ($queues['pending_return_receipt'] ?? 0) ?></span>
          <span class="min-w-0">
            <span class="d-block jfn-wh-queue-label">Retur Menunggu Return Receipt</span>
            <span class="d-block jfn-caption">Terima fisik barang retur ke WH-DEFECT</span>
          </span>
        </span>
        <span class="jfn-wh-queue-action">Proses &rarr;</span>
      </a>
    </div>
  </div>
</section>

<!-- 4. Ringkasan Grafik (2 Kolom Sederhana) -->
<section aria-label="Ringkasan Grafik Mutasi dan Umur Batch">
  <div class="row g-3 align-items-stretch">
    <div class="col-12 col-xl-7">
      <div class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
          <div class="min-w-0">
            <h2 class="jfn-h3">Tren Mutasi Stok (7 Hari)</h2>
            <p id="whMutationSubtitle" class="jfn-caption mt-1 mb-0">
              <?= esc(($mutationTrend['subtitle_prefix'] ?? '') . ' — Total: Masuk ' . $fmtQty($mutationTrend['total_in'] ?? '0') . ' ' . ($mutationTrend['unit_label'] ?? 'KG') . ' • Keluar ' . $fmtQty($mutationTrend['total_out'] ?? '0') . ' ' . ($mutationTrend['unit_label'] ?? 'KG')) ?>
            </p>
          </div>
          <div class="jfn-wh-tabs-box" role="tablist" aria-label="Pilih Gudang Grafik Mutasi">
            <button type="button" class="jfn-wh-tab-btn is-active" data-wh-trend-btn="WH-RM" role="tab" aria-selected="true">
              WH-RM (<?= esc($mutationTrend['unit_label'] ?? 'KG') ?>)
            </button>
            <button type="button" class="jfn-wh-tab-btn" data-wh-trend-btn="WH-FG" role="tab" aria-selected="false">
              WH-FG (PCS)
            </button>
          </div>
        </div>

        <div class="d-flex align-items-center gap-4" style="font-size: 14px; font-weight: 600; color: var(--jfn-text-primary);">
          <span class="d-inline-flex align-items-center gap-2">
            <span class="jfn-wh-legend-sq" style="background-color:#15803D;" aria-hidden="true"></span>
            <span>Masuk (IN)</span>
          </span>
          <span class="d-inline-flex align-items-center gap-2">
            <span class="jfn-wh-legend-sq" style="background-color:#B45309;" aria-hidden="true"></span>
            <span>Keluar (OUT)</span>
          </span>
        </div>

        <div class="w-100 overflow-hidden">
          <svg id="whMutationSvg" viewBox="0 0 600 220" class="w-100 h-auto d-block" role="img" aria-label="Grafik batang tren mutasi stok masuk dan keluar 7 hari terakhir"></svg>
        </div>
      </div>
    </div>

    <div class="col-12 col-xl-5">
      <div class="jfn-card h-100 d-flex flex-column justify-content-between gap-3">
        <h2 class="jfn-h3">Status Umur Batch &amp; Reject</h2>

        <div class="d-flex flex-column gap-2">
          <div class="fw-bold" style="font-size:15px; color: var(--jfn-text-primary);">Umur Bahan Baku (WH-RM)</div>
          <div class="d-flex align-items-center gap-4">
            <svg id="whAgeDonutSvg" width="136" height="136" viewBox="0 0 136 136" class="flex-shrink-0" role="img" aria-label="Donut proporsi umur batch WH-RM"></svg>

            <div class="flex-grow-1 min-w-0 d-flex flex-column gap-2" style="font-size: 14px;">
              <div class="d-flex align-items-center justify-content-between gap-2">
                <span class="d-inline-flex align-items-center gap-2" style="color: var(--jfn-text-secondary);">
                  <span class="jfn-wh-legend-sq" style="background-color:#15803D;" aria-hidden="true"></span>
                  <span>Aktif (&gt; 14 Hari)</span>
                </span>
                <span class="fw-bold jfn-nowrap" style="color: var(--jfn-text-primary); font-variant-numeric: tabular-nums;">
                  <?= (int) ($ageProp['aktif_count'] ?? 0) ?> (<?= (int) ($ageProp['aktif_pct'] ?? 0) ?>%)
                </span>
              </div>
              <div class="d-flex align-items-center justify-content-between gap-2">
                <span class="d-inline-flex align-items-center gap-2" style="color: var(--jfn-text-secondary);">
                  <span class="jfn-wh-legend-sq" style="background-color:#D97706;" aria-hidden="true"></span>
                  <span>Mendekati (&le; 14 Hari)</span>
                </span>
                <span class="fw-bold jfn-nowrap" style="color: var(--jfn-amber-text); font-variant-numeric: tabular-nums;">
                  <?= (int) ($ageProp['near_expiry_count'] ?? 0) ?> (<?= (int) ($ageProp['near_expiry_pct'] ?? 0) ?>%)
                </span>
              </div>
              <div class="d-flex align-items-center justify-content-between gap-2">
                <span class="d-inline-flex align-items-center gap-2" style="color: var(--jfn-text-secondary);">
                  <span class="jfn-wh-legend-sq" style="background-color:#B91C1C;" aria-hidden="true"></span>
                  <span>Expired (Diblokir)</span>
                </span>
                <span class="fw-bold jfn-nowrap" style="color: var(--jfn-red-bar); font-variant-numeric: tabular-nums;">
                  <?= (int) ($ageProp['expired_count'] ?? 0) ?> (<?= (int) ($ageProp['expired_pct'] ?? 0) ?>%)
                </span>
              </div>
            </div>
          </div>
        </div>

        <hr class="my-1" style="border-color: var(--jfn-border); opacity: 1;">

        <div class="d-flex flex-column gap-2">
          <div class="fw-bold" style="font-size:15px; color: var(--jfn-text-primary);">
            Stok Reject (WH-DEFECT) &bull; <?= esc($fmtQty($rejectComp['total_qty'] ?? '0')) ?> PCS
          </div>
          <div class="jfn-wh-stacked-bar" role="img" aria-label="Komposisi stok reject siap jual dan menunggu disposisi QC">
            <div style="width: <?= (int) ($rejectComp['siap_jual_pct'] ?? 0) ?>%; background-color:#B45309;"></div>
            <div style="width: <?= (int) ($rejectComp['pending_qc_pct'] ?? 0) ?>%; background-color:#475569;"></div>
          </div>
          <div class="row g-2" style="font-size: 14px;">
            <div class="col-6 d-flex align-items-center gap-2">
              <span class="jfn-wh-legend-sq" style="background-color:#B45309;" aria-hidden="true"></span>
              <div>
                <div style="color: var(--jfn-text-secondary);">Siap Jual Reject</div>
                <div class="fw-bold jfn-nowrap" style="color: var(--jfn-text-primary); font-variant-numeric: tabular-nums;">
                  <?= esc($fmtQty($rejectComp['siap_jual_qty'] ?? '0')) ?> PCS (<?= (int) ($rejectComp['siap_jual_pct'] ?? 0) ?>%)
                </div>
              </div>
            </div>
            <div class="col-6 d-flex align-items-center gap-2">
              <span class="jfn-wh-legend-sq" style="background-color:#475569;" aria-hidden="true"></span>
              <div>
                <div style="color: var(--jfn-text-secondary);">Menunggu QC</div>
                <div class="fw-bold jfn-nowrap" style="color: var(--jfn-text-primary); font-variant-numeric: tabular-nums;">
                  <?= esc($fmtQty($rejectComp['pending_qc_qty'] ?? '0')) ?> PCS (<?= (int) ($rejectComp['pending_qc_pct'] ?? 0) ?>%)
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 5. Monitoring Umur Bahan Baku (WH-RM) — Maks. 10 Batch Paling Mendesak (FEFO) -->
<section class="jfn-card" aria-label="Monitoring Umur Bahan Baku" data-live-refresh-zone="d2-wh-dash-expiry" data-live-domain="D2">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h2">Monitoring Umur Bahan Baku (WH-RM)</h2>
      <div class="jfn-caption">Menampilkan maksimal 10 batch paling mendesak berdasarkan urutan kedaluwarsa (FEFO)</div>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <div class="d-flex flex-wrap align-items-center gap-1" role="tablist" aria-label="Filter Umur Batch WH-RM">
        <button type="button"
                class="<?= $activeFilter === 'all' ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>"
                data-age-filter-btn="all">
          Semua (<?= (int) ($monCounts['all'] ?? 0) ?>)
        </button>
        <button type="button"
                class="<?= $activeFilter === 'NEAR_EXPIRY' ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>"
                data-age-filter-btn="NEAR_EXPIRY">
          Near-Expiry (<?= (int) ($monCounts['NEAR_EXPIRY'] ?? 0) ?>)
        </button>
        <button type="button"
                class="<?= $activeFilter === 'EXPIRED' ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>"
                data-age-filter-btn="EXPIRED">
          Expired (<?= (int) ($monCounts['EXPIRED'] ?? 0) ?>)
        </button>
        <button type="button"
                class="<?= $activeFilter === 'AKTIF' ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm' ?>"
                data-age-filter-btn="AKTIF">
          Aktif (<?= (int) ($monCounts['AKTIF'] ?? 0) ?>)
        </button>
      </div>

      <?php if (in_array($roleCode ?? '', ['warehouse', 'ppic_manager'], true)): ?>
        <a id="btnExportCsv"
           href="<?= site_url('warehouse/dashboard/export/csv' . ($activeFilter !== 'all' ? '?age_filter=' . urlencode($activeFilter) : '')) ?>"
           class="btn-jfn-secondary btn-jfn-sm">
          Export CSV
        </a>
        <a id="btnExportPdf"
           href="<?= site_url('warehouse/dashboard/export/pdf' . ($activeFilter !== 'all' ? '?age_filter=' . urlencode($activeFilter) : '')) ?>"
           class="btn-jfn-danger-outline btn-jfn-sm">
          Export PDF
        </a>
      <?php endif; ?>
    </div>
  </div>

  <div class="jfn-table-wrap">
    <table class="jfn-table">
      <thead>
        <tr>
          <th>Batch/Lot</th>
          <th>Bahan Baku &amp; Lokasi</th>
          <th class="jfn-num">Saldo Akhir</th>
          <th>Satuan</th>
          <th>Tgl Kedaluwarsa &amp; Sisa Hari</th>
          <th>Status Umur</th>
          <th>Keterangan</th>
        </tr>
      </thead>
      <tbody id="whMonitoringTbody">
        <?php foreach ($monitoring as $row): ?>
          <?php
          $ageStatus = $row['age_status'];
          $isExpired = $ageStatus === 'EXPIRED';
          $isNear    = $ageStatus === 'NEAR_EXPIRY';
          $daysRem   = $row['days_remaining'];
          $daysText  = $daysRem !== null ? ' (' . $daysRem . ' hari)' : '';
          $hidden    = ($activeFilter !== 'all' && $activeFilter !== $ageStatus);
          ?>
          <tr data-age-status="<?= esc($ageStatus) ?>"
              class="<?= $isExpired ? 'is-danger-row' : '' ?>"
              <?= $hidden ? 'style="display:none;"' : '' ?>>
            <td class="jfn-nowrap"><span class="jfn-doc-pill jfn-doc-code"><?= esc($row['batch_number']) ?></span></td>
            <td>
              <span class="fw-bold"><?= esc($row['item_name']) ?></span>
              <span class="jfn-caption"> (<span class="jfn-mono"><?= esc($row['location_code']) ?></span>)</span>
            </td>
            <td class="jfn-num fw-bold"><?= esc($fmtQtyTwo($row['qty_on_hand'])) ?></td>
            <td class="jfn-nowrap jfn-mono fw-bold"><?= esc($row['unit_code']) ?></td>
            <td class="jfn-nowrap <?= $isExpired ? 'fw-bold' : '' ?>" style="<?= $isExpired ? 'color:#991B1B;' : 'font-variant-numeric:tabular-nums;' ?>">
              <?= esc($row['expired_date_formatted'] . ($isNear || $isExpired ? $daysText : '')) ?>
            </td>
            <td class="jfn-nowrap">
              <?php if ($isExpired): ?>
                <span class="jfn-chip jfn-chip-red">Expired &bull; Diblokir</span>
              <?php elseif ($isNear): ?>
                <span class="jfn-chip jfn-chip-amber">Near-Expiry</span>
              <?php else: ?>
                <span class="jfn-chip jfn-chip-green">Aktif</span>
              <?php endif; ?>
            </td>
            <td class="<?= $isExpired || $isNear ? 'fw-bold' : '' ?>" style="<?= $isExpired ? 'color:#991B1B;' : '' ?>">
              <?= esc($row['keterangan']) ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <tr id="whMonitoringEmptyRow" style="display: none;">
          <td colspan="7" class="text-center py-4 jfn-caption">
            Tidak ada batch bahan baku WH-RM untuk status umur yang dipilih.
          </td>
        </tr>
      </tbody>
    </table>
  </div>

  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-3 border-top">
    <span class="jfn-caption" id="whMonitoringLimitNote">
      Menampilkan hingga 10 batch paling mendesak (urutan FEFO).
    </span>
    <a href="<?= site_url('warehouse/batch-balances?warehouse_code=WH-RM') ?>" class="btn-jfn-secondary btn-jfn-sm">
      Lihat Semua di Rekap Saldo &rarr;
    </a>
  </div>
</section>

<!-- 6. Alokasi Stok Barang Jadi (WH-FG) per Sales Order & Ringkasan 4 Gudang -->
<section class="jfn-card" aria-label="Alokasi Stok Barang Jadi per Sales Order" data-live-refresh-zone="d2-wh-dash-fg-alloc" data-live-domain="D2">
  <div class="jfn-card-header">
    <div>
      <h2 class="jfn-h3">Alokasi Stok Barang Jadi (WH-FG) per Sales Order</h2>
      <div class="jfn-caption">Jumlah stok barang jadi yang dikunci untuk pemenuhan Sales Order</div>
    </div>
    <span class="jfn-chip jfn-chip-bluegray jfn-nowrap">
      <?= esc($fmtQty($fgAlloc['total_qty_locked'] ?? '0')) ?> PCS &bull; <?= (int) ($fgAlloc['so_count'] ?? 0) ?> SO Terkunci
    </span>
  </div>

  <?php if (($fgAlloc['rows'] ?? []) === []): ?>
    <div class="jfn-empty-state py-4">
      <p class="fw-bold mb-1" style="font-size: 16px;">Belum ada stok barang jadi terkunci pada WH-FG.</p>
      <p class="jfn-caption mb-0">Alokasi akan muncul otomatis setelah hasil inspeksi masuk melalui IR Receipt.</p>
    </div>
  <?php else: ?>
    <div class="row g-3 mb-3">
      <?php foreach ($fgAlloc['rows'] as $idx => $soRow): ?>
        <div class="col-12 col-md-6">
          <div class="d-flex flex-column gap-1">
            <div class="d-flex align-items-center justify-content-between gap-2" style="font-size:14.5px;">
              <span class="text-truncate">
                <span class="jfn-mono fw-bold"><?= esc($soRow['so_number']) ?></span>
                <span class="jfn-caption"> &bull; <?= esc($soRow['customer_name']) ?></span>
              </span>
              <span class="fw-bold jfn-nowrap" style="font-variant-numeric: tabular-nums;"><?= esc($fmtQty($soRow['qty_locked'])) ?> PCS</span>
            </div>
            <div class="jfn-progress">
              <div class="jfn-progress-bar"
                   style="width: <?= (int) $soRow['width_pct'] ?>%;<?= $idx < 2 ? ' background-color: #15803D;' : '' ?>"></div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="jfn-wh-strip">
    <?php foreach ($whSummary as $whItem): ?>
      <span>
        <strong class="jfn-mono"><?= esc($whItem['warehouse_code']) ?>:</strong>
        <span style="color: var(--jfn-text-primary); font-weight: 600;"><?= esc($fmtQty($whItem['total_qty']) . ' ' . $whItem['unit_label']) ?></span>
      </span>
    <?php endforeach; ?>
  </div>
</section>

<script type="application/json" id="jfnWarehouseDashboardJson"><?= json_encode($initialChartPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    const jsonEl = document.getElementById('jfnWarehouseDashboardJson');
    if (!jsonEl) return;

    let payload = {};
    try {
      payload = JSON.parse(jsonEl.textContent || '{}');
    } catch (_) {
      payload = {};
    }

    const svgNs = 'http://www.w3.org/2000/svg';

    function createSvgEl(tag, attrs = {}) {
      const el = document.createElementNS(svgNs, tag);
      Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, String(v)));
      return el;
    }

    function computeNiceCeiling(rawMax) {
      const n = Number(rawMax);
      if (!Number.isFinite(n) || n <= 0) return 100;
      const exp = Math.floor(Math.log10(n));
      const base = Math.pow(10, exp);
      const frac = n / base;
      let nice = 10;
      if (frac <= 1) nice = 1;
      else if (frac <= 1.5) nice = 1.5;
      else if (frac <= 2) nice = 2;
      else if (frac <= 3) nice = 3;
      else if (frac <= 5) nice = 5;
      else if (frac <= 8) nice = 8;
      return nice * base;
    }

    function renderMutationChart(trend) {
      const svg = document.getElementById('whMutationSvg');
      const subtitleEl = document.getElementById('whMutationSubtitle');
      if (!svg || !trend) return;

      const days = Array.isArray(trend.days) ? trend.days : [];
      const unitLabel = trend.unit_label || 'KG';
      const totalInStr = JfnERP.formatNumber(trend.total_in || 0, 2);
      const totalOutStr = JfnERP.formatNumber(trend.total_out || 0, 2);

      if (subtitleEl) {
        const prefix = JfnERP.escapeHtml(trend.subtitle_prefix || '');
        const safeUnit = JfnERP.escapeHtml(unitLabel);
        subtitleEl.innerHTML =
          `${prefix} — Total: Masuk <strong>${JfnERP.escapeHtml(totalInStr)} ${safeUnit}</strong> • Keluar <strong>${JfnERP.escapeHtml(totalOutStr)} ${safeUnit}</strong>`;
      }

      svg.replaceChildren();

      const yTop = 26;
      const yBottom = 186;
      const chartHeight = yBottom - yTop;
      const ceilVal = computeNiceCeiling(trend.max_value || 0);

      for (let i = 0; i <= 4; i++) {
        const y = yTop + (chartHeight / 4) * i;
        svg.appendChild(createSvgEl('line', {
          x1: 72, y1: y, x2: 588, y2: y, stroke: '#CBD5E1', 'stroke-width': 1,
        }));

        const tickVal = ceilVal * (1 - i / 4);
        const tickLabel = i === 0
          ? `${JfnERP.formatNumber(tickVal, 0)} ${unitLabel}`
          : JfnERP.formatNumber(tickVal, 0);

        const textEl = createSvgEl('text', {
          x: 64,
          y: y + 5,
          'text-anchor': 'end',
          'font-size': 13,
          'font-weight': 600,
          fill: '#374151',
          'font-family': 'Plus Jakarta Sans, sans-serif',
        });
        textEl.textContent = tickLabel;
        svg.appendChild(textEl);
      }

      const slotWidth = 516 / Math.max(days.length, 1);
      const barWidth = 18;

      days.forEach((day, idx) => {
        const centerX = 72 + slotWidth * idx + slotWidth / 2;
        const inVal = Math.max(0, Number(day.qty_in || 0));
        const outVal = Math.max(0, Number(day.qty_out || 0));

        const inHeight = ceilVal > 0 ? (inVal / ceilVal) * chartHeight : 0;
        const outHeight = ceilVal > 0 ? (outVal / ceilVal) * chartHeight : 0;

        if (inHeight > 0.5) {
          const xIn = centerX - barWidth - 2;
          const yIn = yBottom - inHeight;
          svg.appendChild(createSvgEl('rect', {
            x: xIn, y: yIn, width: barWidth, height: inHeight, fill: '#15803D', rx: 2,
          }));

          if (inVal > 0 && inHeight >= 18) {
            const lbl = createSvgEl('text', {
              x: xIn + barWidth / 2,
              y: Math.max(14, yIn - 5),
              'text-anchor': 'middle',
              'font-size': 12,
              'font-weight': 700,
              fill: '#14532D',
              'font-family': 'Plus Jakarta Sans, sans-serif',
            });
            lbl.textContent = JfnERP.formatNumber(inVal, 0);
            svg.appendChild(lbl);
          }
        }

        if (outHeight > 0.5) {
          const xOut = centerX + 2;
          const yOut = yBottom - outHeight;
          svg.appendChild(createSvgEl('rect', {
            x: xOut, y: yOut, width: barWidth, height: outHeight, fill: '#B45309', rx: 2,
          }));

          if (outVal > 0 && outHeight >= 18) {
            const lbl = createSvgEl('text', {
              x: xOut + barWidth / 2,
              y: Math.max(14, yOut - 5),
              'text-anchor': 'middle',
              'font-size': 12,
              'font-weight': 700,
              fill: '#92400E',
              'font-family': 'Plus Jakarta Sans, sans-serif',
            });
            lbl.textContent = JfnERP.formatNumber(outVal, 0);
            svg.appendChild(lbl);
          }
        }

        const xLbl = createSvgEl('text', {
          x: centerX,
          y: 208,
          'text-anchor': 'middle',
          'font-size': 13,
          'font-weight': 600,
          fill: '#111827',
          'font-family': 'Plus Jakarta Sans, sans-serif',
        });
        xLbl.textContent = day.label || '';
        svg.appendChild(xLbl);
      });
    }

    function renderAgeDonut(prop) {
      const svg = document.getElementById('whAgeDonutSvg');
      if (!svg || !prop) return;

      svg.replaceChildren();
      const radius = 50;
      const circumference = 2 * Math.PI * radius;

      svg.appendChild(createSvgEl('circle', {
        cx: 68, cy: 68, r: radius, fill: 'none', stroke: '#E5E7EB', 'stroke-width': 20,
      }));

      const total = Number(prop.total_batches || 0);
      const segments = [
        { count: Number(prop.aktif_count || 0), color: '#15803D' },
        { count: Number(prop.near_expiry_count || 0), color: '#D97706' },
        { count: Number(prop.expired_count || 0), color: '#B91C1C' },
      ];

      if (total > 0) {
        let offset = 0;
        segments.forEach((seg) => {
          if (seg.count <= 0) return;
          const dashLen = (seg.count / total) * circumference;
          svg.appendChild(createSvgEl('circle', {
            cx: 68,
            cy: 68,
            r: radius,
            fill: 'none',
            stroke: seg.color,
            'stroke-width': 20,
            'stroke-dasharray': `${dashLen.toFixed(2)} ${circumference.toFixed(2)}`,
            'stroke-dashoffset': (-offset).toFixed(2),
            transform: 'rotate(-90 68 68)',
          }));
          offset += dashLen;
        });
      }

      const numText = createSvgEl('text', {
        x: 68,
        y: 66,
        'text-anchor': 'middle',
        'font-size': 22,
        'font-weight': 700,
        fill: '#111827',
        'font-family': 'Plus Jakarta Sans, sans-serif',
      });
      numText.textContent = JfnERP.formatNumber(total, 0);
      svg.appendChild(numText);

      const subText = createSvgEl('text', {
        x: 68,
        y: 84,
        'text-anchor': 'middle',
        'font-size': 12.5,
        'font-weight': 600,
        fill: '#374151',
        'font-family': 'Plus Jakarta Sans, sans-serif',
      });
      subText.textContent = 'Total Batch';
      svg.appendChild(subText);
    }

    renderMutationChart(payload.mutation_trend);
    renderAgeDonut(payload.age_proportion);

    // Toggle WH-RM / WH-FG via AJAX
    const trendButtons = document.querySelectorAll('[data-wh-trend-btn]');
    const trendCache = {};
    if (payload.mutation_trend && payload.mutation_trend.warehouse_code) {
      trendCache[payload.mutation_trend.warehouse_code] = payload.mutation_trend;
    }

    trendButtons.forEach((btn) => {
      btn.addEventListener('click', async () => {
        const whCode = btn.dataset.whTrendBtn || 'WH-RM';
        trendButtons.forEach((b) => {
          const active = b === btn;
          b.classList.toggle('is-active', active);
          b.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        if (trendCache[whCode]) {
          renderMutationChart(trendCache[whCode]);
          return;
        }

        if (!payload.trend_endpoint) return;
        try {
          const res = await JfnERP.apiFetch(`${payload.trend_endpoint}?warehouse_code=${encodeURIComponent(whCode)}`);
          if (res && res.data) {
            trendCache[whCode] = res.data;
            renderMutationChart(res.data);
          }
        } catch (_) {
          // Handled safely by JfnERP.apiFetch
        }
      });
    });

    // Monitoring table tab filter (cap at 10 most urgent rows per FEFO)
    const MAX_URGENT_ROWS = 10;
    const ageFilterBtns = document.querySelectorAll('[data-age-filter-btn]');
    const tbody = document.getElementById('whMonitoringTbody');
    const emptyRow = document.getElementById('whMonitoringEmptyRow');
    const limitNote = document.getElementById('whMonitoringLimitNote');
    const csvLink = document.getElementById('btnExportCsv');
    const pdfLink = document.getElementById('btnExportPdf');

    function applyAgeFilter(filterVal) {
      ageFilterBtns.forEach((btn) => {
        const active = btn.dataset.ageFilterBtn === filterVal;
        btn.className = active ? 'btn-jfn-primary btn-jfn-sm' : 'btn-jfn-secondary btn-jfn-sm';
      });

      let matchedCount = 0;
      let shownCount = 0;
      if (tbody) {
        tbody.querySelectorAll('tr[data-age-status]').forEach((row) => {
          const matches = filterVal === 'all' || row.dataset.ageStatus === filterVal;
          if (matches) {
            matchedCount++;
            if (shownCount < MAX_URGENT_ROWS) {
              row.style.display = '';
              shownCount++;
            } else {
              row.style.display = 'none';
            }
          } else {
            row.style.display = 'none';
          }
        });
      }

      if (emptyRow) {
        emptyRow.style.display = matchedCount === 0 ? '' : 'none';
      }

      if (limitNote) {
        if (matchedCount === 0) {
          limitNote.textContent = 'Tidak ada batch untuk filter yang dipilih.';
        } else if (matchedCount > MAX_URGENT_ROWS) {
          limitNote.textContent = `Menampilkan ${shownCount} dari ${matchedCount} batch paling mendesak (urutan FEFO).`;
        } else {
          limitNote.textContent = `Menampilkan ${shownCount} batch paling mendesak (urutan FEFO).`;
        }
      }

      const qs = filterVal !== 'all' ? `?age_filter=${encodeURIComponent(filterVal)}` : '';
      if (csvLink) {
        csvLink.href = `${csvLink.href.split('?')[0]}${qs}`;
      }
      if (pdfLink) {
        pdfLink.href = `${pdfLink.href.split('?')[0]}${qs}`;
      }
    }

    ageFilterBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        applyAgeFilter(btn.dataset.ageFilterBtn || 'all');
      });
    });
    applyAgeFilter(<?= json_encode($activeFilter, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);

    // Info toast for unbuilt warehouse transaction pages
    document.querySelectorAll('[data-pending-feature]').forEach((link) => {
      link.addEventListener('click', (e) => {
        e.preventDefault();
        const featureName = link.dataset.pendingFeature || 'Fitur ini';
        JfnERP.toast(`Halaman ${featureName} sedang disiapkan.`, 'info');
      });
    });
  });
</script>
<?= $this->endSection() ?>
